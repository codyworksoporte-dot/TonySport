import http.client
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
import zipfile

from empaquetar_api import package, ENDPOINTS, PRIVATE, PUBLIC, ROOT

PHP = os.environ.get("TONY_TEST_PHP") or shutil.which("php")


class StackPackage(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.home = Path(self.tmp.name)
        self.out = self.home / "build"
        self.version = package(self.out)
        self.web = self.home / "public_html"
        self.private = self.home / PRIVATE
        self.env = {k: v for k, v in os.environ.items() if not k.startswith(("TONY_", "WOMPI_", "GEMINI_"))}

    def test_archives_are_reproducible_and_separate(self):
        self.assertEqual(package(self.out), self.version)
        with zipfile.ZipFile(next(self.out.glob("*publico*"))) as public:
            self.assertEqual(set(public.namelist()), {f"{PUBLIC}/{key}.php" for key in ENDPOINTS} | {f"{PUBLIC}/.htaccess"})
        with zipfile.ZipFile(next(self.out.glob("*privado*"))) as private:
            paths = set(private.namelist())
            self.assertTrue(all(p.startswith(PRIVATE + "/") for p in paths))
            for forbidden in ["credenciales.json", "app.key", "pedido.sqlite", "mock-confirm.php", "generate.php", "activa.txt"]:
                self.assertTrue(all(not p.endswith("/" + forbidden) for p in paths))
            for name in ["prices.json", "checkout.json"]:
                self.assertEqual(private.read(f"{PRIVATE}/releases/{self.version}/tablas/{name}"),
                                 (ROOT / "data/pedido" / name).read_bytes())

    @unittest.skipUnless(PHP, "PHP not installed")
    def test_installation_and_rollback(self):
        self.web.mkdir()
        for kind, dest in [("publico", self.web), ("privado", self.home)]:
            with zipfile.ZipFile(next(self.out.glob("*" + kind + "*"))) as archive:
                archive.extractall(dest)
        for file in [*self.web.rglob("*.php"), *self.private.rglob("*.php")]:
            subprocess.run([PHP, "-l", str(file)], env=self.env, stdout=subprocess.PIPE, check=True)

        def manage(*args):
            return subprocess.run([PHP, str(self.private / "administrar.php"), *args], env=self.env,
                                  capture_output=True, text=True, check=True)

        manage("iniciar")
        secret_file = self.private / "app.key"
        original_key = secret_file.read_bytes()
        self.assertEqual(len(original_key), 64)
        manage("iniciar")
        self.assertEqual(secret_file.read_bytes(), original_key)
        legacy = self.web / "mockup-prueba"
        legacy.mkdir()
        (legacy / "index.html").write_text("sitio anterior", encoding="utf-8")

        with socket.socket() as probe:
            probe.bind(("127.0.0.1", 0))
            port = probe.getsockname()[1]
        settings = self.private / "ajustes.json"
        config = json.loads(settings.read_text(encoding="utf-8"))
        origin = "https://test.tony.invalid"
        config["TONY_ALLOWED_ORIGINS"] += "," + origin
        settings.write_text(json.dumps(config), encoding="utf-8")
        proc = subprocess.Popen([PHP, "-S", f"127.0.0.1:{port}", "-t", str(self.web)],
                                env={**self.env, "TONY_API_MOCK": "true"},
                                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        def stop():
            proc.terminate()
            proc.wait(timeout=5)
        self.addCleanup(stop)

        def request(path, method="GET", headers=None, body=None):
            connection = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
            try:
                connection.request(method, path, body=body, headers={"Origin": origin, **(headers or {})})
                reply = connection.getresponse()
                return reply.status, reply.read()
            finally:
                connection.close()
        for _ in range(50):
            try:
                request("/mockup-prueba/index.html")
                break
            except OSError:
                time.sleep(0.1)
        self.assertEqual(request("/pedido-api/session.php", "POST")[0], 503)
        manage("usar", self.version)
        status, body = request("/pedido-api/session.php", "POST")
        self.assertEqual(status, 200)
        self.assertFalse(json.loads(body)["mock"])
        for suffix, expected in [("", "tonysportselsalvador.com"), ("&site=alternate", "www.tonysportselsalvador.com"),
                                 ("&site=untrusted.invalid", "tonysportselsalvador.com")]:
            reference = "TONY-" + "A" * 24
            connection = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
            try:
                connection.request("GET", "/pedido-api/wompi-retorno.php?order=" + reference + suffix)
                returned = connection.getresponse()
                self.assertEqual(returned.status, 303)
                self.assertEqual(returned.getheader("Location"), "https://" + expected + "/configurador?wompi_order=" + reference)
            finally:
                connection.close()
        auth = {"Authorization": "Bearer " + json.loads(body)["sessionToken"], "Content-Type": "application/json"}
        self.assertTrue((self.private / "almacen/pedido.sqlite").is_file())
        creds = self.private / "credenciales.json"
        creds.write_text(json.dumps({"TONY_ORDER_API_TOKEN": "synthetic-panel-only"}), encoding="utf-8")
        config["TONY_PANEL_ENABLED"] = True
        settings.write_text(json.dumps(config), encoding="utf-8")
        fixture = subprocess.run([PHP, "-r", "require $argv[1]; echo json_encode(['order'=>test_order(),'delivery'=>test_delivery()]);",
                                  str(ROOT / "backend/tests/fixtures.php")], env=self.env, capture_output=True, check=True)
        status, body = request("/pedido-api/quote.php", "POST", auth, fixture.stdout)
        self.assertEqual(status, 200)
        self.assertTrue(json.loads(body)["checkoutReady"])
        self.assertNotIn(b"synthetic-panel", body)
        self.assertEqual(request("/pedido-api/mock-confirm.php")[0], 404)
        self.assertEqual(request("/pedido-api/core.php")[0], 404)
        self.assertEqual(request("/tony-pedido-privado/credenciales.json")[0], 404)
        manage("suspender")
        self.assertEqual(request("/pedido-api/session.php", "POST")[0], 503)
        self.assertEqual(request("/mockup-prueba/index.html"), (200, b"sitio anterior"))
        manage("usar", self.version)
        self.assertEqual(request("/pedido-api/quote.php", "POST", auth, fixture.stdout)[0], 200)
        self.assertEqual(secret_file.read_bytes(), original_key)


if __name__ == "__main__":
    unittest.main(verbosity=2)
