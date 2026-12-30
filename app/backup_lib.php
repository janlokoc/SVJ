<?php
declare(strict_types=1);

/*
 * Úplná záloha dat služby pro pravidelné stažení mimo hosting (GitHub Actions ji zašifruje a uloží).
 * Obsah: databáze (konzistentní kopie přes VACUUM INTO; u MySQL výpis tabulek každého domu do data-mysql.json), nahrané soubory, hlášení, klíče pro upozornění,
 * certifikáty a storage/config.php. Bez přihlášení (sessions), fronty e-mailů a dočasných souborů (i příloh odpovědí e-mailem čekajících na web domu).
 * Adresa /zaloha/<klíč>, klíč v storage/config.php jako 'backup_key' (jiný než pro cron).
 */

const BACKUP_SKIP = '~(^|/)([a-z-]*sessions|tmp)(/|$)|(^|/)mailq[.-]|\.lock$|\.tick$|\.pending$|(^|/)instalacni-kod|^obnova-2fa|^prevody(/|$)|^obnova-pristupu|^mail-staging\.log$|^inbound/files(/|$)|^inbound/pending-.*\.flag$|\.sqlite-(wal|shm|journal)$~';

/** Neúspěšných pokusů o stažení zálohy z jedné adresy za hodinu, po kterých se adresa na hodinu zablokuje. */
const BACKUP_FAIL_LIMIT = 5;

function backup_fail_file(): string
{
    return ROOT_STORAGE . '/backup-fails.json';
}
/** Pokusy z adresy za poslední hodinu. */
function backup_fails(string $ip): int
{
    $all = is_file(backup_fail_file()) ? (array) json_decode((string) file_get_contents(backup_fail_file()), true) : [];
    return count(array_filter((array) ($all[$ip] ?? []), fn($t) => $t > time() - 3600));
}
function backup_blocked(string $ip): bool
{
    return backup_fails($ip) >= BACKUP_FAIL_LIMIT;
}
/**
 * Ověří klíč zálohy z hlavičky X-Backup-Key. Klíč v adrese (/zaloha/<klíč>) se už nepřijímá – pokus se jen zapíše.
 * Neúspěch se zaznamená (soubor + záznamy platformy) a po BACKUP_FAIL_LIMIT pokusech za hodinu je adresa zablokovaná.
 */
