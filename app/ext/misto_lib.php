<?php
declare(strict_types=1);

/*
 * Místo na hostingu (konzole → Provoz → Místo na hostingu, 12/2026). Hosting omezuje velikost i počet souborů webu; při stovkách
 * domů dojdou dřív než výkon. Web jednou denně (plánovač /cron, nebo tlačítko v konzoli) sečte soubory podle druhu a na
 * Přehledu upozorní od MISTO_WARN procent. Ukládá jen součty, žádné názvy souborů ani domů.
 *
 * Limity: 'hosting' => ['disk_gb' => 20, 'files' => 200000] v storage/config.php; výchozí jsou parametry webhostingu
 * Českého hostingu (https://www.cesky-hosting.cz/webhosting/parametry-webhostingu/, 29. 12. 2026).
 * Do limitu hosting počítá i Git archiv mimo složku webu; ten web nevidí a stránka to říká.
 */
const MISTO_LIMITS = ['disk_gb' => 20, 'files' => 200000];
const MISTO_WARN = 80;
const MISTO_KINDS = ['domy' => 'Dokumenty a databáze domů', 'prihlaseni' => 'Soubory přihlášení', 'docasne' => 'Dočasné soubory', 'sluzba' => 'Data služby', 'knihovny' => 'Knihovny',
    'git' => 'Historie nasazení (Git)', 'kod' => 'Program webu'];

$GLOBALS['EXT_CRON'][] = 'misto_cron';

function misto_limits(): array
{
    $c = (array) (app_config()['hosting'] ?? []);
    return ['disk_gb' => max(1, (int) ($c['disk_gb'] ?? MISTO_LIMITS['disk_gb'])), 'files' => max(1000, (int) ($c['files'] ?? MISTO_LIMITS['files']))];
}
/** Druh souboru podle cesty od kořene webu (klíče MISTO_KINDS). */
function misto_kind(string $rel): string
{
    return match (true) {
        str_starts_with($rel, '.git/') => 'git',
        str_starts_with($rel, 'vendor/') => 'knihovny',
        !str_starts_with($rel, 'storage/') => 'kod',
        (bool) preg_match('~^storage/([a-z-]*sessions|tenants/[^/]+/sessions)/~', $rel) => 'prihlaseni',
        (bool) preg_match('~^storage/(tmp|sso|inbound)/~', $rel) => 'docasne',
        str_starts_with($rel, 'storage/tenants/') => 'domy',
        default => 'sluzba',
    };
}
/** Sečte složku: přičte k $sum[druh] [bajty, soubory i složky]. Vrací false, když došel čas. $kind dostane cestu od $dir. */
function misto_walk(string $dir, callable $kind, array &$sum, float $deadline): bool
{
    $stack = [''];
    $n = 0;
    while ($stack) {
        $rel = array_pop($stack);
        foreach (@scandir($dir . '/' . $rel) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (++$n % 500 === 0 && microtime(true) > $deadline) {
                return false;
            }
            $path = $rel . $name;
            $isDir = is_dir($dir . '/' . $path) && !is_link($dir . '/' . $path);
            $k = $kind($path . ($isDir ? '/' : ''));
            $sum[$k] ??= [0, 0];
            $sum[$k][0] += $isDir ? 0 : (int) @filesize($dir . '/' . $path);
            $sum[$k][1]++;
            if ($isDir) {
                $stack[] = $path . '/';
            }
        }
    }
    return true;
}
/**
 * Změří web a ostatní složky vedle něj (další weby na témž účtu, např. staging), pokud je hosting dovolí číst.
 * Vrací ['at', 'complete', 'kinds' => [druh => [bajty, soubory]], 'other' => [složka => [bajty, soubory]], 'houses'].
 */
