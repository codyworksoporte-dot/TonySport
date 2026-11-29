"""Package a prepared StackCP export and its activation rules using Python 3."""
import hashlib
import re
import tempfile
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
BRIDGE = {"bridge.php": "backend/mockup-web/bridge.php", "guard.php": "backend/mockup-pruebas/bridge.php"}
for endpoint in ("generate.php", "finalize.php", "magic_eraser.php"):
    BRIDGE[endpoint] = "backend/mockup-pruebas/" + endpoint

MEDIA = {".woff2", ".js", ".css", ".json", ".webp", ".png", ".jpeg", ".jpg", ".svg", ".glb",
         ".avif", ".gif", ".mp4", ".webm", ".wasm", ".ico", ".ttf", ".mp3", ".ogg"}
COMMON = r"utm_[A-Za-z0-9_]+|gclid|fbclid|_rsc|v|dpl"
PAGE_QUERIES = {
    r"tienda": "q|categoria|min|max",
    r"tiendas": "tienda",
    r"colecciones": "categoria",
    r"configurador": "album|imagen|diseno|borrador|pedido|wompi_order|mock_payment",
    r"configurador/archivo": "name|style|color|number",
    r"cuenta": "accion|volver",
}
SEGMENT = r"[a-z0-9][a-z0-9-]*"
PAGE_DATA = r"(?:index|__next[^/]*|__PAGE__)\.txt"
STATIC_PATH = rf"((?:assets/|_next/static/)[^?#]+|(?:[\w/$.-]+/)?{PAGE_DATA}|(?:apple-icon|icon)\.png|robots\.txt|404\.html)"


def allowed_file(relative):
    parts = relative.split("/")
    if any(part.startswith(".") for part in parts):
        return False
    if parts[0] == "mockup-web":
        return len(parts) == 2 and parts[1] in BRIDGE
    if parts[0] == "assets" or relative.startswith("_next/static/"):
        return Path(relative).suffix.lower() in MEDIA
    return (relative == "index.html" or re.fullmatch(r"(?:(?:[a-z0-9_-]+)/)+index\.html", relative)
            or re.fullmatch(STATIC_PATH, relative))


def query_pattern(keys):
    pair = "(?:" + keys + ")=[^&;]*"
    return "^(?:" + pair + "(?:&" + pair + ")*)?$"


def activation(release):
    web = "tony-web-" + release
    php = "tony-mockup-" + release
    host = r"RewriteCond %{HTTP_HOST} ^(?:www\.)?tonysportselsalvador\.com(?::443)?$ [NC]"
    lines = ["# BEGIN TONY WEB " + release, "RewriteEngine On",
             r"RewriteRule ^tony-(?:web|mockup)-[a-f0-9]{16}(?:/.*)?$ - [F,END]", "",
             host, "RewriteCond %{REQUEST_FILENAME} !-f",
             "RewriteCond %{DOCUMENT_ROOT}/" + php + "/$1.php -f",
             r"RewriteRule ^mockup-web/(generate|finalize|magic_eraser)\.php$ " + php + "/$1.php [END]", ""]
    # Explicit query ownership lets WordPress continue handling searches, previews,
    # WooCommerce actions, permalinks and payment notifications at their original URLs.
    lines += ["RewriteCond %{QUERY_STRING} " + query_pattern(COMMON),
              r"RewriteRule ^.*$ - [E=TONY_WEB_QUERY:1]",
              r"RewriteCond %{QUERY_STRING} ^(?:apple-icon|icon)\.[A-Za-z0-9_-]+\.png$",
              r"RewriteRule ^(?:apple-icon|icon)\.png$ - [E=TONY_WEB_QUERY:1]"]
    for route, keys in PAGE_QUERIES.items():
        lines += ["RewriteCond %{QUERY_STRING} " + query_pattern(COMMON + "|" + keys),
                  f"RewriteRule ^{route}(?:/?|/{PAGE_DATA})$ - [E=TONY_WEB_QUERY:1]"]
    lines += ["", r"RewriteCond %{HTTP:Cookie} (?:^|;\s*)(?:woocommerce_(?:items_in_cart|cart_hash)|wp_woocommerce_session_[^=;]+)=",
              r"RewriteRule ^carrito/?$ - [E=TONY_WOO_CART:1]", ""]
    common = [host, "RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$", "RewriteCond %{ENV:TONY_WEB_QUERY} ^1$"]
    lines += common + ["RewriteCond %{DOCUMENT_ROOT}/" + web + "/index.html -f",
                       "RewriteRule ^$ " + web + "/index.html [END]", ""]
    lines += common + ["RewriteCond %{REQUEST_FILENAME} !-f", "RewriteCond %{REQUEST_FILENAME} !-d",
                       "RewriteCond %{DOCUMENT_ROOT}/" + web + "/$1 -f",
                       "RewriteRule ^" + STATIC_PATH + "$ " + web + "/$1 [END]", ""]
    lines += common + ["RewriteCond %{ENV:TONY_WOO_CART} !^1$", "RewriteCond %{REQUEST_FILENAME} !-f",
                       "RewriteCond %{REQUEST_FILENAME} !-d", "RewriteCond %{DOCUMENT_ROOT}/" + web + "/$1/index.html -f",
                       "RewriteRule ^(" + SEGMENT + "(?:/" + SEGMENT + ")*)/?$ " + web + "/$1/index.html [END]",
                       "# END TONY WEB " + release]
    return "\n".join(lines) + "\n"


