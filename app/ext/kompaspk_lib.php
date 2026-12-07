<?php
declare(strict_types=1);

/*
 * Kompas – pohodlné přihlášení: otisk prstu / obličej (passkey, WebAuthn), „zůstat přihlášen“ na zařízení a odkaz pro dítě.
 *
 * Passkey: nízkoúrovňové části (CBOR, klíč, data autentizátoru) sdílí s webem domů (app/ext/passkey_lib.php); účty a klíče
 * jsou ale Kompasu vlastní (storage/kompas.sqlite). Zařízení vždy ověří uživatele (otisk, obličej nebo PIN).
 * Zůstat přihlášen: náhodný kód v cookie (jen pro /kompas, HttpOnly, Secure), v databázi jen jeho otisk; platí 30 dní.
 * Odkaz pro dítě: rodič ho vytvoří u profilu; dítě se jím přihlásí jen do svého profilu – bez účtu, profilů sourozenců a mazání.
 */

const KOMPAS_REMEMBER_DAYS = 30;
const KOMPAS_REMEMBER_COOKIE = 'kompas_zustat';
const KOMPAS_PK_MAX = 5;

function kompas_pk_schema(): void
{
    static $for = '';
    if ($for === kompas_file()) {
        return;
    }
    $for = kompas_file();
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_passkeys (cred_id TEXT PRIMARY KEY, account_id INTEGER NOT NULL REFERENCES kompas_accounts(id) ON DELETE CASCADE,
        public_key TEXT NOT NULL, sign_count INTEGER NOT NULL DEFAULT 0, name TEXT NOT NULL, created_at TEXT NOT NULL, last_used TEXT NOT NULL DEFAULT \'\')');
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_remember (selector TEXT PRIMARY KEY, account_id INTEGER NOT NULL REFERENCES kompas_accounts(id) ON DELETE CASCADE,
        child_id INTEGER REFERENCES kompas_children(id) ON DELETE CASCADE, token_hash TEXT NOT NULL, expires INTEGER NOT NULL)');
    kompas_pdo()->exec('CREATE TABLE IF NOT EXISTS kompas_child_links (child_id INTEGER PRIMARY KEY REFERENCES kompas_children(id) ON DELETE CASCADE, token_hash TEXT NOT NULL, created_at TEXT NOT NULL)');
}

// ---------- Zůstat přihlášen ----------

