# Publicación junto a WordPress

El paquete se instala en el mismo directorio público que el generador original `mockup-prueba/`. El sitio estático y el puente PHP se agrupan en dos carpetas con un identificador derivado de su contenido. Los archivos de WordPress, los medios y los sistemas de pedidos conservan su ubicación.

## Entrega verificada

La versión del sitio es `95d56e63bc37c915`. En `output/stackcp/95d56e63bc37c915/` se encuentran `publicar.zip`, `activar.rules.txt` y `SHA256SUMS.txt`. El ZIP contiene 4.085 archivos y ocupa 107.764.074 bytes.

| Archivo | SHA-256 |
| --- | --- |
| `publicar.zip` | `c9098b26f3ca2500c323c2da3f47ebf578a538f0e169cdf309d1e72110c24020` |
| `activar.rules.txt` de la entrega inicial | `fca0caba4f8739377f2a3a4a5dd1f581f579d41fb4d50dd07584a7fefea0513d` |
| Reglas activas con navegación de álbum a pedido | `70477659e0b60ddc15861e24eace2d4795c0beedf0b8ebf9c39003ee0c4cd460` |

El bloque instalado en el dominio está en `output/stackcp/reglas-95d56e63bc37c915-navegacion/activar.rules.txt`. El empaquetador actual genera esas reglas para la versión indicada. Los parámetros de cada pantalla también se aceptan en sus archivos de navegación de Next.js, por ejemplo al elegir una foto del Mundial y abrirla en el configurador.

Con `TONY_STACKCP=true`, la web se sirve desde `/`. El configurador en `/configurador/` utiliza dos rutas relativas al mismo origen. Si el cliente abre `https://www.tonysportselsalvador.com/`, las peticiones usan ese dominio. Si abre `https://tonysportselsalvador.com/`, usan el dominio sin `www`, salvo que el alojamiento lo redirija antes al canónico.

| Ruta pública | Servicio que la atiende |
| --- | --- |
| `/pedido-api/` | API PHP de pedidos. Se instala con sus paquetes público y privado. La configuración de pagos, cuentas y correo se gestiona en el servidor. [Guía de la API](../../docs/API-PEDIDOS-STACKCP.md) |
| `/mockup-web/generate.php`, `/mockup-web/magic_eraser.php` y `/mockup-web/finalize.php` | Puente incluido en `publicar.zip`. Las reglas dirigen estas operaciones a la carpeta versionada, que ejecuta el generador original de `mockup-prueba/`. |
| `/_next/` y `/assets/` | Código, fuentes, imágenes y catálogos de la exportación. |
| `/sistema/consulta_ts/` | Consulta de pedidos anterior en `www.tonysportselsalvador.com`. Las reglas del sitio conservan el acceso a este servicio. |
| `/wp-content/uploads/` y `/wp-json/wc/store/` | Fotografías originales de los álbumes y API de catálogo de WooCommerce, respectivamente. Las sigue sirviendo la instalación de WordPress. |
| `/mockup-pruebas/` | Puente del sitio de pruebas. Utiliza la carpeta del generador original y comparte sus cuotas con el puente del dominio oficial. |

## Preparación

1. En la raíz del proyecto, activá `TONY_STACKCP=true`, ejecutá `npm run build` y después `node scripts/prepare-pages.mjs` con la misma variable de entorno. En PowerShell se fija con `$env:TONY_STACKCP='true'`.
2. Ejecutá `python -B scripts/stackcp/empaquetar.py` con Python 3. El programa muestra el directorio de entrega en `output/stackcp/`. El ZIP contiene solo las dos carpetas versionadas. `activar.rules.txt` y `SHA256SUMS.txt` acompañan al ZIP.
3. En una copia de la instalación, comprobá que Apache 2.4 acepta reglas `mod_rewrite` en el directorio público y que el alojamiento ejecuta los endpoints PHP. Contrastá los nombres de las dos carpetas con los existentes antes de extraer. Podés verificar una entrega ya instalada por su huella. Conservá una copia externa de las reglas vigentes y de los datos del sitio antes de activar una versión.

## Activación y vuelta atrás

Extraé el contenido de `publicar.zip` junto a `mockup-prueba/`. Combiná el bloque de `activar.rules.txt` con el archivo `.htaccess` de la raíz. Ubicalo después de los controles de acceso y la redirección al dominio HTTPS canónico, antes de cualquier regla de caché o despacho general de WordPress y fuera de los marcadores autogestionados `# BEGIN WordPress` y `# END WordPress`. Una actualización sustituye únicamente el bloque delimitado `BEGIN TONY WEB` / `END TONY WEB`.

Las páginas y los recursos se resuelven con `GET` y `HEAD` en los dos hosts oficiales. Apache comprueba que el archivo solicitado exista en la versión. Un recurso físico anterior con la misma URL conserva prioridad. En la portada, las búsquedas de WordPress, los enlaces por ID y las acciones de WooCommerce siguen su circuito habitual. Los carritos con sesión WooCommerce también continúan en ese sistema. Los parámetros del editor, de la tienda y de las otras pantallas nuevas se admiten en sus rutas.

La URL pública `/mockup-web/` utiliza el puente versionado. Su generador hermano y su registro privado de cuotas quedan en sus rutas originales. Revisá las tres operaciones de prueba, las fichas antiguas, una búsqueda WordPress, una consulta de pedido y un carrito de WooCommerce en el ensayo. Contrastá los recursos de la exportación con cualquier archivo físico que ya exista en la raíz antigua, en especial `robots.txt`, los iconos y `assets/`. Purgá la caché de las páginas afectadas al activar o revertir.

Para volver al sitio anterior, retirá el bloque de esta entrega o restaurá el bloque de la versión previa. Las carpetas versionadas pueden permanecer en su ubicación para facilitar el retorno.

## Pruebas

`python -B scripts/stackcp/test_empaquetar.py` verifica el ZIP y una repetición idéntica. Si `TONY_TEST_APACHE` apunta al ejecutable local de Apache, también inicia un servidor temporal en `127.0.0.1` con un sitio heredado simulado para probar el bloque real de reglas. `TONY_TEST_APACHE_MODULES` permite indicar el directorio de módulos si la distribución lo requiere. Las pruebas de las operaciones del puente PHP se ejecutan por separado con `node backend/tests/mockup-pruebas.cjs`.

## Respaldo privado de la base de WordPress

Para conservar la base del sitio antiguo, colocá `respaldar-wordpress.php` en el directorio privado que contiene `public_html/`. Desde **Test Command** de StackCP, ejecutá el binario PHP CLI correspondiente al sitio seguido de la ruta absoluta a ese archivo. Requiere PHP 7.4 o posterior, acceso al directorio privado y permiso para ejecutar WP-CLI o un cliente de volcado MySQL/MariaDB. El panel muestra las rutas de los binarios PHP en Tareas programadas. [Guía de 20i](https://docs.20i.com/reseller-hosting/set-up-cron-job)

Cada ejecución crea un subdirectorio nuevo en `web-antigua-2026-11-28/`. La línea `RESPALDO OK` identifica el subdirectorio con `wordpress.sql` y `COMPLETO.sha256`. Ese comprobante se escribe después de verificar el fin del volcado, las tablas principales del sitio y la huella del archivo. Un directorio sin comprobante completo corresponde a un intento incompleto. El exportador usa una transacción consistente para las tablas InnoDB; si el sitio tiene tablas no transaccionales con escrituras concurrentes, la consistencia entre ellas depende de las condiciones de la copia.
