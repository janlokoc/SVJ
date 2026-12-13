<?php
declare(strict_types=1);

/*
 * Webhooky webu domu (návrh 45, 12/2026): web sám zavolá adresu dodavatele nebo automatizace (n8n, Make, vlastní program),
 * když se v domě něco stane – nová aktualita, dokument, termín, závada, změna závady, zahájené nebo ukončené hlasování.
 *
 * Jak to funguje:
 * - Web si pamatuje, co už ohlásil (poslední čísla záznamů v nastavení), a nové záznamy zařadí do fronty (hook_collect).
 *   Nezáleží na tom, kudy záznam vznikl (administrace, API, e-mail, naplánované odeslání) – do kódu těch míst se nesahá.
 * - Fronta se doručuje po vyřízení požadavku, který něco změnil, a z plánovače hostingu (EXT_CRON probudí domy s webhooky).
 * - Zpráva je „tenká“: druh události, číslo a název záznamu a adresa; žádná jména ani kontakty obyvatel. Podrobnosti si
 *   příjemce přečte přes API se svým klíčem.
 * - Podpis: hlavička X-SpolecnyWeb-Signature = sha256=HMAC(tajemství, "<čas>.<tělo>"), čas v X-SpolecnyWeb-Timestamp.
 * - Neúspěch se opakuje (HOOK_BACKOFF); po HOOK_DISABLE_AFTER neúspěších v řadě se webhook vypne a správci dostanou e-mail.
 * - Adresa musí být https na veřejné adrese (ne vnitřní síť, ne IP serveru hostingu); přesměrování se nenásledují.
 *
 * Testy: $GLOBALS['HOOK_FAKE'] = fn(string $url, string $body, array $headers): array [stav, chyba] a
 * $GLOBALS['HOOK_DNS'] = fn(string $host): array IP adres – nic nevolá síť.
 */

const HOOK_EVENTS = [
    'post.published' => 'Nová aktualita',
    'document.added' => 'Nový dokument domu (ne dokumenty jednotek)',
    'event.created' => 'Nový termín v kalendáři',
    'ticket.created' => 'Nová závada nebo požadavek (bez jména obyvatele)',
    'ticket.updated' => 'Změna stavu závady',
    'poll.opened' => 'Zahájené hlasování',
    'poll.closed' => 'Ukončené hlasování (výsledky jsou v API)',
];
/** Odstupy mezi pokusy o doručení (sekundy); po posledním se zpráva označí jako nedoručená. */
const HOOK_BACKOFF = [60, 300, 1800, 7200, 43200];
const HOOK_DISABLE_AFTER = 30;
const HOOK_MAX = 10;
const HOOK_TIMEOUT = 5;
const HOOK_KEEP_DAYS = 30;

$GLOBALS['EXT_CRON'][] = 'hook_cron';

function hook_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $have = $mysql ? array_map('strval', $pdo->query("SHOW TABLES LIKE 'api_hook%'")->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'api_hook%'")->fetchAll(PDO::FETCH_COLUMN));
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    if (!in_array('api_hooks', $have, true)) {
        $pdo->exec("CREATE TABLE api_hooks ($id, name {$s(100)}, url {$s(500)}, secret {$s(80)}, events {$s(300)}, active $int, fails $int, created_by $int, created_at {$s(19)}, last_at {$s(19)}, last_status $int, last_error {$s(200)})$end");
    }
    if (!in_array('api_hook_queue', $have, true)) {
        // status: pending (čeká), sending (právě se doručuje), done, failed. ref = „post:12“ – stejná událost se webhooku nezařadí dvakrát.
        $pdo->exec("CREATE TABLE api_hook_queue ($id, hook_id $int, event {$s(40)}, ref {$s(60)}, payload " . ($mysql ? 'TEXT' : "TEXT NOT NULL DEFAULT ''") . ", status {$s(10)}, attempts $int, next_at {$s(19)}, created_at {$s(19)}, done_at {$s(19)}, http $int, error {$s(200)})$end");
        $pdo->exec('CREATE UNIQUE INDEX api_hook_queue_ref ON api_hook_queue (hook_id, event, ref)');
        $pdo->exec('CREATE INDEX api_hook_queue_next ON api_hook_queue (status, next_at)');
    }
}

function hook_setting(string $key, string $value): void
{
    q('DELETE FROM settings WHERE `key` = ?', [$key]);
    if ($value !== '') {
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$key, $value]);
    }
    setting('__reset');
}

