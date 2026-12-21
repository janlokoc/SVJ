<?php
declare(strict_types=1);

/*
 * Dodržování pravidel domu u jednotky (návrh #51, krok 2). Výbor přiřadí hlášení „Porušení domovního řádu“ k jednotce,
 * které se týká, a u jednotky vidí jejich přehled. Trvá-li porušování, vystaví písemnou výstrahu podle § 1184 občanského
 * zákoníku: důvod, upozornění na možnost návrhu na nařízení prodeje jednotky a přiměřená lhůta, nejméně 30 dnů (odst. 2).
 * Web zapíše den doručení a po uplynutí lhůty připomene v „Co je potřeba“ zhodnocení nápravy; s návrhem soudu musí
 * souhlasit většina všech vlastníků (odst. 3). Znění ověřeno 20. 12. 2026 (zakonyprolidi.cz, verze 18).
 * Jen evidence a podklady – žádná právní rada.
 */
const WARN_MIN_DAYS = 30;   // § 1184 odst. 2 občanského zákoníku

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'warn_ready', 'tables' => ['breach_links', 'unit_warnings']];
$GLOBALS['EXT_UNIT_PANELS'][] = fn(int $unitId): string => warn_unit_panel($unitId);

function warn_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $have = $mysql ? array_map('strval', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN));
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    if (!in_array('breach_links', $have, true)) {
        $pdo->exec('CREATE TABLE breach_links (zadost_id ' . ($mysql ? 'INT' : 'INTEGER') . " NOT NULL PRIMARY KEY, unit_id $int, linked_at {$s(19)}, linked_by {$s(191)})$end");
    }
    if (!in_array('unit_warnings', $have, true)) {
        $pdo->exec("CREATE TABLE unit_warnings (id $id, unit_id $int, reason $text, days $int, delivered_on {$s(10)}, created_at {$s(19)}, created_by {$s(191)})$end");
    }
}

/** Přiřadí hlášení porušení domovního řádu k jednotce ($unitId 0 = zrušit přiřazení). Chyba jako text, jinak null. */
function breach_link(int $zadostId, int $unitId, string $byName): ?string
{
    warn_ready();
    zadost_ready();
    if (!one("SELECT id FROM zadosti WHERE id = ? AND type = 'domovni-rad'", [$zadostId])) {
        return 'Hlášení neexistuje nebo není o porušení domovního řádu.';
    }
    q('DELETE FROM breach_links WHERE zadost_id = ?', [$zadostId]);
    if ($unitId === 0) {
        return null;
    }
    if (!one('SELECT id FROM units WHERE id = ?', [$unitId])) {
        return 'Jednotka neexistuje.';
    }
    q('INSERT INTO breach_links (zadost_id, unit_id, linked_at, linked_by) VALUES (?,?,?,?)', [$zadostId, $unitId, date('Y-m-d H:i:s'), mb_substr($byName, 0, 191)]);
    return null;
}
function breach_unit_of(int $zadostId): int
{
    warn_ready();
    return (int) (val('SELECT unit_id FROM breach_links WHERE zadost_id = ?', [$zadostId]) ?: 0);
}
/** Hlášení přiřazená k jednotce, nejnovější první: [id, created_at, subject, where, status]. */
function breach_reports(int $unitId): array
{
    warn_ready();
    zadost_ready();
    return array_map(function ($r) {
        $d = (array) json_decode((string) $r['data'], true);
        return ['id' => (int) $r['id'], 'created_at' => (string) $r['created_at'], 'subject' => (string) ($d['subject'] ?? ''), 'where' => (string) ($d['where'] ?? ''), 'status' => (string) $r['status']];
    }, all("SELECT z.* FROM breach_links b JOIN zadosti z ON z.id = b.zadost_id WHERE b.unit_id = ? ORDER BY z.created_at DESC, z.id DESC", [$unitId]));
}

/** Vystaví výstrahu (zatím nedoručenou). Vrací id, nebo text chyby. */
function warn_create(int $unitId, string $reason, int $days, string $byName): int|string
{
    warn_ready();
    $reason = mb_substr(trim($reason), 0, 4000);
    if (!one('SELECT id FROM units WHERE id = ?', [$unitId])) {
        return 'Jednotka neexistuje.';
    }
    if ($reason === '') {
        return 'Napište, v čem vlastník porušuje povinnosti.';
    }
    if ($days < WARN_MIN_DAYS || $days > 365) {
        return 'Lhůta k nápravě musí být nejméně ' . WARN_MIN_DAYS . ' dnů (§ 1184 odst. 2).';
    }
    q('INSERT INTO unit_warnings (unit_id, reason, days, delivered_on, created_at, created_by) VALUES (?,?,?,?,?,?)', [$unitId, $reason, $days, '', date('Y-m-d H:i:s'), mb_substr($byName, 0, 191)]);
    return (int) db()->lastInsertId();
}
function warn_get(int $id): ?array
{
    warn_ready();
    return one('SELECT * FROM unit_warnings WHERE id = ?', [$id]) ?: null;
}
function warn_list(int $unitId): array
{
    warn_ready();
    return all('SELECT * FROM unit_warnings WHERE unit_id = ? ORDER BY created_at DESC, id DESC', [$unitId]);
}
function warn_delivered(int $id, string $date): ?string
{
    if (!warn_get($id)) {
        return 'Výstraha neexistuje.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
        return 'Zadejte datum doručení.';
    }
    if ($date < substr((string) warn_get($id)['created_at'], 0, 10)) {
        return 'Výstraha nemohla být doručena dřív, než byla vystavena.';
    }
    q('UPDATE unit_warnings SET delivered_on = ? WHERE id = ?', [$date, $id]);
    return null;
}
/** Konec lhůty k nápravě (den doručení + lhůta), '' když výstraha ještě nebyla doručena. */
function warn_deadline(array $w): string
{
    return (string) $w['delivered_on'] === '' ? '' : date('Y-m-d', strtotime($w['delivered_on'] . ' +' . (int) $w['days'] . ' days'));
}
/** Text výstrahy podle § 1184 odst. 2: důvod, upozornění na možnost návrhu na prodej jednotky, lhůta. */
function warn_text(array $w): string
{
    return "Písemná výstraha podle § 1184 občanského zákoníku\n\n"
        . "Důvod výstrahy:\n" . trim((string) $w['reason']) . "\n\n"
        . 'Vyzýváme Vás, abyste porušování povinností ukončil(a) a sjednal(a) nápravu do ' . (int) $w['days'] . ' dnů od doručení této výstrahy. '
        . 'Upozorňujeme, že pokud budete své povinnosti i přes tuto výstrahu dál porušovat způsobem podstatně omezujícím nebo znemožňujícím výkon práv ostatních vlastníků jednotek, '
        . 'může společenství podat soudu návrh na nařízení prodeje jednotky (§ 1184 odst. 1 občanského zákoníku).';
}

