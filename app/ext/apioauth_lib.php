<?php
declare(strict_types=1);

/*
 * OAuth 2.1 pro MCP a API webu domu (12/2026): AI asistent (Claude, ChatGPT…) se připojí jen adresou serveru – člen výboru
 * se přihlásí na webu domu a na obrazovce souhlasu vybere, co aplikace smí. Žádný klíč se nikam nekopíruje.
 *
 * Podle specifikace MCP (autorizace): metadata chráněného zdroje (RFC 9728), metadata autorizačního serveru (RFC 8414),
 * dynamická registrace aplikace (RFC 7591), autorizační kód s PKCE S256 (povinné), obnovovací token s rotací, odvolání (RFC 7009).
 * Autorizační server je web domu sám (issuer = adresa webu domu); tokeny platí jen pro tento dům (vlastní databáze domu).
 *
 * Tokeny: přístupový „swa_“ + 40 hex (1 hodina), obnovovací „swr_“ + 40 hex (60 dní, při každém použití se vymění;
 * použití už vyměněného obnovovacího tokenu připojení zruší). Ukládají se jen SHA-256 otisky. Připojení platí, dokud je
 * uživatel, který ho povolil, aktivním správcem webu. Oprávnění jsou stejná jako u klíčů (API_SCOPES).
 */

const OAUTH_ACCESS_TTL = 3600;
const OAUTH_REFRESH_DAYS = 60;
const OAUTH_CODE_TTL = 300;
const OAUTH_REUSE_GRACE = 60;
const OAUTH_REQUEST_TTL = 1800;   // žádost aplikace čeká na přihlášení a souhlas správce nejdéle 30 minut
const OAUTH_REG_LIMIT = 20;   // registrací aplikací za hodinu z jedné IP adresy
/** Známí hostitelé návratové adresy: na obrazovce souhlasu bez varování „neznámá aplikace“. */
const OAUTH_KNOWN_HOSTS = ['claude.ai' => 'Claude', 'claude.com' => 'Claude', 'chatgpt.com' => 'ChatGPT', 'chat.openai.com' => 'ChatGPT', 'copilot.microsoft.com' => 'Microsoft Copilot'];

function oauth_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $have = $mysql ? array_map('strval', $pdo->query("SHOW TABLES LIKE 'api_oauth_%'")->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'api_oauth_%'")->fetchAll(PDO::FETCH_COLUMN));
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    if (!in_array('api_oauth_clients', $have, true)) {
        $pdo->exec("CREATE TABLE api_oauth_clients ($id, client_id {$s(40)}, name {$s(100)}, redirect_uris " . ($mysql ? 'TEXT' : "TEXT NOT NULL DEFAULT ''") . ", ip {$s(45)}, created_at {$s(19)})$end");
        $pdo->exec('CREATE INDEX api_oauth_clients_cid ON api_oauth_clients (client_id)');
    }
    if (!in_array('api_oauth_codes', $have, true)) {
        $pdo->exec("CREATE TABLE api_oauth_codes ($id, hash {$s(64)}, client_id {$s(40)}, user_id $int, scopes {$s(400)}, redirect_uri {$s(500)}, challenge {$s(64)}, state {$s(500)}, expires_at {$s(19)}, used $int)$end");
        $pdo->exec('CREATE INDEX api_oauth_codes_hash ON api_oauth_codes (hash)');
    }
    if (!in_array('api_oauth_grants', $have, true)) {
        $pdo->exec("CREATE TABLE api_oauth_grants ($id, client_id {$s(40)}, client_name {$s(100)}, user_id $int, scopes {$s(400)}, access_hash {$s(64)}, access_expires {$s(19)}, refresh_hash {$s(64)}, prev_refresh_hash {$s(64)},"
            . " refresh_expires {$s(19)}, created_at {$s(19)}, last_used_at {$s(19)}, revoked_at {$s(19)})$end");
        $pdo->exec('CREATE INDEX api_oauth_grants_access ON api_oauth_grants (access_hash)');
        $pdo->exec('CREATE INDEX api_oauth_grants_refresh ON api_oauth_grants (refresh_hash)');
    }
}