def digest(path):
    checksum = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            checksum.update(chunk)
    return checksum.hexdigest()


def assemble(source, output):
    home = (source / "index.html").read_text(encoding="utf-8")
    if 'src="/_next/' not in home or 'src="/assets/' not in home:
        raise ValueError("Se requiere la exportación de la raíz del dominio.")
    files = {}
    for file in sorted(source.rglob("*"), key=lambda p: p.as_posix()):
        name = file.relative_to(source).as_posix()
        if file.is_symlink() or any(part.startswith(".") for part in name.split("/")):
            raise ValueError("Archivo oculto o enlace inesperado: " + name)
        if file.is_dir():
            continue
        if not file.is_file() or not allowed_file(name):
            raise ValueError("Archivo inesperado en la exportación: " + name)
        files[name] = digest(file)
    for name, original in BRIDGE.items():
        if files.get("mockup-web/" + name) != digest(ROOT / original):
            raise ValueError("Prepara de nuevo el puente antes de empaquetar: " + name)
    inventory = "".join(f"{checksum}  {name}\n" for name, checksum in files.items())
    release = hashlib.sha256((activation("0" * 16) + inventory).encode()).hexdigest()[:16]
    output.mkdir(parents=True, exist_ok=True)
    destination = output / release
    with tempfile.TemporaryDirectory(dir=output, prefix="preparando-") as pending:
        stage = Path(pending)
        archive = stage / "publicar.zip"
        with zipfile.ZipFile(archive, "x") as package:
            for name, expected in files.items():
                is_bridge = name.startswith("mockup-web/")
                entry = ("tony-mockup-" + release + "/" + name.split("/")[1] if is_bridge
                         else "tony-web-" + release + "/" + name)
                info = zipfile.ZipInfo(entry, date_time=(1980, 1, 1, 0, 0, 0))
                info.create_system = 3
                info.external_attr = 0o100644 << 16
                data = (source / name).read_bytes()
                if hashlib.sha256(data).hexdigest() != expected:
                    raise ValueError("La exportación cambió mientras se empaquetaba: " + name)
                package.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=5)
        (stage / "activar.rules.txt").write_bytes(activation(release).encode())
        (stage / "SHA256SUMS.txt").write_bytes("".join(
            f"{digest(stage / name)}  {name}\n" for name in ("publicar.zip", "activar.rules.txt")
        ).encode())
        # An identical retry reuses the previous package. Publication files are never replaced.
        try:
            stage.rename(destination)
        except OSError:
            if not destination.is_dir() or any(
                not (destination / p.name).is_file() or digest(p) != digest(destination / p.name) for p in stage.iterdir()
            ):
                raise
    return destination


if __name__ == "__main__":
    print(assemble(ROOT / "out-stackcp", ROOT / "output" / "stackcp"))
