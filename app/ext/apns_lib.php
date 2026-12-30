<?php
declare(strict_types=1);

/*
 * Upozornění do aplikace pro iPhone přes službu Apple (APNs). Aplikace po přihlášení pošle webu token zařízení
 * (POST /push/aplikace) a push_notify() pak posílá i jí. Nastavení je jen v storage/config.php:
 *   'apns' => ['key_id', 'team_id', 'key' (cesta k .p8, nebo jeho obsah), 'topic', 'env' => 'production' | 'sandbox']
 * Bez nastavení se nic neodesílá. Protokol podle dokumentace Applu (ověřeno 26. 12. 2026):
 *   https://developer.apple.com/documentation/usernotifications/sending-notification-requests-to-apns
 *   https://developer.apple.com/documentation/usernotifications/handling-notification-responses-from-apns
 *   https://developer.apple.com/documentation/usernotifications/establishing-a-token-based-connection-to-apns
 *
 * Testy: $GLOBALS['APNS_FAKE'] = fn(string $url, array $headers, string $body): array [stav, tělo odpovědi, chyba spojení].
 */

const APNS_TOPIC = 'cz.spolecnyweb.app';
const APNS_HOSTS = ['production' => 'https://api.push.apple.com', 'sandbox' => 'https://api.sandbox.push.apple.com'];
/** Největší velikost zprávy (bajty), kterou Apple přijme. */
const APNS_MAX_BYTES = 4096;
/** Jak dlouho se používá jeden podpis (s). Apple chce nový nejvýš jednou za 20 minut a nejméně jednou za hodinu. */
const APNS_JWT_TTL = 3000;
/** Nejvíc zařízení s aplikací na jeden účet; další nahradí to, které se ozvalo nejdávněji. */
const APNS_MAX_DEVICES = 10;
const APNS_PRIVACY = 'Upozornění do aplikace pro iPhone doručuje společnost Apple: předáváme jí označení zařízení, název webu, text upozornění, odkaz a počet čekajících věcí. Přenos je šifrovaný, na rozdíl od upozornění v prohlížeči ale Apple text technicky přečíst může. Upozornění v aplikaci si každý může vypnout.';

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'apns_ready', 'tables' => ['apns_devices']];

/** Tabulka zařízení v databázi domu. Volá se jen před zápisem a zálohou – založení tabulky v MySQL ukončí rozdělanou transakci. */
function apns_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    // Zařízení zmizí s účtem, ať ho smaže kdokoli (vlastní výmaz, správce, stažení pozvánky).
    $pdo->exec('CREATE TABLE IF NOT EXISTS apns_devices (token ' . ($mysql ? 'VARCHAR(200) CHARACTER SET ascii NOT NULL' : 'TEXT NOT NULL') . " PRIMARY KEY, user_id $int NOT NULL, device {$s(120)}, "
        . "badge $int NOT NULL DEFAULT 0, created_at {$s(19)}, seen_at {$s(19)}, last_ok {$s(19)}, fails $int NOT NULL DEFAULT 0, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}
/** Čtení ze zařízení; dokud se žádná aplikace nepřihlásila, tabulka není a výsledek je prázdný. */
function apns_rows(string $sql, array $args = []): array
{
    try {
        return all($sql, $args);
    } catch (PDOException $e) {
        if (!preg_match('/no such table|doesn\'t exist/i', $e->getMessage())) {
            throw $e;
        }
        return [];
    }
}

// ---------- Zařízení ----------

/** Token zařízení (šestnáctkově, malými písmeny), nebo ''. Délku Apple nezaručuje, proto jen rozumné meze. */
function apns_token(string $raw): string
{
    $t = strtolower(trim($raw));
    return preg_match('/^(?:[0-9a-f]{2}){16,100}$/D', $t) ? $t : '';
}
/** Zapíše zařízení k účtu. Tentýž telefon pod jiným účtem patří dál jen tomu novému. */
function apns_register(int $userId, string $token, string $device): void
{
    if (!empty($GLOBALS['DEMO'])) {
        return;
    }
    apns_ready();
    $now = date('Y-m-d H:i:s');
    $name = mb_substr(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $device)), 0, 120);
    $name = $name !== '' ? $name : 'iPhone';
    $badge = (int) ($_SESSION['apns_badge'] ?? 0);
    if (val('SELECT 1 FROM apns_devices WHERE token = ? AND user_id = ?', [$token, $userId])) {
        q('UPDATE apns_devices SET device = ?, badge = ?, seen_at = ?, fails = 0 WHERE token = ?', [$name, $badge, $now, $token]);
    } else {
        q('REPLACE INTO apns_devices (token, user_id, device, badge, created_at, seen_at) VALUES (?,?,?,?,?,?)', [$token, $userId, $name, $badge, $now, $now]);
        $old = all('SELECT token FROM apns_devices WHERE user_id = ? AND token <> ? ORDER BY seen_at DESC, created_at DESC', [$userId, $token]);
        foreach (array_slice($old, APNS_MAX_DEVICES - 1) as $r) {
            q('DELETE FROM apns_devices WHERE token = ?', [$r['token']]);
        }
    }
    $_SESSION['apns_token'] = $token;
}
/** Vypne upozornění v aplikaci: na jednom zařízení, nebo ($token = null) na všech zařízeních účtu. */
function apns_unregister(int $userId, ?string $token = null): void
{
    if (!apns_devices($userId)) {
        return;
    }
    $token === null ? q('DELETE FROM apns_devices WHERE user_id = ?', [$userId]) : q('DELETE FROM apns_devices WHERE user_id = ? AND token = ?', [$userId, $token]);
}
/** Zapomene telefon podle tokenu, bez ohledu na účet (dům odebraný v aplikaci). */
function apns_forget(string $token): void
{
    if ($token !== '' && apns_rows('SELECT 1 FROM apns_devices WHERE token = ?', [$token])) {
        q('DELETE FROM apns_devices WHERE token = ?', [$token]);
    }
}
/**
 * Odhlášení z webu v aplikaci: na telefon, kde se člověk odhlásil, zprávy z domu chodit nemají. Platí i pro klepnutí
 * na Odhlásit po automatickém odhlášení (index.php nechá token v EXPIRED_APNS); samotné automatické odhlášení nic nevypíná.
 */