/** Má dům aspoň jeden zapnutý webhook? (levná kontrola z nastavení – tabulky se kvůli ní nezakládají) */
function hook_any(): bool
{
    return setting('api_hooks_on') === '1';
}
function hook_refresh_flag(): void
{
    hook_setting('api_hooks_on', (int) val('SELECT COUNT(*) FROM api_hooks WHERE active = 1') > 0 ? '1' : '');
    hook_marker(hook_any());
}

// ---------- Adresa příjemce ----------

/**
 * Zkušební příjemce pro ověřovací běh nápovědy (tools/napoveda/overit.js): config.php 'webhook_test' => ['host' => 'jméno',
 * 'connect' => '127.0.0.1:port']. Jen místní smyčka – jinam tudy volat nejde, ani kdyby byl config.php nastavený chybně.
 */
function hook_test_target(string $host): ?string
{
    $t = function_exists('app_config') ? (app_config()['webhook_test'] ?? null) : null;
    return is_array($t) && $host !== '' && ($t['host'] ?? '') === $host && preg_match('/^127\.0\.0\.1:\d{2,5}$/', (string) ($t['connect'] ?? '')) ? (string) $t['connect'] : null;
}
/** IP adresy hostitele (v testech $GLOBALS['HOOK_DNS']). */
function hook_dns(string $host): array
{
    if (isset($GLOBALS['HOOK_DNS'])) {
        return (array) $GLOBALS['HOOK_DNS']($host);
    }
    if (hook_test_target($host) !== null) {
        return ['93.184.216.34'];
    }
    return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
}
/**
 * Zkontroluje adresu webhooku. Vrací [null, IP pro připojení], nebo [text chyby, ''].
 * Jen https na výchozím portu, bez jména a hesla v adrese, hostitel s veřejnou IPv4 adresou (jediná neveřejná stačí k odmítnutí).
 */
function hook_url_check(string $url): array
{
    $url = trim($url);
    if (strlen($url) > 500 || !preg_match('~^https://~i', $url) || preg_match('/[\x00-\x20]/', $url)) {
        return ['Adresa musí začínat https:// a nesmí obsahovat mezery (nejvýš 500 znaků).', ''];
    }
    $p = parse_url($url);
    $host = strtolower((string) ($p['host'] ?? ''));
    if (!$p || $host === '' || isset($p['user']) || isset($p['pass'])) {
        return ['Adresa není platná (bez jména a hesla v adrese).', ''];
    }
    if (isset($p['port']) && (int) $p['port'] !== 443) {
        return ['Adresa smí používat jen výchozí port https (443).', ''];
    }
    if (!preg_match('/^[a-z0-9]([a-z0-9\-\.]*[a-z0-9])?$/', $host) || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
        return ['Adresa musí vést na doménové jméno (ne na číselnou IP adresu).', ''];
    }
    $ips = hook_dns($host);
    if (!$ips) {
        return ['Hostitele „' . $host . '“ se nepodařilo najít v DNS.', ''];
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['Adresa vede do vnitřní nebo vyhrazené sítě – webhook smí volat jen veřejné adresy.', ''];
        }
    }
    return [null, (string) $ips[0]];
}

// ---------- Správa ----------

