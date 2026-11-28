<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$action = $argv[1] ?? '';
$version = $argv[2] ?? '';
$pointer = __DIR__ . '/activa.txt';
try {
    if ($action === 'iniciar') {
        if (!is_dir(__DIR__ . '/almacen') && !mkdir(__DIR__ . '/almacen', 0700)) throw new RuntimeException();
        if (!is_file(__DIR__ . '/app.key')) {
            $file = fopen(__DIR__ . '/app.key', 'xb');
            if (!$file) throw new RuntimeException();
            try { if (fwrite($file, bin2hex(random_bytes(32))) !== 64) throw new RuntimeException(); }
            finally { fclose($file); }
        }
        if (!is_file(__DIR__ . '/ajustes.json')) {
            $file = fopen(__DIR__ . '/ajustes.json', 'xb');
            if (!$file) throw new RuntimeException();
            try {
                $sample = file_get_contents(__DIR__ . '/settings.example.json');
                if ($sample === false || fwrite($file, $sample) !== strlen($sample)) throw new RuntimeException();
            } finally { fclose($file); }
        }
        echo "Almacenamiento y configuración preparados.\n";
    } elseif ($action === 'usar') {
        if (!preg_match('/^[a-f0-9]{16}$/D', $version) || !is_file(__DIR__ . '/releases/' . $version . '/api/session.php') ||
            !is_dir(__DIR__ . '/almacen') || !is_file(__DIR__ . '/ajustes.json')) throw new RuntimeException();
        foreach (['curl', 'pdo_sqlite', 'fileinfo', 'mbstring', 'gd'] as $extension) {
            if (!extension_loaded($extension)) throw new RuntimeException('Falta la extensión PHP ' . $extension);
        }
        $temp = tempnam(__DIR__, 'activa-');
        if (!$temp) throw new RuntimeException();
        try {
            if (file_put_contents($temp, $version . "\n") !== 17 || !rename($temp, $pointer)) throw new RuntimeException();
        } finally { if (is_file($temp)) unlink($temp); }
        echo "Versión seleccionada: $version\n";
    } elseif ($action === 'suspender') {
        if (is_file($pointer) && !rename($pointer, __DIR__ . '/ultima-suspendida.txt')) throw new RuntimeException();
        echo "API suspendida. Las versiones, la configuración y los pedidos están conservados.\n";
    } else {
        fwrite(STDERR, "Uso: php administrar.php iniciar | usar <version> | suspender\n");
        exit(2);
    }
} catch (Throwable $error) {
    fwrite(STDERR, "No se completó la operación. Comprueba versión, permisos privados y extensiones de PHP.\n");
    exit(1);
}
