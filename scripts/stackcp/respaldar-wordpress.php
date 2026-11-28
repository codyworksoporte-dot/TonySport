<?php
// Install only in the private hosting directory beside public_html.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
ini_set('log_errors', '0');
umask(0077);

function respaldo_error(string $code): void {
    fwrite(STDERR, 'RESPALDO INCOMPLETO ' . $code . PHP_EOL);
    exit(1);
}

function respaldo_bin(array $names): ?string {
    foreach ($names as $name) {
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $dir) {
            if (!preg_match('~^(?:/|[A-Za-z]:[\\\\/])~', $dir)) continue;
            $bin = realpath($dir . DIRECTORY_SEPARATOR . $name);
            if ($bin && is_file($bin) && (is_executable($bin) || (substr($name, -5) === '.phar' && is_readable($bin)))) return $bin;
        }
    }
    return null;
}

function respaldo_dump(string $site, $out): string {
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $wp = respaldo_bin(['wp', 'wp-cli.phar']);
    $flags = ['--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces',
              '--routines', '--events', '--triggers', '--hex-blob', '--comments', '--dump-date'];
    $options = null;
    if ($wp !== null) {
        $first = (string)file_get_contents($wp, false, null, 0, 96);
        $phpScript = substr($wp, -5) === '.phar' || preg_match('~^(?:<\?php|#![^\r\n]*\bphp\b)~', $first);
        $runner = $phpScript ? [PHP_BINARY, $wp] : [$wp];
        $command = array_merge($runner, ['--path=' . $site, '--skip-plugins', '--skip-themes',
                              '--quiet', '--no-color', 'db', 'export', '-'], $flags);
        $method = 'wp-cli';
    } else {
        $bin = respaldo_bin(['mariadb-dump', 'mysqldump', 'mariadb-dump.exe', 'mysqldump.exe']);
        if (!$bin) respaldo_error('SIN_CLIENTE_DE_EXPORTACION');
        // SHORTINIT uses the installation's own configuration and DB_HOST parsing.
        // Discard output even if a custom bootstrap terminates early.
        ob_start(static function ($buffer) { return ''; });
        $booted = false;
        register_shutdown_function(static function () use (&$booted) {
            if (!$booted) respaldo_error('INICIO_WORDPRESS');
        });
        define('SHORTINIT', true);
        define('WP_USE_THEMES', false);
        global $table_prefix, $wpdb;
        require $site . '/wp-load.php';
        $booted = true;
        ini_set('display_errors', '0');
        ini_set('log_errors', '0');
        ob_end_clean();
        if (!defined('DB_NAME') || !defined('DB_USER') || !defined('DB_PASSWORD') || !defined('DB_HOST') ||
            DB_NAME === '' || DB_NAME[0] === '-' || strpos(DB_NAME, "\0") !== false ||
            !is_object($wpdb) || !is_callable([$wpdb, 'parse_db_host'])) respaldo_error('CONFIGURACION_WORDPRESS');
        $host = $wpdb->parse_db_host(DB_HOST);
        if (!$host) respaldo_error('HOST_DE_WORDPRESS');
        $options = tmpfile(); // Closed automatically on exit. No credentials appear in argv.
        if (!$options) respaldo_error('OPCIONES_PRIVADAS');
        $path = stream_get_meta_data($options)['uri'];
        if (strpos((string)realpath($path), $site . DIRECTORY_SEPARATOR) === 0) respaldo_error('OPCIONES_EN_RAIZ_PUBLICA');
        if (PHP_OS_FAMILY !== 'Windows' && ((fileperms($path) & 0077) !== 0)) respaldo_error('PERMISOS_OPCIONES');
        $settings = ['user' => DB_USER, 'password' => DB_PASSWORD, 'host' => $host[0]];
        if (!empty($host[1])) $settings['port'] = (string)$host[1];
        if (!empty($host[2])) $settings['socket'] = $host[2];
        $config = "[client]\n";
        foreach ($settings as $key => $value) {
            if (strpos($value, "\0") !== false) respaldo_error('OPCION_INVALIDA');
            $value = strtr($value, ["\\" => "\\\\", '"' => '\\"', "\n" => '\n', "\r" => '\r', "\t" => '\t']);
            $config .= $key . '="' . $value . '"' . "\n";
        }
        if (fwrite($options, $config) !== strlen($config) || !fflush($options)) respaldo_error('ESCRITURA_OPCIONES');
        $command = array_merge([$bin, '--defaults-file=' . $path], $flags, [DB_NAME]);
        $method = 'cliente-mysql';
    }
    $pipes = [];
    $process = @proc_open($command, [0 => ['file', $null, 'r'], 1 => $out, 2 => ['file', $null, 'a']],
                          $pipes, __DIR__, null, ['bypass_shell' => true]);
    $success = is_resource($process) && proc_close($process) === 0;
    if ($options) fclose($options);
    if (!$success) respaldo_error('FALLO_CLIENTE_' . strtoupper($method));
    return $method;
}

