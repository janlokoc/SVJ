<?php
declare(strict_types=1);

/*
 * Kontrola zálohy hostingu (konzole → Provoz → Kontrola záloh, 12/2026). Hosting každou noc zálohuje soubory webu a v klientské sekci
 * je na hodinu připojí jen pro čtení do složky backups v kořeni prostoru domény. Web v ní najde svou složku storage, každou databázi
 * zkopíruje do dočasné složky, otevře ji a zkontroluje, a porovná soubory s dnešními. Do živých dat nic nezapisuje.
 * Hosting ve výchozím stavu pouští PHP jen do složky webu (open_basedir) a backups leží o úroveň výš: kontrola to pozná a řekne, co v klientské
 * sekci na chvíli změnit (zalohy_blocked(), zjištěno 1. 1. 2027 při první skutečné zkoušce).
 * Databáze se z připojené zálohy čtou pomalu, proto kontrola jde po částech: co se nestihne, zůstane v 'todo' a pokračuje další požadavek
 * (zalohy_step()). Ukazuje jen počty, žádná data domů. Databáze MySQL v souborech webu nejsou, ty kontrola neumí a řekne to.
 */

/** Kolik sekund smí kontrola trvat (hosting utne požadavek asi po 20 s). */
const ZALOHY_SECONDS = 10.0;

/**
 * Složka storage tohoto webu v připojené záloze, nebo null. Hledá složku backups nad webem a v ní (i ve složce s datem) stejnou
 * cestu. Rozhoduje stejně pojmenovaná databáze služby: na témž účtu může být i jiný web, například staging.
 */
