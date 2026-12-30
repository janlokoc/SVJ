<?php
declare(strict_types=1);

/*
 * Přihlášení otiskem prstu nebo obličejem – passkeys (WebAuthn, návrh #8).
 *
 * Přihlášený uživatel si v Můj účet přidá passkey (telefon, počítač s Windows Hello / Touch ID, bezpečnostní klíč).
 * Na přihlašovací stránce se pak přihlásí bez e-mailu a hesla: prohlížeč nabídne uložené passkeys pro tento web.
 * Passkey vyžaduje ověření uživatele (otisk, obličej nebo PIN zařízení), proto nahrazuje heslo i dvoufázové ověření.
 *
 * Ověření je vlastní (bez knihovny): klientská data (typ, výzva, původ), data autentizátoru (otisk rpId, příznaky UP+UV,
 * počítadlo) a podpis přes OpenSSL. Podporované algoritmy ES256 (-7) a RS256 (-257); atestace se nevyžaduje ('none').
 * Výzva platí 5 minut a jen jednou (v relaci). Passkey je vázaná na adresu webu domu (rpId = doména).
 */
const PASSKEY_TTL = 300;
const PASSKEY_MAX = 10;
/** Přidat passkey jde bez hesla jen do 15 minut po přihlášení (ukradená starší relace si trvalý přístup nepřidá). */
const PASSKEY_FRESH = 900;

function passkey_needs_password(): bool
{
    return time() - (int) ($_SESSION['start'] ?? 0) > PASSKEY_FRESH;
}

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'passkey_ready', 'tables' => ['passkeys']];
function passkey_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    aif_create($pdo, 'passkeys', ['cred_id' => 's', 'user_id' => 'i', 'public_key' => 't', 'sign_count' => 'i', 'name' => 's', 'created_at' => 's', 'last_used' => 's'], 'cred_id');
}