function apns_logout(): void
{
    $uid = (int) ($_SESSION['uid'] ?? $GLOBALS['EXPIRED_UID'] ?? 0);
    $token = (string) ($_SESSION['apns_token'] ?? $GLOBALS['EXPIRED_APNS'] ?? '');
    if ($uid && $token !== '') {
        apns_unregister($uid, $token);
    }
}
/** Zařízení účtu s aplikací (pro Můj účet a výpis údajů). */
function apns_devices(int $userId): array
{
    return apns_rows('SELECT * FROM apns_devices WHERE user_id = ? ORDER BY created_at', [$userId]);
}
/** Aktivní uživatelé, kteří mají upozornění zapnutá v aplikaci. */
function apns_user_ids(): array
{
    return array_map('intval', array_column(apns_rows('SELECT DISTINCT d.user_id FROM apns_devices d JOIN users u ON u.id = d.user_id WHERE u.active = 1 AND ' . not_accountant_sql('u')), 'user_id'));
}
/**
 * Číslo na ikoně se počítá jako u webu na ploše (/sw.js): základ je počet čekajících věcí z poslední otevřené stránky
 * a každé upozornění přičte jedničku. Volá layout.php; jen v aplikaci pro iPhone (pozná se podle prohlížeče).
 */
function apns_badge_seen(int $n): void
{
    if (app_shell() !== 'ios' || empty($_SESSION['uid']) || !empty($GLOBALS['DEMO'])) {
        return;
    }
    $_SESSION['apns_badge'] = $n;   // aplikace se může přihlásit k upozorněním až po načtení stránky
    if (!empty($_SESSION['apns_token'])) {
        try {
            q('UPDATE apns_devices SET badge = ? WHERE token = ? AND user_id = ? AND badge <> ?', [$n, $_SESSION['apns_token'], (int) $_SESSION['uid'], $n]);
        } catch (PDOException $e) {
            error_log('SVJ web, číslo na ikoně aplikace: ' . $e->getMessage());   // kvůli číslu na ikoně stránka nespadne
        }
    }
}

// ---------- Odesílání ----------