/** Zdroj „Co je potřeba“: doručené výstrahy, jejichž lhůta k nápravě uplynula (do 60 dnů po ní). */
function ap_src_vystraha(string $today): array
{
    warn_ready();
    $out = [];
    foreach (all("SELECT w.*, un.entrance, un.number FROM unit_warnings w JOIN units un ON un.id = w.unit_id WHERE w.delivered_on <> ''") as $w) {
        $end = warn_deadline($w);
        if ($end === '' || $end > $today || $end < ap_add_days($today, -60)) {
            continue;
        }
        $out[] = ap_item('vystr:' . $w['id'], 'Dodržování pravidel domu', 'Uplynula lhůta z výstrahy: ' . unit_name($w),
            'Lhůta k nápravě skončila ' . cz_date($end) . '. Zhodnoťte, zda porušování skončilo. Návrh soudu na nařízení prodeje jednotky může podat jen společenství se souhlasem, který dá většina všech vlastníků jednotek (§ 1184 odst. 3).',
            $end, '/admin/jednotky/' . (int) $w['unit_id'] . '#dodrzovani', $end, $today, [], 'soon');
    }
    return $out;
}

/** Panel u jednotky v administraci: přiřazená hlášení, výstrahy a tlačítko Písemná výstraha. */
function warn_unit_panel(int $unitId): string
{
    $reports = breach_reports($unitId);
    $warns = warn_list($unitId);
    $ro = is_audit();
    $h = '<section class="card" id="dodrzovani"><h2>Dodržování pravidel domu</h2>';
    if (!$reports && !$warns) {
        $h .= '<p class="hint">Žádné hlášení porušení domovního řádu není k této jednotce přiřazené. Hlášení přiřadíte v Žádostech obyvatel u hlášení „Porušení domovního řádu“.</p>';
    }
    if ($reports) {
        $h .= '<h3>Hlášení porušení domovního řádu</h3><ul>';
        foreach ($reports as $r) {
            $h .= '<li><a href="' . e(url('/admin/zadosti/' . $r['id'])) . '">' . e(cz_date(substr($r['created_at'], 0, 10))) . '</a> – ' . e($r['subject']) . ($r['where'] !== '' ? ' <small class="muted">(' . e($r['where']) . ')</small>' : '') . '</li>';
        }
        $h .= '</ul>';
    }
    if ($warns) {
        $h .= '<h3>Písemné výstrahy</h3><ul class="warn-list">';
        foreach ($warns as $w) {
            $end = warn_deadline($w);
            $h .= '<li>Vystavena ' . e(cz_date(substr((string) $w['created_at'], 0, 10))) . ', lhůta ' . (int) $w['days'] . ' dnů · <a href="' . e(url('/admin/jednotky/' . $unitId . '/vystraha/' . (int) $w['id'])) . '">k tisku</a>'
                . ($w['delivered_on'] !== '' ? ' · doručena ' . e(cz_date($w['delivered_on'])) . ', lhůta do <strong>' . e(cz_date($end)) . '</strong>' : '');
            if ($w['delivered_on'] === '' && !$ro) {
                $h .= '<form method="post" action="' . e(url('/admin/jednotky/' . $unitId . '/vystraha/' . (int) $w['id'])) . '" class="inline-form">' . csrf_field()
                    . '<label>Doručena dne <input type="date" name="delivered_on" required></label><button class="btn btn-small btn-ghost" type="submit">Zapsat doručení</button></form>';
            }
            $h .= '</li>';
        }
        $h .= '</ul>';
    }
    if (!$ro) {
        $h .= '<p><a class="btn btn-ghost" href="' . e(url('/admin/jednotky/' . $unitId . '/vystraha')) . '">Písemná výstraha</a></p>';
    }
    return $h . '<p class="hint">Výstraha podle § 1184 občanského zákoníku musí uvést důvod, upozornit na možnost návrhu na nařízení prodeje jednotky a dát lhůtu nejméně 30 dnů. Nejde o právní radu.</p></section>';
}
