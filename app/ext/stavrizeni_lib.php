<?php
declare(strict_types=1);

/*
 * Stavební řízení (návrh #49). Jsou-li účastníkem řízení o povolení záměru vlastníci jednotek, je jejich zástupcem
 * společenství vlastníků jednotek (zákon č. 283/2021 Sb., stavební zákon, § 183). Stavební úřad vyrozumí účastníky
 * o zahájení řízení a vyzve je k podání námitek ve lhůtě 10 dnů od doručení výzvy (§ 188 odst. 1); námitky musí být
 * uplatněny nejpozději při ústním jednání, a nebylo-li nařízeno, ve lhůtě z vyrozumění – k později uplatněným úřad
 * přihlédne, jen týkají-li se později doplněných podkladů (§ 190 odst. 1). Ověřeno na znění verze 15 (1. 12. 2026) na zakonyprolidi.cz, znovu 19. 12. 2026.
 *
 * Výbor si zapíše každé vyrozumění, které společenství dostane (obvykle do datové schránky), a web hlídá lhůtu
 * pro námitky v „Co je potřeba“. Lhůta se předvyplní na 10 dnů od doručení; rozhodující je den z vyrozumění.
 */
const STAV_STATUS = ['open' => 'Lhůta běží', 'objected' => 'Námitky podány', 'no_objection' => 'Bez námitek', 'closed' => 'Řízení skončilo'];
const STAV_DEFAULT_DAYS = 10;   // § 188 odst. 1 stavebního zákona
const STAV_WATCH_DAYS = 30;     // v „Co je potřeba“ od 30 dnů před koncem lhůty (stejně jako revize)

$GLOBALS['EXT_ADMIN_NAV']['/admin/stavebni-rizeni'] = ['Stavební řízení', 'Agenda výboru'];
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'stav_ready', 'tables' => ['stav_rizeni']];

function stav_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'stav_rizeni'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'stav_rizeni'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS stav_rizeni (id $id, subject {$s(250)}, authority {$s(200)}, ref_no {$s(100)}, received_on {$s(10)},"
        . " deadline {$s(10)}, hearing_on {$s(10)}, status {$s(20)}, note $text, created_at {$s(19)}, created_by {$s(191)})$end");
}

/** Lhůta pro námitky podle § 188 odst. 1: 10 dnů od doručení výzvy (RRRR-MM-DD), '' když datum doručení chybí. */
function stav_default_deadline(string $receivedOn): string
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $receivedOn) && strtotime($receivedOn) ? date('Y-m-d', strtotime($receivedOn . ' +' . STAV_DEFAULT_DAYS . ' days')) : '';
}

/** Uloží nové (nebo upraví existující) řízení. Vrací id, nebo pole chyb [pole => text]. */
function stav_save(array $in, string $byName = '', int $id = 0): int|array
{
    stav_ready();
    $date = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) ($in[$k] ?? ''))) ? trim((string) $in[$k]) : '';
    $v = [
        'subject' => mb_substr(trim((string) ($in['subject'] ?? '')), 0, 250),
        'authority' => mb_substr(trim((string) ($in['authority'] ?? '')), 0, 200),
        'ref_no' => mb_substr(trim((string) ($in['ref_no'] ?? '')), 0, 100),
        'received_on' => $date('received_on'),
        'deadline' => $date('deadline'),
        'hearing_on' => $date('hearing_on'),
        'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 5000),
    ];
    $err = [];
    if ($v['subject'] === '') {
        $err['subject'] = 'Napište, čeho se řízení týká.';
    }
    if ($v['received_on'] === '') {
        $err['received_on'] = 'Zadejte den, kdy společenství vyrozumění dostalo.';
    }
    if ($v['deadline'] === '') {
        $v['deadline'] = stav_default_deadline($v['received_on']);
    } elseif ($v['received_on'] !== '' && $v['deadline'] < $v['received_on']) {
        $err['deadline'] = 'Lhůta pro námitky nemůže skončit dřív, než vyrozumění přišlo.';
    }
    if ($err) {
        return $err;
    }
    if ($id && stav_get($id)) {
        q('UPDATE stav_rizeni SET subject = ?, authority = ?, ref_no = ?, received_on = ?, deadline = ?, hearing_on = ?, note = ? WHERE id = ?',
            [$v['subject'], $v['authority'], $v['ref_no'], $v['received_on'], $v['deadline'], $v['hearing_on'], $v['note'], $id]);
        return $id;
    }
    q('INSERT INTO stav_rizeni (subject, authority, ref_no, received_on, deadline, hearing_on, status, note, created_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$v['subject'], $v['authority'], $v['ref_no'], $v['received_on'], $v['deadline'], $v['hearing_on'], 'open', $v['note'], date('Y-m-d H:i:s'), mb_substr($byName, 0, 191)]);
    return (int) db()->lastInsertId();
}
function stav_get(int $id): ?array
{
    stav_ready();
    return one('SELECT * FROM stav_rizeni WHERE id = ?', [$id]) ?: null;
}
/** Řízení: nejdřív ta, ve kterých běží lhůta (podle konce lhůty), pak ostatní od nejnovějšího. */
function stav_list(): array
{
    stav_ready();
    return all("SELECT * FROM stav_rizeni ORDER BY CASE WHEN status = 'open' THEN 0 ELSE 1 END, CASE WHEN status = 'open' THEN deadline END, received_on DESC, id DESC");
}
function stav_set_status(int $id, string $status): bool
{
    if (!isset(STAV_STATUS[$status]) || !stav_get($id)) {
        return false;
    }
    q('UPDATE stav_rizeni SET status = ? WHERE id = ?', [$status, $id]);
    return true;
}
function stav_delete(int $id): void
{
    stav_ready();
    q('DELETE FROM stav_rizeni WHERE id = ?', [$id]);
}

/** Zdroj „Co je potřeba“: řízení, ve kterých běží lhůta pro námitky (30 dnů předem a po jejím konci). */
function ap_src_stav(string $today): array
{
    stav_ready();
    $out = [];
    foreach (all("SELECT * FROM stav_rizeni WHERE status = 'open' AND deadline <> '' AND deadline <= ? ORDER BY deadline", [ap_add_days($today, STAV_WATCH_DAYS)]) as $r) {
        $late = $r['deadline'] < $today;
        $why = $late
            ? 'Lhůta pro námitky skončila ' . cz_date($r['deadline']) . '. K později podaným námitkám stavební úřad přihlédne, jen týkají-li se později doplněných podkladů (§ 190 stavebního zákona). Pokud námitky nepodáváte, označte řízení jako vyřízené.'
            : 'Společenství zastupuje vlastníky jednotek. Námitky je třeba podat do ' . cz_date($r['deadline']) . ($r['authority'] !== '' ? ' (' . $r['authority'] . ')' : '') . '; zvažte, zda vlastníky informovat.';
        $out[] = ap_item('stav:' . $r['id'], 'Stavební řízení', 'Námitky ve stavebním řízení: ' . mb_strimwidth($r['subject'], 0, 90, '…'), $why,
            $r['deadline'], '/admin/stavebni-rizeni#r' . $r['id'], $r['status'] . '|' . $r['deadline'], $today);
    }
    return $out;
}