function backup_auth_ok(string $header, bool $keyInUrl, string $ip): bool
{
    if (backup_blocked($ip)) {
        return false;
    }
    $key = (string) (app_config()['backup_key'] ?? '');
    $ok = !$keyInUrl && $key !== '' && strlen($key) >= 32 && $header !== '' && hash_equals($key, $header);
    if (!$ok) {
        $all = is_file(backup_fail_file()) ? (array) json_decode((string) file_get_contents(backup_fail_file()), true) : [];
        $all = array_filter(array_map(fn($l) => array_values(array_filter((array) $l, fn($t) => $t > time() - 86400)), $all));
        $all[$ip][] = time();
        @file_put_contents(backup_fail_file(), json_encode(array_slice($all, -500, null, true)), LOCK_EX);
        $why = $keyInUrl ? 'klíč v adrese (už se nepřijímá)' : ($header === '' ? 'chybí klíč' : 'špatný klíč');
        error_log('SVJ web, záloha: odmítnuto z ' . $ip . ' – ' . $why);
        if (function_exists('platform_log') && function_exists('platform_enabled') && platform_enabled()) {
            platform_log('Záloha: odmítnutý pokus', $ip . ' · ' . $why);
        }
    }
    return $ok;
}
/** Sestaví ZIP se zálohou do dočasného souboru a vrátí jeho cestu (volající ho po odeslání smaže). $leave: co vynechat (dostane cestu od storage/). */
function backup_build(?callable $leave = null): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Na serveru chybí rozšíření PHP zip.');
    }
    @set_time_limit(300);
    $root = rtrim(ROOT_STORAGE, '/');
    $tmp = $root . '/tmp';
    @mkdir($tmp, 0775, true);
    $zipPath = $tmp . '/zaloha-' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Zálohu nejde vytvořit.');
    }
    $copies = [];
    $count = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($it as $file) {
        $path = $file->getPathname();
        $rel = ltrim(substr($path, strlen($root)), '/');
        if (!$file->isFile() || preg_match(BACKUP_SKIP, $rel) || ($leave && $leave($rel))) {
            continue;
        }
        if (str_ends_with($rel, '.sqlite')) {
            // Konzistentní kopie i za běhu webu; při chybě aspoň samotný soubor.
            $copy = $tmp . '/db-' . bin2hex(random_bytes(6)) . '.sqlite';
            try {
                $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 20]);
                $pdo->exec('VACUUM INTO ' . $pdo->quote($copy));
                $pdo = null;
                $zip->addFile($copy, 'storage/' . $rel);
                $copies[] = $copy;
            } catch (Throwable $e) {
                $zip->addFile($path, 'storage/' . $rel);
            }
        } else {
            $zip->addFile($path, 'storage/' . $rel);
        }
        $count++;
    }
    // MySQL/MariaDB: databáze domů nejsou soubory ve storage/ – bez tohoto výpisu by záloha data domů vůbec neobsahovala.
    // Každý dům: všechny tabulky v jednom čtení (transakce = konzistentní snímek InnoDB), formát svj-backup-1 jako
    // data.json v záloze domu; obnova: php tools/restore-backup.php storage/tenants/<dům>/data-mysql.json (s SVJ_TENANT=<dům>).
    if (db_driver() === 'mysql' && function_exists('tenant_pdo')) {
        foreach (pq('SELECT slug FROM tenants ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN) as $slug) {
            if ($leave && $leave('tenants/' . $slug . '/data-mysql.json')) {
                continue;
            }
            $pdo = tenant_pdo((string) $slug);
            $data = ['format' => 'svj-backup-1', 'created' => date('c'), 'tables' => []];
            $pdo->beginTransaction();
            try {
                foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
                    $data['tables'][$t] = $pdo->query('SELECT * FROM `' . str_replace('`', '', (string) $t) . '`')->fetchAll(PDO::FETCH_ASSOC);
                }
            } finally {
                $pdo->commit();
            }
            $zip->addFromString('storage/tenants/' . $slug . '/data-mysql.json', (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            $count++;
        }
    }
    $zip->addFromString('ZALOHA.txt', "Záloha dat služby " . (function_exists('platform_main_domain') ? platform_main_domain() : '') . "\nVytvořeno: " . date('Y-m-d H:i:s')
        . "\nSouborů: $count\nObnovení: obsah složky storage/ nahrajte do storage/ na serveru (při zastaveném webu), viz README – Záloha.\n");
    $zip->close();
    foreach ($copies as $c) {
        @unlink($c);
    }
    return $zipPath;
}
/**
 * Zápis do záznamů konzole o stažení zálohy: [akce, podrobnosti]. Záloha se stahuje jen klíčem zálohy (hlavička
 * X-Backup-Key), bez přihlášení – proto u záznamu není jméno. Text říká, že takhle ji každou noc stahuje úloha
 * v GitHub Actions (adresa pak patří Microsoft Azure), ať provozovatel nehledá, kdo to byl.
 */
function backup_log_entry(int $bytes, string $ip): array
{
    return ['Záloha stažena klíčem zálohy', round($bytes / 1048576, 1) . ' MB · ' . $ip
        . ' · bez přihlášení; takto ji každou noc stahuje automatická záloha (GitHub Actions, adresy Microsoft Azure)'];
}
/** Odešle zálohu jako soubor ke stažení a smaže dočasné soubory. */
function backup_send(): never
{
    try {
        $zipPath = backup_build();
    } catch (Throwable $e) {
        error_log('SVJ web, záloha: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Zálohu se nepodařilo vytvořit.\n";
        exit;
    }
    if (function_exists('platform_log') && platform_enabled()) {
        platform_log(...backup_log_entry((int) filesize($zipPath), client_ip()));
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="zaloha-' . date('Y-m-d') . '.zip"');
    header('Content-Length: ' . filesize($zipPath));
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    readfile($zipPath);
    @unlink($zipPath);
    // Zbytky po přerušených zálohách
    foreach (glob(rtrim(ROOT_STORAGE, '/') . '/tmp/{zaloha-*.zip,db-*.sqlite}', GLOB_BRACE) ?: [] as $old) {
        if (filemtime($old) < time() - 3600) {
            @unlink($old);
        }
    }
    exit;
}