function respaldo_verificar($sql): int {
    $size = fstat($sql)['size'];
    rewind($sql);
    if (!preg_match('/^-- (?:MySQL|MariaDB) dump\b/m', fread($sql, 4096))) respaldo_error('CABECERA_SQL');
    fseek($sql, max(0, $size - 4096));
    if (!preg_match('/^-- Dump completed on [^\r\n]+\s*\z/m', stream_get_contents($sql))) respaldo_error('FIN_SQL');
    rewind($sql);
    $core = [];
    $startOfLine = true;
    while (($chunk = fgets($sql, 16384)) !== false) {
        if ($startOfLine && preg_match('/^CREATE TABLE \x60([A-Za-z0-9_]*?)(options|posts|postmeta)\x60\s*\(/i', $chunk, $match)) {
            $core[$match[1]][strtolower($match[2])] = true;
            if (count($core[$match[1]]) === 3) return $size;
        }
        $startOfLine = substr($chunk, -1) === "\n";
    }
    respaldo_error('ESTRUCTURA_WORDPRESS');
}

try {
    if (PHP_VERSION_ID < 70400) respaldo_error('REQUIERE_PHP_CLI_74');
    if (!function_exists('proc_open')) respaldo_error('PROCESOS_NO_DISPONIBLES');
    if ($argc !== 1) respaldo_error('NO_ADMITE_ARGUMENTOS');
    $site = realpath(__DIR__ . '/public_html');
    if (!$site || !is_file($site . '/wp-load.php') ||
        (!is_file($site . '/wp-config.php') && !is_file(dirname($site) . '/wp-config.php'))) respaldo_error('WORDPRESS_NO_ENCONTRADO');
    $backup = __DIR__ . '/web-antigua-2026-11-28';
    if (is_link($backup) || (!is_dir($backup) && !@mkdir($backup, 0700) && !is_dir($backup))) respaldo_error('DIRECTORIO_PRIVADO');
    $base = realpath($backup);
    if (!$base || strpos($base . DIRECTORY_SEPARATOR, $site . DIRECTORY_SEPARATOR) === 0) respaldo_error('DESTINO_PUBLICO');
    $run = 'bd-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(6));
    $dir = $base . '/' . $run;
    if (!mkdir($dir, 0700)) respaldo_error('DIRECTORIO_NUEVO');
    $sql = fopen($dir . '/wordpress.sql', 'x+b');
    if (!$sql || (PHP_OS_FAMILY !== 'Windows' &&
        (((fileperms($dir) & 0077) !== 0) || ((fstat($sql)['mode'] & 0077) !== 0)))) respaldo_error('PERMISOS_RESPALDO');
    $method = respaldo_dump($site, $sql);
    if (!fflush($sql)) respaldo_error('ESCRITURA_SQL');
    $size = respaldo_verificar($sql);
    fclose($sql);
    $hash = hash_file('sha256', $dir . '/wordpress.sql');
    if (!$hash) respaldo_error('LECTURA_RESPALDO');
    $marker = fopen($dir . '/COMPLETO.sha256', 'xb');
    $line = $hash . "  wordpress.sql\n";
    if (!$marker || fwrite($marker, $line) !== strlen($line) || !fflush($marker)) respaldo_error('MARCA_FINAL');
    fclose($marker);
    echo 'RESPALDO OK web-antigua-2026-11-28/' . $run . ' ' . $size . ' bytes ' . $method . PHP_EOL;
} catch (Throwable $error) {
    respaldo_error('ERROR_LOCAL');
}
