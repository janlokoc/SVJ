<?php
declare(strict_types=1);

/*
 * Doklad o doručení měsíčních informací o spotřebě (návrh #11): komu a kdy odešlo upozornění (meter_notice_send) a kdo si
 * informaci na webu otevřel. Výbor tím při kontrole nebo sporu doloží, že každý byt informaci dostal (zákon 67/2013 Sb., § 8a).
 */

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'mnotice_ready', 'tables' => ['meter_notice_log', 'meter_notice_view']];
function mnotice_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $have = $mysql ? array_map('strval', $pdo->query("SHOW TABLES LIKE 'meter_notice%'")->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'meter_notice%'")->fetchAll(PDO::FETCH_COLUMN));
    if (!in_array('meter_notice_log', $have, true)) {
        $pdo->exec("CREATE TABLE meter_notice_log ($id, ym {$s(7)}, unit_id $int, user_id $int, email {$s(190)}, sent_at {$s(19)}, ok $int)$end");
        $pdo->exec('CREATE INDEX meter_notice_log_ym ON meter_notice_log (ym, unit_id)');
    }
    if (!in_array('meter_notice_view', $have, true)) {
        $pdo->exec("CREATE TABLE meter_notice_view (ym {$s(7)}, user_id $int, viewed_at {$s(19)}, PRIMARY KEY (ym, user_id))$end");
    }
}

/** Zápis odeslaného upozornění pro každou jednotku příjemce (volá meter_notice_send). */
function mnotice_log(string $ym, int $userId, string $email, array $unitIds, bool $ok): void
{
    mnotice_ready();
    foreach ($unitIds as $u) {
        q('INSERT INTO meter_notice_log (ym, unit_id, user_id, email, sent_at, ok) VALUES (?,?,?,?,?,?)', [$ym, (int) $u, $userId, $email, date('Y-m-d H:i:s'), $ok ? 1 : 0]);
    }
}

/** Obyvatel otevřel Odečty: zapíše první zobrazení za měsíce, o kterých dostal upozornění. */
function mnotice_viewed(int $userId, ?string $now = null): void
{
    mnotice_ready();
    $now ??= date('Y-m-d H:i:s');
    foreach (all('SELECT DISTINCT ym FROM meter_notice_log WHERE user_id = ? AND ok = 1', [$userId]) as $r) {
        if (!one('SELECT 1 FROM meter_notice_view WHERE ym = ? AND user_id = ?', [$r['ym'], $userId])) {
            q('INSERT INTO meter_notice_view (ym, user_id, viewed_at) VALUES (?,?,?)', [$r['ym'], $userId, $now]);
        }
    }
}

/** Protokol za měsíc: jednotky s daty, a u každé příjemci (jméno, e-mail, kdy odešlo, zda úspěšně, kdy si otevřel). */
function mnotice_protocol(string $ym): array
{
    mnotice_ready();
    $start = $ym . '-01';
    $units = all('SELECT DISTINCT un.* FROM units un JOIN readings r ON r.unit_id = un.id WHERE r.read_date BETWEEN ? AND ? ORDER BY un.entrance, un.number', [$start, date('Y-m-t', strtotime($start))]);
    $rows = [];
    foreach ($units as $un) {
        $rec = all('SELECT l.*, u.name, v.viewed_at FROM meter_notice_log l LEFT JOIN users u ON u.id = l.user_id LEFT JOIN meter_notice_view v ON v.ym = l.ym AND v.user_id = l.user_id
            WHERE l.ym = ? AND l.unit_id = ? ORDER BY l.sent_at', [$ym, $un['id']]);
        $rows[] = ['unit' => $un, 'recipients' => $rec, 'delivered' => (bool) array_filter($rec, fn($r) => (int) $r['ok'] === 1)];
    }
    return $rows;
}
