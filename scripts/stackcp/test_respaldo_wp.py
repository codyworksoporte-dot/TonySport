import hashlib
import http.client
import os
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path

SCRIPT = Path(__file__).with_name("respaldar-wordpress.php")
DUMP = b"-- MariaDB dump 10.19\n" + b"".join(
    b"CREATE TABLE " + bytes([96]) + b"equipo_" + suffix + bytes([96]) + b" (id integer);\n"
    for suffix in (b"options", b"postmeta", b"posts")
) + b"-- Dump completed on 2026-11-28 12:00:00\n"


class WordpressBackup(unittest.TestCase):
    def test_http_rejected_before_any_write(self):
        php = os.getenv("TONY_TEST_PHP") or shutil.which("php")
        if not php:
            self.skipTest("Indica la ruta de PHP CLI con TONY_TEST_PHP")
        with tempfile.TemporaryDirectory() as folder, socket.socket() as port_probe:
            port_probe.bind(("127.0.0.1", 0))
            port = port_probe.getsockname()[1]
            port_probe.close()
            root = Path(folder)
            shutil.copyfile(SCRIPT, root / SCRIPT.name)
            service = subprocess.Popen([php, "-n", "-S", f"127.0.0.1:{port}", "-t", folder],
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            try:
                for _ in range(50):
                    connection = http.client.HTTPConnection("127.0.0.1", port, timeout=2)
                    try:
                        connection.request("GET", "/" + SCRIPT.name)
                        response = connection.getresponse()
                        self.assertEqual((response.status, response.read()), (404, b""))
                        break
                    except OSError:
                        time.sleep(.05)
                    finally:
                        connection.close()
                else:
                    self.fail("No arrancó el servidor local de pruebas")
                self.assertEqual(list(root.iterdir()), [root / SCRIPT.name])
            finally:
                service.terminate()
                service.wait(timeout=8)

    def test_native_dump_uses_private_options(self):
        php = os.getenv("TONY_TEST_PHP") or shutil.which("php")
        if not php:
            self.skipTest("Indica la ruta de PHP CLI con TONY_TEST_PHP")
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            shutil.copyfile(SCRIPT, root / SCRIPT.name)
            site = root / "public_html"
            site.mkdir()
            (site / "wp-config.php").write_text('''<?php
define('DB_NAME','fixture_only'); define('DB_USER','test_user'); define('DB_PASSWORD','synthetic_only'); define('DB_HOST','local:3309');''')
            (site / "wp-load.php").write_text('''<?php
if (!defined('SHORTINIT') || SHORTINIT !== true) exit(9);
require __DIR__ . '/wp-config.php';
$wpdb = new class { public function parse_db_host($h) { return ['local',3309,null,false]; } };''')
            tools = root / "bin"
            tools.mkdir()
            if os.name == "nt":
                compiler = Path(os.environ["WINDIR"]) / "Microsoft.NET/Framework64/v4.0.30319/csc.exe"
                if not compiler.is_file():
                    self.skipTest("Se requiere el compilador .NET de Windows para el cliente de prueba")
                stub = root / "Stub.cs"
                stub.write_text('''using System; using System.IO;
class Stub { static void Main(string[] args) {
    File.WriteAllLines("args.txt",args); File.Copy(args[0].Substring(16),"option-fixture.txt");
    using (var input = File.OpenRead("fixture.sql")) input.CopyTo(Console.OpenStandardOutput());
} }''')
                subprocess.run([str(compiler), "/nologo", "/out:" + str(tools / "mysqldump.exe"), str(stub)],
                               check=True, capture_output=True)
            else:
                stub = tools / "mysqldump"
                stub.write_text("#!" + sys.executable + '''
from pathlib import Path
import sys
args = sys.argv[1:]
Path("args.txt").write_text("\\n".join(args))
Path("option-fixture.txt").write_bytes(Path(args[0][16:]).read_bytes())
sys.stdout.buffer.write(Path("fixture.sql").read_bytes())
''')
                stub.chmod(0o755)
            (root / "fixture.sql").write_bytes(DUMP)
            out = subprocess.run([php, "-n", str(root / SCRIPT.name)], env=dict(os.environ, PATH=str(tools)),
                                 capture_output=True, timeout=20)
            self.assertEqual(out.returncode, 0, out.stderr)
            self.assertIn(b"cliente-mysql", out.stdout)
            args = (root / "args.txt").read_text().splitlines()
            self.assertEqual(args[-1], "fixture_only")
            self.assertNotIn("synthetic_only", " ".join(args))
            self.assertNotIn(b"synthetic_only", out.stdout + out.stderr)
            self.assertNotIn("--all-databases", args)
            self.assertFalse(Path(args[0][16:]).exists())
            options = (root / "option-fixture.txt").read_text()
            self.assertIn('password="synthetic_only"', options)
            self.assertIn('port="3309"', options)

    def test_cli_export_and_failure(self):
        php = os.getenv("TONY_TEST_PHP") or shutil.which("php")
        if not php:
            self.skipTest("Indica la ruta de PHP CLI con TONY_TEST_PHP")
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            cli = root / SCRIPT.name
            shutil.copyfile(SCRIPT, cli)
            site = root / "public_html"
            site.mkdir()
            for name in ["wp-config.php", "wp-load.php"]:
                (site / name).write_text("<?php exit(2);")
            tools = root / "bin"
            tools.mkdir()
            wp = tools / "wp-cli.phar"
            wp.write_text('''<?php
if (!in_array('--path=' . realpath(dirname(__DIR__) . '/public_html'), $argv, true)) exit(2);
foreach (['db','export','-','--single-transaction','--routines','--events','--triggers'] as $arg)
    if (!in_array($arg, $argv, true)) exit(2);
if (in_array('--all-databases', $argv, true)) exit(2);
fwrite(STDERR, "SYNTHETIC_PRIVATE_DIAGNOSTIC");
readfile(dirname(__DIR__) . '/fixture.sql');
''')
            wp.chmod(0o755)
            env = dict(os.environ, PATH=str(tools))
            def invoke():
                return subprocess.run([php, "-n", str(cli)], env=env, capture_output=True, timeout=15)
            fixture = root / "fixture.sql"
            fixture.write_bytes(DUMP)
            for attempt in range(2):
                run = invoke()
                self.assertEqual(run.returncode, 0, run.stderr)
                self.assertTrue(run.stdout.startswith(b"RESPALDO OK "))
                self.assertNotIn(b"SYNTHETIC", run.stderr + run.stdout)
                self.assertNotIn(b"CREATE TABLE", run.stdout)
            private = root / "web-antigua-2026-11-28"
            markers = list(private.glob("*/COMPLETO.sha256"))
            self.assertEqual(len(markers), 2)
            for marker in markers:
                sql = marker.with_name("wordpress.sql")
                self.assertEqual(sql.read_bytes(), DUMP)
                self.assertEqual(marker.read_text().split()[0], hashlib.sha256(DUMP).hexdigest())
                if os.name == "posix":
                    self.assertEqual(sql.stat().st_mode & 0o077, 0)
            fixture.write_bytes(DUMP.split(b"-- Dump completed")[0])
            run = invoke()
            self.assertNotEqual(run.returncode, 0)
            self.assertEqual(run.stderr.strip(), b"RESPALDO INCOMPLETO FIN_SQL")
            self.assertEqual(sorted(markers), sorted(private.glob("*/COMPLETO.sha256")))
            fixture.write_bytes(DUMP.replace(b"equipo_options", b"otro_options"))
            self.assertEqual(invoke().stderr.strip(), b"RESPALDO INCOMPLETO ESTRUCTURA_WORDPRESS")


if __name__ == "__main__":
    unittest.main()
