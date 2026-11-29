# API de pedidos para StackCP

La entrega instala la API en `/pedido-api/` y conserva el configurador oficial en `/mockup-prueba/`. Ambos pueden funcionar en el mismo dominio. El generador de imágenes, WordPress, los archivos del configurador anterior y las bases de datos existentes tienen despliegues independientes.

## Preparación

Ejecutar `python -B scripts/stackcp/empaquetar_api.py`. En `output/stackcp-api/` se generan dos ZIP con el mismo identificador de versión. El identificador depende del contenido. La selección de archivos incluye nueve entradas HTTP, la implementación del pedido, los precios y el índice de fotos de los álbumes.

1. Descomprimir el **ZIP privado en el directorio de la cuenta, un nivel por encima de `public_html`**. El resultado se llama `tony-pedido-privado/`. Debe quedar fuera de las raíces web y sus alias. La cuenta PHP necesita lectura de esta carpeta y escritura en `almacen/`. Usar permisos 0700 para directorios privados y 0600 para archivos si el propietario es el proceso PHP.
2. Descomprimir el **ZIP público dentro de `public_html/`**. Crea únicamente `public_html/pedido-api/`. En una primera instalación comprobar que ese nombre esté disponible. El instalador no requiere editar los archivos del sitio existente.
3. En la carpeta privada, ejecutar `php administrar.php iniciar` con la identidad del sitio. La operación puede repetirse y conserva la clave, la configuración y los pedidos. Crea el secreto de sesión específico de esta API y su almacenamiento privado. PHP necesita cURL, PDO SQLite, mbstring, GD y fileinfo.
4. En `ajustes.json` confirmar el dominio del cliente, los orígenes permitidos y la URL pública de la API. La plantilla usa el dominio oficial sin prefijos y acepta ambos orígenes oficiales. Para pruebas con otra web indicar su origen exacto y la URL completa del frontend al que debe volver el cliente de Wompi.
5. Proporcionar las identidades vigentes en el entorno **del proceso PHP del sitio** mediante `WOMPI_CLIENT_ID`, `WOMPI_CLIENT_SECRET` y `TONY_ORDER_API_TOKEN` (también se admite `TONY_PANEL_TOKEN`). El Panel identifica su token con la constante `TONY_ORDER_API_TOKEN` de `admin/config.php`. Una constante definida dentro de otro proceso PHP precisa provisionarse para la API. Como alternativa, el titular puede suministrar los mismos valores en un objeto JSON con esas tres claves en `tony-pedido-privado/credenciales.json` (0600). El archivo opcional nunca forma parte de los ZIP. El bootstrap mantiene independientes los dos programas.
6. Comprobar que el hosting permite las notificaciones y retornos HTTPS a `/pedido-api/wompi-webhook.php` y `/pedido-api/wompi-retorno.php`. La API especifica esas URL al crear **cada enlace nuevo**. Conservar los callbacks que siguen atendiendo enlaces emitidos por el configurador anterior.
7. Activar `TONY_PANEL_ENABLED` y `TONY_WOMPI_ENABLED` en `ajustes.json` cuando cada servicio esté validado. La plantilla los deja deshabilitados. Para autenticación de cuentas consultar la [guía de la API](PEDIDO-BACKEND.md). Conservar la configuración del frontend y la API en consonancia.
8. Ejecutar `php administrar.php usar ID_DE_VERSION` y verificar el retorno de sesión desde un origen permitido. Seleccionar la URL HTTPS pública de esta API en `NEXT_PUBLIC_TONY_API_BASE` durante la compilación del frontend. Los datos de acceso se configuran exclusivamente en el servidor.

La variable de entorno `TONY_APP_SECRET`, si ya pertenece a **esta API**, también se admite. Conservarla durante las actualizaciones. El secreto del nuevo servicio y su base SQLite tienen funciones distintas de los secretos de Wompi y del Panel.

### Aprovisionamiento por CLI

La utilidad `scripts/stackcp/conectar-servicios.php` se instala como archivo independiente en `tony-pedido-privado/` o en la carpeta privada hermana `publicacion-tony-2026-11-28/`. Desde la cuenta propietaria:

1. `php conectar-servicios.php preparar` crea una plantilla privada 0600 con tres campos vacíos si faltan las identidades. Conserva el archivo existente. Cuando las tres identidades ya están asignadas al proceso, omite la plantilla.
2. Completar la plantilla en privado o provisionar las variables para **ambos entornos**, PHP CLI y el proceso PHP que sirve la web.
3. `php conectar-servicios.php verificar` valida la identidad del comercio mediante el intercambio OAuth de Wompi y comprueba que está presente la identidad asignada al Panel. La verificación del Panel es local. No envía un pedido, un SMS ni un cobro. El token OAuth temporal sólo vive en memoria durante la comprobación.
4. `php conectar-servicios.php activar` repite las comprobaciones y activa los indicadores de Panel y Wompi. Conserva los demás ajustes y guarda una copia privada de `ajustes.json` antes del cambio. Para revertir los indicadores, restaura ese archivo desde la copia correspondiente, teniendo en cuenta los enlaces de pago pendientes. Las credenciales permanecen en su origen.

En los dos nombres oficiales del dominio, el retorno de un enlace nuevo conserva el origen en que se inició el pago y la ruta configurada del frontend. Esto permite recuperar la sesión de la misma pestaña en `www` y en el dominio sin `www`. El alias debe estar en `TONY_ALLOWED_ORIGINS`. Un frontend de prueba en un dominio distinto precisa su propia URL completa configurada.

## Reversión

Anotar el identificador anterior de `tony-pedido-privado/activa.txt` antes de activar una actualización. `php administrar.php usar ID_ANTERIOR` cambia el selector mediante un renombrado en la misma carpeta. Cada versión tiene sus módulos PHP y sus tablas. `ajustes.json`, `credenciales.json`, `app.key` y `almacen/` se conservan entre versiones. Los ZIP nunca incluyen esos cuatro elementos ni un selector activo.

Para una instalación nueva, `php administrar.php suspender` deja inactivos los puntos de entrada y conserva el almacenamiento. Si ya se emitieron enlaces de pago, mantener la versión compatible y sus callbacks disponibles hasta conciliar sus anticipos y reintentos. Para retirar el enlace desde la web, desplegar la compilación anterior del frontend. Revertir la API no cambia el dominio ni el sitio antiguo.

## Comprobación local

`python -B scripts/stackcp/test_api.py` prueba los ZIP, el aislamiento de rutas y el retorno de versión. Definir `TONY_TEST_PHP` con un PHP con las extensiones indicadas para realizar además la prueba HTTP en loopback. La prueba crea su propia cuenta temporal y sus propios datos; no llama a Wompi ni al Panel.
