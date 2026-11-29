import http.client
import os
import socket
import subprocess
import tempfile
import time
import unittest
import zipfile
from pathlib import Path
from urllib.parse import urlsplit

from empaquetar import assemble, ROOT, BRIDGE, PAGE_QUERIES


PAGE_NAVIGATIONS = {
    "tienda": "q=azul&categoria=replicas&min=3&max=6",
    "tiendas": "tienda=centro",
    "colecciones": "categoria=futbol",
    "configurador": "album=37167&imagen=2",
    "configurador/archivo": "name=local&style=clasico&color=verde&number=7",
    "cuenta": "accion=acceso&volver=carrito",
}
PAGE_PAYLOADS = ["index.txt", "__next._tree.txt", "__next._index.txt", "__next.ejemplo.__PAGE__.txt", "__PAGE__.txt"]


def put(root, path, content=b"fixture"):
    target = root / path
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(content)


class StackcpRelease(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.base = Path(temp.name)
        self.source = self.base / "out-stackcp"
        self.home = b'<img src="/assets/x.webp"><script src="/_next/static/x.js"></script>'
        put(self.source, "index.html", self.home)
        for name in ["assets/x.webp", "_next/static/x.js", "producto/futbol/index.html", "tienda/index.html",
                     "configurador/index.html", "carrito/index.html", "robots.txt", "icon.png", "producto/__next.producto.$d$slug.txt"]:
            put(self.source, name, name.encode())
        for name, src in BRIDGE.items():
            put(self.source, "mockup-web/" + name, (ROOT / src).read_bytes())
        for route in PAGE_NAVIGATIONS:
            for name in PAGE_PAYLOADS:
                path = f"{route}/{name}"
                put(self.source, path, path.encode())
        self.release = assemble(self.source, self.base / "packages")

    def test_identical_retry_and_closed_contents(self):
        second = assemble(self.source, self.base / "second")
        self.assertEqual(self.release.name, second.name)
        archive = self.release / "publicar.zip"
        self.assertEqual(archive.read_bytes(), (second / "publicar.zip").read_bytes())
        with zipfile.ZipFile(archive) as z:
            roots = {p.split("/")[0] for p in z.namelist()}
            self.assertEqual(roots, {"tony-web-" + self.release.name, "tony-mockup-" + self.release.name})
        self.assertEqual(assemble(self.source, self.base / "packages"), self.release)
        put(self.source, ".htaccess", b"foreign")
        with self.assertRaises(ValueError):
            assemble(self.source, self.base / "packages")

    @unittest.skipUnless(os.getenv("TONY_TEST_APACHE"), "Indica el ejecutable Apache con TONY_TEST_APACHE")
    def test_apache_routes(self):
        exe = Path(os.environ["TONY_TEST_APACHE"]).resolve()
        apache = exe.parents[1]
        modules = Path(os.environ.get("TONY_TEST_APACHE_MODULES", apache / "modules"))
        docroot = self.base / "public_html"
        with zipfile.ZipFile(self.release / "publicar.zip") as package:
            package.extractall(docroot)
        rules = (self.release / "activar.rules.txt").read_bytes()
        # Simulates the old WP dispatcher. A redirect distinguishes its response even for POST.
        put(docroot, ".htaccess", rules + b'\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteRule ^.*$ /legacy-fixture [R=307,L]\n')
        put(docroot, "legacy-fixture")
        with socket.socket() as probe:
            probe.bind(("127.0.0.1", 0))
            port = probe.getsockname()[1]
        mpm = "" if os.name == "nt" else f'LoadModule mpm_event_module "{modules.as_posix()}/mod_mpm_event.so"'
        conf = self.base / "httpd.conf"
        conf.write_text(f'''
ServerRoot "{apache.as_posix()}"
ServerName localhost
Listen 127.0.0.1:{port}
{mpm}
LoadModule authz_core_module "{modules.as_posix()}/mod_authz_core.so"
LoadModule headers_module "{modules.as_posix()}/mod_headers.so"
LoadModule rewrite_module "{modules.as_posix()}/mod_rewrite.so"
PidFile "{self.base.as_posix()}/httpd.pid"
ErrorLog "{self.base.as_posix()}/httpd.log"
DocumentRoot "{docroot.as_posix()}"
<Directory "{docroot.as_posix()}">
    Options FollowSymLinks
    AllowOverride FileInfo
    Require all granted
</Directory>
<Directory "{docroot.as_posix()}/tony-mockup-{self.release.name}">
    Header always set X-Fixture-Handler bridge
</Directory>
''', encoding="utf-8")
        proc = subprocess.Popen([str(exe), "-X", "-f", str(conf)], stdout=subprocess.DEVNULL,
                                stderr=subprocess.PIPE, creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0))
        def stop():
            proc.terminate()
            proc.wait(timeout=10)
            proc.stderr.close()
        self.addCleanup(stop)

        def request(path, method="GET", headers=None):
            client = http.client.HTTPConnection("127.0.0.1", port, timeout=4)
            try:
                client.request(method, path, headers={"Host": "www.tonysportselsalvador.com", **(headers or {})})
                response = client.getresponse()
                return response.status, response.read(), dict(response.getheaders())
            finally:
                client.close()
        for _ in range(80):
            if proc.poll() is not None:
                self.fail(proc.stderr.read().decode(errors="replace"))
            try:
                request("/legacy-fixture")
                break
            except OSError:
                time.sleep(.05)
        for path, body in [
            ("/", self.home), ("/?utm_campaign=local", self.home), ("/producto/futbol", b"producto/futbol/index.html"),
            ("/producto/futbol/", b"producto/futbol/index.html"), ("/tienda/?categoria=replicas&min=3&max=6", b"tienda/index.html"),
            ("/configurador/?album=3&imagen=8", b"configurador/index.html"), ("/configurador/?wompi_order=example", b"configurador/index.html"),
            ("/assets/x.webp", b"assets/x.webp"), ("/_next/static/x.js?dpl=1", b"_next/static/x.js"),
            ("/icon.png?icon.hash123.png", b"icon.png"),
            ("/producto/__next.producto.$d$slug.txt?_rsc=abc", b"producto/__next.producto.$d$slug.txt"),
        ]:
            with self.subTest(path=path):
                self.assertEqual(request(path)[:2], (200, body))
        self.assertEqual(request("/producto/futbol/", "HEAD")[:2], (200, b""))
        self.assertEqual(set(PAGE_NAVIGATIONS), set(PAGE_QUERIES))
        for route, query in PAGE_NAVIGATIONS.items():
            for name in PAGE_PAYLOADS:
                path = f"{route}/{name}"
                with self.subTest(navigation=path):
                    self.assertEqual(request(f"/{path}?{query}&_rsc=prueba")[:2], (200, path.encode()))
        # A page's transport must observe exactly the same parameter boundaries as its HTML.
        for path in ["/tienda/__next._tree.txt?album=37167", "/configurador/index.txt?add-to-cart=2",
                     "/configurador/archivo/index.txt?album=37167", "/configurador/index.txt?style=clasico",
                     "/producto/__next.producto.$d$slug.txt?album=37167", "/configurador/ausente.txt?album=37167"]:
            with self.subTest(legacy=path):
                self.assertEqual(request(path)[0], 307)
        self.assertEqual(request("/", headers={"Host": "tonysportselsalvador.com"})[:2], (200, self.home))
        self.assertEqual(request("/", headers={"Host": "otra.example"})[0], 307)
        for path in ["/wp-json/wc/store/products", "/wp-admin/", "/wp-content/uploads/2026/photo.webp",
                     "/pedido-api/session.php", "/mockup-prueba/generate.php", "/mockup-pruebas/generate.php",
                     "/sistema/consulta_ts/", "/producto/26184/", "/assets/legacy.webp", "/feed/", "/?s=uniforme",
                     "/?p=42", "/?rest_route=/wc/store", "/?wc-ajax=checkout", "/?utm_source=x&add-to-cart=42",
                     "/?wc-api=notify", "/?preview=true"]:
            with self.subTest(path=path):
                status, _, headers = request(path)
                self.assertEqual(status, 307)
                self.assertEqual(urlsplit(headers["Location"]).path, "/legacy-fixture")
        self.assertEqual(request("/tienda/", "POST")[0], 307)
        for cookie in ["woocommerce_items_in_cart=1", "lang=es; wp_woocommerce_session_42=active"]:
            self.assertEqual(request("/carrito/", headers={"Cookie": cookie})[0], 307)
        for endpoint, method in [("finalize", "POST"), ("generate", "OPTIONS"), ("magic_eraser", "POST")]:
            self.assertEqual(request("/mockup-web/" + endpoint + ".php", method)[2].get("X-Fixture-Handler"), "bridge")
        self.assertEqual(request("/tony-mockup-" + self.release.name + "/guard.php")[0], 403)
        put(docroot, "assets/x.webp", b"legacy")
        self.assertEqual(request("/assets/x.webp")[:2], (200, b"legacy"))


if __name__ == "__main__":
    unittest.main()
