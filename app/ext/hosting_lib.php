<?php
declare(strict_types=1);

/*
 * Hlídání odstávek a výpadků hostingu. Web si sám čte veřejnou stránku hostingu „Odstávky a výpadky“
 * (jejich RSS bývá týdny pozadu – 12/2026 končilo 27. 10.), vybere záznamy, které se týkají našeho serveru,
 * a provozovateli pošle e-mail o každém novém. Záznamy ukazuje konzole (Servisní okno a verze, kokpit)
 * a veřejná stránka Stav služby; ohlášená odstávka našeho serveru se ten den ukáže pruhem na všech webech.
 *
 * Hosting ohlašuje odstávky obvykle až v den konání („dnes v noci“, bez přesného času), proto se stránka
 * čte přes den několikrát (plánovač /cron, nejvýš jednou za HOSTING_TTL) a pruh se ukazuje jen ten den a noc.
 * Nastavení v storage/config.php (nepovinné): 'hosting' => ['server' => 'Gonzales', 'status_url' => 'https://…'].
 * Texty z cizí stránky se ukládají zkrácené a vždy se vypisují přes e().
 */

const HOSTING_STATUS_URL = 'https://www.cesky-hosting.cz/odstavky-a-vypadky/';
const HOSTING_SERVER = 'Gonzales';
const HOSTING_TTL = 3600;          // jak často se stránka hostingu čte (s)
const HOSTING_RETRY = 900;         // po neúspěchu se další pokus odloží (s)
const HOSTING_KEEP_DAYS = 90;      // jak staré záznamy se ještě ukazují
const HOSTING_STALE = 2 * 86400;   // po této době bez úspěšného čtení je to závada hlídání

$GLOBALS['EXT_CRON'][] = 'hosting_cron';

/** Jméno našeho serveru a adresa stránky s odstávkami (config.php, jinak výchozí). */
function hosting_config(): array
{
    $c = (array) (app_config()['hosting'] ?? []);
    $server = trim((string) ($c['server'] ?? ''));
    $url = trim((string) ($c['status_url'] ?? ''));
    return [
        'server' => preg_match('~^[\p{L}0-9 ._-]{2,40}$~u', $server) ? $server : HOSTING_SERVER,
        'url' => preg_match('~^https://[a-z0-9.-]+(/[^\s"<>]*)?$~i', $url) ? $url : HOSTING_STATUS_URL,
    ];
}

/** Stáhne stránku hostingu. Vrací HTML, nebo null (bez spojení, chyba HTTP, příliš velká odpověď). */
function hosting_http(string $url): ?string
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_USERAGENT => 'spolecnyweb-provoz/1.0',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return is_string($body) && $code === 200 && strlen($body) < 2000000 ? $body : null;
}

