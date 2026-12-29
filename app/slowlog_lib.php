<?php
declare(strict_types=1);

/*
 * Pomalé požadavky (12/2026): požadavek delší než SLOW_LOG_SECONDS se zapíše do storage/slow.log – kdy, který web,
 * metoda, cesta (bez parametrů) a kolik trvaly jednotlivé fáze včetně práce po vyřízení stránky (fronta e-mailů,
 * překlad, naplánované odeslání). Na hostingu bez PHP-FPM na tuhle práci čeká návštěvník; záznam ukáže, co ho zdrželo.
 * Žádné osobní údaje: ani adresa návštěvníka, ani parametry, ani obsah formuláře. Čte se v konzoli → Provoz a novinky.
 */
const SLOW_LOG_SECONDS = 3.0;
const SLOW_LOG_MAX_BYTES = 200000;

function slow_log_file(): string
{
    return ROOT_STORAGE . '/slow.log';
}
/** Změří práci po vyřízení stránky a připíše ji k požadavku (název → sekundy). */
function slow_log_bg(string $name, callable $fn): mixed
{
    $t = microtime(true);
    try {
        return $fn();
    } finally {
        $GLOBALS['TIMING_BG'][$name] = ($GLOBALS['TIMING_BG'][$name] ?? 0.0) + microtime(true) - $t;
    }
}
/**
 * Řádek záznamu, nebo null, když požadavek pomalý nebyl. $timing = [[název, čas], …] z index.php, $bg = práce po stránce.
 * Cesta bez parametrů a s čísly nahrazenými „N“, ať se stejné stránky sčítají.
 */
function slow_log_line(array $timing, float $end, string $method, string $path, string $tenant, array $bg = [], float $threshold = SLOW_LOG_SECONDS, string $sapi = PHP_SAPI): ?string
{
    if (!$timing || $end - $timing[0][1] < $threshold) {
        return null;
    }
    $parts = [];
    foreach ($timing as $i => [$name, $t]) {
        if ($i > 0 && ($d = $t - $timing[$i - 1][1]) >= 0.05) {
            $parts[] = $name . '=' . number_format($d, 1, '.', '');
        }
    }
    foreach ($bg as $name => $d) {
        $parts[] = 'po:' . $name . '=' . number_format((float) $d, 1, '.', '');
    }
    $path = (string) preg_replace('~/[A-Za-z0-9_-]{16,}~', '/…', strtok($path, '?') ?: '/');   // klíče a odkazy s tajemstvím do záznamu nepatří
    $path = (string) preg_replace('~\d+~', 'N', $path);
    return implode("\t", [date('Y-m-d H:i:s', (int) $end), number_format($end - $timing[0][1], 1, '.', '') . ' s', $tenant !== '' ? $tenant : '-',
        preg_replace('~[^A-Z]~', '', strtoupper($method)), mb_substr($path, 0, 120), implode(' ', $parts), $sapi]);
}
function slow_log_write(string $line, ?string $file = null): void
{
    $file ??= slow_log_file();
    if (is_file($file) && filesize($file) > SLOW_LOG_MAX_BYTES) {   // drží se jen novější polovina
        $rows = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        @file_put_contents($file, implode("\n", array_slice($rows, (int) (count($rows) / 2))) . "\n", LOCK_EX);
    }
    @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
}
/** Posledních $n záznamů, nejnovější první: [[kdy, trvání, web, metoda, cesta, fáze, režim PHP], …]. */
function slow_log_tail(int $n = 30, ?string $file = null): array
{
    $file ??= slow_log_file();
    $rows = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
    return array_map(fn($r) => array_pad(explode("\t", $r), 7, ''), array_reverse(array_slice($rows, -$n)));
}
/** Zaregistruje zápis na úplný konec požadavku – až po veškeré práci po stránce (proto registrace až ve fázi ukončení). */
function slow_log_register(): void
{
    register_shutdown_function(function () {
        $GLOBALS['TIMING'][] = ['stranka', microtime(true)];
        register_shutdown_function(function () {
            try {
                $line = slow_log_line($GLOBALS['TIMING'] ?? [], microtime(true), (string) ($_SERVER['REQUEST_METHOD'] ?? ''), (string) ($GLOBALS['PATH'] ?? ($_SERVER['REQUEST_URI'] ?? '')),
                    defined('TENANT') ? (string) TENANT : '', (array) ($GLOBALS['TIMING_BG'] ?? []));
                if ($line !== null) {
                    slow_log_write($line);
                }
            } catch (Throwable $e) {
                // měření nesmí nikdy shodit stránku
            }
        });
    });
}
/**
 * Pomalé požadavky za posledních $hours hodin pro diagnostiku z GitHub Actions (/cron/<klíč>/pomale). Repozitář je veřejný,
 * proto bez adres domů: místo webu jen „hlavní web“ / „web domu“; cesty už jsou bez čísel a tajných odkazů (slow_log_line).
 */
