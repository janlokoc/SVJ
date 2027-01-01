<?php
declare(strict_types=1);

// Vestavěný vývojový server PHP: statické soubory vzhledu servíruj přímo.
if (PHP_SAPI === 'cli-server') {
    $p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (str_starts_with($p, '/assets/') && !str_contains($p, '..') && is_file(__DIR__ . $p)) {
        return false;
    }
}

// Měření fází požadavku (jen zkušební prostředí): hlavička Server-Timing – kde web tráví čas, viditelné v nástrojích prohlížeče.
$GLOBALS['TIMING'] = [['start', $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)]];
$tmark = function (string $name): void { $GLOBALS['TIMING'][] = [$name, microtime(true)]; };
require __DIR__ . '/app/lib.php';
$tmark('lib');
require __DIR__ . '/app/slowlog_lib.php';
if (PHP_SAPI !== 'cli') {
    slow_log_register();   // pomalé požadavky (přes 3 s) do storage/slow.log – i v produkci, bez osobních údajů
}
header_register_callback(function () use ($tmark) {
    // Stažený soubor stránku neopustí: krátká cookie dá prohlížeči vědět, že animace čekání má zhasnout (assets/app.js, cekani).
    if (sends_attachment(headers_list())) {
        header('Set-Cookie: svj_stazeno=1; Max-Age=30; Path=/; SameSite=Lax', false);
    }
    if (is_staging()) {
        $tmark('send');
        $parts = [];
        foreach ($GLOBALS['TIMING'] as $i => [$name, $t]) {
            if ($i > 0) {
                $parts[] = $name . ';dur=' . round(($t - $GLOBALS['TIMING'][$i - 1][1]) * 1000, 1);
            }
        }
        $op = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $parts[] = 'opcache;desc=' . (is_array($op) && !empty($op['opcache_enabled']) ? 'on' : 'off');
        $parts[] = 'sapi;desc=' . PHP_SAPI;
        header('Server-Timing: ' . implode(', ', $parts));
    }
});
if (is_staging()) {
    // Celkový čas až po vykreslení (hlavička odchází dřív): komentář na konec HTML stránky.
    register_shutdown_function(function () {
        $ct = implode(' ', array_filter(headers_list(), fn($h) => stripos($h, 'Content-Type:') === 0));
        if ($ct === '' || stripos($ct, 'text/html') !== false) {
            echo "\n<!-- timing total=" . round((microtime(true) - $GLOBALS['TIMING'][0][1]) * 1000, 1) . 'ms peak=' . round(memory_get_peak_usage() / 1048576, 1) . 'MB'
                . (isset($GLOBALS['TIMING_RENDER']) ? ' ' . implode(' ', array_map(fn($k, $v) => $k . '=' . round($v * 1000, 1) . 'ms', array_keys($GLOBALS['TIMING_RENDER']), $GLOBALS['TIMING_RENDER'])) : '') . ' -->';
        }
    });
}