/** Vydá kód pro cookie ("selector:token"); v databázi zůstane jen otisk. $child = přihlášení dítěte odkazem (jen jeho profil). */
function kompas_remember_issue(int $account, ?int $child = null, ?int $now = null): string
{
    kompas_pk_schema();
    $now ??= time();
    kq('DELETE FROM kompas_remember WHERE expires < ?', [$now]);
    $selector = bin2hex(random_bytes(9));
    $token = bin2hex(random_bytes(32));
    kq('INSERT INTO kompas_remember (selector, account_id, child_id, token_hash, expires) VALUES (?,?,?,?,?)', [$selector, $account, $child, hash('sha256', $token), $now + 86400 * KOMPAS_REMEMBER_DAYS]);
    return $selector . ':' . $token;
}
/** Ověří kód z cookie: ['account' => id, 'child' => id|null], nebo null (neplatný, prošlý). */
function kompas_remember_check(string $cookie, ?int $now = null): ?array
{
    if (!preg_match('/^([0-9a-f]{18}):([0-9a-f]{64})$/', $cookie, $m)) {
        return null;
    }
    kompas_pk_schema();
    $row = kq('SELECT * FROM kompas_remember WHERE selector = ?', [$m[1]])->fetch();
    if (!$row || (int) $row['expires'] < ($now ?? time()) || !hash_equals($row['token_hash'], hash('sha256', $m[2]))) {
        return null;
    }
    return ['account' => (int) $row['account_id'], 'child' => $row['child_id'] !== null ? (int) $row['child_id'] : null];
}
function kompas_remember_forget(string $cookie): void
{
    if (preg_match('/^([0-9a-f]{18}):/', $cookie, $m)) {
        kompas_pk_schema();
        kq('DELETE FROM kompas_remember WHERE selector = ?', [$m[1]]);
    }
}
/** Odhlásí všechna zapamatovaná zařízení účtu (po změně hesla); $child = jen zařízení přihlášená odkazem toho dítěte. */
function kompas_remember_forget_all(int $account, ?int $child = null): void
{
    kompas_pk_schema();
    $child === null ? kq('DELETE FROM kompas_remember WHERE account_id = ?', [$account]) : kq('DELETE FROM kompas_remember WHERE account_id = ? AND child_id = ?', [$account, $child]);
}
function kompas_remember_cookie(string $value, ?int $now = null): void
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie(KOMPAS_REMEMBER_COOKIE, $value, ['expires' => $value === '' ? 1 : ($now ?? time()) + 86400 * KOMPAS_REMEMBER_DAYS, 'path' => '/kompas', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

// ---------- Odkaz pro dítě ----------

/** Vytvoří (nebo nahradí) odkaz pro dítě a vrátí jeho tajný kód; starý odkaz i zařízení jím přihlášená přestanou platit. */
function kompas_child_link_new(int $account, int $child): ?string
{
    if (kompas_child($account, $child) === null) {
        return null;
    }
    kompas_pk_schema();
    $token = bin2hex(random_bytes(20));
    kq('INSERT OR REPLACE INTO kompas_child_links (child_id, token_hash, created_at) VALUES (?,?,?)', [$child, hash('sha256', $token), date('Y-m-d H:i:s')]);
    kompas_remember_forget_all($account, $child);
    return $token;
}
function kompas_child_link_revoke(int $account, int $child): void
{
    if (kompas_child($account, $child) !== null) {
        kompas_pk_schema();
        kq('DELETE FROM kompas_child_links WHERE child_id = ?', [$child]);
        kompas_remember_forget_all($account, $child);
    }
}
/** Která dítěte mají platný odkaz: [child_id => datum vytvoření]. */
function kompas_child_links(int $account): array
{
    kompas_pk_schema();
    return array_column(kq('SELECT l.child_id, l.created_at FROM kompas_child_links l JOIN kompas_children c ON c.id = l.child_id WHERE c.account_id = ?', [$account])->fetchAll(), 'created_at', 'child_id');
}
/** Kód z odkazu → ['account', 'child'], nebo null. */
function kompas_child_link_find(string $token): ?array
{
    if (!preg_match('/^[0-9a-f]{40}$/', $token)) {
        return null;
    }
    kompas_pk_schema();
    $row = kq('SELECT c.id, c.account_id FROM kompas_child_links l JOIN kompas_children c ON c.id = l.child_id WHERE l.token_hash = ?', [hash('sha256', $token)])->fetch();
    return $row ? ['account' => (int) $row['account_id'], 'child' => (int) $row['id']] : null;
}
/**
 * Smí to dítě přihlášené svým odkazem? Ne k účtu, profilům (ani sourozenců), stažení dat a k mazání čehokoli
 * (zapsané testy, školy, oficiální výsledky) – to dělá rodič ze svého přihlášení.
 */
function kompas_kid_forbidden(string $path, string $method, string $action = ''): bool
{
    if (in_array($path, ['/kompas/profil', '/kompas/profily', '/kompas/export', '/kompas/otisk/novy-volby'], true)) {
        return true;
    }
    return $method === 'POST' && match ($path) {
        '/kompas/prehled' => in_array($action, ['test-smazat', 'skola-smazat'], true),
        '/kompas/testy' => $action === 'oficialni-smazat',
        default => false,
    };
}
/** Značka platného odkazu dítěte ('' = žádný). Přihlášení dítěte si ji pamatuje – po zrušení nebo výměně odkazu přestane platit i otevřená stránka. */
function kompas_child_link_mark(int $child): string
{
    kompas_pk_schema();
    $hash = kq('SELECT token_hash FROM kompas_child_links WHERE child_id = ?', [$child])->fetchColumn();
    return $hash ? substr(hash('sha256', 'znacka|' . $hash), 0, 16) : '';
}

// ---------- Passkey (otisk prstu, obličej) ----------

/** Doména (rpId) a očekávaný původ – adresa webu služby. */
function kompas_pk_rp(): array
{
    $u = platform_url('/');
    $host = strtolower((string) parse_url($u, PHP_URL_HOST));
    $port = parse_url($u, PHP_URL_PORT);
    return ['id' => $host, 'origin' => parse_url($u, PHP_URL_SCHEME) . '://' . $host . ($port ? ':' . $port : '')];
}
function kompas_pk_client(string $clientJson, string $type, string $key): void
{
    $c = json_decode($clientJson, true);
    $want = $_SESSION[$key] ?? null;
    unset($_SESSION[$key]);
    if (!is_array($c) || ($c['type'] ?? '') !== $type) {
        throw new RuntimeException('Neplatná odpověď prohlížeče.');
    }
    if (!$want || time() - $want['at'] > PASSKEY_TTL || !hash_equals($want['c'], (string) ($c['challenge'] ?? ''))) {
        throw new RuntimeException('Platnost požadavku vypršela. Zkuste to znovu.');
    }
    if (($c['origin'] ?? '') !== kompas_pk_rp()['origin']) {
        throw new RuntimeException('Přihlášení otiskem patří k jiné adrese webu.');
    }
}
function kompas_pk_register_options(array $acc): array
{
    kompas_pk_schema();
    $rp = kompas_pk_rp();
    return ['challenge' => passkey_challenge('kpk_reg'), 'rp' => ['id' => $rp['id'], 'name' => 'Kompas'],
        'user' => ['id' => b64u_enc(substr(hash('sha256', 'kompas|' . $acc['id'], true), 0, 16)), 'name' => (string) $acc['email'], 'displayName' => (string) $acc['email']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'attestation' => 'none', 'timeout' => PASSKEY_TTL * 1000,
        'excludeCredentials' => array_map(fn($id) => ['type' => 'public-key', 'id' => $id], array_column(kompas_pk_list((int) $acc['id']), 'cred_id'))];
}
/** Ověří a uloží nový klíč zařízení. Vrací chybu, nebo ''. */
function kompas_pk_register(array $acc, string $clientB64, string $attB64, string $name): string
{
    kompas_pk_schema();
    if ((int) kq('SELECT COUNT(*) FROM kompas_passkeys WHERE account_id = ?', [(int) $acc['id']])->fetchColumn() >= KOMPAS_LIMITS['passkeys']) {
        return 'Zařízení s otiskem je už ' . KOMPAS_LIMITS['passkeys'] . '. Nejdřív některé odeberte.';
    }
    try {
        $client = b64u_dec($clientB64);
        kompas_pk_client($client, 'webauthn.create', 'kpk_reg');
        $pos = 0;
        $att = passkey_cbor(b64u_dec($attB64), $pos);
        if (!is_array($att) || !is_string($att['authData'] ?? null)) {
            throw new RuntimeException('Neplatná odpověď prohlížeče.');
        }
        [$rpHash, $flags, $count, $credId, $cose] = passkey_auth_data($att['authData']);
        if (!hash_equals(hash('sha256', kompas_pk_rp()['id'], true), $rpHash)) {
            throw new RuntimeException('Přihlášení otiskem patří k jiné adrese webu.');
        }
        if (($flags & 0x05) !== 0x05 || !$credId || !is_array($cose)) {
            throw new RuntimeException('Zařízení neověřilo uživatele (otisk, obličej nebo PIN).');
        }
        [$pem] = passkey_cose_pem($cose);
        if (count(kompas_pk_list((int) $acc['id'])) >= KOMPAS_PK_MAX) {
            throw new RuntimeException('K jednomu účtu lze přidat nejvýše ' . KOMPAS_PK_MAX . ' zařízení.');
        }
        if (kq('SELECT 1 FROM kompas_passkeys WHERE cred_id = ?', [b64u_enc($credId)])->fetchColumn()) {
            throw new RuntimeException('Toto zařízení už přidané je.');
        }
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    $name = mb_substr(trim($name), 0, 40) ?: 'Zařízení přidané ' . date('j. n. Y');
    kq('INSERT INTO kompas_passkeys (cred_id, account_id, public_key, sign_count, name, created_at) VALUES (?,?,?,?,?,?)', [b64u_enc($credId), (int) $acc['id'], $pem, $count, $name, date('Y-m-d H:i:s')]);
    return '';
}
function kompas_pk_login_options(): array
{
    return ['challenge' => passkey_challenge('kpk_login'), 'rpId' => kompas_pk_rp()['id'], 'userVerification' => 'required', 'timeout' => PASSKEY_TTL * 1000];
}
/** Ověří přihlášení otiskem. Vrací číslo účtu, nebo chybu jako text. */
function kompas_pk_verify(string $credB64, string $clientB64, string $adB64, string $sigB64): int|string
{
    kompas_pk_schema();
    try {
        $client = b64u_dec($clientB64);
        kompas_pk_client($client, 'webauthn.get', 'kpk_login');
        $row = kq('SELECT * FROM kompas_passkeys WHERE cred_id = ?', [$credB64])->fetch();
        if (!$row) {
            throw new RuntimeException('Toto zařízení Kompas nezná. Přihlaste se heslem a přidejte ho v části Profily a účet.');
        }
        $ad = b64u_dec($adB64);
        [$rpHash, $flags, $count] = passkey_auth_data($ad);
        if (!hash_equals(hash('sha256', kompas_pk_rp()['id'], true), $rpHash)) {
            throw new RuntimeException('Přihlášení otiskem patří k jiné adrese webu.');
        }
        if (($flags & 0x05) !== 0x05) {
            throw new RuntimeException('Zařízení neověřilo uživatele (otisk, obličej nebo PIN).');
        }
        if (openssl_verify($ad . hash('sha256', $client, true), b64u_dec($sigB64), (string) $row['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Ověření se nezdařilo.');
        }
        if (($count > 0 || (int) $row['sign_count'] > 0) && $count <= (int) $row['sign_count']) {
            throw new RuntimeException('Ověření se nezdařilo.');
        }
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    kq('UPDATE kompas_passkeys SET sign_count = ?, last_used = ? WHERE cred_id = ?', [$count, date('Y-m-d H:i:s'), $credB64]);
    return (int) $row['account_id'];
}
function kompas_pk_list(int $account): array
{
    kompas_pk_schema();
    return kq('SELECT cred_id, name, created_at, last_used FROM kompas_passkeys WHERE account_id = ? ORDER BY created_at', [$account])->fetchAll();
}
function kompas_pk_delete(int $account, string $credId): void
{
    kompas_pk_schema();
    kq('DELETE FROM kompas_passkeys WHERE account_id = ? AND cred_id = ?', [$account, $credId]);
}
/** Odebere všechna zařízení s otiskem účtu (po nastavení nového hesla). */
function kompas_pk_delete_all(int $account): void
{
    kompas_pk_schema();
    kq('DELETE FROM kompas_passkeys WHERE account_id = ?', [$account]);
}