/** Založí webhook; vrací [id, tajemství pro ověření podpisu – zobrazí se jen jednou], nebo text chyby. */
function hook_create(string $name, string $url, array $events, int $userId): array|string
{
    hook_ready();
    $events = array_values(array_intersect(array_keys(HOOK_EVENTS), array_map('strval', $events)));
    if (!$events) {
        return 'Vyberte aspoň jednu událost.';
    }
    [$err] = hook_url_check($url);
    if ($err !== null) {
        return $err;
    }
    if ((int) val('SELECT COUNT(*) FROM api_hooks') >= HOOK_MAX) {
        return 'Dům může mít nejvýš ' . HOOK_MAX . ' webhooků. Nepoužívaný nejdřív smažte.';
    }
    $name = mb_substr(trim($name), 0, 100) ?: (string) parse_url($url, PHP_URL_HOST);
    $secret = 'whsec_' . bin2hex(random_bytes(24));
    hook_any() ? hook_collect() : hook_baseline(true);   // nový webhook nedostane starší záznamy
    q('INSERT INTO api_hooks (name, url, secret, events, active, created_by, created_at) VALUES (?,?,?,?,1,?,?)', [$name, trim($url), $secret, implode(' ', $events), $userId, date('Y-m-d H:i:s')]);
    $id = (int) db()->lastInsertId();
    hook_refresh_flag();
    audit('api_hook_create', 'Webhook „' . $name . '“ → ' . parse_url($url, PHP_URL_HOST) . ' · ' . implode(', ', $events));
    return [$id, $secret];
}
function hook_delete(int $id): bool
{
    hook_ready();
    $h = one('SELECT * FROM api_hooks WHERE id = ?', [$id]);
    if (!$h) {
        return false;
    }
    q('DELETE FROM api_hook_queue WHERE hook_id = ?', [$id]);
    q('DELETE FROM api_hooks WHERE id = ?', [$id]);
    hook_refresh_flag();
    audit('api_hook_delete', 'Smazán webhook „' . $h['name'] . '“');
    return true;
}
/** Zapne nebo vypne webhook; zapnutí vynuluje počítadlo neúspěchů a starší záznamy nedoručuje. */
function hook_toggle(int $id, bool $on): bool
{
    hook_ready();
    if (!one('SELECT id FROM api_hooks WHERE id = ?', [$id])) {
        return false;
    }
    if ($on) {
        hook_any() ? hook_collect() : hook_baseline(true);   // co vzniklo, když byl vypnutý, se mu nedoručuje
    }
    q('UPDATE api_hooks SET active = ?, fails = 0 WHERE id = ?', [$on ? 1 : 0, $id]);
    hook_refresh_flag();
    return true;
}
function hook_list(): array
{
    hook_ready();
    return all('SELECT h.*, (SELECT COUNT(*) FROM api_hook_queue q WHERE q.hook_id = h.id AND q.status IN (\'pending\', \'sending\')) AS waiting FROM api_hooks h ORDER BY h.id');
}
function hook_recent(int $limit = 20): array
{
    hook_ready();
    return all('SELECT q.*, h.name AS hook_name FROM api_hook_queue q LEFT JOIN api_hooks h ON h.id = q.hook_id ORDER BY q.id DESC LIMIT ' . max(1, min(100, $limit)));
}

// ---------- Co je nového (sběr událostí) ----------

