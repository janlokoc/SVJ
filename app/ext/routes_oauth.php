<?php
declare(strict_types=1);

// Přihlášení aplikací k MCP a API webu domu přes OAuth 2.1 (app/ext/apioauth_lib.php):
//   /.well-known/oauth-protected-resource, /.well-known/oauth-authorization-server … kde a jak se přihlásit (metadata)
//   POST /oauth/register … aplikace se sama zaregistruje (dynamická registrace)
//   GET /oauth/authorize … správce se přihlásí a na obrazovce souhlasu vybere, co aplikace smí
//   POST /oauth/token, /oauth/revoke … výměna kódu za tokeny, obnova, odpojení
// Adresy pro stroje (token, register, revoke) nemají formulářový token (index.php, API_MACHINE_PATHS); souhlas ano.

$oauthJson = function (int $code, array $body, int $cache = 0): never {
    api_headers();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: ' . ($cache > 0 ? 'public, max-age=' . $cache : 'no-store'));
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$oauthFail = function (string $message, int $code = 400): never {
    http_response_code($code);
    render('error', ['title' => 'Připojení aplikace', 'message' => $message]);
    exit;
};
/** Návrat do aplikace po odeslaném formuláři souhlasu (CSP form-action nedovolí hlavičku Location na cizí adresu). */
$oauthReturn = function (string $redirectUri, array $params): never {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('Content-Type: text/html; charset=utf-8');
    echo oauth_redirect_page(oauth_return_url($redirectUri, $params + ['iss' => oauth_base()]));
    exit;
};

$route('GET', '/\.well-known/oauth-protected-resource(?:/mcp)?', fn() => $oauthJson(200, oauth_resource_metadata(oauth_base()), 300));
$route('GET', '/\.well-known/oauth-authorization-server', fn() => $oauthJson(200, oauth_metadata(oauth_base()), 300));

$route('POST', '/oauth/register', function () use ($oauthJson) {
    if (!api_available()) {
        $oauthJson(403, ['error' => 'access_denied', 'error_description' => 'API and MCP are part of the paid plans (Standard, Premium) of this site.']);
    }
    $meta = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
    if (!is_array($meta)) {
        $oauthJson(400, ['error' => 'invalid_client_metadata', 'error_description' => 'The request body must be a JSON object.']);
    }
    $r = oauth_client_register($meta, client_ip());
    $oauthJson(isset($r['error']) ? ($r['error'] === 'too_many_requests' ? 429 : 400) : 201, $r);
});

// 1. krok: žádost aplikace. Zkontroluje se a uloží; dál se pokračuje na adrese s jejím označením (přežije přihlášení).
$route('GET', '/oauth/authorize', function () use ($oauthFail) {
    $client = oauth_client((string) ($_GET['client_id'] ?? ''));
    if (!$client) {
        $oauthFail('Aplikace, která se chce připojit, není na tomto webu zaregistrovaná. Spusťte připojení v aplikaci znovu.');
    }
    $redirect = (string) ($_GET['redirect_uri'] ?? '');
    if ($redirect === '' && count($client['uris']) === 1) {
        $redirect = $client['uris'][0];
    }
    // Neznámá návratová adresa: nikam se nepřesměrovává (jinak by šlo kód poslat cizímu serveru).
    if (!oauth_redirect_ok($redirect) || !oauth_redirect_match($redirect, $client['uris'])) {
        $oauthFail('Návratová adresa neodpovídá tomu, co aplikace uvedla při registraci. Připojení jsme z bezpečnostních důvodů zastavili.');
    }
    $state = (string) ($_GET['state'] ?? '');
    $back = function (string $error, string $desc) use ($redirect, $state): never {
        header('Location: ' . oauth_return_url($redirect, ['error' => $error, 'error_description' => $desc, 'state' => $state, 'iss' => oauth_base()]), true, 302);
        exit;
    };
    if (($_GET['response_type'] ?? '') !== 'code') {
        $back('unsupported_response_type', 'Only response_type=code is supported.');
    }
    $challenge = (string) ($_GET['code_challenge'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) || ($_GET['code_challenge_method'] ?? '') !== 'S256') {
        $back('invalid_request', 'PKCE is required: code_challenge with code_challenge_method=S256.');
    }
    if (strlen($state) > 500) {
        $back('invalid_request', 'state is too long (max 500 characters).');
    }
    $resource = rtrim((string) ($_GET['resource'] ?? ''), '/');
    if ($resource !== '' && $resource !== oauth_base() && !str_starts_with($resource, oauth_base() . '/')) {
        $back('invalid_target', 'The requested resource is not served by this site.');
    }
    if (!api_available()) {
        $oauthFail(shop_text('Připojení aplikací (API a MCP) je součástí edice Premium. Edici změníte v Administrace → Předplatné.'), 403);
    }
    redirect('/oauth/authorize/' . oauth_request_save($client['client_id'], oauth_scopes((string) ($_GET['scope'] ?? '')), $redirect, $challenge, $state));
});

// 2. krok: správce se přihlásí a rozhodne. Čtení je předvybrané, zápis zaškrtává sám.
$oauthConsent = function (string $id) use ($oauthFail, $oauthReturn) {
    $req = oauth_request($id);
    if (!$req) {
        $oauthFail('Žádost o připojení vypršela nebo už byla vyřízena. Spusťte připojení v aplikaci znovu.', 410);
    }
    $u = require_login();
    $personal = $u['role'] !== 'admin';
    if ($personal && !api_personal_on()) {
        $oauthFail('Připojit aplikaci k datům domu může jen správce webu (člen výboru). Jste přihlášen(a) jako ' . $u['name'] . '.', 403);
    }
    if ($personal && !user_unit_ids((int) $u['id'])) {
        $oauthFail('K Vašemu účtu není přiřazená žádná jednotka, aplikace by neměla co číst. Obraťte se na výbor.', 403);
    }
    $client = oauth_client((string) $req['client_id']);
    // Obyvatel: jen osobní přístup ke svým jednotkám, ať aplikace žádá o cokoli. Správce: oprávnění domu; osobní jen když má jednotku.
    $house = $req['scope_list'] ? array_values(array_intersect($req['scope_list'], array_keys(API_SCOPES))) : array_keys(API_SCOPES);
    $mine = api_personal_on() && user_unit_ids((int) $u['id']) && (!$req['scope_list'] || in_array('me:read', $req['scope_list'], true)) ? array_keys(API_PERSONAL_SCOPES) : [];
    $offer = $personal ? array_keys(API_PERSONAL_SCOPES) : (array_merge($house, $mine) ?: array_keys(API_SCOPES));
    if ($GLOBALS['METHOD'] === 'POST') {
        $allow = post('do') === 'allow';
        $scopes = array_values(array_intersect($offer, array_map('strval', (array) ($_POST['scopes'] ?? []))));
        if ($allow && !$scopes) {
            flash('Zaškrtněte aspoň jedno oprávnění, nebo připojení odmítněte.', 'error');
            redirect('/oauth/authorize/' . $id);
        }
        if (!$client || !oauth_request_close((int) $req['id'])) {
            $oauthFail('Žádost o připojení už byla vyřízena. Spusťte připojení v aplikaci znovu.', 410);
        }
        if (!$allow) {
            $oauthReturn((string) $req['redirect_uri'], ['error' => 'access_denied', 'error_description' => 'The administrator denied the request.', 'state' => (string) $req['state']]);
        }
        $code = oauth_code_issue((string) $req['client_id'], (int) $u['id'], $scopes, (string) $req['redirect_uri'], (string) $req['challenge']);
        // Osobní připojení obyvatele se do záznamu činnosti výboru nezapisuje jménem aplikace (je to jeho soukromá věc).
        audit('api_oauth_grant', $personal ? 'Obyvatel si připojil aplikaci ke svým údajům (osobní přístup)' : 'Připojena aplikace „' . $client['name'] . '“ (' . oauth_redirect_label((string) $req['redirect_uri'])[0] . ') · ' . implode(', ', $scopes));
        $oauthReturn((string) $req['redirect_uri'], ['code' => $code, 'state' => (string) $req['state']]);
    }
    [$where, $known] = oauth_redirect_label((string) $req['redirect_uri']);
    render('ext/api/oauth_consent', ['title' => 'Připojení aplikace', 'reqId' => $id, 'clientName' => (string) ($client['name'] ?? 'Aplikace'), 'offer' => $offer,
        'checked' => $personal ? $offer : array_values(array_intersect($offer, array_merge(oauth_read_scopes(), array_keys(API_PERSONAL_SCOPES)))), 'where' => $where, 'known' => $known, 'me' => $u, 'personal' => $personal]);
};
$route('GET', '/oauth/authorize/(swq_[a-f0-9]{40})', $oauthConsent);
$route('POST', '/oauth/authorize/(swq_[a-f0-9]{40})', $oauthConsent);

// 3. krok: aplikace vymění kód za tokeny (PKCE), později si je obnovuje.
$route('POST', '/oauth/token', function () use ($oauthJson) {
    $ip = client_ip();
    if (api_blocked($ip)) {
        header('Retry-After: 3600');
        $oauthJson(429, ['error' => 'temporarily_unavailable', 'error_description' => 'Too many invalid attempts from this address. Try again in an hour.']);
    }
    $client = post('client_id');
    $r = match (post('grant_type')) {
        'authorization_code' => oauth_code_redeem(post('code'), $client, post('redirect_uri'), post('code_verifier')),
        'refresh_token' => oauth_refresh(post('refresh_token'), $client),
        default => ['error' => 'unsupported_grant_type', 'error_description' => 'Supported: authorization_code, refresh_token.'],
    };
    if (isset($r['error'])) {
        if ($r['error'] === 'invalid_grant') {
            api_log(0, $ip, 'POST', '/oauth/token', 400, false, mb_substr((string) $r['error_description'], 0, 200));   // hádání kódů a tokenů se počítá do blokace adresy
        }
        $oauthJson(400, $r);
    }
    $oauthJson(200, $r);
});
$route('POST', '/oauth/revoke', function () use ($oauthJson) {
    oauth_token_revoke(post('token'));
    $oauthJson(200, []);   // RFC 7009: vždy 200, ať token existoval, nebo ne
});