function misto_measure(float $seconds = 40.0, ?string $root = null, ?string $store = null): array
{
    $root ??= dirname(__DIR__, 2);
    $store ??= rtrim(ROOT_STORAGE, '/');
    $deadline = microtime(true) + $seconds;
    $kinds = $other = [];
    $inside = realpath($store) === realpath($root . '/storage');
    $ok = misto_walk($root, fn($p) => !$inside && str_starts_with($p, 'storage/') ? 'kod' : misto_kind($p), $kinds, $deadline);
    if (!$inside) {
        $ok = misto_walk($store, fn($p) => misto_kind('storage/' . $p), $kinds, $deadline) && $ok;
    }
    $parent = dirname($root);
    foreach (strlen($parent) > 1 ? (@scandir($parent) ?: []) : [] as $name) {
        if ($name === '.' || $name === '..' || $name === basename($root) || !is_dir($parent . '/' . $name) || is_link($parent . '/' . $name) || !@is_readable($parent . '/' . $name)) {
            continue;
        }
        $sum = [];
        $ok = misto_walk($parent . '/' . $name, fn() => 'x', $sum, $deadline) && $ok;
        $other[$name] = $sum['x'] ?? [0, 0];
    }
    uasort($other, fn($a, $b) => $b[1] <=> $a[1]);
    return ['at' => time(), 'complete' => $ok, 'kinds' => $kinds, 'other' => $other, 'houses' => (int) pq('SELECT COUNT(*) FROM tenants')->fetchColumn()];
}
function misto_save(array $m): void
{
    pset_save('hosting_misto', (string) json_encode($m));
}
/** Poslední měření s dopočtem: 'bytes', 'files', 'disk_pct', 'files_pct', 'pct' (vyšší z obou), 'fits' (odhad, kolik domů se ještě vejde). */
function misto_state(): ?array
{
    $m = json_decode(pset('hosting_misto'), true);
    if (!is_array($m) || empty($m['at'])) {
        return null;
    }
    $lim = misto_limits();
    $all = array_merge(array_values($m['kinds']), array_values($m['other']));
    $m['bytes'] = array_sum(array_column($all, 0));
    $m['files'] = array_sum(array_column($all, 1));
    $m['limits'] = $lim;
    $m['disk_pct'] = (int) round($m['bytes'] * 100 / ($lim['disk_gb'] * 1024 ** 3));
    $m['files_pct'] = (int) round($m['files'] * 100 / $lim['files']);
    $m['pct'] = max($m['disk_pct'], $m['files_pct']);
    $m['fits'] = null;
    [$hb, $hf] = $m['kinds']['domy'] ?? [0, 0];
    if ($m['houses'] > 0 && $hb > 0 && $hf > 0) {
        $m['house_mb'] = $hb / $m['houses'] / 1048576;
        $m['house_files'] = (int) ceil($hf / $m['houses']);
        $m['fits'] = (int) max(0, floor(min(($lim['disk_gb'] * 1024 ** 3 - $m['bytes']) / ($hb / $m['houses']), ($lim['files'] - $m['files']) / ($hf / $m['houses']))));
    }
    return $m;
}
/** Plánovač: měří jednou denně. */
function misto_cron(): string
{
    if (!function_exists('platform_enabled') || !platform_enabled() || (int) ((json_decode(pset('hosting_misto'), true) ?: [])['at'] ?? 0) > time() - 23 * 3600) {
        return '';
    }
    misto_save(misto_measure());
    $s = misto_state();
    return 'Místo na hostingu: ' . $s['disk_pct'] . ' % velikosti, ' . $s['files_pct'] . " % počtu souborů\n";
}
/** Velikost pro lidi. */
function misto_size(int|float $bytes): string
{
    return $bytes >= 1024 ** 3 ? str_replace('.', ',', (string) round($bytes / 1024 ** 3, 1)) . ' GB' : str_replace('.', ',', (string) round($bytes / 1048576, $bytes < 10485760 ? 1 : 0)) . ' MB';
}

// ---------- Úklid souborů přihlášení ----------

/**
 * Smaže soubory relací starší než nejdelší přihlášení. PHP je uklízí náhodně při asi každé sté návštěvě; web domu, kam chodí málo
 * lidí, si je proto nechával i dlouho po vypršení a počítaly se do limitu souborů hostingu. Vrací počet smazaných.
 */
function sessions_sweep(string $dir, ?int $now = null): int
{
    $n = 0;
    foreach (@scandir($dir) ?: [] as $name) {
        $file = $dir . '/' . $name;
        if (str_starts_with($name, 'sess_') && is_file($file) && (int) @filemtime($file) < ($now ?? time()) - SESSION_LIMIT && @unlink($file)) {
            $n++;
        }
    }
    return $n;
}
$GLOBALS['EXT_DAILY'][] = 'sessions_daily';
function sessions_daily(): void
{
    sessions_sweep(STORAGE_DIR . '/sessions');
}
