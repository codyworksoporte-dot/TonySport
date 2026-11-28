"""Create the public wrappers and private PHP service as separate, allowlisted ZIPs."""

import argparse
import hashlib
import io
from pathlib import Path
import zipfile

ROOT = Path(__file__).resolve().parents[2]
ENDPOINTS = ("auth", "session", "quote", "order", "tony-submit-order",
             "wompi-crear-pago", "wompi-verificar", "wompi-retorno", "wompi-webhook")
MODULES = ("core.php", "domain.php", "auth-service.php", "services.php", "panel-oficial.php",
           "album-fingerprints.json")
PRIVATE = "tony-pedido-privado"
PUBLIC = "pedido-api"


def public_wrapper(endpoint):
    return f"""<?php
declare(strict_types=1);
ini_set('display_errors', '0');
try {{
    $loader = dirname(__DIR__, 2) . '/{PRIVATE}/cargar.php';
    if (!is_readable($loader)) throw new RuntimeException();
    require $loader;
    tony_stack_dispatch('{endpoint}');
}} catch (Throwable $error) {{
    http_response_code(503);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '{{"ok":false,"code":"not_configured","message":"El servicio de pedidos todavía no está disponible."}}';
}}
""".encode()


def zip_bytes(files, mode):
    output = io.BytesIO()
    with zipfile.ZipFile(output, "w") as archive:
        for name, data in sorted(files.items()):
            entry = zipfile.ZipInfo(name, (2020, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = (0o100000 | mode) << 16
            archive.writestr(entry, data, compress_type=zipfile.ZIP_DEFLATED)
    return output.getvalue()


def write_new(path, data):
    if path.exists() and path.read_bytes() == data:
        return
    with path.open("xb") as target:
        target.write(data)


def package(out):
    api = ROOT / "backend/pedido-api"
    templates = ROOT / "backend/stackcp-pedido"
    implementation = {"api/" + name: (api / name).read_bytes() for name in MODULES}
    implementation["bootstrap.php"] = (templates / "bootstrap.php").read_bytes()
    for endpoint in ENDPOINTS:
        implementation[f"api/{endpoint}.php"] = (api / f"{endpoint}.php").read_bytes()
    for table in ["prices.json", "checkout.json"]:
        implementation["tablas/" + table] = (ROOT / "data/pedido" / table).read_bytes()
    base = {filename: (templates / filename).read_bytes()
            for filename in ["cargar.php", "administrar.php", "settings.example.json"]}
    public = {f"{PUBLIC}/{endpoint}.php": public_wrapper(endpoint) for endpoint in ENDPOINTS}
    allow = "|".join(ENDPOINTS)
    public[f"{PUBLIC}/.htaccess"] = (
        "Options -Indexes\nSetEnvIf Authorization \"(.*)\" HTTP_AUTHORIZATION=$1\n"
        f'<FilesMatch "^(?!(?:{allow})\\.php$)">\n    Require all denied\n</FilesMatch>\n'
    ).encode()
    all_sources = {**implementation, **base, **public}
    version = hashlib.sha256(zip_bytes(all_sources, 0o600)).hexdigest()[:16]
    private = {f"{PRIVATE}/releases/{version}/{name}": data for name, data in implementation.items()}
    private.update({f"{PRIVATE}/{name}": data for name, data in base.items()})
    out.mkdir(parents=True, exist_ok=True)
    for kind, files, mode in [("privado", private, 0o600), ("publico", public, 0o644)]:
        write_new(out / f"tony-pedido-{kind}-{version}.zip", zip_bytes(files, mode))
    return version


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--salida", type=Path, default=ROOT / "output/stackcp-api")
    args = parser.parse_args()
    print(f"Versión de la API: {package(args.salida)}")
