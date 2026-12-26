<?php
declare(strict_types=1);

/*
 * Aplikace pro telefon – strana webu služby (12/2026):
 *   POST /aplikace/najit (pole q) – aplikace podle přesné adresy webu, zkratky nebo odkazu z QR plakátu zjistí název a adresu domu,
 *   GET /aplikace – stránka s odkazy do obchodů (app/ext/site_aplikace.php), dokud není vyplněný ani jeden odkaz, neexistuje.
 *
 * Evidence domů se nesmí dát vypisovat: hledá se jen přesná shoda, nic podobného, nic podle názvu, adresy ani IČO,
 * a odpověď pro neexistující, pozastavený i nepotvrzený web je stejná.
 */

const APP_FIND_PATH = '/aplikace/najit';
const APP_FIND_PER_IP = 30;       // neúspěšných dotazů za 15 minut z jedné adresy; úspěšné se nepočítají (celý dům na jedné Wi-Fi)
const APP_FIND_MAX = 500;         // nejdelší vstup v bajtech (odkaz z plakátu má do 150)
const APP_FIND_NOT_FOUND = 'Web domu na této adrese jsme nenašli. Zkontrolujte prosím adresu nebo naskenujte QR kód z plakátu či z webu domu.';
const APP_FIND_LIMIT = 'Příliš mnoho pokusů. Zkuste to prosím znovu za 15 minut.';

/** Dotaz nativní aplikace: jen čte, je bez cookies, a proto bez relace i bez formulářového tokenu (index.php). */
function app_find_request(bool $platform, string $method, string $path): bool
{
    return $platform && $method === 'POST' && $path === APP_FIND_PATH;
}
/**
 * Dům podle přesné adresy webu (i vlastní domény a adresy se složkou), odkazu z QR plakátu nebo samotné zkratky.
 * Z odkazu se použije jen doména, u webů ve složkách i první část cesty; zbytek (token pozvánky) se zahodí.
 */
function app_find_tenant(string $q): ?array
{
    $q = trim($q);
    if ($q === '' || strlen($q) > APP_FIND_MAX || preg_match('~[\x00-\x20\x7F\\\\]~', $q)) {
        return null;
    }
    if (preg_match('~^[a-z0-9][a-z0-9-]{1,38}$~iD', $q)) {
        $t = tenant_row(strtolower($q));
    } else {
        $u = parse_url(preg_match('~^https?://~i', $q) ? $q : 'https://' . $q);
        $host = strtolower(rtrim((string) ($u['host'] ?? ''), '.'));
        if ($host === '' || isset($u['user'])) {
            return null;
        }
        if ($host === platform_domain() || $host === 'www.' . platform_domain()) {
            // Weby jako složky hlavní domény – stejné pravidlo jako v index.php.
            $t = platform_paths() && preg_match('~^/([a-z0-9][a-z0-9-]{1,38})(?:/|$)~iD', (string) ($u['path'] ?? ''), $m) && !in_array(strtolower($m[1]), PLATFORM_PATHS, true)
                ? tenant_row(strtolower($m[1])) : null;
        } else {
            $t = tenant_by_host($host);
        }
    }
    return $t && app_find_visible($t) ? $t : null;
}
/** Smí aplikace o webu vědět? Aktivní, s potvrzeným e-mailem zakladatele; z ukázek jen veřejná (demo = 1), ne domy ukázky partnerského portálu. */
function app_find_visible(array $t): bool
{
    if (empty($t['active']) || !in_array((int) $t['demo'], [0, 1], true)) {
        return false;
    }
    try {
        $st = tenant_pdo((string) $t['slug'])->prepare('SELECT value FROM settings WHERE `key` = ?');
        $st->execute(['verify_pending']);
        return (string) $st->fetchColumn() === '';
    } catch (Throwable $e) {
        error_log('SVJ web, aplikace – ověření webu: ' . $e->getMessage());
        return false;   // stav webu nejde zjistit: raději nic neprozradit
    }
}
/** Smí adresa hledat dál? Počítají se neúspěšné dotazy (tabulka attempts jako u ostatních veřejných rozhraní); po vyčerpání se nenajde nic. */
function app_find_rate_ok(): bool
{
    pq('DELETE FROM attempts WHERE ip LIKE ? AND at < ?', ['najit:%', time() - 900]);
    return (int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ?', ['najit:' . client_ip()])->fetchColumn() < APP_FIND_PER_IP;
}
/** Odpověď na dotaz aplikace: [stav HTTP, tělo JSON]. */
function app_find_reply(string $q): array
{
    if (!app_find_rate_ok()) {
        return [429, ['error' => APP_FIND_LIMIT]];
    }
    $t = app_find_tenant($q);
    if (!$t) {
        pq('INSERT INTO attempts (ip, at) VALUES (?,?)', ['najit:' . client_ip(), time()]);
        return [404, ['error' => APP_FIND_NOT_FOUND]];
    }
    // Název, který si výbor nastavil na webu domu; v evidenci služby může zůstat původní.
    $name = trim((string) (tenant_settings((string) $t['slug'])['site_name'] ?? ''));
    return [200, ['name' => $name !== '' ? $name : (string) $t['name'], 'url' => tenant_url($t)]];
}
function app_find_send(): never
{
    [$code, $body] = app_find_reply(post('q'));
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Expires: Thu, 19 Nov 1981 08:52:00 GMT');   // jinak by hosting doplnil vlastní mezipaměť (session_lazy_finish)
    header('X-Robots-Tag: noindex');
    if ($code === 429) {
        header('Retry-After: 900');
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------- Odkazy do obchodů ----------

/** Nastavení s odkazem => [obchod, začátek platné adresy, příklad]. */
const APP_STORES = [
    'app_play_url' => ['Google Play', 'https://play.google.com/store/apps/', 'https://play.google.com/store/apps/details?id=cz.spolecnyweb.app'],
    'app_store_url' => ['App Store', 'https://apps.apple.com/', 'https://apps.apple.com/cz/app/…'],
];

function app_store_url_valid(string $key, string $url): bool
{
    return isset(APP_STORES[$key]) && strlen($url) <= 300 && str_starts_with($url, APP_STORES[$key][1])
        && preg_match('~^[A-Za-z0-9._\~:/?&=%+-]+$~D', $url) === 1 && strlen($url) > strlen(APP_STORES[$key][1]);
}
/** Vyplněné odkazy do obchodů: klíč nastavení => adresa. Prázdné = stránka /aplikace neexistuje a nikde se na ni neodkazuje. */
function app_store_links(): array
{
    $out = [];
    foreach (array_keys(APP_STORES) as $k) {
        if (app_store_url_valid($k, $url = trim(pset($k)))) {
            $out[$k] = $url;
        }
    }
    return $out;
}
/** Chyby v odkazech z Nastavení služby (klíč => text; volá platform_settings_check()). */
function app_store_settings_errors(array $in): array
{
    $errors = [];
    foreach (APP_STORES as $k => [$store, $start]) {
        $url = trim((string) ($in[$k] ?? ''));
        if ($url !== '' && !app_store_url_valid($k, $url)) {
            $errors[$k] = 'Odkaz do ' . ($k === 'app_store_url' ? 'App Storu' : $store) . ': adresa musí začínat ' . $start . '.';
        }
    }
    return $errors;
}