/** Poslední ohlášená čísla záznamů: tabulka => id; seznamy ohlášených hlasování. */
function hook_cursors(): array
{
    $c = json_decode(setting('api_hooks_cursor'), true);
    return is_array($c) ? $c : [];
}
function hook_max(string $table): int
{
    try {
        return (int) val("SELECT COALESCE(MAX(id), 0) FROM $table");
    } catch (Throwable) {
        return 0;
    }
}
/** Nastaví výchozí stav „vše dosavadní je ohlášené“, pokud ještě není (první webhook domu). */
function hook_baseline(bool $force = false): void
{
    if (!$force && hook_cursors()) {
        return;
    }
    if (function_exists('ticket_ready')) {
        ticket_ready();
    }
    $now = date('Y-m-d H:i:s');
    hook_setting('api_hooks_cursor', (string) json_encode(['posts' => hook_max('posts'), 'documents' => hook_max('documents'), 'events' => hook_max('events'), 'tickets' => hook_max('tickets'),
        'ticket_log' => hook_max('ticket_log'),
        'polls_opened' => array_map('intval', array_column(all('SELECT id FROM polls WHERE published = 1 AND opens_at <= ?', [$now]), 'id')),
        'polls_closed' => array_map('intval', array_column(all('SELECT id FROM polls WHERE published = 1 AND closes_at <= ?', [$now]), 'id'))]));
}
/** Zařadí událost všem zapnutým webhookům, které ji odebírají. Vrací počet zařazených zpráv. */
function hook_emit(string $event, string $ref, array $data, ?int $onlyHook = null): int
{
    hook_ready();
    $n = 0;
    $now = date('Y-m-d H:i:s');
    foreach (all('SELECT * FROM api_hooks WHERE active = 1' . ($onlyHook ? ' AND id = ' . (int) $onlyHook : '')) as $h) {
        if ($event !== 'ping' && !in_array($event, explode(' ', (string) $h['events']), true)) {
            continue;
        }
        $payload = (string) json_encode(['id' => 'evt_' . bin2hex(random_bytes(12)), 'event' => $event, 'created_at' => date('c'), 'house' => ['name' => site('name'), 'url' => absolute_url('/')], 'data' => $data],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            q('INSERT INTO api_hook_queue (hook_id, event, ref, payload, status, attempts, next_at, created_at) VALUES (?,?,?,?,?,0,?,?)', [(int) $h['id'], $event, $ref, $payload, 'pending', $now, $now]);
            $n++;
        } catch (Throwable) {
            // stejná událost už ve frontě je (souběžný sběr) – nic se nezdvojí
        }
    }
    return $n;
}
/** Najde záznamy vzniklé od minulého sběru a zařadí je do fronty. Vrací počet zařazených zpráv. */
function hook_collect(): int
{
    if (!hook_any()) {
        return 0;
    }
    hook_ready();
    $c = hook_cursors();
    if (!$c) {
        hook_baseline(true);
        return 0;
    }
    if (function_exists('ticket_ready')) {
        ticket_ready();
    }
    $n = 0;
    $after = fn(string $t, string $where = '') => all("SELECT * FROM $t WHERE id > ?" . ($where !== '' ? " AND $where" : '') . ' ORDER BY id LIMIT 200', [(int) ($c[$t] ?? 0)]);
    foreach ($after('posts') as $p) {
        $n += hook_emit('post.published', 'post:' . $p['id'], ['id' => (int) $p['id'], 'title' => (string) $p['title'], 'visibility' => (string) $p['visibility'], 'published_at' => (string) $p['published_at'],
            'url' => absolute_url('/aktuality/' . $p['id'])]);
        $c['posts'] = (int) $p['id'];
    }
    foreach ($after('documents') as $d) {
        if (($d['unit_id'] ?? null) === null) {   // dokumenty jednotek se neohlašují
            $n += hook_emit('document.added', 'document:' . $d['id'], ['id' => (int) $d['id'], 'title' => (string) $d['title'], 'category' => (string) $d['category'], 'visibility' => (string) $d['visibility'],
                'date' => (string) ($d['doc_date'] ?? ''), 'url' => absolute_url('/soubor/' . $d['id'])]);
        }
        $c['documents'] = (int) $d['id'];
    }
    foreach ($after('events') as $e) {
        $n += hook_emit('event.created', 'event:' . $e['id'], ['id' => (int) $e['id'], 'title' => (string) $e['title'], 'date' => (string) $e['event_date'], 'time' => (string) ($e['event_time'] ?? ''), 'place' => (string) ($e['place'] ?? '')]);
        $c['events'] = (int) $e['id'];
    }
    $ticket = fn(array $t) => ['id' => (int) $t['id'], 'subject' => (string) $t['subject'], 'location' => (string) ($t['location'] ?? ''), 'status' => (string) $t['status'],
        'status_label' => defined('TICKET_STATUS') ? (TICKET_STATUS[$t['status']] ?? (string) $t['status']) : (string) $t['status'], 'due' => (string) ($t['due_date'] ?? ''), 'created_at' => (string) $t['created_at']];
    foreach ($after('tickets') as $t) {
        $n += hook_emit('ticket.created', 'ticket:' . $t['id'], $ticket($t));
        $c['tickets'] = (int) $t['id'];
    }
    foreach ($after('ticket_log', "kind = 'status'") as $l) {
        if ($t = one('SELECT * FROM tickets WHERE id = ?', [(int) $l['ticket_id']])) {
            $n += hook_emit('ticket.updated', 'ticketlog:' . $l['id'], $ticket($t) + ['changed_at' => (string) $l['at']]);
        }
    }
    $c['ticket_log'] = max((int) ($c['ticket_log'] ?? 0), hook_max('ticket_log'));
    $now = date('Y-m-d H:i:s');
    foreach (['polls_opened' => ['poll.opened', 'opens_at'], 'polls_closed' => ['poll.closed', 'closes_at']] as $key => [$event, $col]) {
        $seen = array_map('intval', (array) ($c[$key] ?? []));
        foreach (all("SELECT * FROM polls WHERE published = 1 AND $col <= ? ORDER BY id", [$now]) as $p) {
            if (!in_array((int) $p['id'], $seen, true)) {
                $n += hook_emit($event, $event . ':' . $p['id'], ['id' => (int) $p['id'], 'title' => (string) $p['title'], 'opens_at' => (string) $p['opens_at'], 'closes_at' => (string) $p['closes_at']]);
                $seen[] = (int) $p['id'];
            }
        }
        $c[$key] = array_slice($seen, -500);
    }
    hook_setting('api_hooks_cursor', (string) json_encode($c));
    return $n;
}

// ---------- Doručení ----------