/** Čistý text z kousku HTML (bez značek, entity převedené, mezery sjednocené). */
function hosting_text(string $html): string
{
    $t = html_entity_decode(strip_tags(preg_replace('~<(svg|script|style)\b.*?</\1>~is', ' ', $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('~[\s\x{00A0}]+~u', ' ', $t));
}

/**
 * Záznamy ze stránky hostingu, nejnovější první: ['id', 'date' (Y-m-d), 'title', 'text', 'kind' (vypadek|odstavka)].
 * Stránka má u každého záznamu <div id="ovČÍSLO" class="item …"> s nadpisem, datem „21. 12. 2026“, textem a druhem.
 */
function hosting_parse(string $html): array
{
    $parts = preg_split('~<div\s+id="ov(\d+)"~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $out = [];
    for ($i = 1; $i + 1 < count($parts); $i += 2) {
        $block = substr($parts[$i + 1], 0, 20000);
        if (!preg_match('~class="item-heading"[^>]*>(.*?)</h\d>~is', $block, $h)
            || !preg_match('~class="item-date"[^>]*>(.*?)</span>~is', $block, $d)
            || !preg_match('~(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})~', hosting_text($d[1]), $dm)
            || !checkdate((int) $dm[2], (int) $dm[1], (int) $dm[3])) {
            continue;
        }
        $text = preg_match('~class="item-desc"[^>]*>(.*?)</div>~is', $block, $t) ? hosting_text($t[1]) : '';
        $cat = preg_match('~class="item-category"[^>]*>(.*?)</div>~is', $block, $c) ? hosting_text($c[1]) : '';
        $title = hosting_text($h[1]);
        $out[] = ['id' => (int) $parts[$i], 'date' => sprintf('%04d-%02d-%02d', $dm[3], $dm[2], $dm[1]),
            'title' => mb_substr($title, 0, 120), 'text' => mb_substr($text, 0, 500) . (mb_strlen($text) > 500 ? '…' : ''),
            'kind' => preg_match('~výpad~iu', $cat . ' ' . $title) ? 'vypadek' : 'odstavka'];
    }
    usort($out, fn($a, $b) => $b['id'] <=> $a['id']);
    return $out;
}

/**
 * Týká se záznam našeho serveru? 'ours' = jmenuje ho; 'maybe' = mluví obecně o serverech sdíleného hostingu
 * (náš mezi ně patřit může, hosting je nevyjmenovává); '' = jiný server nebo služba.
 */
function hosting_relevance(array $item, string $server): string
{
    $hay = $item['title'] . ' ' . $item['text'];
    if (preg_match('~(?<![\p{L}0-9])' . preg_quote($server, '~') . '(?![\p{L}0-9])~iu', $hay)) {
        return 'ours';
    }
    return preg_match('~sdílen\p{L}*\s+(web)?hosting|hostingových\s+serverech|všech\s+(web)?serverech~iu', $hay) ? 'maybe' : '';
}

/** Přečte stránku hostingu, uloží záznamy pro náš server a o nových pošle e-mail. $http je pro testy. Vrací true při úspěchu. */
function hosting_refresh(?array $config = null, ?callable $http = null, ?int $now = null): bool
{
    $config ??= hosting_config();
    $now ??= time();
    pset_save('hosting_tried', (string) $now);
    $body = $http ? $http($config['url']) : hosting_http($config['url']);
    $all = $body === null ? [] : hosting_parse((string) $body);
    if (!$all) {
        pset_save('hosting_error', $body === null ? 'Stránka hostingu neodpověděla.' : 'Na stránce hostingu se nepodařilo najít žádný záznam (změnila se?).');
        return false;
    }
    $since = date('Y-m-d', $now - HOSTING_KEEP_DAYS * 86400);
    $items = [];
    foreach ($all as $it) {
        $rel = hosting_relevance($it, $config['server']);
        if ($rel !== '' && $it['date'] >= $since) {
            $items[] = $it + ['rel' => $rel];
        }
    }
    $items = array_slice($items, 0, 20);
    // První čtení jen zapíše, kde jsme – e-mail jde až o záznamech, které přibudou potom.
    $seenRaw = pset('hosting_seen');
    $maxId = max(array_column($all, 'id'));
    if ($seenRaw !== '') {
        $new = array_values(array_filter($items, fn($it) => $it['id'] > (int) $seenRaw));
        if ($new) {
            hosting_notify($new, $config);
        }
    }
    pset_save('hosting_seen', (string) max($maxId, (int) $seenRaw));
    pset_save('hosting_data', (string) json_encode(['at' => $now, 'server' => $config['server'], 'items' => $items], JSON_UNESCAPED_UNICODE));
    pset_save('hosting_error', '');
    return true;
}

/** Adresa záznamu na stránce hostingu (kotva #ovČÍSLO). */
function hosting_item_url(array $item, ?array $config = null): string
{
    $config ??= hosting_config();
    return $config['url'] . '#ov' . (int) $item['id'];
}

/** Popisek druhu a míry jistoty pro výpis. */
function hosting_label(array $item): string
{
    return ($item['kind'] === 'vypadek' ? 'výpadek' : 'odstávka') . (($item['rel'] ?? '') === 'maybe' ? ' (může se týkat i našeho serveru)' : '');
}

/** E-mail provozovateli o nových záznamech hostingu. */
function hosting_notify(array $new, array $config): bool
{
    $to = function_exists('pset') ? pset('contact_email') : '';
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !function_exists('platform_mail')) {
        return false;
    }
    $lines = [];
    foreach ($new as $it) {
        $lines[] = cz_date($it['date']) . ' – ' . $it['title'] . ' [' . hosting_label($it) . "]\n" . $it['text'] . "\n" . hosting_item_url($it, $config);
    }
    $out = array_filter($new, fn($it) => $it['kind'] === 'vypadek');
    $subject = ($out ? 'Hosting hlásí výpadek' : 'Hosting ohlásil odstávku') . ': ' . $new[0]['title'] . (count($new) > 1 ? ' (+' . (count($new) - 1) . ')' : '');
    return platform_mail($to, $subject, "Hosting zveřejnil na stránce Odstávky a výpadky záznam, který se týká našeho serveru " . $config['server'] . ":\n\n"
        . implode("\n\n", $lines)
        . "\n\nOdstávku serveru ukazuje web ten den pruhem na všech stránkách a na stránce Stav služby. V nezávislém měření dostupnosti se odstávka započítá jako výpadek.");
}

/** Uložené záznamy: ['at', 'server', 'items'], nebo null (ještě se nečetlo). */
function hosting_data(): ?array
{
    $d = function_exists('pset') ? json_decode(pset('hosting_data'), true) : null;
    return is_array($d) && is_array($d['items'] ?? null) ? ['at' => (int) ($d['at'] ?? 0), 'server' => (string) ($d['server'] ?? ''), 'items' => $d['items']] : null;
}

/** Záznamy, podle potřeby obnovené (nejvýš jednou za HOSTING_TTL, po neúspěchu za HOSTING_RETRY). Pro plánovač a konzoli. */
function hosting_current(?array $config = null, ?callable $http = null, ?int $now = null): ?array
{
    $now ??= time();
    $d = hosting_data();
    if ((!$d || $d['at'] < $now - HOSTING_TTL) && (int) pset('hosting_tried') < $now - HOSTING_RETRY) {
        try {
            hosting_refresh($config, $http, $now);
        } catch (Throwable $e) {
            error_log('SVJ web, hlídání hostingu: ' . $e->getMessage());
        }
        $d = hosting_data();
    }
    return $d;
}

/** Řádek do výpisu plánovače (/cron). */
function hosting_cron(): string
{
    if (!function_exists('platform_enabled') || !platform_enabled()) {
        return '';
    }
    $d = hosting_current();
    $err = pset('hosting_error');
    return 'Hlídání hostingu: ' . ($err !== '' ? $err : ($d ? count($d['items']) . ' záznamů pro náš server za ' . HOSTING_KEEP_DAYS . ' dní' : 'zatím nenačteno')) . "\n";
}

/**
 * Odstávka našeho serveru ohlášená na dnešek (hosting píše „dnes v noci“ – platí do 6. hodiny ráno dalšího dne).
 * Jen záznamy, které náš server jmenují; výpadky (už proběhly) se sem nepočítají.
 */
function hosting_planned_now(?int $now = null): ?array
{
    $d = hosting_data();
    if (!$d) {
        return null;
    }
    $now ??= time();
    $today = date('Y-m-d', $now);
    $yesterday = date('Y-m-d', $now - 86400);
    foreach ($d['items'] as $it) {
        if (($it['rel'] ?? '') === 'ours' && ($it['kind'] ?? '') === 'odstavka'
            && ($it['date'] === $today || ($it['date'] === $yesterday && (int) date('G', $now) < 6))) {
            return $it;
        }
    }
    return null;
}

/** Pruh na všech webech v den ohlášené odstávky našeho serveru (HTML), nebo ''. */
function hosting_bar(?int $now = null): string
{
    if (!function_exists('pset') || !function_exists('platform_enabled') || !platform_enabled()) {
        return '';
    }
    $it = hosting_planned_now($now);
    return $it ? '<div class="maint-bar" role="status"><strong>Odstávka serveru u hostingu ' . e(cz_date($it['date']))
        . ':</strong> web může být dnes večer nebo v noci několik minut nedostupný.</div>' : '';
}

/** Stav hlídání pro kokpit konzole: [stav (on|bad|off), věta]. */
function hosting_watch_state(?int $now = null): array
{
    $now ??= time();
    $d = hosting_data();
    $err = pset('hosting_error');
    if (!$d) {
        return [$err !== '' ? 'bad' : 'off', $err !== '' ? $err : 'stránka hostingu se zatím nečetla (čte ji plánovač denních úloh)'];
    }
    if ($d['at'] < $now - HOSTING_STALE) {
        return ['bad', 'stránku hostingu se nedaří přečíst od ' . cz_date(date('Y-m-d', $d['at'])) . ($err !== '' ? ' – ' . mb_strtolower(mb_substr($err, 0, 1)) . mb_substr($err, 1) : '')];
    }
    $plan = hosting_planned_now($now);
    if ($plan) {
        return ['bad', 'na dnešek ohlášená odstávka serveru: ' . $plan['title']];
    }
    $last = $d['items'][0] ?? null;
    $recent = $last && $last['kind'] === 'vypadek' && ($last['rel'] ?? '') === 'ours' && $last['date'] >= date('Y-m-d', $now - 86400);
    return [$recent ? 'bad' : 'on', $last ? 'poslední záznam ' . cz_date($last['date']) . ': ' . $last['title'] : 'za ' . HOSTING_KEEP_DAYS . ' dní žádný záznam pro náš server'];
}
