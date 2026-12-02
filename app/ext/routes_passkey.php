<?php
declare(strict_types=1);

// Passkeys (app/ext/passkey_lib.php). Volby se načítají na pozadí (JSON), výsledek prohlížeče se odesílá běžným formulářem.

$pkJson = function (array $data): never {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$pkAccountUser = function (): array {
    $u = require_login();
    if (support_mode() || !empty($_SESSION['partner'])) {
        not_found();
    }
    return $u;
};

$route('POST', '/muj-ucet/passkey/volby', function () use ($pkJson, $pkAccountUser) {
    $pkJson(passkey_register_options($pkAccountUser()));
});
$route('POST', '/muj-ucet/passkey', function () use ($pkAccountUser) {
    $u = $pkAccountUser();
    if (passkey_needs_password() && !password_verify((string) ($_POST['current_password'] ?? ''), (string) $u['password_hash'])) {
        unset($_SESSION['pk_reg']);
        flash('Pro přidání passkey zadejte své současné heslo (nebo se odhlaste a znovu přihlaste).', 'error');
        redirect('/muj-ucet#passkeys');
    }
    $err = passkey_register($u, post('client'), post('attestation'), post('name'));
    flash($err !== '' ? 'Passkey se nepodařilo přidat: ' . $err : 'Passkey je přidaná. Příště se můžete přihlásit otiskem prstu, obličejem nebo PINem zařízení.', $err !== '' ? 'error' : 'ok');
    redirect(post('back') === 'vitejte' ? '/vitejte#bez-hesla' : '/muj-ucet#passkeys');   // z uvítací stránky zpět na ni
});
$route('POST', '/muj-ucet/passkey/odebrat', function () use ($pkAccountUser) {
    $u = $pkAccountUser();
    flash(passkey_delete((int) $u['id'], post('cred')) ? 'Passkey je odebraná.' : 'Passkey nebyla nalezena.');
    redirect('/muj-ucet#passkeys');
});

$route('POST', '/prihlaseni/passkey/volby', function () use ($pkJson) {
    if (login_blocked('')) {
        http_response_code(429);
        $pkJson(['error' => 'Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.']);
    }
    $pkJson(passkey_login_options());
});
$route('POST', '/prihlaseni/passkey', function () {
    if (login_blocked('')) {
        flash('Příliš mnoho neúspěšných pokusů. Zkuste to prosím znovu za 15 minut.', 'error');
        redirect('/prihlaseni');
    }
    $u = passkey_verify(post('id'), post('client'), post('authdata'), post('signature'));
    if (is_string($u)) {
        login_failed('', 'passkey_failed');
        flash($u, 'error');
        redirect('/prihlaseni');
    }
    audit('passkey_login', $u['email'], (int) $u['id']);
    finish_login($u, $_SESSION['after_login'] ?? null);
});