/** Nastavení APNs ze storage/config.php, nebo null (nic se neodesílá). */
function apns_config(): ?array
{
    $c = app_config()['apns'] ?? null;
    if (!is_array($c)) {
        return null;
    }
    $get = fn(string $k) => is_scalar($c[$k] ?? null) ? trim((string) $c[$k]) : '';
    $out = ['key_id' => $get('key_id'), 'team_id' => $get('team_id'), 'key' => $get('key'), 'topic' => $get('topic') ?: APNS_TOPIC,
        'url' => APNS_HOSTS[$get('env') === 'sandbox' ? 'sandbox' : 'production']];
    if ($out['key_id'] === '' || $out['team_id'] === '' || $out['key'] === '') {
        return null;
    }
    if (getenv('SVJ_PUSH_TEST') === '1' && preg_match('~^https://127\.0\.0\.1:\d+$~D', $get('url'))) {
        $out['url'] = $get('url');   // jen ověřovací běh proti místnímu náhradnímu serveru
    }
    return $out;
}
/** Podpis pro Apple (JWT ES256). Drží se v souboru vedle vapid.pem, aby ho sdílely všechny požadavky; po změně klíče vznikne nový. */
function apns_jwt(array $cfg, ?int $now = null): string
{
    $now ??= time();
    $file = ROOT_STORAGE . '/apns-jwt.json';
    $pem = str_contains($cfg['key'], 'PRIVATE KEY') ? $cfg['key'] : (is_file($cfg['key']) ? (string) @file_get_contents($cfg['key']) : '');
    $for = hash('sha256', $cfg['key_id'] . '|' . $cfg['team_id'] . '|' . $pem);
    $c = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (is_array($c) && ($c['for'] ?? '') === $for && is_string($c['jwt'] ?? null) && (int) ($c['iat'] ?? 0) <= $now && $now - (int) $c['iat'] < APNS_JWT_TTL) {
        return $c['jwt'];
    }
    $jwt = sso_jwt_es256(['kid' => $cfg['key_id'], 'typ' => 'JWT'], ['iss' => $cfg['team_id'], 'iat' => $now], $pem);
    $tmp = $file . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, '') !== false) {
        @chmod($tmp, 0600);   // práva dřív než obsah
        file_put_contents($tmp, json_encode(['for' => $for, 'iat' => $now, 'jwt' => $jwt]));
        @rename($tmp, $file);
    }
    return $jwt;
}
/** Zpráva pro jedno zařízení, vždy do 4 096 bajtů: nejdřív se vypustí dlouhý odkaz, pak se zkrátí text. */
function apns_payload(array $msg, int $badge): string
{
    // Aplikace dostává zprávy ze všech uložených domů, musí být vidět, z kterého; většina zpráv má název domu už v nadpisu.
    $name = mb_substr((string) site('name'), 0, 80);
    $house = $name === '' || str_contains((string) $msg['title'], $name) ? [] : ['subtitle' => $name];
    $enc = fn(string $body, string $url) => (string) json_encode(['aps' => ['alert' => ['title' => (string) $msg['title'], ...$house, 'body' => $body], 'badge' => $badge, 'sound' => 'default'], 'url' => $url],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $body = (string) $msg['body'];
    $url = (string) $msg['url'];
    $json = $enc($body, $url);
    if (strlen($json) > APNS_MAX_BYTES) {
        $url = absolute_url('/');
        $json = $enc($body, $url);
    }
    while (strlen($json) > APNS_MAX_BYTES && $body !== '') {
        $body = mb_substr($body, 0, intdiv(mb_strlen($body), 2));
        $json = $enc($body === '' ? '' : $body . '…', $url);
    }
    return $json;
}
/** Umí curl na tomto serveru HTTP/2? Bez něj se s APNs spojit nejde. */
function apns_http2(): bool
{
    return function_exists('curl_version') && defined('CURL_HTTP_VERSION_2TLS') && defined('CURL_VERSION_HTTP2') && ((int) curl_version()['features'] & CURL_VERSION_HTTP2) !== 0;
}
/** Jeden požadavek na APNs: [stav, tělo odpovědi, chyba spojení]. Spojení zůstává otevřené pro další zařízení. */
function apns_post(string $url, array $headers, string $body): array
{
    if (isset($GLOBALS['APNS_FAKE'])) {
        return (array) $GLOBALS['APNS_FAKE']($url, $headers, $body);
    }
    if (!apns_http2()) {
        return [0, '', 'curl na serveru neumí HTTP/2, bez kterého Apple upozornění nepřijme – požádejte hosting o PHP s curl a podporou HTTP/2'];
    }
    static $ch = null;
    $ch ??= curl_init();
    curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS,
        CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3]);
    $res = curl_exec($ch);
    return $res === false ? [0, '', curl_error($ch)] : [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) $res, ''];
}
/**
 * Pošle zprávu ($msg z push_notify: title, body, url) do aplikací uživatelů. Vrací počet přijatých zpráv.
 * Zařízení, které Apple nezná, se smaže; přechodná chyba se jen započte. Chyba nastavení (klíč, topic) nebo
 * opakovaně nedostupná služba odesílání na minutu zastaví – zařízení za ni nemohou a stránka, která upozorňuje
 * jednotku po jednotce, by jinak čekala pokaždé znovu. Chyby jdou do error_log, bez tokenů.
 */
