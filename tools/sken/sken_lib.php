<?php
declare(strict_types=1);

/*
 * Denní sken zranitelností (workflow sken.yml): funkce, které z výstupů nástrojů složí jeden výsledek pro konzoli.
 *   kod       – Semgrep nad kódem z větve main (nálezy posouzené jako plané: posouzeno.php)
 *   knihovny  – composer audit (PHP) a databáze OSV (JavaScript v assets/vendor, přímé knihovny aplikace pro Android)
 *   web       – pár čtení veřejných adres: šifrování, bezpečnostní hlavičky, nepřístupné vnitřní soubory
 * Část, která neproběhla, má ok = false; nikdy se nevydává za čistou. Repozitář i výpisy Actions jsou veřejné, proto
 * se nálezy nikam nevypisují a jdou jen do konzole.
 */

/** Vnitřní soubory, které web nesmí nikomu vydat. */
const SKEN_HIDDEN = ['/storage/config.php', '/storage/slow.log', '/.git/HEAD', '/.git/config', '/.env', '/config.example.php', '/composer.lock', '/vendor/autoload.php', '/vendor/composer/installed.json',
    '/app/lib.php', '/app/schema.sql', '/tools/sken/posouzeno.php', '/docs/agenti.md', '/phpinfo.php'];
const SKEN_CERT_DAYS = 14;

function sken_part(bool $ok, int $checked, array $findings): array
{
    return ['ok' => $ok, 'checked' => $checked, 'findings' => array_values($findings)];
}
/** Nález kódu, který je v seznamu posouzených? Zápis se souborem se spotřebuje (platí pro jeden výskyt). */
function sken_accepted(array &$list, string $rule, string $path, string $code): bool
{
    foreach ($list as $i => $a) {
        if ($a['rule'] === $rule && ($a['path'] === '' || $a['path'] === $path) && str_starts_with($code, $a['code'])) {
            if ($a['path'] !== '') {
                unset($list[$i]);
            }
            return true;
        }
    }
    return false;
}
/** Výstup Semgrepu (--json) → část „kod“. */
function sken_code(?array $json, string $root, array $accepted): array
{
    $files = count(preg_grep('~\.(php|js|css|html|sh|ya?ml|sql)$~', array_filter((array) ($json['paths']['scanned'] ?? []), 'is_string')) ?: []);
    if (!isset($json['results']) || $files === 0) {
        return sken_part(false, 0, []);
    }
    $out = [];
    foreach ($json['results'] as $r) {
        $path = (string) ($r['path'] ?? '');
        $line = (int) ($r['start']['line'] ?? 0);
        $rule = (string) preg_replace('~^.*\.~', '', (string) ($r['check_id'] ?? ''));
        $code = trim((string) ((@file($root . '/' . $path) ?: [])[$line - 1] ?? ''));
        if (!sken_accepted($accepted, $rule, $path, $code)) {
            $out[] = ['title' => $rule, 'where' => $path . ':' . $line, 'detail' => (string) ($r['extra']['message'] ?? '')];
        }
    }
    // Chyba úrovně „error“ znamená, že nástroj sken nedokončil; „warn“ je jen řádek, kterému nerozuměl.
    $failed = array_filter((array) ($json['errors'] ?? []), fn($e) => ($e['level'] ?? '') === 'error');
    return sken_part(!$failed, $files, $out);
}
/** Knihovny mimo Composer s přesnou verzí: [[ekosystém, název, verze], …]. */
function sken_packages(string $root): array
{
    $out = [];
    foreach (glob($root . '/assets/vendor/*.js') ?: [] as $f) {
        $head = (string) file_get_contents($f, false, null, 0, 300);
        $name = basename($f, '.js');
        // Bez čitelné verze by se knihovna tiše vynechala; prázdná verze část shodí.
        $out[] = ['npm', $name, preg_match('~\b' . preg_quote($name, '~') . '\s+v?(\d+(?:\.\d+)+)~i', $head, $m) ? $m[1] : ''];
    }
    $gradle = (string) @file_get_contents($root . '/mobile/android/app/build.gradle.kts');
    preg_match_all('~^\s*implementation\("([^":]+:[^":]+):([^"]+)"\)~m', $gradle, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $out[] = ['Maven', $x[1], $x[2]];
    }
    return $out;
}
/** Dotaz do OSV pro sken_packages(). */
function sken_osv_query(array $packages): array
{
    return ['queries' => array_map(fn($p) => ['package' => ['ecosystem' => $p[0], 'name' => $p[1]], 'version' => $p[2]], $packages)];
}
/** composer audit (--format=json), composer.lock a odpověď OSV → část „knihovny“. */
function sken_libraries(?array $audit, ?array $lock, array $packages, ?array $osv): array
{
    $ok = isset($audit['advisories']) && !empty($lock['packages']) && !in_array('', array_column($packages, 2), true)
        && (!$packages || count((array) ($osv['results'] ?? [])) === count($packages));
    $out = [];
    foreach ((array) ($audit['advisories'] ?? []) as $name => $list) {
        foreach ((array) $list as $a) {
            $out[] = ['title' => (string) $name, 'where' => 'composer.lock', 'detail' => trim(($a['cve'] ?? '') . ' ' . ($a['title'] ?? '') . ' (týká se verzí ' . ($a['affectedVersions'] ?? '?') . ')')];
        }
    }
    foreach ((array) ($osv['results'] ?? []) as $i => $r) {
        if (!empty($r['vulns']) && isset($packages[$i])) {
            $out[] = ['title' => $packages[$i][1] . ' ' . $packages[$i][2], 'where' => $packages[$i][0], 'detail' => implode(', ', array_column($r['vulns'], 'id'))];
        }
    }
    return sken_part($ok, count((array) ($lock['packages'] ?? [])) + count($packages), $out);
}
/**
 * Kontrola webu zvenku. $get(adresa) vrací ['code' => int, 'headers' => [název malými => [hodnoty]], 'cert_until' => ?int];
 * code 0 nebo 5xx = web neodpověděl, část se pak nepočítá jako hotová.
 */