/** Adresa webu domu bez lomítka na konci = issuer autorizačního serveru. */
function oauth_base(): string
{
    return rtrim(absolute_url('/'), '/');
}
/** Metadata autorizačního serveru (RFC 8414) pro web domu na adrese $base. */
function oauth_metadata(string $base): array
{
    return [
        'issuer' => $base,
        'authorization_endpoint' => $base . '/oauth/authorize',
        'token_endpoint' => $base . '/oauth/token',
        'registration_endpoint' => $base . '/oauth/register',
        'revocation_endpoint' => $base . '/oauth/revoke',
        'response_types_supported' => ['code'],
        'response_modes_supported' => ['query'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'code_challenge_methods_supported' => ['S256'],
        'token_endpoint_auth_methods_supported' => ['none'],
        'revocation_endpoint_auth_methods_supported' => ['none'],
        // offline_access: obnovovací token vydáváme vždy; někteří klienti (ChatGPT) ho bez ohlášení v metadatech nepoužijí a ptali by se na přihlášení každou hodinu.
        'scopes_supported' => array_merge(array_keys(API_SCOPES), array_keys(API_PERSONAL_SCOPES), ['offline_access']),
        'service_documentation' => function_exists('platform_url') ? platform_url('/api') : $base,
    ];
}
/** Metadata chráněného zdroje (RFC 9728): MCP server domu a jeho autorizační server. */
function oauth_resource_metadata(string $base): array
{
    return ['resource' => $base . '/mcp', 'authorization_servers' => [$base], 'scopes_supported' => array_merge(array_keys(API_SCOPES), array_keys(API_PERSONAL_SCOPES)), 'bearer_methods_supported' => ['header'],
        'resource_name' => 'Web domu – MCP', 'resource_documentation' => function_exists('platform_url') ? platform_url('/api') : $base];
}

/** Je adresa místní (aplikace na počítači uživatele)? */
function oauth_loopback(string $uri): bool
{
    return (bool) preg_match('~^http://(localhost|127\.0\.0\.1|\[::1\])(:\d{1,5})?(/|$)~i', $uri);
}
/** Smí být adresa návratovou adresou aplikace? https kdekoli, http jen místní, vlastní schéma aplikace (ne javascript:, data: apod.). */
function oauth_redirect_ok(string $uri): bool
{
    if (strlen($uri) > 500 || preg_match('~[\s"<>\\\\\x00-\x1f]~', $uri) || str_contains($uri, '#')) {
        return false;
    }
    if (preg_match('~^https://[a-z0-9.-]+(:\d{1,5})?(/[^\s]*)?$~i', $uri) || oauth_loopback($uri)) {
        return true;
    }
    return (bool) preg_match('~^(?!(?:javascript|data|vbscript|file|blob|about|http|https|ftp|mailto|tel|sms):)[a-z][a-z0-9+.-]{1,40}://[^\s]+$~i', $uri);
}
/** Shoduje se adresa s některou zaregistrovanou? Přesná shoda; u místní adresy se nehledí na port (RFC 8252). */
function oauth_redirect_match(string $uri, array $registered): bool
{
    $noPort = fn(string $u) => (string) preg_replace('~^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d{1,5}~i', '$1', $u);
    foreach ($registered as $r) {
        if (hash_equals((string) $r, $uri) || (oauth_loopback($uri) && oauth_loopback((string) $r) && hash_equals($noPort((string) $r), $noPort($uri)))) {
            return true;
        }
    }
    return false;
}
/** Kam aplikace po souhlasu přesměruje – pro obrazovku souhlasu: [popis, známá?]. */
function oauth_redirect_label(string $uri): array
{
    if (oauth_loopback($uri)) {
        return ['aplikace na tomto počítači', true];
    }
    $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
    if (str_starts_with($uri, 'https://')) {
        foreach (OAUTH_KNOWN_HOSTS as $h => $n) {
            if ($host === $h || str_ends_with($host, '.' . $h)) {
                return [$host . ' (' . $n . ')', true];
            }
        }
        return [$host, false];
    }
    return ['aplikace „' . strtolower((string) parse_url($uri, PHP_URL_SCHEME)) . '“ na tomto zařízení', false];
}

/** Dynamická registrace aplikace (RFC 7591). Vrací odpověď pro klienta, nebo [kód chyby, popis]. */
function oauth_client_register(array $meta, string $ip): array
{
    oauth_ready();
    if ((int) val('SELECT COUNT(*) FROM api_oauth_clients WHERE ip = ? AND created_at >= ?', [$ip, date('Y-m-d H:i:s', time() - 3600)]) >= OAUTH_REG_LIMIT) {
        return ['error' => 'too_many_requests', 'error_description' => 'Too many client registrations from this address. Try again in an hour.'];
    }
    $uris = array_values(array_unique(array_filter(array_map('strval', (array) ($meta['redirect_uris'] ?? [])), 'strlen')));
    if (!$uris || count($uris) > 10 || array_filter($uris, fn($u) => !oauth_redirect_ok($u))) {
        return ['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris: 1–10 addresses; https, http on localhost, or an app-specific scheme.'];
    }
    $method = (string) ($meta['token_endpoint_auth_method'] ?? 'none');
    if ($method !== 'none') {
        return ['error' => 'invalid_client_metadata', 'error_description' => 'Only public clients are supported (token_endpoint_auth_method "none", PKCE required).'];
    }
    $name = mb_substr(trim((string) preg_replace('/[\x00-\x1f<>]+/u', ' ', (string) ($meta['client_name'] ?? ''))), 0, 100) ?: 'Aplikace bez názvu';
    $clientId = 'swc_' . bin2hex(random_bytes(16));
    q('INSERT INTO api_oauth_clients (client_id, name, redirect_uris, ip, created_at) VALUES (?,?,?,?,?)', [$clientId, $name, json_encode($uris, JSON_UNESCAPED_SLASHES), mb_substr($ip, 0, 45), date('Y-m-d H:i:s')]);
    if (random_int(1, 20) === 1) {
        // Úklid: aplikace, které se zaregistrovaly a do 30 dnů se nikdo nepřipojil; propadlé kódy.
        q('DELETE FROM api_oauth_clients WHERE created_at < ? AND client_id NOT IN (SELECT client_id FROM api_oauth_grants)', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
        q('DELETE FROM api_oauth_codes WHERE expires_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    }
    return ['client_id' => $clientId, 'client_id_issued_at' => time(), 'client_name' => $name, 'redirect_uris' => $uris,
        'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'token_endpoint_auth_method' => 'none'];
}
function oauth_client(string $clientId): ?array
{
    oauth_ready();
    $c = preg_match('/^swc_[a-f0-9]{32}$/', $clientId) ? one('SELECT * FROM api_oauth_clients WHERE client_id = ?', [$clientId]) : null;
    if ($c) {
        $c['uris'] = array_values(array_filter((array) json_decode((string) $c['redirect_uris'], true), 'is_string'));
    }
    return $c ?: null;
}
/** Oprávnění z parametru scope (mezery); neznámá se zahodí. Prázdné = aplikace o nic konkrétního nežádá. */
function oauth_scopes(string $scope): array
{
    return array_values(array_intersect(array_merge(array_keys(API_SCOPES), array_keys(API_PERSONAL_SCOPES)), preg_split('/\s+/', trim($scope)) ?: []));
}
/** Oprávnění jen ke čtení (na obrazovce souhlasu předvybraná). */
function oauth_read_scopes(): array
{
    return array_values(array_filter(array_keys(API_SCOPES), fn($s) => str_ends_with($s, ':read')));
}

/**
 * Uloží žádost aplikace o připojení, než se správce přihlásí a rozhodne (přihlášení maže relaci, proto databáze).
 * Vrací jednorázové označení žádosti „swq_…“ do adresy /oauth/authorize/<označení>.
 */
function oauth_request_save(string $clientId, array $scopes, string $redirectUri, string $challenge, string $state): string
{
    oauth_ready();
    $id = 'swq_' . bin2hex(random_bytes(20));
    q('INSERT INTO api_oauth_codes (hash, client_id, user_id, scopes, redirect_uri, challenge, state, expires_at, used) VALUES (?,?,0,?,?,?,?,?,0)',
        [hash('sha256', $id), $clientId, implode(' ', $scopes), $redirectUri, $challenge, mb_substr($state, 0, 500), date('Y-m-d H:i:s', time() + OAUTH_REQUEST_TTL)]);
    return $id;
}
/** Čekající žádost aplikace (nebo null, když neexistuje, vypršela nebo už byla vyřízena). */
function oauth_request(string $id): ?array
{
    oauth_ready();
    $r = preg_match('/^swq_[a-f0-9]{40}$/', $id) ? one('SELECT * FROM api_oauth_codes WHERE hash = ? AND user_id = 0 AND used = 0 AND expires_at >= ?', [hash('sha256', $id), date('Y-m-d H:i:s')]) : null;
    if ($r) {
        $r['scope_list'] = array_values(array_filter(explode(' ', (string) $r['scopes'])));
    }
    return $r ?: null;
}
/** Žádost je vyřízená (povolena nebo odmítnuta) – podruhé ji použít nejde. */
function oauth_request_close(int $rowId): bool
{
    return q('UPDATE api_oauth_codes SET used = 1 WHERE id = ? AND user_id = 0 AND used = 0', [$rowId])->rowCount() === 1;
}
/** Adresa pro návrat do aplikace: návratová adresa + parametry (code/state nebo error/state). */
function oauth_return_url(string $redirectUri, array $params): string
{
    return $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . http_build_query(array_filter($params, fn($v) => $v !== ''), '', '&', PHP_QUERY_RFC3986);
}

/** Vydá jednorázový autorizační kód (platí OAUTH_CODE_TTL sekund). */
function oauth_code_issue(string $clientId, int $userId, array $scopes, string $redirectUri, string $challenge): string
{
    oauth_ready();
    $code = 'swo_' . bin2hex(random_bytes(20));
    q('INSERT INTO api_oauth_codes (hash, client_id, user_id, scopes, redirect_uri, challenge, expires_at, used) VALUES (?,?,?,?,?,?,?,0)',
        [hash('sha256', $code), $clientId, $userId, implode(' ', $scopes), $redirectUri, $challenge, date('Y-m-d H:i:s', time() + OAUTH_CODE_TTL)]);
    return $code;
}
/** Smí připojení tohoto uživatele platit? Správce webu vždy; obyvatel jen s osobním rozsahem (me:read). */
function oauth_user_ok(int $userId, string $scopes = ''): bool
{
    $u = one('SELECT role FROM users WHERE id = ? AND active = 1', [$userId]);
    if (!$u) {
        return false;
    }
    if ($u['role'] === 'admin') {
        return true;
    }
    // Obyvatel: jen osobní přístup, dokud ho výbor nevypne (a dokud má účet).
    $list = array_values(array_filter(explode(' ', $scopes)));
    return $list && !array_diff($list, array_keys(API_PERSONAL_SCOPES)) && api_personal_on();
}
/** Připojení jednoho uživatele (stránka Můj byt): platná, nejnovější první. */
function oauth_grants_of(int $userId): array
{
    oauth_ready();
    return all("SELECT * FROM api_oauth_grants WHERE user_id = ? AND access_hash <> '' AND revoked_at = '' AND refresh_expires >= ? ORDER BY id DESC LIMIT 20", [$userId, date('Y-m-d H:i:s')]);
}
/** Vydá (nebo vymění) tokeny připojení; vrací odpověď token endpointu. */
function oauth_tokens_issue(int $grantId, string $scopes): array
{
    $access = 'swa_' . bin2hex(random_bytes(20));
    $refresh = 'swr_' . bin2hex(random_bytes(20));
    $old = (string) val('SELECT refresh_hash FROM api_oauth_grants WHERE id = ?', [$grantId]);
    q('UPDATE api_oauth_grants SET access_hash = ?, access_expires = ?, refresh_hash = ?, prev_refresh_hash = ?, refresh_expires = ? WHERE id = ?',
        [hash('sha256', $access), date('Y-m-d H:i:s', time() + OAUTH_ACCESS_TTL), hash('sha256', $refresh), $old, date('Y-m-d H:i:s', time() + OAUTH_REFRESH_DAYS * 86400), $grantId]);
    return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => OAUTH_ACCESS_TTL, 'refresh_token' => $refresh, 'scope' => $scopes];
}
/** Výměna autorizačního kódu za tokeny (PKCE S256). Vrací tokeny, nebo ['error' => …]. */
function oauth_code_redeem(string $code, string $clientId, string $redirectUri, string $verifier): array
{
    oauth_ready();
    $bad = fn(string $d) => ['error' => 'invalid_grant', 'error_description' => $d];
    $c = preg_match('/^swo_[a-f0-9]{40}$/', $code) ? one('SELECT * FROM api_oauth_codes WHERE hash = ?', [hash('sha256', $code)]) : null;
    if (!$c || !hash_equals((string) $c['client_id'], $clientId)) {
        return $bad('Unknown authorization code.');
    }
    if ((int) $c['used']) {
        // Kód použitý podruhé = mohl uniknout: připojení z něj vzniklé se zruší (OAuth 2.1, 4.1.3).
        q("UPDATE api_oauth_grants SET revoked_at = ? WHERE client_id = ? AND user_id = ? AND revoked_at = '' AND created_at >= ?",
            [date('Y-m-d H:i:s'), $clientId, (int) $c['user_id'], date('Y-m-d H:i:s', strtotime((string) $c['expires_at']) - OAUTH_CODE_TTL)]);
        return $bad('Authorization code already used.');
    }
    if ((int) $c['user_id'] === 0 || q('UPDATE api_oauth_codes SET used = 1 WHERE id = ? AND used = 0', [$c['id']])->rowCount() !== 1) {
        return $bad('Unknown authorization code.');
    }
    if ($c['expires_at'] < date('Y-m-d H:i:s')) {
        return $bad('Authorization code expired.');
    }
    if (!hash_equals((string) $c['redirect_uri'], $redirectUri)) {
        return $bad('redirect_uri does not match the authorization request.');
    }
    if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) || !hash_equals((string) $c['challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
        return $bad('PKCE verification failed (code_verifier).');
    }
    if (!oauth_user_ok((int) $c['user_id'], (string) $c['scopes'])) {
        return $bad('The user who approved the connection can no longer use it (not an administrator, or personal access was turned off).');
    }
    $client = oauth_client($clientId);
    q('INSERT INTO api_oauth_grants (client_id, client_name, user_id, scopes, created_at) VALUES (?,?,?,?,?)', [$clientId, (string) ($client['name'] ?? ''), (int) $c['user_id'], (string) $c['scopes'], date('Y-m-d H:i:s')]);
    return oauth_tokens_issue((int) db()->lastInsertId(), (string) $c['scopes']);
}
/** Výměna obnovovacího tokenu (rotace). Použití už vyměněného tokenu připojení zruší. */
function oauth_refresh(string $refresh, string $clientId): array
{
    oauth_ready();
    $bad = fn(string $d) => ['error' => 'invalid_grant', 'error_description' => $d];
    if (!preg_match('/^swr_[a-f0-9]{40}$/', $refresh)) {
        return $bad('Unknown refresh token.');
    }
    $h = hash('sha256', $refresh);
    $g = one('SELECT * FROM api_oauth_grants WHERE refresh_hash = ?', [$h]);
    if (!$g) {
        // Hned po výměně (do minuty) může starý token poslat souběžný požadavek téže aplikace – to únik není, jen se odmítne.
        $reused = one("SELECT * FROM api_oauth_grants WHERE prev_refresh_hash = ? AND revoked_at = ''", [$h]);
        if ($reused && strtotime((string) $reused['access_expires']) - OAUTH_ACCESS_TTL < time() - OAUTH_REUSE_GRACE) {
            q('UPDATE api_oauth_grants SET revoked_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $reused['id']]);
            audit('api_oauth_revoke', 'Připojení aplikace „' . $reused['client_name'] . '“ zrušeno: obnovovací token byl použit podruhé');
        }
        return $bad('Unknown refresh token.');
    }
    if ($g['revoked_at'] !== '' || $g['refresh_expires'] < date('Y-m-d H:i:s') || !hash_equals((string) $g['client_id'], $clientId) || !oauth_user_ok((int) $g['user_id'], (string) $g['scopes'])) {
        return $bad('The connection has been revoked or expired. Connect again.');
    }
    return oauth_tokens_issue((int) $g['id'], (string) $g['scopes']);
}
/**
 * Ověří přístupový token; vrací řádek ve tvaru klíče API (id je záporné číslo připojení, 'grant_id', 'name', 'scope_list'),
 * nebo null ($expired = token je náš, jen vypršel). Platnost: neodvolané připojení, nevypršelý token, uživatel je stále aktivním správcem.
 */
function oauth_token_auth(string $access, bool &$expired = false): ?array
{
    oauth_ready();
    $expired = false;
    if (!preg_match('/^swa_[a-f0-9]{40}$/', $access)) {
        return null;
    }
    $h = hash('sha256', $access);
    $g = one("SELECT * FROM api_oauth_grants WHERE access_hash = ? AND revoked_at = ''", [$h]);
    if (!$g || !hash_equals((string) $g['access_hash'], $h) || !oauth_user_ok((int) $g['user_id'], (string) $g['scopes'])) {
        return null;
    }
    if ($g['access_expires'] < date('Y-m-d H:i:s')) {
        $expired = true;   // běžný stav: aplikace si token obnoví – nepočítá se jako neplatný pokus
        return null;
    }
    if ((string) $g['last_used_at'] < date('Y-m-d H:i:s', time() - 60)) {
        q('UPDATE api_oauth_grants SET last_used_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $g['id']]);
    }
    return ['id' => -(int) $g['id'], 'grant_id' => (int) $g['id'], 'name' => (string) $g['client_name'], 'user_id' => (int) $g['user_id'], 'ips' => '', 'expires_at' => '',
        'scopes' => (string) $g['scopes'], 'scope_list' => array_values(array_filter(explode(' ', (string) $g['scopes'])))];
}
/** Zruší připojení (administrace, nebo aplikace sama přes /oauth/revoke). */
function oauth_grant_revoke(int $grantId, string $why = ''): bool
{
    oauth_ready();
    $g = one("SELECT * FROM api_oauth_grants WHERE id = ? AND revoked_at = ''", [$grantId]);
    if (!$g) {
        return false;
    }
    q('UPDATE api_oauth_grants SET revoked_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $grantId]);
    audit('api_oauth_revoke', 'Připojení aplikace „' . $g['client_name'] . '“ zrušeno' . ($why !== '' ? ': ' . $why : ''));
    return true;
}
/** Odvolání tokenu aplikací (RFC 7009): přístupový i obnovovací token ruší celé připojení. */
function oauth_token_revoke(string $token): void
{
    oauth_ready();
    if (preg_match('/^sw[ar]_[a-f0-9]{40}$/', $token)) {
        $g = one('SELECT id FROM api_oauth_grants WHERE ' . ($token[2] === 'a' ? 'access_hash' : 'refresh_hash') . " = ? AND revoked_at = ''", [hash('sha256', $token)]);
        if ($g) {
            oauth_grant_revoke((int) $g['id'], 'odpojila se sama');
        }
    }
}
/** Připojené aplikace pro administraci (platná připojení první). */
function oauth_grants(): array
{
    oauth_ready();
    return all("SELECT g.*, u.name AS user_name FROM api_oauth_grants g LEFT JOIN users u ON u.id = g.user_id WHERE g.access_hash <> '' ORDER BY g.revoked_at <> '', g.id DESC LIMIT 100");
}
/** Stránka s přesměrováním zpět do aplikace (po odeslaném formuláři nejde použít hlavičku Location kvůli CSP form-action). */
function oauth_redirect_page(string $target): string
{
    $t = e($target);
    return '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<meta http-equiv="refresh" content="0;url=' . $t . '"><title>Návrat do aplikace</title></head>'
        . '<body><p>Vracíme Vás do aplikace… <a href="' . $t . '">Pokračovat</a></p></body></html>';
}
