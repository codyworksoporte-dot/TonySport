<?php
declare(strict_types=1);

// Loaded only by fixed endpoint wrappers. Do not derive filenames or paths from the request.
function tony_stack_private_file(string $path, string $public): string {
    $resolved = realpath($path);
    if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) throw new RuntimeException();
    $normalized = str_replace('\\', '/', $resolved);
    if (stripos($normalized, $public . '/') === 0) throw new RuntimeException();
    return $resolved;
}

function tony_stack_dispatch(string $endpoint): void {
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if (!$docRoot) throw new RuntimeException();
    $public = rtrim(str_replace('\\', '/', $docRoot), '/');
    tony_stack_private_file(__FILE__, $public);
    $release = trim(file_get_contents(tony_stack_private_file(__DIR__ . '/activa.txt', $public)));
    if (!preg_match('/^[a-f0-9]{16}$/D', $release)) throw new RuntimeException();
    $dir = __DIR__ . '/releases/' . $release;
    require tony_stack_private_file($dir . '/bootstrap.php', $public);
    tony_stack_release($endpoint, __DIR__, $public);
}
