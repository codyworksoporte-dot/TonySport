<?php
declare(strict_types=1);
require __DIR__ . '/conectar-servicios.php';
umask(0077);
$root = sys_get_temp_dir() . '/tony-provision-fixture-' . bin2hex(random_bytes(6));
$pkg = $root . '/tony-pedido-privado';
$pub = $root . '/public_html';
$assertions = 0;
function check_fixture(bool $result): void {
    global $assertions;
    if (!$result) throw new RuntimeException('Falló la comprobación ' . ($assertions + 1));
    $assertions++;
}
function expect_refusal(callable $run): void {
    try { $run(); } catch (ConexionTonyError $err) { check_fixture(true); return; }
    throw new RuntimeException('La operación debía rechazarse.');
}
try {
    foreach (['WOMPI_CLIENT_ID','WOMPI_CLIENT_SECRET','TONY_ORDER_API_TOKEN','TONY_PANEL_TOKEN'] as $key) putenv($key);
    mkdir($pkg . '/almacen', 0700, true);
    mkdir($pub . '/admin/api', 0700, true);
    // The receiver must exist, but it must never be run. This site has no legacy Wompi files.
    $trap = '<?php throw new RuntimeException("Otro programa ejecutado");';
    file_put_contents($pub . '/admin/api/receive-order.php', $trap);
    $file = $pkg . '/credenciales.json';
    $settings = $pkg . '/ajustes.json';
    $before = file_get_contents(__DIR__ . '/../../backend/stackcp-pedido/settings.example.json');
    file_put_contents($settings, $before);
    $never = static function (): void { throw new LogicException('Contacto OAuth inesperado'); };
    check_fixture(!is_dir($pub . '/mockup-prueba'));
    check_fixture(conexion_tony_provisionar($pkg, 'preparar', $never));
    check_fixture(json_decode(file_get_contents($file), true) === ['WOMPI_CLIENT_ID'=>'','WOMPI_CLIENT_SECRET'=>'','TONY_ORDER_API_TOKEN'=>'']);
    check_fixture(!file_exists($pkg . '/.provision.lock'));
    check_fixture(!conexion_tony_provisionar($pkg, 'preparar', $never));
    expect_refusal(function() use ($pkg, $never) { conexion_tony_provisionar($pkg, 'activar', $never); });
    $credentials = ['WOMPI_CLIENT_ID'=>'fixture-merchant','WOMPI_CLIENT_SECRET'=>'fixture-credential','TONY_PANEL_TOKEN'=>'fixture-panel'];
    $privateBytes = json_encode($credentials, JSON_PRETTY_PRINT);
    file_put_contents($file, $privateBytes);
    $declined = static function (): void { conexion_tony_fallo('OAuth de prueba rechazado'); };
    expect_refusal(function() use ($pkg, $declined) { conexion_tony_provisionar($pkg, 'activar', $declined); });
    check_fixture(file_get_contents($settings) === $before && !glob($pkg . '/antes-de-conectar-*'));
    $accept = static function(string $id, string $secret): void {
        check_fixture($id === 'fixture-merchant' && $secret === 'fixture-credential');
    };
    check_fixture(!conexion_tony_provisionar($pkg, 'verificar', $accept));
    check_fixture(file_get_contents($settings) === $before && file_get_contents($file) === $privateBytes);
    check_fixture(conexion_tony_provisionar($pkg, 'activar', $accept));
    $now = json_decode(file_get_contents($settings), true);
    $original = json_decode($before, true);
    $original['TONY_PANEL_ENABLED'] = $original['TONY_WOMPI_ENABLED'] = true;
    check_fixture($original === $now);
    $backups = glob($pkg . '/antes-de-conectar-*');
    check_fixture(count($backups) === 1 && file_get_contents($backups[0] . '/ajustes.json') === $before);
    check_fixture(!is_file($backups[0] . '/credenciales.json') && file_get_contents($file) === $privateBytes);
    check_fixture(!conexion_tony_provisionar($pkg, 'activar', $accept));
    check_fixture(count(glob($pkg . '/antes-de-conectar-*')) === 1);
    putenv('TONY_ORDER_API_TOKEN=fixture-mismatch');
    expect_refusal(function() use ($pkg, $never) { conexion_tony_provisionar($pkg, 'activar', $never); });
    putenv('TONY_ORDER_API_TOKEN=fixture-panel');
    putenv('WOMPI_CLIENT_ID=fixture-merchant');putenv('WOMPI_CLIENT_SECRET=fixture-credential');
    unlink($file);
    check_fixture(!conexion_tony_provisionar($pkg, 'preparar', $never) && !is_file($file));
    check_fixture(!conexion_tony_provisionar($pkg, 'verificar', $accept) && !is_file($file));
    unlink($pub . '/admin/api/receive-order.php');
    expect_refusal(function() use ($pkg, $never) { conexion_tony_provisionar($pkg, 'activar', $never); });
    echo "$assertions comprobaciones locales correctas. OAuth simulado, sin solicitudes de red.\n";
} finally {
    if (is_dir($root) && dirname(realpath($root)) === realpath(sys_get_temp_dir()) &&
        preg_match('/^tony-provision-fixture-[a-f0-9]{12}$/D', basename(realpath($root)))) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
        rmdir($root);
    }
}