/** Podpis zprávy: sha256=HMAC-SHA256(tajemství, "<čas>.<tělo>"). */
function hook_signature(string $secret, int $ts, string $body): string
{
    return 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
}
/** Odešle zprávu; vrací [stavový kód HTTP (0 = nespojeno), text chyby]. */
function hook_http(string $url, string $body, array $headers): array
{
    if (isset($GLOBALS['HOOK_FAKE'])) {
        return (array) $GLOBALS['HOOK_FAKE']($url, $body, $headers);
    }
    [$err, $ip] = hook_url_check($url);   // znovu při každém doručení – DNS se mohlo změnit
    if ($err !== null) {
        return [0, $err];
    }
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (($local = hook_test_target(strtolower($host))) !== null) {   // ověřovací běh nápovědy: místní příjemce
        $ch = curl_init('http://' . $local . (parse_url($url, PHP_URL_PATH) ?: '/'));
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => array_merge($headers, ['Host: ' . $host]), CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => HOOK_TIMEOUT, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$code, $code ? '' : 'spojení se nezdařilo'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => false,
        CURLOPT_TIMEOUT => HOOK_TIMEOUT, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_RESOLVE => [$host . ':443:' . $ip], CURLOPT_USERAGENT => 'SpolecnyWEB-Webhook/1.0', CURLOPT_MAXFILESIZE => 65536]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $e = curl_errno($ch) ? 'spojení se nezdařilo (' . curl_errno($ch) . ')' : '';
    curl_close($ch);
    return [$code, $e];
}
/** Doručí jednu zprávu z fronty (už zabranou). Vrací true při úspěchu. */
function hook_deliver(array $m, array $h): bool
{
    $ts = time();
    [$code, $err] = hook_http((string) $h['url'], (string) $m['payload'], ['Content-Type: application/json; charset=utf-8', 'X-SpolecnyWeb-Event: ' . $m['event'], 'X-SpolecnyWeb-Delivery: ' . $m['id'],
        'X-SpolecnyWeb-Timestamp: ' . $ts, 'X-SpolecnyWeb-Signature: ' . hook_signature((string) $h['secret'], $ts, (string) $m['payload'])]);
    $ok = $code >= 200 && $code < 300;
    $now = date('Y-m-d H:i:s');
    $error = $ok ? '' : mb_substr($err !== '' ? $err : 'příjemce odpověděl ' . $code, 0, 200);
    if ($ok) {
        q("UPDATE api_hook_queue SET status = 'done', done_at = ?, http = ?, error = '', attempts = attempts + 1 WHERE id = ?", [$now, $code, $m['id']]);
        q("UPDATE api_hooks SET fails = 0, last_at = ?, last_status = ?, last_error = '' WHERE id = ?", [$now, $code, $h['id']]);
        return true;
    }
    $attempt = (int) $m['attempts'] + 1;
    $wait = HOOK_BACKOFF[$attempt - 1] ?? null;
    q('UPDATE api_hook_queue SET status = ?, attempts = ?, next_at = ?, http = ?, error = ?, done_at = ? WHERE id = ?',
        [$wait === null ? 'failed' : 'pending', $attempt, $wait === null ? $now : date('Y-m-d H:i:s', time() + $wait), $code, $error, $wait === null ? $now : '', $m['id']]);
    q('UPDATE api_hooks SET fails = fails + 1, last_at = ?, last_status = ?, last_error = ? WHERE id = ?', [$now, $code, $error, $h['id']]);
    if ((int) $h['fails'] + 1 >= HOOK_DISABLE_AFTER) {
        q('UPDATE api_hooks SET active = 0 WHERE id = ?', [$h['id']]);
        q("UPDATE api_hook_queue SET status = 'failed', done_at = ?, error = ? WHERE hook_id = ? AND status = 'pending'", [$now, 'webhook je vypnutý', $h['id']]);
        hook_refresh_flag();
        audit('api_hook_off', 'Webhook „' . $h['name'] . '“ vypnut po ' . HOOK_DISABLE_AFTER . ' neúspěšných doručeních v řadě');
        foreach (array_column(all("SELECT email FROM users WHERE role = 'admin' AND active = 1"), 'email') as $to) {
            send_mail($to, 'Webhook je vypnutý – ' . site('name'), "Dobrý den,\n\nwebhook „" . $h['name'] . "“ se " . HOOK_DISABLE_AFTER . "× po sobě nepodařilo doručit (naposledy: $error), proto jsme ho vypnuli.\n"
                . "Zkontrolujte adresu příjemce a webhook znovu zapněte v Administrace → API a napojení:\n" . absolute_url('/admin/api#webhooky') . "\n");
        }
    }
    return false;
}
/**
 * Sebere nové události a doručí čekající zprávy. $budget = kolik sekund smí běh trvat. Vrací [doručeno, neúspěšných].
 */
