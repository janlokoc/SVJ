<?php
declare(strict_types=1);

/*
 * Blok C – technika: protokoly a nálezy z revizí (rozšíření evidence revizí, funkce 'revize', edice Standard).
 *
 * - Protokol (revizní zpráva) se ukládá jako dokument kategorie 'technicke' (Revize a technická dokumentace),
 *   viditelný jen přihlášeným; k revizi ho váže tabulka revf_protocols.
 * - Nález: popis, závažnost, termín odstranění, kdo řeší (dodavatel z evidence), stav otevřený/odstraněný s datem.
 * - Denní úloha revf_daily(): e-mail správcům X dní před termínem odstranění a den po termínu (každý jednou).
 * - Přehled administrace ukazuje počet otevřených a prošlých nálezů (revf_dashboard_html přes $GLOBALS['EXT_DASHBOARD']).
 */

const REVF_SEVERITY = ['drobna' => 'Drobná – nebrání provozu', 'zavazna' => 'Závažná – odstranit v termínu', 'nebezpecna' => 'Nebezpečná – ohrožuje bezpečnost'];
const REVF_STATUS = ['open' => 'Otevřený', 'done' => 'Odstraněný'];
/** Kolik dní před termínem odstranění se správcům pošle připomínka (výchozí; nastavení revf_days). */
const REVF_REMIND_DAYS = 7;

$GLOBALS['EXT_DAILY'][] = 'revf_daily';
$GLOBALS['EXT_DASHBOARD'][] = 'revf_dashboard_html';

/** Založí tabulky modulu (jednou za požadavek a databázi). */
function revf_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS revf_protocols ($id, maintenance_id $int, document_id $int, done_date {$s(10)}, created_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS revf_findings ($id, maintenance_id $int, protocol_id $int, description $text, severity {$s(12)}, due_date {$s(10)},"
        . " supplier_id $int, status {$s(6)}, done_date {$s(10)}, note $text, created_at {$s(19)}, reminded_before {$s(10)}, reminded_after {$s(10)})$end");
}

