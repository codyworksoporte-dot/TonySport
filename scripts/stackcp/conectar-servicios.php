<?php
declare(strict_types=1);

// Keep this CLI tool above public_html. Credentials must be provisioned for this API.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

final class ConexionTonyError extends RuntimeException {}

function conexion_tony_fallo(string $message): void { throw new ConexionTonyError($message); }

function conexion_tony_archivo(string $path, int $owner): void {
    if (is_link($path) || !is_file($path) || fileowner($path) !== $owner ||
        (DIRECTORY_SEPARATOR === '/' && (fileperms($path) & 0077))) {
        conexion_tony_fallo('Revisa propietario y permisos 0600 de los archivos privados.');
    }
}

function conexion_tony_json(string $path, int $owner): array {
    conexion_tony_archivo($path, $owner);
    $data = json_decode(file_get_contents($path), false, 4, JSON_THROW_ON_ERROR);
    if (!is_object($data)) conexion_tony_fallo('El archivo privado debe contener un objeto JSON.');
    return (array)$data;
}

function conexion_tony_escribir(string $path, string $bytes, int $owner): void {
    if (file_exists($path) || is_link($path)) conexion_tony_archivo($path, $owner);
    $temp = tempnam(dirname($path), '.tony-');
    if (!$temp) conexion_tony_fallo('No se pudo preparar la escritura privada.');
    try {
        if (realpath(dirname($temp)) !== realpath(dirname($path)) || !chmod($temp, 0600)) {
            conexion_tony_fallo('No se pudo preparar la escritura privada.');
        }
        conexion_tony_archivo($temp, $owner);
        if (file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes) || !rename($temp, $path)) {
            conexion_tony_fallo('No se pudo guardar la configuración privada.');
        }
    } finally { if (is_file($temp)) unlink($temp); }
}

function conexion_tony_oauth(string $id, string $secret): void {
    $curl = curl_init('https://id.wompi.sv/connect/token');
    if (!$curl) conexion_tony_fallo('No se pudo iniciar la validación de Wompi.');
    $body = '';
    try {
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query(['grant_type'=>'client_credentials', 'audience'=>'wompi_api',
                'client_id'=>$id, 'client_secret'=>$secret]),
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 65536) return 0;
                $body .= $chunk; return strlen($chunk);
            },
        ]);
        if (curl_exec($curl) !== true || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            conexion_tony_fallo('Wompi no confirmó las credenciales de esta API.');
        }
        $reply = json_decode($body, true);
        if (!is_array($reply) || !is_string($reply['access_token'] ?? null) || $reply['access_token'] === '' ||
            strcasecmp((string)($reply['token_type'] ?? ''), 'Bearer') !== 0) {
            conexion_tony_fallo('Wompi devolvió una respuesta OAuth inesperada.');
        }
    } finally { unset($curl, $body, $reply); }
}