function apns_notify(array $userIds, array $msg, bool $force = false): int
{
    static $pausedUntil = 0;
    $ids = array_filter(array_map('intval', $userIds));
    if (!$ids || time() < $pausedUntil || !empty($GLOBALS['DEMO']) || !($cfg = apns_config())) {
        return 0;
    }
    $rows = apns_rows('SELECT d.* FROM apns_devices d JOIN users u ON u.id = d.user_id WHERE u.active = 1 AND d.user_id IN (' . implode(',', $ids) . ')' . ($force ? '' : ' AND u.push_notify = 1'));
    if (!$rows) {
        return 0;
    }
    try {
        $jwt = apns_jwt($cfg);
    } catch (SsoError $e) {
        error_log('SVJ web, upozornění pro iPhone (APNs): ' . $e->getMessage() . ' Zkontrolujte „key“ v sekci apns v storage/config.php.');
        return 0;
    }
    $headers = ['authorization: bearer ' . $jwt, 'apns-topic: ' . $cfg['topic'], 'apns-push-type: alert', 'apns-priority: 10', 'apns-expiration: ' . (time() + 86400), 'content-type: application/json'];
    $ok = $down = 0;
    $errors = $unknown = [];
    foreach ($rows as $d) {
        $badge = (int) $d['badge'] + 1;
        [$code, $res, $err] = apns_post($cfg['url'] . '/3/device/' . $d['token'], $headers, apns_payload($msg, $badge));
        if ($code === 200) {
            $ok++;
            $down = 0;
            q('UPDATE apns_devices SET last_ok = ?, badge = ?, fails = 0 WHERE token = ?', [date('Y-m-d H:i:s'), $badge, $d['token']]);
            continue;
        }
        $j = json_decode((string) $res, true);
        $reason = is_array($j) && is_string($j['reason'] ?? null) ? (string) preg_replace('/[^A-Za-z]/', '', $j['reason']) : '';
        if ($reason === 'BadDeviceToken') {
            $unknown[] = $d;
            continue;
        }
        if ($code === 410 || in_array($reason, ['Unregistered', 'ExpiredToken'], true)) {
            q('DELETE FROM apns_devices WHERE token = ?', [$d['token']]);
            continue;
        }
        $what = $code === 0 ? 'spojení s Apple se nepodařilo: ' . $err : 'Apple odpověděl ' . $code . ($reason !== '' ? ' ' . $reason : '');
        if ($code === 403 || in_array($reason, ['BadTopic', 'MissingTopic', 'TopicDisallowed', 'TooManyProviderTokenUpdates'], true)) {
            if ($reason === 'ExpiredProviderToken') {
                @unlink(ROOT_STORAGE . '/apns-jwt.json');
            }
            $errors[$what . ' – zkontrolujte key_id, team_id, key, topic a env v sekci apns v storage/config.php'] = true;
            $pausedUntil = time() + 60;
            break;
        }
        $errors[$what] = true;
        q('UPDATE apns_devices SET fails = fails + 1 WHERE token = ?', [$d['token']]);
        $down = $code === 0 ? $down + 1 : 0;
        if ($down >= 2) {
            $pausedUntil = time() + 60;
            break;
        }
    }
    // BadDeviceToken znamená neplatný token, ale i špatné env. Smaže se, jen když odesílání v domě prokazatelně funguje –
    // jinak by jedno špatné nastavení odhlásilo všechna zařízení.
    if ($unknown) {
        $works = $ok > 0 || apns_rows("SELECT 1 FROM apns_devices WHERE last_ok <> '' LIMIT 1");
        foreach ($unknown as $d) {
            $works ? q('DELETE FROM apns_devices WHERE token = ?', [$d['token']]) : q('UPDATE apns_devices SET fails = fails + 1 WHERE token = ?', [$d['token']]);
        }
        $errors['Apple nezná tokeny zařízení (BadDeviceToken), počet: ' . count($unknown) . ($works ? ' – smazány' : ' – ponechány; zkontrolujte env v sekci apns v storage/config.php')] = true;
    }
    foreach (array_keys($errors) as $e) {
        error_log('SVJ web, upozornění pro iPhone (APNs): ' . $e);
    }
    return $ok;
}

// ---------- Ochrana údajů ----------

/** Vloží větu o službě Apple za (nebo před) známé místo textu; když ho text nemá, přidá ji na konec. Jen když je APNs nastavené. */
function apns_privacy_insert(string $text, string $find, string $replace): string
{
    if (!apns_config() || str_contains($text, APNS_PRIVACY)) {
        return $text;
    }
    return str_contains($text, $find) ? str_replace($find, $replace, $text) : rtrim($text) . "\n\n## Upozornění v aplikaci pro iPhone\n" . APNS_PRIVACY . "\n";
}
/** Stránka Ochrana osobních údajů domu. */
function apns_privacy_house(string $text): string
{
    $end = "\nÚdaje se nepředávají nikomu dalšímu";
    return plan_has('push') ? apns_privacy_insert($text, $end, "\n- " . APNS_PRIVACY . $end) : $text;
}
/** Smlouva o zpracování osobních údajů, odstavec Další zpracovatelé. */
function apns_privacy_dpa(string $text): string
{
    $end = 'v zašifrované podobě, kterou nemohou přečíst.';
    return apns_privacy_insert($text, $end, $end . ' ' . APNS_PRIVACY);
}