function b64u_enc(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}
function b64u_dec(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

/** Doména webu (rpId) a očekávaný původ. */
function passkey_rp(): array
{
    $host = strtolower((string) parse_url(absolute_url('/'), PHP_URL_HOST));
    $port = parse_url(absolute_url('/'), PHP_URL_PORT);
    $scheme = (string) parse_url(absolute_url('/'), PHP_URL_SCHEME);
    return ['id' => $host, 'origin' => $scheme . '://' . $host . ($port ? ':' . $port : '')];
}

// ---------- CBOR (jen to, co WebAuthn potřebuje: čísla, řetězce, pole, mapy) ----------

function passkey_cbor(string $data, int &$pos = 0): mixed
{
    if ($pos >= strlen($data)) {
        throw new RuntimeException('CBOR: konec dat');
    }
    $b = ord($data[$pos++]);
    $major = $b >> 5;
    $info = $b & 0x1f;
    if ($info < 24) {
        $len = $info;
    } elseif ($info <= 27) {
        $n = [24 => 1, 25 => 2, 26 => 4, 27 => 8][$info];
        if ($pos + $n > strlen($data)) {
            throw new RuntimeException('CBOR: konec dat');
        }
        $len = 0;
        for ($i = 0; $i < $n; $i++) {
            $len = ($len << 8) | ord($data[$pos++]);
        }
    } else {
        throw new RuntimeException('CBOR: nepodporovaná délka');
    }
    switch ($major) {
        case 0:
            return $len;
        case 1:
            return -1 - $len;
        case 2:
        case 3:
            if ($len < 0 || $pos + $len > strlen($data)) {
                throw new RuntimeException('CBOR: konec dat');
            }
            $s = substr($data, $pos, $len);
            $pos += $len;
            return $s;
        case 4:
            $a = [];
            for ($i = 0; $i < $len; $i++) {
                $a[] = passkey_cbor($data, $pos);
            }
            return $a;
        case 5:
            $m = [];
            for ($i = 0; $i < $len; $i++) {
                $k = passkey_cbor($data, $pos);
                if (!is_int($k) && !is_string($k)) {
                    throw new RuntimeException('CBOR: klíč mapy');
                }
                $m[$k] = passkey_cbor($data, $pos);
            }
            return $m;
        case 7:
            return match ($info) { 20 => false, 21 => true, 22 => null, default => throw new RuntimeException('CBOR: nepodporovaná hodnota') };
    }
    throw new RuntimeException('CBOR: nepodporovaný typ');
}

/** Veřejný klíč COSE → PEM (ES256 / RS256). Vrací [pem, alg]. */
function passkey_cose_pem(array $k): array
{
    $der = fn(int $tag, string $body) => chr($tag) . passkey_der_len(strlen($body)) . $body;
    if (($k[1] ?? null) === 2 && ($k[3] ?? null) === -7 && ($k[-1] ?? null) === 1 && strlen((string) ($k[-2] ?? '')) === 32 && strlen((string) ($k[-3] ?? '')) === 32) {
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
        $alg = -7;
    } elseif (($k[1] ?? null) === 3 && ($k[3] ?? null) === -257 && is_string($k[-1] ?? null) && is_string($k[-2] ?? null)) {
        $int = fn(string $v) => $der(0x02, (ord($v[0]) & 0x80 ? "\x00" : '') . $v);
        $rsa = $der(0x30, $int($k[-1]) . $int($k[-2]));
        $spki = $der(0x30, hex2bin('300d06092a864886f70d0101010500') . $der(0x03, "\x00" . $rsa));
        $alg = -257;
    } else {
        throw new RuntimeException('Tento typ klíče web nepodporuje.');
    }
    return ["-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n", $alg];
}
function passkey_der_len(int $n): string
{
    if ($n < 128) {
        return chr($n);
    }
    $s = ltrim(pack('N', $n), "\x00");
    return chr(0x80 | strlen($s)) . $s;
}

/** Rozbor dat autentizátoru: [rpIdHash, flags, signCount, credId|null, coseKey|null]. */
function passkey_auth_data(string $ad): array
{
    if (strlen($ad) < 37) {
        throw new RuntimeException('Krátká data autentizátoru.');
    }
    $flags = ord($ad[32]);
    $count = unpack('N', substr($ad, 33, 4))[1];
    $credId = $cose = null;
    if ($flags & 0x40) {
        if (strlen($ad) < 55) {
            throw new RuntimeException('Chybí údaje o klíči.');
        }
        $len = unpack('n', substr($ad, 53, 2))[1];
        $credId = substr($ad, 55, $len);
        $pos = 55 + $len;
        $cose = passkey_cbor($ad, $pos);
    }
    return [substr($ad, 0, 32), $flags, $count, $credId, $cose];
}

/** Společná kontrola klientských dat: typ, výzva (jen jednou) a původ. */
function passkey_check_client(string $clientJson, string $type, string $challengeKey): void
{
    $c = json_decode($clientJson, true);
    $want = $_SESSION[$challengeKey] ?? null;
    unset($_SESSION[$challengeKey]);
    if (!is_array($c) || ($c['type'] ?? '') !== $type) {
        throw new RuntimeException('Neplatná odpověď prohlížeče.');
    }
    if (!$want || time() - $want['at'] > PASSKEY_TTL || !hash_equals($want['c'], (string) ($c['challenge'] ?? ''))) {
        throw new RuntimeException('Platnost požadavku vypršela. Zkuste to znovu.');
    }
    if (($c['origin'] ?? '') !== passkey_rp()['origin']) {
        throw new RuntimeException('Passkey patří k jiné adrese webu.');
    }
}
function passkey_challenge(string $key): string
{
    $c = b64u_enc(random_bytes(32));
    $_SESSION[$key] = ['c' => $c, 'at' => time()];
    return $c;
}

/** Volby pro vytvoření passkey (navigator.credentials.create). */
function passkey_register_options(array $u): array
{
    passkey_ready();
    $rp = passkey_rp();
    return ['challenge' => passkey_challenge('pk_reg'), 'rp' => ['id' => $rp['id'], 'name' => site('name')],
        'user' => ['id' => b64u_enc(substr(hash('sha256', TENANT . '|' . $u['id'], true), 0, 16)), 'name' => (string) $u['email'], 'displayName' => (string) $u['name']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'attestation' => 'none', 'timeout' => PASSKEY_TTL * 1000,
        'excludeCredentials' => array_map(fn($id) => ['type' => 'public-key', 'id' => $id], array_column(all('SELECT cred_id FROM passkeys WHERE user_id = ?', [(int) $u['id']]), 'cred_id'))];
}

/** Ověří a uloží novou passkey. Vrací chybu, nebo ''. */
function passkey_register(array $u, string $clientB64, string $attB64, string $name): string
{
    passkey_ready();
    try {
        $client = b64u_dec($clientB64);
        passkey_check_client($client, 'webauthn.create', 'pk_reg');
        $pos = 0;
        $att = passkey_cbor(b64u_dec($attB64), $pos);
        if (!is_array($att) || !is_string($att['authData'] ?? null)) {
            throw new RuntimeException('Neplatná odpověď prohlížeče.');
        }
        [$rpHash, $flags, $count, $credId, $cose] = passkey_auth_data($att['authData']);
        if (!hash_equals(hash('sha256', passkey_rp()['id'], true), $rpHash)) {
            throw new RuntimeException('Passkey patří k jiné adrese webu.');
        }
        if (($flags & 0x05) !== 0x05 || !$credId || !is_array($cose)) {
            throw new RuntimeException('Zařízení neověřilo uživatele (otisk, obličej nebo PIN).');
        }
        [$pem] = passkey_cose_pem($cose);
        if ((int) val('SELECT COUNT(*) FROM passkeys WHERE user_id = ?', [(int) $u['id']]) >= PASSKEY_MAX) {
            throw new RuntimeException('Víc než ' . PASSKEY_MAX . ' passkeys k jednomu účtu přidat nejde.');
        }
        if (val('SELECT 1 FROM passkeys WHERE cred_id = ?', [b64u_enc($credId)])) {
            throw new RuntimeException('Tuto passkey už web zná.');
        }
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    $name = mb_substr(trim($name), 0, 60) ?: 'Passkey ' . date('j. n. Y');
    q('INSERT INTO passkeys (cred_id, user_id, public_key, sign_count, name, created_at, last_used) VALUES (?,?,?,?,?,?,?)',
        [b64u_enc($credId), (int) $u['id'], $pem, $count, $name, date('Y-m-d H:i:s'), '']);
    audit('passkey_add', $name, (int) $u['id']);
    send_mail((string) $u['email'], 'Přidána passkey k Vašemu účtu – ' . site('name'), "Dobrý den,\n\nk Vašemu účtu na webu " . site('name') . " byla " . date('j. n. Y \v H:i')
        . " přidána passkey „" . $name . "“ pro přihlášení otiskem prstu nebo obličejem.\n\nPokud jste to nebyl(a) Vy, passkey hned odeberte v Můj účet a změňte si heslo: " . absolute_url('/muj-ucet#passkeys') . "\n");
    return '';
}

/** Volby pro přihlášení (navigator.credentials.get) – bez seznamu klíčů, prohlížeč nabídne uložené passkeys. */
function passkey_login_options(): array
{
    return ['challenge' => passkey_challenge('pk_login'), 'rpId' => passkey_rp()['id'], 'userVerification' => 'required', 'timeout' => PASSKEY_TTL * 1000];
}

/** Ověří přihlášení passkey. Vrací uživatele, nebo chybu jako text. */
function passkey_verify(string $credB64, string $clientB64, string $adB64, string $sigB64): array|string
{
    passkey_ready();
    try {
        $client = b64u_dec($clientB64);
        passkey_check_client($client, 'webauthn.get', 'pk_login');
        $row = one('SELECT * FROM passkeys WHERE cred_id = ?', [$credB64]);
        $u = $row ? one('SELECT * FROM users WHERE id = ? AND active = 1', [(int) $row['user_id']]) : null;
        if (!$row || !$u) {
            throw new RuntimeException('Tuto passkey web nezná. Přihlaste se heslem a passkey si přidejte v Můj účet.');
        }
        $ad = b64u_dec($adB64);
        [$rpHash, $flags, $count] = passkey_auth_data($ad);
        if (!hash_equals(hash('sha256', passkey_rp()['id'], true), $rpHash)) {
            throw new RuntimeException('Passkey patří k jiné adrese webu.');
        }
        if (($flags & 0x05) !== 0x05) {
            throw new RuntimeException('Zařízení neověřilo uživatele (otisk, obličej nebo PIN).');
        }
        if (openssl_verify($ad . hash('sha256', $client, true), b64u_dec($sigB64), (string) $row['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Ověření passkey se nezdařilo.');
        }
        // Počítadlo: když ho zařízení vede (> 0), musí růst – jinak jde o kopii klíče.
        if (($count > 0 || (int) $row['sign_count'] > 0) && $count <= (int) $row['sign_count']) {
            throw new RuntimeException('Ověření passkey se nezdařilo.');
        }
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    q('UPDATE passkeys SET sign_count = ?, last_used = ? WHERE cred_id = ?', [$count, date('Y-m-d H:i:s'), $credB64]);
    return $u;
}

function passkey_list(int $uid): array
{
    passkey_ready();
    return all('SELECT cred_id, name, created_at, last_used FROM passkeys WHERE user_id = ? ORDER BY created_at', [$uid]);
}
function passkey_delete(int $uid, string $credId): bool
{
    passkey_ready();
    $ok = q('DELETE FROM passkeys WHERE user_id = ? AND cred_id = ?', [$uid, $credId])->rowCount() > 0;
    if ($ok) {
        audit('passkey_remove', '', $uid);
    }
    return $ok;
}

/** Rámeček v Můj účet. */
/**
 * Nabídka po přihlášení heslem (jednou, na první stránce po přihlášení): „Přihlašovat se příště Face ID / otiskem?“.
 * Celý pruh je formulář data-passkey-register – passkey.js ho ukáže jen v prohlížeči, který passkeys umí.
 * Neukáže se na zařízení, kde člověk zvolil „Teď ne“ (cookie pk_no), ani na uvítací stránce (ta má vlastní nabídku).
 */
function passkey_offer_html(string $path): string
{
    if (empty($_SESSION['pk_offer']) || !user() || !empty($_COOKIE['pk_no']) || !empty($_COOKIE['pk_has']) || $path === '/vitejte' || str_starts_with($path, '/muj-ucet')
        || support_mode() || !empty($_SESSION['partner']) || !empty($GLOBALS['DEMO']) || ($GLOBALS['METHOD'] ?? 'GET') !== 'GET') {
        return '';
    }
    if (is_admin() && function_exists('start_launched') && !start_launched()) {
        return '';   // nový správce má první vidět Spuštění webu; nabídka počká na přihlášení po spuštění
    }
    unset($_SESSION['pk_offer']);   // jen jednou
    ob_start();
    require __DIR__ . '/../views/ext/passkey/_offer.php';
    return (string) ob_get_clean();
}
/**
 * Zapamatuje si, že toto zařízení už passkey pro web má (po přidání, po přihlášení passkey, nebo když prohlížeč
 * při přidání ohlásí, že passkey na zařízení už je) – nabídka po přihlášení heslem se tu pak neukazuje.
 */
function passkey_mark_device(): void
{
    $_COOKIE['pk_has'] = '1';
    if (!headers_sent()) {
        setcookie('pk_has', '1', ['expires' => time() + 5 * 365 * 86400, 'path' => '/', 'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Lax']);
    }
}
/** Nabídka passkey na uvítací stránce po aktivaci účtu (heslo je čerstvě zadané, takže se znovu neptáme). */
function passkey_welcome_box(): string
{
    if (support_mode() || !empty($_SESSION['partner']) || !empty($GLOBALS['DEMO'])) {
        return '';
    }
    ob_start();
    require __DIR__ . '/../views/ext/passkey/_welcome.php';
    return (string) ob_get_clean();
}
function passkey_account_box(array $u): string
{
    if (support_mode() || !empty($_SESSION['partner'])) {
        return '';
    }
    if (!empty($GLOBALS['DEMO'])) {
        return '<section class="household" id="passkeys"><h2>Přihlášení otiskem prstu nebo obličejem</h2><div class="card"><p>Ve vlastním webu si tu přidáte passkey a budete se přihlašovat bez hesla – otiskem prstu, obličejem nebo PINem zařízení. V ukázce se nic neukládá, proto ji tu vyzkoušet nejde.</p></div></section>';
    }
    ob_start();
    $keys = passkey_list((int) $u['id']);
    require __DIR__ . '/../views/ext/passkey/_account.php';
    return (string) ob_get_clean();
}