function sken_web(callable $get, string $host, string $houseHost, ?int $now = null): array
{
    $ok = true;
    $n = 0;
    $out = [];
    $check = function (bool $good, string $title, string $where, string $detail = '') use (&$n, &$out): void {
        $n++;
        if (!$good) {
            $out[] = ['title' => $title, 'where' => $where, 'detail' => $detail];
        }
    };
    $load = function (string $url) use ($get, &$ok): ?array {
        $r = $get($url);
        if ($r['code'] === 0 || $r['code'] >= 500) {
            $ok = false;
            return null;
        }
        return $r;
    };
    foreach ([$host, $houseHost] as $h) {
        if ($r = $load("http://$h/")) {
            $check(in_array($r['code'], [301, 302, 307, 308], true) && str_starts_with($r['headers']['location'][0] ?? '', 'https://'), 'Nešifrovaná adresa nepřesměruje na HTTPS', $h);
        }
        if (!$r = $load("https://$h/")) {
            continue;
        }
        $hd = fn(string $k) => strtolower($r['headers'][$k][0] ?? '');
        $csp = $hd('content-security-policy');
        $script = preg_match('~(?:^|;)\s*script-src([^;]*)~', $csp, $m) ? $m[1] : '';
        $check($r['cert_until'] !== null && $r['cert_until'] > ($now ?? time()) + SKEN_CERT_DAYS * 86400, 'Certifikát brzy vyprší nebo ho nejde přečíst', $h);
        $check(preg_match('~max-age=(\d+)~', $hd('strict-transport-security'), $m) === 1 && (int) $m[1] >= 180 * 86400, 'Chybí vynucené HTTPS (HSTS)', $h);
        $check($script !== '' && !str_contains($script, 'unsafe-') && !str_contains($script, '*'), 'Slabá nebo chybějící ochrana proti cizím skriptům (CSP)', $h);
        $check(str_contains($csp, "frame-ancestors 'none'") || str_contains($csp, "frame-ancestors 'self'"), 'Web jde vložit do cizí stránky', $h);
        $check($hd('x-content-type-options') === 'nosniff', 'Chybí X-Content-Type-Options', $h);
        $check($hd('referrer-policy') !== '', 'Chybí Referrer-Policy', $h);
        foreach ($r['headers']['set-cookie'] ?? [] as $c) {
            $flags = strtolower($c);
            if (str_contains($flags, '_session=')) {
                $check(str_contains($flags, 'secure') && str_contains($flags, 'httponly') && str_contains($flags, 'samesite'), 'Cookie přihlášení nemá všechny ochrany', $h);
            }
        }
    }
    foreach (SKEN_HIDDEN as $path) {
        if ($r = $load("https://$host$path")) {
            $check(in_array($r['code'], [401, 403, 404, 410], true), 'Vnitřní soubor je zvenku dostupný', $path, 'HTTP ' . $r['code']);
        }
    }
    return sken_part($ok, $n, $out);
}