// Chyby se návštěvníkům nikdy nevypisují (prozradily by cesty a strukturu webu); zapisují se do protokolu serveru.
ini_set('display_errors', '0');
error_reporting(E_ALL);
set_exception_handler(function (Throwable $e) {
    error_log('SVJ web: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    report_auto($e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo server_error_page($e);
});

date_default_timezone_set('Europe/Prague');
mb_internal_encoding('UTF-8');

// Zkoušení přes Cloudflare Tunnel: požadavek přijde od programu cloudflared na tomtéž počítači (127.0.0.1).
// Skutečnou adresu návštěvníka a to, že přišel přes HTTPS, pošle Cloudflare v hlavičkách; jinému odesílateli se nevěří.
if (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
    if (filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
        $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    if (str_contains((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        $_SERVER['HTTPS'] = 'on';
    }
}
// Dočasná adresa tunelu je veřejná: vyhledávače ji nemají indexovat.
if (str_ends_with(strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''))), '.trycloudflare.com')) {
    header('X-Robots-Tag: noindex, nofollow');
}

$BASE = PHP_SAPI === 'cli-server' ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$PATH = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($BASE !== '' && str_starts_with($PATH, $BASE)) {
    $PATH = substr($PATH, strlen($BASE));
}
$PATH = '/' . trim($PATH, '/');
if ($PATH === '/index.php') {
    $PATH = '/';
}

// Provoz pro více SVJ: podle adresy v prohlížeči se určí, zda jde o konzoli platformy, nebo o web konkrétního společenství.
$IS_PLATFORM = false;
if (platform_enabled()) {
    $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    $onMain = $host === platform_domain() || $host === 'www.' . platform_domain();
    // www.doména → doména a http → https (jedna adresa pro vyhledávače; Google dřív viděl http:// i https:// jako dvě
    // kopie). Jen u adres pod doménou služby – vlastní domény domů certifikát mít nemusí.
    $isHttps = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $underService = $host === platform_domain() || str_ends_with($host, '.' . platform_domain());
    if ($underService && PHP_SAPI !== 'cli-server' && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
        && ($host === 'www.' . platform_domain() || !$isHttps)) {
        header('Location: https://' . ($host === 'www.' . platform_domain() ? platform_domain() : $host) . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    $tenantRow = null;
    // Weby jako složky hlavní domény (svj.cz/zahradni): první část adresy určí společenství a zbytek je adresa uvnitř jeho webu.
    if ($onMain && platform_paths() && preg_match('~^/([a-z0-9][a-z0-9-]{1,38})(/.*)?$~', $PATH, $pm) && !in_array($pm[1], PLATFORM_PATHS, true) && ($tenantRow = tenant_row($pm[1]))) {
        // Adresa bez lomítka na konci (svj.cz/zahradni) se sjednotí na svj.cz/zahradni/ – přihlašovací cookie platí pro cestu /zahradni/.
        if (($pm[2] ?? '') === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !str_ends_with((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH), '/')) {
            header('Location: ' . $BASE . '/' . $pm[1] . '/' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), true, 301);
            exit;
        }
        $GLOBALS['ASSET_BASE'] = $BASE;
        $GLOBALS['ASSET_BASE_SET'] = true;   // web je dostupný jako složka hlavní domény
        $BASE .= '/' . $pm[1];
        $PATH = '/' . trim($pm[2] ?? '', '/');
    }
    if ($onMain && !$tenantRow) {
        $IS_PLATFORM = true;
        boot_tenant('');
    } else {
        $tenantRow ??= tenant_by_host($host);
        if (!$tenantRow || !$tenantRow['active']) {
            http_response_code($tenantRow ? 503 : 404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Web není dostupný</title><p>'
                . ($tenantRow ? 'Tento web je dočasně pozastaven. Obraťte se prosím na výbor svého společenství.' : 'Na této adrese žádný web společenství není.') . '</p></html>';
            exit;
        }
        boot_tenant($tenantRow['slug']);
        $tmark('boot');
        // robots.txt webu domu hned, bez relace, databáze a stránky 404 (dřív šel přes celý web a vracel chybovou stránku).
        if ($PATH === '/robots.txt') {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=86400');
            echo tenant_robots_txt() . (!empty($tenantRow['demo']) && !is_staging() ? 'Sitemap: ' . tenant_url($tenantRow, '/sitemap.xml') . "\n" : '');
            exit;
        }
    }
} else {
    boot_tenant('');
}
app_android_note($_GET);   // web otevřený v aplikaci pro Android (?aplikace=android)
// Ověření aplikací pro Android a iPhone (/.well-known/…): před relací i všemi branami níže, na webu služby i na webech domů.
app_association_send((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $PATH);

// Návštěva webu služby ohlášená prohlížečem: jen součty, bez relace, cookies a formulářového tokenu (stránku ověřuje podpis).
if ($IS_PLATFORM && $PATH === '/navsteva' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        visit_beacon($_POST);
    } catch (Throwable $e) {
        error_log('SVJ web, návštěvnost: ' . $e->getMessage());
    }
    http_response_code(204);
    header('Cache-Control: no-store');
    exit;
}

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.gc_maxlifetime', (string) SESSION_LIMIT);
// Přihlášení se ukládají do složky daného společenství (ne do společné složky serveru): relace jednoho webu na jiném vůbec neexistuje.
$sessionDir = ($IS_PLATFORM ? ROOT_STORAGE . '/platform-sessions' : STORAGE_DIR . '/sessions');
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0700, true);
}
session_save_path($sessionDir);
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '100');
// Ve variantě se složkami sdílejí všechny weby jednu doménu, proto má každý vlastní název i cestu přihlašovací cookie.
session_name(!$IS_PLATFORM && !empty($GLOBALS['ASSET_BASE_SET']) ? 'svj_s_' . str_replace('-', '_', TENANT) : 'svj_session');
session_set_cookie_params(['lifetime' => 0, 'path' => $BASE . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
// Relace až když je potřeba (12/2026): vybrané veřejné stránky webu služby ji nepřihlášenému bez cookie nezakládají
// (session_lazy_ok, app/lib.php) – robot tak nezaloží soubor relace a stránka smí na pět minut do mezipaměti.
// Všude jinde, a kdykoli prohlížeč cookie relace poslal, vzniká relace hned jako dřív.
$GLOBALS['SESSION_OWNER'] = $IS_PLATFORM ? '#platform' : TENANT;
// Hlášení vstupu do ukázky smí dorazit až po přepnutí pohledu, kdy už jeho relace neplatí. Odpověď proto nikdy nenastaví cookie,
// jinak by prázdná relace přepsala tu novou a návštěvník by z průvodce vypadl.
if (!$IS_PLATFORM && $PATH === '/navsteva') {
    header_register_callback(fn() => header_remove('Set-Cookie'));
}
if (app_find_request($IS_PLATFORM, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $PATH)   // dotaz nativní aplikace: vždy bez relace a cookies
    || session_lazy_ok($IS_PLATFORM, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $PATH, isset($_COOKIE[session_name()]), (string) ($_SERVER['QUERY_STRING'] ?? ''))) {
    $_SESSION = [];
    $GLOBALS['SESSION_LAZY'] = true;
    ob_start();   // hlavičky (cookie relace, mezipaměť) se rozhodnou až po vykreslení stránky
    register_shutdown_function('session_lazy_finish');
} else {
    session_boot();
}
$tmark('session');

// Automatické odhlášení po delší nečinnosti a nejdéle po 12 hodinách – ne však vlastníka připojeného ke shromáždění online
// (do konce dne konání, hybrid_join): odhlášení uprostřed hlasování by ho vyřadilo z přítomných.
if (!$IS_PLATFORM && !empty($_SESSION['uid'])) {
    $inMeeting = (int) ($_SESSION['meeting_live'] ?? 0) >= time();
    if (!$inMeeting && (time() - ($_SESSION['seen'] ?? 0) > IDLE_LIMIT || time() - ($_SESSION['start'] ?? 0) > SESSION_LIMIT)) {
        audit('session_expired');
        $GLOBALS['EXPIRED_UID'] = (int) $_SESSION['uid'];   // odeslaný formulář se po přihlášení vrátí právě jemu (check_csrf)
        $GLOBALS['EXPIRED_APNS'] = (string) ($_SESSION['apns_token'] ?? '');   // klepnutí na Odhlásit až po vypršení (apns_logout)
        $_SESSION = [];
        session_regenerate_id(true);
        flash('Z bezpečnostních důvodů jsme Vás po delší nečinnosti odhlásili. Přihlaste se prosím znovu.', 'info');
    } else {
        $_SESSION['seen'] = time();
    }
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
if (is_staging()) {
    header('X-Robots-Tag: noindex, nofollow');
}
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'sha256-HZ4rB03Xrq48TXRrshZ0A/rzCbrI8O6Hcrjxi45i7Q8='; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('X-Permitted-Cross-Domain-Policies: none');
header_remove('X-Powered-By');
if ($https) {
    header('Strict-Transport-Security: max-age=31536000');
}
if (!empty($_SESSION['uid']) || !empty($_SESSION['pending'])) {
    // Stránky přihlášených se neukládají v prohlížeči ani po cestě – na sdíleném počítači je po odhlášení nejde vrátit tlačítkem Zpět.
    header('Cache-Control: no-store, private');
}

if (platform_enabled() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    platform_daily();   // připomenutí plateb, jednou denně
}
// Světlý / tmavý vzhled / podle zařízení – volba návštěvníka, platí pro celou službu.
// Platí i v konzoli platformy (/sprava/vzhled/…), kde se předpona /sprava odstraňuje až později.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('~^(/sprava)?/vzhled/(svetly|tmavy|system|klasicky|glassy|vanoce|bez-ozdob|snih-malo|snih-stredne|snih-hodne|svetla-zapnout|svetla-vypnout|barva-[a-z]{3,10})$~', $PATH, $tm)) {
    $festiveCookie = ['expires' => time() + 60 * 86400, 'path' => '/', 'secure' => ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Lax'];
    if (str_starts_with($tm[2], 'barva-')) {
        // Vlastní barva návštěvníka: jen jedna z LOOKS; „barva-domu“ (i neznámá) volbu smaže a web má zase barvu od výboru.
        $look = substr($tm[2], 6);
        setcookie('svj_look', isset(LOOKS[$look]) ? $look : '', ['expires' => isset(LOOKS[$look]) ? time() + 365 * 86400 : time() - 3600] + $festiveCookie);
    } elseif (str_starts_with($tm[2], 'snih-')) {
        setcookie('svj_snow', ['snih-malo' => 'low', 'snih-stredne' => 'mid', 'snih-hodne' => 'high'][$tm[2]], $festiveCookie);   // hustota sněhu
    } elseif (str_starts_with($tm[2], 'svetla-')) {
        setcookie('svj_lights', $tm[2] === 'svetla-zapnout' ? 'on' : 'off', $festiveCookie);   // světýlka zvlášť, sníh zůstane
    } elseif (in_array($tm[2], ['vanoce', 'bez-ozdob'], true)) {
        // Vánoční ozdoby: návštěvník si je může vypnout (platí do konce období, cookie na 60 dní).
        setcookie('svj_festive', $tm[2] === 'vanoce' ? 'on' : 'off', ['expires' => time() + 60 * 86400, 'path' => '/', 'secure' => ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Lax']);
    } elseif (in_array($tm[2], ['klasicky', 'glassy'], true)) {
        // Styl Klasický / Glassy zanikl s novým vzhledem (12/2026): stará adresa nic nenastaví a jen vrátí návštěvníka zpět.
    } else {
        theme_set(['svetly' => 'light', 'tmavy' => 'dark', 'system' => ''][$tm[2]]);
    }
    setcookie('svj_vzhled_zmena', '1', ['expires' => time() + 86400] + $festiveCookie);   // přihlášenému se volba uloží k účtu (app/ext/vzhled_uctu_lib.php)
    $back = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
    $back = $BASE !== '' && str_starts_with($back, $BASE) ? substr($back, strlen($BASE)) : $back;
    header('Location: ' . url(preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $back) && !str_contains($back, '/vzhled/') ? $back : ($tm[1] !== '' ? '/sprava' : '/')), true, 303);
    exit;
}
// Plánovač hostingu (webcron) volá tuto adresu s tajným klíčem z config.php ('cron_key'): odešle frontu e-mailů
// a spustí denní úlohy i u webů, na které ten den nikdo nepřišel (upozornění na spotřebu, revize, platby).
// Diagnostika rychlosti pro GitHub Actions (workflow Diagnostika rychlosti): pomalé požadavky bez adres domů.
if (preg_match('~^/cron/([A-Za-z0-9_\-]{16,100})/pomale$~', $PATH, $cronKey) && ($IS_PLATFORM || !platform_enabled())) {
    $ck = (string) (app_config()['cron_key'] ?? '');
    if ($ck === '' || !hash_equals($ck, $cronKey[1])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo slow_log_report(48);
    exit;
}
// Druhá kopie záloh (app/ext/kopie_lib.php): jeden krok, workflow Denní úlohy webů volá, dokud odpověď je „dál“.
if ($IS_PLATFORM && preg_match('~^/cron/([A-Za-z0-9_\-]{16,100})/kopie$~', $PATH, $cronKey)) {
    $ck = (string) (app_config()['cron_key'] ?? '');
    if ($ck === '' || !hash_equals($ck, $cronKey[1])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(150);
    try {
        exit(kopie_step() . "\n");
    } catch (Throwable $e) {
        error_log('SVJ web, druhá kopie záloh: ' . $e->getMessage());
        http_response_code(500);
        exit("chyba\n");   // podrobnosti jsou v konzoli, výpis GitHub Actions je veřejný
    }
}
// Denní sken zranitelností (workflow sken.yml, tools/sken): GitHub Actions sem pošle výsledek, ukáže ho konzole (app/ext/sken_lib.php).
if ($IS_PLATFORM && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && preg_match('~^/cron/([A-Za-z0-9_\-]{16,100})/sken$~', $PATH, $cronKey)) {
    $ck = (string) (app_config()['cron_key'] ?? '');
    if ($ck === '' || !hash_equals($ck, $cronKey[1])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    if (!sken_receive((string) file_get_contents('php://input', false, null, 0, SKEN_MAX_BYTES + 1))) {
        http_response_code(400);
        exit("Neplatný výsledek skenu.\n");
    }
    exit("Uloženo.\n");
}
if (preg_match('~^/cron/([A-Za-z0-9_\-]{16,100})$~', $PATH, $cronKey) && ($IS_PLATFORM || !platform_enabled())) {
    $ck = (string) (app_config()['cron_key'] ?? '');
    if ($ck === '' || !hash_equals($ck, $cronKey[1])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(150);
    // Odpovědi e-mailem (app/ext/inbound_lib.php) před frontou e-mailů – upozornění, která z nich vzniknou, odejdou hned.
    if (function_exists('inbound_on') && inbound_on()) {
        echo 'Odpovědi e-mailem: ' . inbound_run_summary(inbound_run(null, 30)) . "\n";
    }
    // Rozšíření (app/ext): $GLOBALS['EXT_CRON'][] = 'funkce' – vrací řádek do výpisu (např. naplánované odeslání, app/ext/planovani_lib.php).
    foreach ((array) ($GLOBALS['EXT_CRON'] ?? []) as $extCron) {
        try {
            echo $extCron();
        } catch (Throwable $e) {
            error_log('SVJ web, cron rozšíření: ' . $e->getMessage());
        }
    }
    [$sentQ, $badQ, $leftQ] = mailq_run(100, true);
    echo "E-maily z fronty: odesláno $sentQ, nepodařilo se $badQ, čeká $leftQ\n";
    if (platform_enabled()) {
        pset_save('cron_last', (string) time());   // návštěvníci pak ráno na denní úlohy nečekají (daily_tasks_schedule)
        platform_daily();
        [$woke, $waiting] = cron_wake_tenants(60);
        echo "Denní úlohy webů: spuštěno $woke" . ($waiting ? ", zbývá $waiting (příště)" : '') . "\n";
    } elseif ((int) val("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) {
        daily_tasks();
        echo "Denní úlohy: hotovo\n";
    }
    exit;
}
// Odpovědi e-mailem k závadám: běh nad schránkou (v konzoli platformy) je zařadil do fronty, web domu je tu převezme
// a uloží ve svém kontextu (stejný klíč jako pro cron).
if (!$IS_PLATFORM && platform_enabled() && preg_match('~^/cron/prichozi/([A-Za-z0-9_\-]{16,100})$~', $PATH, $cronKey)) {
    $ck = (string) (app_config()['cron_key'] ?? '');
    if ($ck === '' || !hash_equals($ck, $cronKey[1]) || !function_exists('inbound_apply_pending')) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'Odpovědi e-mailem: připojeno ' . inbound_apply_pending() . "\n";
    exit;
}
// Pravidelná záloha (GitHub Actions ji stáhne, zašifruje a uloží): tajný klíč 'backup_key' v config.php, posílá se
// v hlavičce X-Backup-Key na adresu /zaloha (bezpečnost 11/2026: klíč v adrese se ukládal do záznamů serverů, proto už neplatí).
if (preg_match('~^/zaloha(/[A-Za-z0-9_\-]{32,100})?$~', $PATH) && ($IS_PLATFORM || !platform_enabled())) {
    if (!backup_auth_ok((string) ($_SERVER['HTTP_X_BACKUP_KEY'] ?? ''), $PATH !== '/zaloha', client_ip())) {
        http_response_code(backup_blocked(client_ip()) ? 429 : 404);
        exit;
    }
    backup_send();
}
if ($IS_PLATFORM && preg_match('~^/sprava(/mcp(?:/[A-Za-z0-9_\-]{20,})?)$~', $PATH, $mcpPath)) {
    // MCP server pro hlášení: vlastní ověření klíčem, bez formulářového tokenu a bez přihlášení do konzole.
    $PATH = $mcpPath[1];
    require __DIR__ . '/app/platform_mcp.php';
    exit;
}
if (app_find_request($IS_PLATFORM, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $PATH)) {
    // Nativní aplikace hledá web domu (app/ext/aplikace_lib.php): jen čte, bez relace a cookies, proto bez formulářového tokenu.
    app_find_send();
}
if ($IS_PLATFORM) {
    hosting_on_monitor((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $METHOD = $_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET';
    $GLOBALS['LAYOUT'] = 'platform/layout';
    if ($METHOD === 'POST' && $PATH !== '/sso/callback/apple') {   // Apple vrací přihlášení POSTem (form_post), chrání ho podepsaný state
        check_csrf();
    }
    $GLOBALS['IS_PLATFORM'] = true;
    require __DIR__ . '/app/platform.php';
    exit;
}

// Srozumitelná hláška, když na hostingu chybí databáze nebo k ní nesedí přihlašovací údaje.
$dbProblem = null;
if (db_driver() === 'sqlite' && !extension_loaded('pdo_sqlite')) {
    $dbProblem = 'Na tomto hostingu není dostupná databáze SQLite. Založte si u poskytovatele databázi MySQL a její údaje zapište do souboru storage/config.php podle vzoru config.example.php.';
} elseif (db_driver() === 'mysql' && !extension_loaded('pdo_mysql')) {
    $dbProblem = 'Na tomto hostingu chybí rozšíření PHP pro MySQL (pdo_mysql). Požádejte poskytovatele hostingu o jeho zapnutí.';
} else {
    try {
        db();
        $tmark('db');
    } catch (PDOException $e) {
        error_log('SVJ web, databáze: ' . $e->getMessage());
        $dbProblem = db_driver() === 'mysql'
            ? 'Nepodařilo se připojit k databázi MySQL. Zkontrolujte adresu serveru, název databáze, uživatele a heslo v souboru storage/config.php.'
            : 'Nepodařilo se otevřít databázi. Zkontrolujte, že PHP smí zapisovat do složky storage.';
    }
}
if ($dbProblem !== null) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Web není nastaven</title><p>' . htmlspecialchars($dbProblem) . '</p></html>';
    exit;
}

$METHOD = $_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET';
// API v1 (app/ext/routes_api.php) používá i PUT; jinde web zná jen GET a POST.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'PUT' && str_starts_with($PATH, '/api/v1/')) {
    $METHOD = 'PUT';
}
// Adresy pro stroje (odečty, API v1, MCP, výměna tokenů OAuth) se ověřují klíčem nebo tokenem, ne formulářovým tokenem.
// Souhlas správce s připojením aplikace (/oauth/authorize/…) je běžný formulář a formulářový token má.
$machinePath = (bool) preg_match('~^/api/odecty(/[a-f0-9]{40})?$~', $PATH) || (defined('API_MACHINE_PATHS') && preg_match(API_MACHINE_PATHS, $PATH));
// Dotaz prohlížeče před voláním z jiné domény (CORS preflight) – jen u adres pro stroje.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS' && $machinePath && function_exists('api_preflight')) {
    api_preflight();
}
if ($METHOD === 'POST' && !$machinePath && $PATH !== '/sso/callback/apple' && $PATH !== '/push/aplikace/odebrat') {   // odebrání telefonu ověřuje jeho token (routes_apns.php)
    check_csrf();
    unset($_SESSION['kokpit_bell']);   // po každém uložení se čísla v menu spočítají znovu, ne až za tři minuty
}

// První spuštění: dokud neexistuje žádný správce, nabídni jeho vytvoření.
$needsSetup = (int) val("SELECT COUNT(*) FROM users WHERE role = 'admin'") === 0;
if ($needsSetup && $PATH !== '/instalace') {
    redirect('/instalace');
}
// Uživatel s dočasným heslem si ho musí nejdřív změnit.
if (user() && user()['must_change_password'] && !in_array($PATH, ['/muj-ucet', '/odhlaseni', '/sw.js', '/apple-touch-icon.png', '/manifest.webmanifest'], true)) {
    flash('Přihlásili jste se dočasným heslem. Nastavte si prosím vlastní heslo.', 'info');
    redirect('/muj-ucet');
}

// Kdo do webu z dopisu vstoupil jen kódem a přístup si uložil někdo jiný, toho web odhlásí.
if (letter_entry_ended()) {
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('/prihlaseni');
}
// Web založený z papírového dopisu: dokud si ho někdo nepřevezme (jméno a e-mail), jde jen prohlížet (app/ext/dopisweb_lib.php).
if (letter_unclaimed() && is_admin() && !letter_request_ok($METHOD, $PATH)) {
    if ($METHOD === 'POST') {
        flash('Nejdřív si uložte přístup, potom už půjde na webu cokoli změnit.', 'info');
    }
    redirect('/prevzeti');
}

// Nově registrovaný web s nepotvrzeným e-mailem zakladatele vidí jen správce (bezpečnost 11/2026, viz signup_verify_token).
if (TENANT !== '' && setting('verify_pending') !== '' && !is_admin() && !verify_pending_path_ok($PATH)) {
    header('X-Robots-Tag: noindex, nofollow');
    http_response_code(503);
    render('error', ['title' => 'Web se připravuje', 'message' => 'Web se právě připravuje a zatím není veřejný. Zkuste to prosím později.']);
    exit;
}

// Ukázkový web je jen pro čtení: přihlašuje se tlačítkem a žádná změna se neuloží.
$GLOBALS['DEMO'] = TENANT !== '' && !empty($tenantRow['demo']);
// Volby vzhledu přihlášeného: uložit k účtu, nebo načíst z účtu do tohoto zařízení. Ne v ukázce a v režimu podpory (nic nemění).
if ($METHOD === 'GET' && !$machinePath && !$GLOBALS['DEMO'] && user() && !support_mode()) {
    look_sync((int) user()['id'], 'look_cookie_set');
}
// Ukázkový web nemá účty s heslem: místo přihlášení nabídne vstup jedním kliknutím jako obyvatel nebo jako správce.
// Rozcestník /vstup se ukáže vždy (odkaz „Prohlédnout ukázku“ vede sem), přihlašovací stránky jen nepřihlášenému.
if ($GLOBALS['DEMO'] && $METHOD === 'GET' && $PATH === '/vstup') {
    // Z náhledu na úvodní stránce (?dum=IČO): ukázka ponese název a sídlo domu návštěvníka; ?dum=0 vrátí ukázkový název.
    if (isset($_GET['dum']) && is_string($_GET['dum'])) {
        $picked = ($_GET['dum'] === '0' || ares_rate_ok()) && demo_house_pick(mb_substr($_GET['dum'], 0, 20));
        if ($picked && function_exists('signup_stat')) {
            signup_stat('nahled:ukazka');
        }
        redirect('/vstup');
    }
    // „Vyzkoušet v ukázce“ u vzoru dokumentu: rovnou tam, kde s ním web pracuje; průvodce shromážděním se nespustí.
    if (isset($_GET['vzor']) && is_string($_GET['vzor']) && !support_mode() && ($vz = demo_vzor_target($_GET['vzor']))) {
        demo_count($vz['who']['role'] === 'admin' ? 'admin' : 'resident');
        $keep = demo_session_keep();
        login_user($vz['who']);
        unset($_SESSION['uvitani']);
        $_SESSION += $keep;
        redirect($vz['path']);
    }
    // „Vyzkoušet bez registrace“ na úvodu služby: rovnou do administrace ukázkového domu, bez výběru role (ta se přepne v liště nahoře).
    if (($_GET['jako'] ?? '') === 'vybor' && !support_mode() && ($who = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1"))) {
        demo_count('admin');
        $keep = demo_session_keep();
        login_user($who);
        $_SESSION += $keep;
        redirect(($tev = demo_tour_events()) ? demo_tour_path(1, $tev) . '?ukazka=1' : '/admin');   // zájemce začne situací, kterou zná (rozhodnutí provozovatele 29. 12. 2026)
    }
    render('demo_login', ['title' => 'Vstup do ukázky']);
    exit;
}
// Průvodce shromážděním a krátké, nebo celé menu ukázky (app/ext/ukazka_lib.php). Mění jen relaci návštěvníka.
if ($GLOBALS['DEMO'] && $METHOD === 'GET' && preg_match('~^/ukazka/([1-4]|konec|vse|zaklad)$~', $PATH, $um) && !support_mode()) {
    demo_tour_count((int) $um[1]);
    redirect(demo_tour_go($um[1]));
}
// Krok průvodce přímo na své stránce (?ukazka=2): přepne pohled a stránku vykreslí hned, bez přesměrování.
if ($GLOBALS['DEMO'] && $METHOD === 'GET' && in_array($_GET['ukazka'] ?? '', ['1', '2', '3', '4'], true) && demo_tour_events() && !support_mode()) {
    demo_tour_count((int) $_GET['ukazka']);
    $to = demo_tour_go($_GET['ukazka']);
    if ($to !== $PATH) {
        redirect($to);   // starší odkaz: ukázka se mezitím založila znovu
    }
    user(true);
}
// Vstup z ukázky partnerského portálu: rovnou jako správce (ukázkový dům je jen pro čtení).
if ($GLOBALS['DEMO'] && $METHOD === 'GET' && $PATH === '/demo-vstup') {
    $who = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 AND email LIKE 'ukazka-partner@%'") ?? one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
    if ($who) {
        $keep = demo_session_keep();
        login_user($who);
        $_SESSION['partner'] = 'Ukázková správa domů s.r.o.';
        // Účet správce v ukázkových domech partnera platí jen s pracovníkem partnera v relaci (partner_session_ok);
        // bez něj vstup z ukázky portálu skončil na výběru role (hlášení 12/2026).
        if (function_exists('partner_demo_id') && ($demoPu = (int) pq('SELECT id FROM partner_users WHERE partner_id = ? AND active = 1 ORDER BY id LIMIT 1', [partner_demo_id()])->fetchColumn()) > 0) {
            $_SESSION['partner_pu'] = $demoPu;
        }
        $_SESSION += $keep;
    }
    $next = (string) ($_GET['k'] ?? '');
    redirect(partner_next_ok($next) ? '/admin/prejit?k=' . rawurlencode($next) : (ctype_digit((string) ($_GET['zavada'] ?? '')) ? '/admin/zavady?f=vse#z' . (int) $_GET['zavada'] : '/admin'));
}
if ($GLOBALS['DEMO'] && $METHOD === 'GET' && (in_array($PATH, ['/prihlaseni', '/prihlaseni/overeni', '/zapomenute-heslo'], true) || str_starts_with($PATH, '/obnova-hesla/'))) {
    if (user()) {
        redirect(is_admin() ? '/admin' : '/');
    }
    render('demo_login', ['title' => 'Vstup do ukázky']);
    exit;
}
// Dokument ve Wordu ze vzoru a výzva dlužníkovi se jen vyrobí a nic se neuloží (DEMO_READONLY_POST), proto v ukázce fungují.
// AI pomocník správce (/admin/ai) v ukázce nic neukládá ani neúčtuje – vrací ukázkový text (ai_demo_text), proto ho ukázka pustí.
// Pomocník obyvatele (/ai-text) ne: počítá si denní použití do databáze domu.
// Ukázka běží vždy v edici Premium, aby byly vidět všechny funkce (rozhodnutí provozovatele 12/2026); přepínač edic v ukázce není.
if ($GLOBALS['DEMO']) {
    unset($_SESSION['demo_edition']);
}
if ($GLOBALS['DEMO'] && $METHOD === 'POST' && $PATH === '/navsteva') {   // prohlížeč člověka hlásí vstup do ukázky: přičte jen součty, které na něj v relaci čekají
    demo_beacon((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    http_response_code(204);
    header('Cache-Control: no-store');
    exit;
}
if ($GLOBALS['DEMO'] && $METHOD === 'POST' && $PATH !== '/odhlaseni' && $PATH !== '/admin/ai'
    && !preg_match(DEMO_READONLY_POST, $PATH)) {
    if ($PATH === '/demo-prihlaseni') {
        demo_count(in_array(post('jako'), ['host', 'admin', 'tenant'], true) ? post('jako') : 'resident');   // vstupy do ukázky pro Statistiky
        if (post('jako') === 'host') {
            // Návštěvník bez účtu: odhlásit a ukázat veřejnou část webu.
            $_SESSION = demo_session_keep();   // zvolená edice a dům návštěvníka zůstávají i po odhlášení
            session_regenerate_id(true);
            redirect('/');
        }
        $role = post('jako') === 'admin' ? 'admin' : 'resident';
        $kind = post('jako') === 'tenant' ? 'tenant' : 'owner';   // vlastník, nebo nájemník (ten nevidí hlasování ani obsah jen pro vlastníky)
        $demoUser = $role === 'admin' ? one('SELECT * FROM users WHERE role = ? AND active = 1 ORDER BY id LIMIT 1', [$role])
            : (one("SELECT * FROM users WHERE role = 'resident' AND kind = ? AND active = 1 ORDER BY id LIMIT 1", [$kind]) ?: one("SELECT * FROM users WHERE role = 'resident' AND active = 1 ORDER BY id LIMIT 1"));
        if ($demoUser) {
            $keep = demo_session_keep();
            login_user($demoUser);
            $_SESSION += $keep;
        }
        redirect($role === 'admin' ? '/admin' : '/');
    }
    flash('V ukázce se změny neukládají. Na Vašem vlastním webu by se tato akce provedla.', 'info');
    $ref = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
    $ref = $BASE !== '' && str_starts_with($ref, $BASE) ? (string) substr($ref, strlen($BASE)) : $ref;
    redirect(preg_match('~^/(?![/\\\\])~', $ref) ? $ref : '/');
}

// Edice: web se nikdy nepozastavuje. Funkce, která není v edici, jde vyzkoušet; po skončení zkoušky zůstává jen pro čtení.
$GLOBALS['BILLING'] = TENANT !== '' ? billing_state($tenantRow) : ['mode' => 'free', 'until' => '', 'days' => 0, 'edition' => 'premium'];
// Režim podpory je jen pro čtení: žádný formulář se neprovede (kromě odchodu) a soukromé zprávy se neukazují.
if (support_mode()) {
    support_lock(true);
    if ($METHOD === 'POST' && $PATH !== '/odhlaseni') {
        flash('Režim podpory je jen pro čtení – nic se neuložilo. Změnu musí udělat uživatel sám.', 'error');
        $back = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
        redirect($back !== '' && str_starts_with($back, ($GLOBALS['BASE'] ?? '') . '/') ? substr($back, strlen($GLOBALS['BASE'] ?? '')) : '/');
    }
    if ($PATH === '/zpravy' || str_starts_with($PATH, '/zpravy/')) {
        flash('Soukromé zprávy mezi uživateli se v režimu podpory nezobrazují.', 'info');
        redirect('/');
    }
}
// Aplikace pro iPhone nenabízí nákup digitálních služeb: místo předplatného a kreditu neutrální stránka, platba se neprovede.
// Web jiného oboru než SVJ předplatné ani placené funkce domu nemá; kam s takovou adresou, řeší app/ext/routes_obory.php.
$oborWeb = TENANT !== '' && obor_live();
if (TENANT !== '' && !$oborWeb && shop_blocked($PATH)) {
    shop_page(action: can_view_admin() ? ['/admin', 'Zpět na přehled'] : null);
}
if (TENANT !== '' && !$oborWeb && !$needsSetup && ($planFeature = plan_feature_for($PATH)) !== null && !plan_has($planFeature)) {
    $planState = plan_state($planFeature);
    $inAdminPath = str_starts_with($PATH, '/admin');
    if ($planState === 'available') {
        if (!$inAdminPath || !is_admin()) {
            $inAdminPath && !user() ? redirect('/prihlaseni') : feature_off_page(PLAN_FEATURES[$planFeature][1], true);
        }
        if ($METHOD === 'POST') {
            redirect('/admin/predplatne#funkce');
        }
        render('admin/plan_try', ['title' => PLAN_FEATURES[$planFeature][1], 'feature' => $planFeature, 'back' => $PATH]);
        exit;
    }
    // Zkouška skončila: data zůstávají ke čtení, měnit je nejde.
    $GLOBALS['PLAN_READONLY'] = $planFeature;
    if ($METHOD === 'POST') {
        flash('Zkouška funkce „' . PLAN_FEATURES[$planFeature][1] . '“ skončila, proto ji teď lze jen prohlížet. Dál ji můžete používat s edicí ' . EDITIONS[PLAN_FEATURES[$planFeature][0]] . '.', 'error');
        if ($planFeature === 'ai-zapis') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Zkouška AI zápisu skončila. Dál ho můžete používat s edicí Premium.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        redirect($inAdminPath && is_admin() ? '/admin/predplatne#funkce' : '/');
    }
}

// Ikonu webu žádají prohlížeče i vyhledávače na pevné adrese – skutečný soubor ICO, ne přesměrování.
if ($PATH === '/favicon.ico') {
    favicon_send();
}

$tmark('setup');
// Úlohy jednou denně (připomenutí revizí, indexace dokumentů, banka, rejstříky) spustí první návštěva dne – až po odeslání
// stránky, ať první návštěvník dne nečeká (dřív i 10 s). Bez PHP-FPM to nejde, pak se spustí jako dřív před stránkou.
if ($METHOD === 'GET' && !$needsSetup && !support_mode()) {
    daily_tasks_schedule();
}
// Odpovědi e-mailem čekající na tento web (když je nepřevzal požadavek z cronu): převezmou se po vyřízení požadavku.
if (function_exists('inbound_marker') && !$IS_PLATFORM && !support_mode() && is_file(inbound_marker(TENANT))) {
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        slow_log_bg('odpovedi', fn() => inbound_apply_pending());
    });
}
// Fronta e-mailů (limit hostingu): čekající zprávy odcházejí po vyřízení požadavku, nejvýš jednou za minutu.
if (function_exists('mailq_run') && is_file(mailq_marker())) {
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();   // návštěvník nečeká na odeslání
        }
        slow_log_bg('fronta-emailu', fn() => mailq_run());
    });
}

$routes = [];
$route = function (string $method, string $pattern, callable $handler) use (&$routes): void {
    $routes[] = [$method, $pattern, $handler];
};
require __DIR__ . '/app/routes_public.php';
require __DIR__ . '/app/routes_member.php';
require __DIR__ . '/app/routes_admin.php';
require __DIR__ . '/app/routes_extra.php';
require __DIR__ . '/app/routes_more.php';
require __DIR__ . '/app/routes_chat.php';
require __DIR__ . '/app/routes_gdpr.php';
require __DIR__ . '/app/routes_onboarding.php';
require __DIR__ . '/app/routes_join.php';
require __DIR__ . '/app/routes_meters.php';
require __DIR__ . '/app/routes_presence.php';
require __DIR__ . '/app/routes_help.php';
require __DIR__ . '/app/routes_push.php';
require __DIR__ . '/app/routes_search.php';
require __DIR__ . '/app/routes_assistant.php';
require __DIR__ . '/app/routes_reports.php';
// Rozšíření: adresy webu společenství z app/ext/routes_*.php.
foreach (glob(__DIR__ . '/app/ext/routes_*.php') ?: [] as $extRoutes) {
    require $extRoutes;
}
if (TENANT !== '') {
    require __DIR__ . '/app/routes_billing.php';
}

// Části webu, které správce společenství schoval, nejsou dostupné ani přímou adresou.
foreach (FEATURES as $key => [$label, $public, $adminPaths]) {
    if (!feature_on($key)) {
        foreach ([...$public, ...$adminPaths] as $prefix) {
            if ($PATH === $prefix || str_starts_with($PATH, $prefix . '/')) {
                feature_off_page($label);
            }
        }
    }
}

// Návštěvnost webů domů pro konzoli provozovatele (jen součty za den, dům a skupinu – app/ext/navstevnost_lib.php).
if (TENANT !== '' && empty($GLOBALS['DEMO']) && function_exists('house_visit_track')) {
    house_visit_track(TENANT, $METHOD, $PATH);
}
$tmark('routes');
foreach ($routes as [$m, $pattern, $handler]) {
    if ($m === $METHOD && preg_match('#^' . $pattern . '$#', $PATH, $mm)) {
        $args = array_map(fn($v) => ctype_digit($v) ? (int) $v : $v, array_slice($mm, 1));
        // Každá úspěšná změna provedená správcem v administraci se zapisuje do záznamů (kdo, co, co se změnilo).
        accountant_gate($METHOD, $pattern);   // účetní domu: jen vyjmenované stránky a akce (app/ext/ucetni_lib.php)
        if ($METHOD === 'POST' && str_starts_with($PATH, '/admin') && (is_admin() || is_accountant())) {
            admin_audit_begin($pattern, $args);
        }
        $handler(...$args);
        exit;
    }
}
not_found();