/** Revize a údaje formuláře nálezu z $in (POST). Vrací [data, chyby]. */
function revf_input(array $in): array
{
    $g = fn(string $k) => trim((string) ($in[$k] ?? ''));
    $d = ['description' => mb_substr($g('description'), 0, 2000), 'severity' => $g('severity'), 'due_date' => $g('due_date'), 'supplier_id' => (int) $g('supplier_id'),
        'status' => $g('status') === 'done' ? 'done' : 'open', 'done_date' => $g('done_date'), 'note' => mb_substr($g('note'), 0, 1000), 'protocol_id' => (int) $g('protocol_id')];
    $errors = [];
    if ($d['description'] === '') {
        $errors[] = 'Popište nález (co revizní technik zjistil).';
    }
    if (!isset(REVF_SEVERITY[$d['severity']])) {
        $errors[] = 'Vyberte závažnost nálezu.';
    }
    if ($d['due_date'] !== '' && !valid_date($d['due_date'])) {
        $errors[] = 'Termín odstranění: zadejte platné datum.';
    }
    if ($d['supplier_id'] && !val('SELECT 1 FROM suppliers WHERE id = ?', [$d['supplier_id']])) {
        $errors[] = 'Vybraný dodavatel v evidenci není.';
    }
    if ($d['status'] === 'done') {
        $d['done_date'] = $d['done_date'] === '' ? date('Y-m-d') : $d['done_date'];
        if (!valid_date($d['done_date']) || $d['done_date'] > date('Y-m-d')) {
            $errors[] = 'Datum odstranění: zadejte platné datum (nejpozději dnes).';
        }
    } else {
        $d['done_date'] = '';
    }
    return [$d, $errors];
}
/** Uloží nový nález (id = 0) nebo změní existující. Vrací id. */
function revf_save(int $maintenanceId, array $d, int $id = 0): int
{
    revf_ready();
    $protocol = $d['protocol_id'] && val('SELECT 1 FROM revf_protocols WHERE id = ? AND maintenance_id = ?', [$d['protocol_id'], $maintenanceId]) ? $d['protocol_id'] : 0;
    if ($id) {
        $old = one('SELECT * FROM revf_findings WHERE id = ?', [$id]);
        // Nový termín odstranění = nové připomínky.
        $resetRemind = $old && $old['due_date'] !== $d['due_date'];
        q('UPDATE revf_findings SET description = ?, severity = ?, due_date = ?, supplier_id = ?, status = ?, done_date = ?, note = ?, protocol_id = ?'
            . ($resetRemind ? ", reminded_before = '', reminded_after = ''" : '') . ' WHERE id = ? AND maintenance_id = ?',
            [$d['description'], $d['severity'], $d['due_date'], $d['supplier_id'], $d['status'], $d['done_date'], $d['note'], $protocol, $id, $maintenanceId]);
        return $id;
    }
    q('INSERT INTO revf_findings (maintenance_id, protocol_id, description, severity, due_date, supplier_id, status, done_date, note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$maintenanceId, $protocol, $d['description'], $d['severity'], $d['due_date'], $d['supplier_id'], $d['status'], $d['done_date'], $d['note'], date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
/** Označí nález jako odstraněný k datu (výchozí dnes). */
function revf_close(int $id, string $date = ''): bool
{
    revf_ready();
    $date = $date === '' ? date('Y-m-d') : $date;
    if (!valid_date($date) || $date > date('Y-m-d')) {
        return false;
    }
    return q("UPDATE revf_findings SET status = 'done', done_date = ? WHERE id = ? AND status = 'open'", [$date, $id])->rowCount() > 0;
}
/**
 * Uloží protokol k revizi: soubor jako dokument kategorie „Revize a technická dokumentace“ jen pro přihlášené.
 * $file = [filename, original_name, size] z store_upload(). Vrací id protokolu.
 */
function revf_protocol_add(array $m, array $file, string $doneDate): int
{
    revf_ready();
    $title = 'Revizní zpráva – ' . $m['title'] . ($doneDate !== '' ? ' (' . cz_date($doneDate) . ')' : '');
    q("INSERT INTO documents (title, category, visibility, filename, original_name, size, doc_date) VALUES (?, 'technicke', 'residents', ?, ?, ?, ?)",
        [mb_substr($title, 0, 250), $file[0], $file[1], $file[2], $doneDate !== '' ? $doneDate : date('Y-m-d')]);
    $docId = (int) db()->lastInsertId();
    q('INSERT INTO revf_protocols (maintenance_id, document_id, done_date, created_at) VALUES (?,?,?,?)', [(int) $m['id'], $docId, $doneDate, date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
/** Protokoly revize (nejnovější první), s údaji dokumentu. Smazaný dokument se vynechá. */
function revf_protocols(int $maintenanceId): array
{
    revf_ready();
    return all('SELECT p.*, d.title, d.original_name, d.size FROM revf_protocols p JOIN documents d ON d.id = p.document_id WHERE p.maintenance_id = ? ORDER BY p.done_date DESC, p.id DESC', [$maintenanceId]);
}
/** Smaže protokol i jeho dokument; nálezy zůstanou (bez vazby na protokol). */
function revf_protocol_delete(int $maintenanceId, int $protocolId): bool
{
    revf_ready();
    $p = one('SELECT * FROM revf_protocols WHERE id = ? AND maintenance_id = ?', [$protocolId, $maintenanceId]);
    if (!$p) {
        return false;
    }
    delete_document((int) $p['document_id']);
    q('DELETE FROM revf_protocols WHERE id = ?', [$protocolId]);
    q('UPDATE revf_findings SET protocol_id = 0 WHERE protocol_id = ?', [$protocolId]);
    return true;
}
/**
 * Nálezy s názvem revize a dodavatele. $filter: 'open' (otevřené), 'all'; $maintenanceId omezí na jednu revizi.
 * Otevřené jsou seřazené podle termínu (bez termínu na konci).
 */
function revf_findings(string $filter = 'open', int $maintenanceId = 0): array
{
    revf_ready();
    $where = [];
    $args = [];
    if ($filter === 'open') {
        $where[] = "f.status = 'open'";
    }
    if ($maintenanceId) {
        $where[] = 'f.maintenance_id = ?';
        $args[] = $maintenanceId;
    }
    return all('SELECT f.*, m.title revize, s.name supplier, s.phone supplier_phone, s.email supplier_email FROM revf_findings f'
        . ' LEFT JOIN maintenance m ON m.id = f.maintenance_id LEFT JOIN suppliers s ON s.id = f.supplier_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . " ORDER BY f.status = 'done', f.due_date = '', f.due_date, f.id", $args);
}
/** Stav termínu otevřeného nálezu: 'overdue' (po termínu), 'soon' (do X dní), ''. */
function revf_state(array $f, ?string $today = null): string
{
    $today ??= date('Y-m-d');
    if ($f['status'] !== 'open' || $f['due_date'] === '') {
        return '';
    }
    return $f['due_date'] < $today ? 'overdue' : ($f['due_date'] <= date('Y-m-d', strtotime($today . ' +' . revf_remind_days() . ' days')) ? 'soon' : '');
}
function revf_remind_days(): int
{
    return setting_int('revf_days', REVF_REMIND_DAYS, 1, 60);
}
/** Počty pro přehled: ['open' => otevřené, 'overdue' => po termínu]. */
function revf_counts(?string $today = null): array
{
    revf_ready();
    $today ??= date('Y-m-d');
    return ['open' => (int) val("SELECT COUNT(*) FROM revf_findings WHERE status = 'open'"),
        'overdue' => (int) val("SELECT COUNT(*) FROM revf_findings WHERE status = 'open' AND due_date <> '' AND due_date < ?", [$today])];
}
/** Počet otevřených nálezů podle revize: [maintenance_id => n]. */
function revf_open_by_revision(): array
{
    revf_ready();
    return array_map('intval', array_column(all("SELECT maintenance_id, COUNT(*) n FROM revf_findings WHERE status = 'open' GROUP BY maintenance_id"), 'n', 'maintenance_id'));
}

/**
 * Denní úloha: správcům jeden e-mail s nálezy, kterým se blíží termín odstranění (revf_days dní předem),
 * a s nálezy den po termínu. Každý nález se v každé fázi připomene jen jednou (pro daný termín). Vrací počet připomenutých nálezů.
 */
function revf_daily(?string $today = null): int
{
    if (function_exists('plan_has') && !plan_has('revize')) {
        return 0;
    }
    revf_ready();
    $today ??= date('Y-m-d');
    $soonLimit = date('Y-m-d', strtotime($today . ' +' . revf_remind_days() . ' days'));
    $open = all("SELECT f.*, m.title revize, s.name supplier FROM revf_findings f LEFT JOIN maintenance m ON m.id = f.maintenance_id LEFT JOIN suppliers s ON s.id = f.supplier_id"
        . " WHERE f.status = 'open' AND f.due_date <> '' ORDER BY f.due_date, f.id");
    $before = array_values(array_filter($open, fn($f) => $f['due_date'] >= $today && $f['due_date'] <= $soonLimit && $f['reminded_before'] !== $f['due_date']));
    $after = array_values(array_filter($open, fn($f) => $f['due_date'] < $today && $f['reminded_after'] !== $f['due_date']));
    if (!$before && !$after) {
        return 0;
    }
    $line = fn($f) => '- ' . ($f['revize'] ?? 'Revize') . ': ' . mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $f['description']), 0, 160, '…')
        . ' (' . (REVF_SEVERITY[$f['severity']] ?? '') . '; termín ' . cz_date($f['due_date']) . ($f['supplier'] ? '; řeší ' . $f['supplier'] : '') . ')';
    $text = "Dobrý den,\n\n";
    if ($after) {
        $text .= "tyto nálezy z revizí jsou po termínu odstranění:\n\n" . implode("\n", array_map($line, $after)) . "\n\n";
    }
    if ($before) {
        $text .= ($after ? 'A blíží' : 'blíží') . " se termín odstranění těchto nálezů:\n\n" . implode("\n", array_map($line, $before)) . "\n\n";
    }
    $text .= 'Přehled nálezů a zápis odstranění: ' . absolute_url('/admin/revize/nalezy') . "\n";
    $subject = ($after ? 'Nálezy z revizí po termínu' : 'Blíží se termín odstranění nálezu z revize') . ' – ' . site('name');
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        send_mail($a['email'], $subject, $text);
    }
    if (function_exists('push_notify') && function_exists('push_admin_ids')) {
        push_notify(push_admin_ids(), site('name'), $after ? 'Nálezy z revizí po termínu: ' . count($after) : 'Blíží se termín odstranění nálezu z revize', '/admin/revize/nalezy');
    }
    foreach ($before as $f) {
        q('UPDATE revf_findings SET reminded_before = ? WHERE id = ?', [$f['due_date'], $f['id']]);
    }
    foreach ($after as $f) {
        q('UPDATE revf_findings SET reminded_after = ? WHERE id = ?', [$f['due_date'], $f['id']]);
    }
    return count($before) + count($after);
}

/** Řádek do přehledu administrace: počet otevřených a prošlých nálezů (nic, když žádné nejsou). */
function revf_dashboard_html(): string
{
    if (function_exists('plan_has') && !plan_has('revize')) {
        return '';
    }
    $c = revf_counts();
    if (!$c['open']) {
        return '';
    }
    return '<div class="flash flash-' . ($c['overdue'] ? 'error' : 'info') . '">Otevřené nálezy z revizí: <strong>' . $c['open'] . '</strong>'
        . ($c['overdue'] ? ', z toho po termínu odstranění: <strong>' . $c['overdue'] . '</strong>' : '') . '. <a href="' . e(url('/admin/revize/nalezy')) . '">Zobrazit nálezy</a></div>';
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'revf_ready', 'tables' => ['revf_protocols', 'revf_findings']];
