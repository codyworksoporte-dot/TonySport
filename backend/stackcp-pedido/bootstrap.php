<?php
declare(strict_types=1);

function tony_stack_settings(string $path, array $allowed, string $public): array {
    $json = file_get_contents(tony_stack_private_file($path, $public));
    $data = json_decode($json, true, 2, JSON_THROW_ON_ERROR);
    if (!is_array($data) || array_diff(array_keys($data), $allowed)) throw new RuntimeException();
    $result = [];
    foreach ($data as $key => $value) {
        if (is_bool($value)) $value = $value ? 'true' : 'false';
        if (!is_string($value) || preg_match('/[\r\n\x00]/', $value)) throw new RuntimeException();
        $result[$key] = $value;
    }
    return $result;
}

function tony_stack_release(string $endpoint, string $private, string $public): void {
    $endpoints = ['session', 'auth', 'order', 'quote', 'tony-submit-order', 'wompi-crear-pago',
        'wompi-verificar', 'wompi-retorno', 'wompi-webhook'];
    if (!in_array($endpoint, $endpoints, true)) throw new RuntimeException();
    $settings = tony_stack_settings($private . '/ajustes.json', ['TONY_FRONTEND_URL', 'TONY_ALLOWED_ORIGINS',
        'TONY_API_PUBLIC_URL', 'TONY_PANEL_URL', 'TONY_PANEL_FORMAT', 'TONY_PANEL_ENABLED',
        'TONY_WOMPI_ENABLED', 'TONY_AUTH_ENABLED', 'TONY_AUTH_MAIL_FROM'], $public);

    // Shared provider identities may already be provisioned in the PHP worker environment.
    // An optional private JSON map supports hosts without environment variable management.
    $keys = ['WOMPI_CLIENT_ID', 'WOMPI_CLIENT_SECRET', 'TONY_PANEL_TOKEN', 'TONY_ORDER_API_TOKEN', 'TONY_APP_SECRET'];
    $credentialsFile = $private . '/credenciales.json';
    $credentials = is_file($credentialsFile) ? tony_stack_settings($credentialsFile, $keys, $public) : [];
    foreach ($keys as $key) {
        $hostValue = getenv($key);
        if (is_string($hostValue) && $hostValue !== '') $settings[$key] = $hostValue;
        elseif (isset($credentials[$key])) $settings[$key] = $credentials[$key];
    }
    if (empty($settings['TONY_APP_SECRET'])) {
        $settings['TONY_APP_SECRET'] = trim(file_get_contents(tony_stack_private_file($private . '/app.key', $public)));
    }
    if (strlen($settings['TONY_APP_SECRET']) < 32) throw new RuntimeException();
    $settings['TONY_ENV'] = 'production';
    $settings['TONY_API_MOCK'] = 'false';
    $settings['TONY_AI_ENABLED'] = 'false';
    $settings['TONY_PRIVATE_DIR'] = $private . '/almacen';
    $settings['TONY_PRICES_FILE'] = tony_stack_private_file(__DIR__ . '/tablas/prices.json', $public);
    $settings['TONY_CHECKOUT_FILE'] = tony_stack_private_file(__DIR__ . '/tablas/checkout.json', $public);
    define('TONY_PEDIDO_SETTINGS', $settings);
    require tony_stack_private_file(__DIR__ . '/api/' . $endpoint . '.php', $public);
}