function zalohy_find(?string $store = null): ?string
{
    $store = (string) realpath($store ?? ROOT_STORAGE);
    $platform = array_map('basename', glob($store . '/platform-*.sqlite') ?: []);
    if ($store === '' || !$platform) {
        return null;
    }
    for ($root = dirname($store), $rel = basename($store); strlen($root) > 1; $rel = basename($root) . '/' . $rel, $root = dirname($root)) {
        $level = @is_dir($root . '/backups') ? [$root . '/backups'] : [];
        for ($depth = 0; $level && $depth < 4; $depth++) {
            $next = [];
            foreach ($level as $dir) {
                for ($tail = $rel; $tail !== ''; $tail = str_contains($tail, '/') ? substr($tail, strpos($tail, '/') + 1) : '') {
                    foreach ($platform as $name) {
                        if (is_file("$dir/$tail/$name")) {
                            return "$dir/$tail";
                        }
                    }
                }
                foreach (@scandir($dir) ?: [] as $name) {
                    if ($name[0] !== '.' && is_dir("$dir/$name") && !is_link("$dir/$name")) {
                        $next[] = "$dir/$name";
                    }
                }
            }
            $level = array_slice($next, 0, 200);
        }
    }
    return null;
}
/** Je nalezená složka opravdu kopie, a ne živá data pod jinou cestou? Soubor, který teď vznikne v živých datech, v ní být nesmí. */
function zalohy_is_copy(string $backup, string $store): bool
{
    @mkdir($store . '/tmp', 0775, true);
    $name = '/tmp/kontrola-' . bin2hex(random_bytes(8)) . '.tmp';
    if (@file_put_contents($store . $name, '1') === false) {
        return false;
    }
    clearstatcache();
    $live = file_exists($backup . $name);
    @unlink($store . $name);
    return !$live;
}
/** Zakazuje nastavení PHP (open_basedir) číst složku nad webem, kam hosting zálohu připojí? */
function zalohy_blocked(?string $store = null, ?string $allowed = null): bool
{
    $space = dirname((string) realpath($store ?? ROOT_STORAGE), 2);
    $allowed = array_filter(explode(PATH_SEPARATOR, $allowed ?? (string) ini_get('open_basedir')), fn($d) => $d !== '');
    foreach ($allowed as $dir) {
        $dir = rtrim($dir, '/');
        if ($dir === '' || $space === $dir || str_starts_with($space . '/', $dir . '/')) {
            return false;
        }
    }
    return $allowed !== [];
}
/** Soubory, které mají v záloze být: cesta od storage/ => [velikost, čas změny]. Provozní a dočasné soubory vynechá (BACKUP_SKIP). */
function zalohy_files(string $store): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($store, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $f) {
        $rel = ltrim(substr($f->getPathname(), strlen($store)), '/');
        if ($f->isFile() && !preg_match(BACKUP_SKIP, $rel)) {
            $out[$rel] = [(int) $f->getSize(), (int) $f->getMTime()];
        }
    }
    return $out;
}
/** Jde databáze ze zálohy použít? Zkopíruje ji (připojená záloha je jen pro čtení), otevře a zkontroluje. Vrací počet tabulek, nebo null. */
function zalohy_db_tables(string $file, string $tmp): ?int
{
    $copy = $tmp . '/kontrola-' . bin2hex(random_bytes(6)) . '.sqlite';
    try {
        if (!@copy($file, $copy)) {
            return null;
        }
        foreach (['-journal', '-wal'] as $s) {   // rozepsaná změna z okamžiku zálohy; SQLite ji při otevření dokončí, nebo vrátí
            if (is_file($file . $s)) {
                @copy($file . $s, $copy . $s);
            }
        }
        $pdo = new PDO('sqlite:' . $copy, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $n = $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok' ? (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn() : 0;
        $pdo = null;
        return $n > 0 ? $n : null;
    } catch (Throwable) {
        return null;
    } finally {
        foreach (['', '-journal', '-wal', '-shm'] as $s) {
            @unlink($copy . $s);
        }
    }
}
/**
 * Zkontroluje připojenou zálohu. Vrací ['at', 'found'] a u nalezené 'from' (čas zálohy podle nejnovějšího souboru), 'db' (databází),
 * 'db_ok', 'db_bad', 'db_left' (nestihlo se, cesty jsou v 'todo'), 'path' (složka zálohy), 'files' (souborů domů a služby), 'missing', 'differ' (jiný obsah podle velikosti), 'config', 'mysql'.
 * Chybějící se počítá jen soubor, který vznikl dřív než záloha; ostatní v ní být nemůžou.
 */
function zalohy_check(?string $store = null, float $seconds = ZALOHY_SECONDS): array
{
    $end = microtime(true) + $seconds;
    $store = (string) realpath($store ?? ROOT_STORAGE);
    $backup = zalohy_find($store);
    $r = ['at' => time(), 'found' => $backup !== null];
    if ($backup === null) {
        return $r + ['blocked' => zalohy_blocked($store)];
    }
    if (!zalohy_is_copy($backup, $store)) {
        return ['found' => false] + $r;
    }
    $old = zalohy_files($backup);
    $from = $old ? max(array_column($old, 1)) : 0;
    $r += ['from' => $from, 'db' => 0, 'db_ok' => 0, 'db_bad' => 0, 'db_left' => 0, 'files' => 0, 'missing' => 0, 'differ' => 0,
        'config' => isset($old['config.php']), 'mysql' => db_driver() === 'mysql'];
    foreach (zalohy_files($store) as $rel => [$size, $time]) {
        if (!str_ends_with($rel, '.sqlite')) {
            $r['files'] += isset($old[$rel]) ? 1 : 0;
            $r['missing'] += !isset($old[$rel]) && $time < $from ? 1 : 0;
            $r['differ'] += isset($old[$rel]) && $time < $from && $old[$rel][0] !== $size ? 1 : 0;
        } elseif (!isset($old[$rel])) {
            $r['missing'] += (int) @filectime($store . '/' . $rel) < $from ? 1 : 0;
        }
    }
    $todo = array_values(array_filter(array_keys($old), fn($f) => str_ends_with($f, '.sqlite')));
    return zalohy_dbs(['path' => $backup, 'db' => count($todo), 'todo' => $todo] + $r, $store, $end, 0);
}
/** Zkontroluje databáze z 'todo', dokud je čas, nejméně však $min (i velká databáze se tak jednou dočká). */
function zalohy_dbs(array $r, string $store, float $end, int $min): array
{
    for ($i = 0; $r['todo'] && ($i < $min || microtime(true) < $end); $i++) {
        $r[zalohy_db_tables($r['path'] . '/' . array_shift($r['todo']), $store . '/tmp') !== null ? 'db_ok' : 'db_bad']++;
    }
    $r['db_left'] = count($r['todo']);
    return $r;
}
/** Pokračuje v rozdělané kontrole. Když záloha mezitím zmizela (hosting ji po hodině odpojí), vrátí null a zbytek zůstane neověřený. */
function zalohy_step(array $r, ?string $store = null, float $seconds = ZALOHY_SECONDS): ?array
{
    $store = (string) realpath($store ?? ROOT_STORAGE);
    if (empty($r['todo']) || empty($r['path']) || !@is_file($r['path'] . '/' . $r['todo'][0])) {
        return null;
    }
    return zalohy_dbs(['at' => time()] + $r, $store, microtime(true) + $seconds, 1);
}
/** Je záloha v pořádku? Jen když web našel a otevřel všechno. */
function zalohy_ok(array $r): bool
{
    return zalohy_files_ok($r) && !$r['mysql'];
}
/** Jsou v pořádku soubory webu? Databáze domů v MySQL v nich nejsou. */
function zalohy_files_ok(array $r): bool
{
    return $r['found'] && $r['db_ok'] > 0 && $r['config'] && $r['db_bad'] + $r['db_left'] + $r['missing'] + $r['differ'] === 0;
}
/** Výsledek poslední kontroly, nebo null. */
function zalohy_state(): ?array
{
    $r = json_decode(pset('zalohy_kontrola'), true);
    return is_array($r) && !empty($r['at']) ? $r : null;
}
