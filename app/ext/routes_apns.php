<?php
declare(strict_types=1);

// Aplikace pro iPhone: přihlášení a odhlášení zařízení k upozorněním (logika v app/ext/apns_lib.php). Formulářový token kontroluje index.php.

$apnsJson = function (array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};
$route('POST', '/push/aplikace', function () use ($apnsJson) {
    $u = require_login();
    if (!plan_has('push')) {
        $apnsJson(['ok' => false, 'error' => 'Upozornění do telefonu nejsou v edici tohoto webu.'], 402);
    }
    $token = apns_token(post('token'));
    if (post('platform') !== 'ios' || $token === '') {
        $apnsJson(['ok' => false, 'error' => 'Aplikace poslala neplatné údaje pro upozornění.'], 422);
    }
    apns_register((int) $u['id'], $token, post('device'));
    $apnsJson(['ok' => true, 'devices' => count(apns_devices((int) $u['id']))]);
});
$route('POST', '/push/aplikace/odhlasit', function () use ($apnsJson) {
    $u = require_login();
    $token = apns_token(post('token'));
    if (post('platform') !== 'ios' || $token === '') {
        $apnsJson(['ok' => false, 'error' => 'Aplikace poslala neplatné údaje pro upozornění.'], 422);
    }
    apns_unregister((int) $u['id'], $token);
    if (($_SESSION['apns_token'] ?? '') === $token) {
        unset($_SESSION['apns_token']);
    }
    $apnsJson(['ok' => true]);
});