function conexion_tony_provisionar(string $folder, string $mode, callable $oauth): bool {
    if (!in_array($mode, ['preparar', 'verificar', 'activar'], true)) conexion_tony_fallo('Elige preparar, verificar o activar.');
    if (!in_array(basename($folder), ['publicacion-tony-2026-11-28', 'tony-pedido-privado'], true)) {
        conexion_tony_fallo('Ejecuta la herramienta desde una carpeta privada de la publicación.');
    }
    $home = dirname($folder);
    $public = $home . DIRECTORY_SEPARATOR . 'public_html';
    $private = $home . DIRECTORY_SEPARATOR . 'tony-pedido-privado';
    if (!is_dir($public) || !is_dir($private) || is_link($private) || is_link($public) || !is_writable($private) ||
        preg_match('~(?:^|/)public_html(?:/|$)~i', str_replace('\\', '/', realpath($private))) ||
        (DIRECTORY_SEPARATOR === '/' && (fileperms($private) & 0022)) ||
        !is_file($public . '/admin/api/receive-order.php')) {
        conexion_tony_fallo('Revisa las carpetas del sitio y la instalación privada de pedidos.');
    }
    $owner = fileowner($private);
    if ($owner === false || (function_exists('posix_geteuid') && $owner !== posix_geteuid())) {
        conexion_tony_fallo('Ejecuta la herramienta como propietario del servicio.');
    }
    $credentialsPath = $private . '/credenciales.json';
    if ($mode === 'preparar') {
        if (file_exists($credentialsPath) || is_link($credentialsPath)) {
            conexion_tony_archivo($credentialsPath, $owner);
            return false;
        }
        if (getenv('WOMPI_CLIENT_ID') && getenv('WOMPI_CLIENT_SECRET') &&
            (getenv('TONY_ORDER_API_TOKEN') || getenv('TONY_PANEL_TOKEN'))) return false;
        $file = fopen($credentialsPath, 'xb');
        if (!$file) conexion_tony_fallo('No fue posible crear la plantilla privada.');
        try {
            $template = json_encode(['WOMPI_CLIENT_ID'=>'', 'WOMPI_CLIENT_SECRET'=>'', 'TONY_ORDER_API_TOKEN'=>''], JSON_PRETTY_PRINT) . "\n";
            conexion_tony_archivo($credentialsPath, $owner);
            if (fwrite($file, $template) !== strlen($template)) conexion_tony_fallo('La plantilla privada no se escribió completa.');
        } finally { fclose($file); }
        return true;
    }
    foreach (['curl', 'pdo_sqlite', 'fileinfo', 'mbstring', 'gd'] as $extension) {
        if (!extension_loaded($extension)) conexion_tony_fallo('Falta una extensión PHP requerida: ' . $extension);
    }
    $lockPath = $private . '/.provision.lock';
    if (file_exists($lockPath) || is_link($lockPath)) conexion_tony_archivo($lockPath, $owner);
    $lock = fopen($lockPath, 'cb');
    if (!$lock) conexion_tony_fallo('No se pudo bloquear la configuración.');
    try {
        conexion_tony_archivo($lockPath, $owner);
        if (!flock($lock, LOCK_EX | LOCK_NB)) conexion_tony_fallo('Ya hay otra operación en curso.');
        $settingsPath = $private . '/ajustes.json';
        $settings = conexion_tony_json($settingsPath, $owner);
        $credentials = (file_exists($credentialsPath) || is_link($credentialsPath)) ? conexion_tony_json($credentialsPath, $owner) : [];
        if (!empty(array_diff(array_keys($credentials), ['TONY_PANEL_TOKEN', 'TONY_ORDER_API_TOKEN', 'WOMPI_CLIENT_ID', 'WOMPI_CLIENT_SECRET', 'TONY_APP_SECRET'])) ||
            ($settings['TONY_PANEL_URL'] ?? '') !== 'https://tonysportselsalvador.com/admin/api/receive-order.php' ||
            ($settings['TONY_PANEL_FORMAT'] ?? '') !== 'official' ||
            !in_array($settings['TONY_API_PUBLIC_URL'] ?? '', ['https://tonysportselsalvador.com/pedido-api', 'https://www.tonysportselsalvador.com/pedido-api'], true)) {
            conexion_tony_fallo('La configuración previa no corresponde a esta instalación del comercio.');
        }
        foreach ($credentials as $value) {
            if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) conexion_tony_fallo('Revisa el formato de las credenciales privadas.');
        }
        $next = $credentials;
        foreach (['WOMPI_CLIENT_ID', 'WOMPI_CLIENT_SECRET', 'TONY_ORDER_API_TOKEN', 'TONY_PANEL_TOKEN'] as $name) {
            $supplied = getenv($name);
            $saved = $credentials[$name] ?? '';
            if ($supplied !== false && $supplied !== '') {
                if (trim($supplied) !== $supplied || preg_match('/[\x00-\x1f\x7f]/', $supplied) ||
                    ($saved !== '' && !hash_equals($saved, $supplied))) {
                    conexion_tony_fallo('Un valor asignado al servicio difiere de la configuración privada previa.');
                }
                $next[$name] = $supplied;
            }
            if (strpos($name, 'WOMPI_') === 0 && empty($next[$name])) conexion_tony_fallo('Falta provisionar ' . $name . ' para esta API.');
        }
        if (empty($next['TONY_ORDER_API_TOKEN']) && empty($next['TONY_PANEL_TOKEN'])) {
            conexion_tony_fallo('Falta provisionar la identidad del Panel para esta API.');
        }
        if (!empty($next['TONY_ORDER_API_TOKEN']) && !empty($next['TONY_PANEL_TOKEN']) &&
            !hash_equals($next['TONY_ORDER_API_TOKEN'], $next['TONY_PANEL_TOKEN'])) {
            conexion_tony_fallo('Hay dos identidades de Panel distintas en la configuración.');
        }
        if (!is_dir($private . '/almacen') || is_link($private . '/almacen') || !is_writable($private . '/almacen')) {
            conexion_tony_fallo('Falta el almacenamiento privado de la API.');
        }
        $oauth($next['WOMPI_CLIENT_ID'], $next['WOMPI_CLIENT_SECRET']);
        if ($mode === 'verificar') return false;
        $updated = $settings;
        $updated['TONY_WOMPI_ENABLED'] = $updated['TONY_PANEL_ENABLED'] = true;
        if ($updated === $settings) return false;

        // Snapshot the only file being updated. Provider identities stay in their configured source.
        $backup = $private . '/antes-de-conectar-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(5));
        if (!mkdir($backup, 0700)) conexion_tony_fallo('No se pudo guardar la copia de restauración.');
        conexion_tony_escribir($backup . '/ajustes.json', file_get_contents($settingsPath), $owner);
        $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        conexion_tony_escribir($settingsPath, json_encode($updated, $jsonFlags) . "\n", $owner);
        return true;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    umask(0077);
    ini_set('display_errors', '0');
    set_error_handler(static function (): bool { throw new RuntimeException(); });
    try {
        if (DIRECTORY_SEPARATOR !== '/' || count($argv) !== 2) conexion_tony_fallo('Uso desde la carpeta privada: php conectar-servicios.php preparar|verificar|activar');
        $mode = $argv[1];
        $changed = conexion_tony_provisionar(__DIR__, $mode, 'conexion_tony_oauth');
        if ($mode === 'preparar') echo $changed ? "Plantilla privada creada.\n" : "Se conservó la configuración existente.\n";
        else {
            echo "Wompi OAuth: sí. Identidad del Panel provisionada: sí.\n";
            if ($mode === 'activar') echo $changed ? "Pago y Panel activados.\n" : "La configuración ya estaba aplicada.\n";
        }
    } catch (Throwable $error) {
        fwrite(STDERR, ($error instanceof ConexionTonyError ? $error->getMessage() : 'No se pudo completar el aprovisionamiento privado.') . "\n");
        exit(1);
    }
}