function slow_log_report(int $hours = 48, ?string $file = null, ?int $now = null): string
{
    $now ??= time();
    $from = date('Y-m-d H:i:s', $now - $hours * 3600);
    $rows = array_reverse(array_filter(slow_log_tail(2000, $file), fn($r) => $r[0] >= $from));
    $byHour = [];
    $out = [];
    foreach ($rows as [$at, $dur, $tenant, $method, $path, $phases, $sapi]) {
        $byHour[substr($at, 0, 13) . ':00'] = ($byHour[substr($at, 0, 13) . ':00'] ?? 0) + 1;
        $out[] = implode("\t", [$at, $dur, $tenant === '-' || $tenant === '' ? 'hlavní web' : 'web domu', $method, $path, $phases, $sapi]);
    }
    $head = 'Pomalé požadavky (přes ' . SLOW_LOG_SECONDS . ' s) za posledních ' . $hours . ' h, čas serveru ' . date('Y-m-d H:i:s', $now) . ': ' . count($rows) . "\n";
    $hist = $byHour ? 'Po hodinách: ' . implode(', ', array_map(fn($h, $n) => substr($h, 5) . ' ' . $n . '×', array_keys($byHour), $byHour)) . "\n" : '';
    return $head . $hist . ($out ? implode("\n", $out) . "\n" : "Žádné – zdržení, pokud bylo, vzniklo mimo PHP (server, síť).\n");
}

/*
 * Procesy PHP účtu na hostingu (12/2026). Hosting dovolí 12 procesů najednou a drží je i nečinné; když jsou všechny rozebrané
 * jinou adresou účtu, první návštěva další adresy čeká, až se některý uvolní (mod_fcgid zkouší 64 s, pak vrátí 503). PHP
 * o tom neví, proto to není v záznamu pomalých požadavků. Čte se z /proc; kde to hosting nedovolí, vrací se null.
 */
/** Jen vlastní procesy PHP: [['pid', 'age' => stáří v s], …], nebo null, když /proc nejde číst. */
function php_processes(string $proc = '/proc', ?int $uid = null, float $hz = 100.0): ?array
{
    $up = @file_get_contents($proc . '/uptime');
    $uid ??= (int) @fileowner($proc . '/self/');
    if ($up === false) {
        return null;
    }
    $out = [];
    foreach (@scandir($proc) ?: [] as $pid) {
        if (!ctype_digit($pid) || @fileowner($proc . '/' . $pid) !== $uid) {
            continue;
        }
        $stat = (string) @file_get_contents($proc . '/' . $pid . '/stat');
        if (!preg_match('~^\d+ \((.*)\) (.+)$~s', $stat, $m) || !str_starts_with($m[1], 'php')) {
            continue;
        }
        $f = explode(' ', $m[2]);   // od třetího pole (stav); čas spuštění je dvacáté druhé
        $out[] = ['pid' => (int) $pid, 'age' => max(0, (int) round((float) $up - (float) ($f[19] ?? 0) / $hz))];
    }
    return $out;
}
/** Stručně do hlavičky: počet procesů účtu a stáří toho, který stránku vyřídil. */
function php_processes_note(?array $list, int $pid): string
{
    if ($list === null) {
        return 'nelze';
    }
    $own = array_values(array_filter($list, fn($p) => $p['pid'] === $pid));
    return count($list) . '-stari-' . ($own ? $own[0]['age'] : 'x');
}
