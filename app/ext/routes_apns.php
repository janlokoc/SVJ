<?php
declare(strict_types=1);

// Aplikace pro iPhone: přihlášení a odhlášení zařízení k upozorněním (logika v app/ext/apns_lib.php). Formulářový token kontroluje index.php (kromě /push/aplikace/odebrat).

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
// Dům odebraný ze seznamu v aplikaci. Přihlášení k němu už mohlo vypršet, proto stačí token telefonu: zná ho jen telefon,
// Apple a tento web a jde s ním jen vypnout upozornění. Odpověď je vždy stejná, neprozradí, zda tu telefon byl.
$route('POST', '/push/aplikace/odebrat', function () use ($apnsJson) {
    $token = apns_token(post('token'));
    if ($token === '') {
        $apnsJson(['ok' => false, 'error' => 'Aplikace poslala neplatné údaje pro upozornění.'], 422);
    }
    apns_forget($token);
    $apnsJson(['ok' => true]);
});