function hook_run(float $budget = 8.0): array
{
    hook_ready();
    hook_collect();
    $start = microtime(true);
    $now = date('Y-m-d H:i:s');
    // Zpráva, která zůstala „odesílaná“ déle než 5 minut (přerušený běh), se vrátí do fronty.
    q("UPDATE api_hook_queue SET status = 'pending' WHERE status = 'sending' AND next_at < ?", [date('Y-m-d H:i:s', time() - 300)]);
    $hooks = array_column(all('SELECT * FROM api_hooks'), null, 'id');
    $sent = $bad = 0;
    foreach (all("SELECT * FROM api_hook_queue WHERE status = 'pending' AND next_at <= ? ORDER BY id LIMIT 50", [$now]) as $m) {
        if (microtime(true) - $start > $budget) {
            break;
        }
        $h = $hooks[(int) $m['hook_id']] ?? null;
        if (!$h || !(int) $h['active']) {
            q("UPDATE api_hook_queue SET status = 'failed', done_at = ?, error = ? WHERE id = ?", [$now, 'webhook je vypnutý nebo smazaný', $m['id']]);
            continue;
        }
        // Zabrat zprávu: souběžný běh ji nedoručí podruhé.
        if (q("UPDATE api_hook_queue SET status = 'sending', next_at = ? WHERE id = ? AND status = 'pending'", [$now, $m['id']])->rowCount() !== 1) {
            continue;
        }
        if (hook_deliver($m, $h)) {
            $sent++;
        } else {
            $bad++;
            $hooks[(int) $h['id']]['fails'] = (int) $h['fails'] + 1;
            if ($hooks[(int) $h['id']]['fails'] >= HOOK_DISABLE_AFTER) {
                $hooks[(int) $h['id']]['active'] = 0;
            }
        }
    }
    q("DELETE FROM api_hook_queue WHERE status IN ('done', 'failed') AND created_at < ?", [date('Y-m-d H:i:s', strtotime('-' . HOOK_KEEP_DAYS . ' days'))]);
    return [$sent, $bad];
}

// ---------- Plánovač ----------

function hook_marker_file(?string $tenant = null): string
{
    $tenant ??= defined('TENANT') ? TENANT : '';
    return ROOT_STORAGE . '/hooks-on/' . ($tenant !== '' ? preg_replace('/[^a-z0-9\-]/', '', $tenant) : '_');
}
/** Značka „tento dům má webhooky“ pro plánovač platformy. */
function hook_marker(bool $on): void
{
    $file = hook_marker_file();
    if ($on) {
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        @file_put_contents($file, '1');
    } elseif (is_file($file)) {
        @unlink($file);
    }
}
/** Z plánovače hostingu: u samostatného webu doručí hned, na platformě probudí domy s webhooky (návštěva frontu doručí). */
function hook_cron(): string
{
    if (!(function_exists('platform_enabled') && platform_enabled())) {
        if (!hook_any()) {
            return '';
        }
        [$sent, $bad] = hook_run(20.0);
        return "Webhooky: doručeno $sent" . ($bad ? ", neúspěšných $bad" : '') . "\n";
    }
    $woke = 0;
    foreach (glob(ROOT_STORAGE . '/hooks-on/*') ?: [] as $file) {
        $t = tenant_row(basename($file));
        if (!$t || empty($t['active'])) {
            @unlink($file);
            continue;
        }
        $ch = curl_init(tenant_url($t, '/webhooky-beh'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'spolecnyweb-cron/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        curl_exec($ch);
        $woke += curl_getinfo($ch, CURLINFO_RESPONSE_CODE) > 0 ? 1 : 0;
        curl_close($ch);
    }
    return $woke ? "Webhooky: probuzeno webů $woke\n" : '';
}
/** Smí teď běh proběhnout? Nejvýš jednou za $gap sekund na dům (adresu /webhooky-beh může otevřít kdokoli). */
function hook_run_due(int $gap = 20): bool
{
    $last = (int) setting('api_hooks_ran');
    if (time() - $last < $gap) {
        return false;
    }
    hook_setting('api_hooks_ran', (string) time());
    return true;
}
