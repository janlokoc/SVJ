<?php
declare(strict_types=1);

/*
 * Schůze výboru (edice Standard, funkce 'schuze-vyboru') – samostatně od shromáždění vlastníků (/admin/terminy).
 *
 * - Schůze: datum, čas, místo nebo odkaz na online jednání, předsedající a zapisovatel, průběh jednání.
 * - Program: body schůze; bod může mít návrh usnesení, o kterém hlasují přítomní členové výboru (pro / proti / zdržel se).
 *   Usnesení je přijato, když pro hlasuje víc než polovina přítomných členů výboru a výbor je usnášeníschopný
 *   (přítomna je nadpoloviční většina členů výboru).
 * - Účast: členové výboru (funkce předseda, místopředseda, člen výboru, předseda společenství) se zapíší při založení schůze;
 *   u každého přítomen / omluven / nepřítomen. Hosté (kdokoli jiný) se doplní jménem.
 * - Pozvánka e-mailem: správcům webu a všem uživatelům s funkcí ve společenství.
 * - Zápis k tisku (/admin/schuze-vyboru/{id}/zapis) a zveřejnění zápisu vlastníkům jako dokument (nahraný PDF).
 * - Návrhy do programu: úkol lze „navrhnout do programu příští schůze výboru“ (app/ext/ukoly_lib.php); nabídne se u schůze.
 * Kontrolní komise vše vidí, nic nezmění (require_admin + skryté formuláře).
 */

/** Funkce, s nimiž je uživatel členem výboru (hlasuje na schůzi výboru). */
const CM_MEMBER_POSITIONS = ['predseda_svj', 'predseda', 'mistopredseda', 'clen_vyboru'];
const CM_ATTENDANCE = ['' => 'nevyplněno', 'present' => 'přítomen', 'excused' => 'omluven', 'absent' => 'nepřítomen'];
const CM_VOTES = ['yes' => 'pro', 'no' => 'proti', 'abstain' => 'zdržel se'];

$GLOBALS['EXT_ADMIN_NAV']['/admin/schuze-vyboru'] = ['Schůze výboru', 'Provoz domu'];

function cm_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'cm_meetings'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'cm_meetings'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS cm_meetings (id $id, title {$s(200)}, meet_date {$s(10)}, meet_time {$s(5)}, place {$s(200)}, online_url {$s(500)},"
        . " chair {$s(150)}, recorder {$s(150)}, notes $text, invited_at {$s(19)}, doc_id $int NOT NULL DEFAULT 0, created_at {$s(19)}, created_by $int NOT NULL DEFAULT 0)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cm_items (id $id, meeting_id $int NOT NULL, sort $int NOT NULL DEFAULT 0, title {$s(300)}, body $text, resolution $text,"
        . " task_id $int NOT NULL DEFAULT 0)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cm_attendance (id $id, meeting_id $int NOT NULL, user_id $int NOT NULL DEFAULT 0, name {$s(150)}, label {$s(80)},"
        . " member $int NOT NULL DEFAULT 0, status {$s(10)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cm_votes (item_id $int NOT NULL, attendance_id $int NOT NULL, vote {$s(10)}, PRIMARY KEY (item_id, attendance_id))$end");
    $pdo->exec('CREATE INDEX cm_items_meeting ON cm_items (meeting_id, sort)');
    $pdo->exec('CREATE INDEX cm_att_meeting ON cm_attendance (meeting_id)');
}

// ---------- Lidé ----------

/** Současní členové výboru (podle funkce u účtu). */
function cm_members(): array
{
    $in = implode(',', array_map(fn($p) => "'$p'", CM_MEMBER_POSITIONS));
    $order = "CASE position WHEN 'predseda_svj' THEN 0 WHEN 'predseda' THEN 1 WHEN 'mistopredseda' THEN 2 ELSE 3 END";
    return all("SELECT id, name, email, position FROM users WHERE active = 1 AND position IN ($in) ORDER BY $order, name");
}
/** Komu jde pozvánka: správci webu a všichni s funkcí ve společenství (výbor, kontrolní komise, správce domu). */
function cm_invitees(): array
{
    $out = [];
    foreach (all("SELECT id, name, email FROM users WHERE active = 1 AND (role = 'admin' OR position <> '') ORDER BY name") as $u) {
        if (filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            $out[strtolower($u['email'])] = $u;
        }
    }
    return array_values($out);
}

// ---------- Schůze ----------

/** Založí schůzi a zapíše do účasti současné členy výboru. Vrací id. */
function cm_create(array $d, int $by = 0): int
{
    cm_ready();
    q('INSERT INTO cm_meetings (title, meet_date, meet_time, place, online_url, chair, recorder, notes, invited_at, doc_id, created_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$d['title'] ?? 'Schůze výboru', $d['meet_date'], $d['meet_time'] ?? '', $d['place'] ?? '', $d['online_url'] ?? '', $d['chair'] ?? '', $d['recorder'] ?? '', '', '', 0, date('Y-m-d H:i:s'), $by]);
    $id = (int) db()->lastInsertId();
    cm_sync_members($id);
    return $id;
}
/** Kontrola údajů schůze z formuláře; vrací [data, chyby]. */
function cm_validate(array $in): array
{
    $d = [
        'title' => mb_substr(trim((string) ($in['title'] ?? '')), 0, 200),
        'meet_date' => trim((string) ($in['meet_date'] ?? '')),
        'meet_time' => trim((string) ($in['meet_time'] ?? '')),
        'place' => mb_substr(trim((string) ($in['place'] ?? '')), 0, 200),
        'online_url' => mb_substr(trim((string) ($in['online_url'] ?? '')), 0, 500),
        'chair' => mb_substr(trim((string) ($in['chair'] ?? '')), 0, 150),
        'recorder' => mb_substr(trim((string) ($in['recorder'] ?? '')), 0, 150),
    ];
    $errors = [];
    if ($d['title'] === '') {
        $d['title'] = 'Schůze výboru';
    }
    if (!valid_date($d['meet_date'])) {
        $errors[] = 'Zadejte datum schůze.';
    }
    if ($d['meet_time'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d['meet_time'])) {
        $errors[] = 'Čas zadejte ve tvaru HH:MM.';
    }
    if ($d['online_url'] !== '' && !preg_match('~^https://[^\s<>"]+$~i', $d['online_url'])) {
        $errors[] = 'Odkaz na online jednání musí začínat https://.';
    }
    return [$d, $errors];
}
function cm_get(int $id): ?array
{
    cm_ready();
    return one('SELECT * FROM cm_meetings WHERE id = ?', [$id]);
}
/** Doplní do účasti členy výboru, kteří v ní ještě nejsou (např. nově zvolený člen před schůzí). Zveřejněný zápis se nemění. */
function cm_sync_members(int $meetingId): void
{
    cm_ready();
    $m = one('SELECT doc_id FROM cm_meetings WHERE id = ?', [$meetingId]);
    if (!$m || (int) $m['doc_id']) {
        return;
    }
    $have = array_flip(array_map('intval', array_column(all('SELECT user_id FROM cm_attendance WHERE meeting_id = ? AND member = 1', [$meetingId]), 'user_id')));
    foreach (cm_members() as $u) {
        if (!isset($have[(int) $u['id']])) {
            q("INSERT INTO cm_attendance (meeting_id, user_id, name, label, member, status) VALUES (?,?,?,?,1,'')", [$meetingId, $u['id'], $u['name'], POSITIONS[$u['position']] ?? '']);
        }
    }
}
/** Účast: ['members' => [...], 'guests' => [...], 'present' => n přítomných členů, 'total' => n členů, 'quorate' => bool]. */
function cm_attendance(int $meetingId): array
{
    cm_ready();
    $rows = all('SELECT * FROM cm_attendance WHERE meeting_id = ? ORDER BY member DESC, id', [$meetingId]);
    $members = array_values(array_filter($rows, fn($r) => (int) $r['member'] === 1));
    $guests = array_values(array_filter($rows, fn($r) => (int) $r['member'] === 0));
    $present = count(array_filter($members, fn($r) => $r['status'] === 'present'));
    return ['members' => $members, 'guests' => $guests, 'present' => $present, 'total' => count($members), 'quorate' => count($members) > 0 && $present * 2 > count($members)];
}
function cm_set_status(int $meetingId, int $attendanceId, string $status): bool
{
    if (!array_key_exists($status, CM_ATTENDANCE)) {
        return false;
    }
    cm_ready();
    $ok = q('UPDATE cm_attendance SET status = ? WHERE id = ? AND meeting_id = ? AND member = 1', [$status, $attendanceId, $meetingId])->rowCount() > 0;
    if ($ok && $status !== 'present') {
        q('DELETE FROM cm_votes WHERE attendance_id = ?', [$attendanceId]);   // nepřítomný nehlasuje
    }
    return $ok;
}
function cm_add_guest(int $meetingId, string $name, string $label = ''): int
{
    cm_ready();
    $name = mb_substr(trim($name), 0, 150);
    if ($name === '') {
        return 0;
    }
    q("INSERT INTO cm_attendance (meeting_id, user_id, name, label, member, status) VALUES (?,0,?,?,0,'guest')", [$meetingId, $name, mb_substr(trim($label), 0, 80)]);
    return (int) db()->lastInsertId();
}

// ---------- Program a usnesení ----------

function cm_items(int $meetingId): array
{
    cm_ready();
    return all('SELECT * FROM cm_items WHERE meeting_id = ? ORDER BY sort, id', [$meetingId]);
}
function cm_item_add(int $meetingId, string $title, string $body = '', string $resolution = '', int $taskId = 0): int
{
    cm_ready();
    $title = mb_substr(trim($title), 0, 300);
    if ($title === '') {
        return 0;
    }
    $sort = (int) val('SELECT COALESCE(MAX(sort), 0) + 1 FROM cm_items WHERE meeting_id = ?', [$meetingId]);
    q('INSERT INTO cm_items (meeting_id, sort, title, body, resolution, task_id) VALUES (?,?,?,?,?,?)', [$meetingId, $sort, $title, mb_substr(trim($body), 0, 10000), mb_substr(trim($resolution), 0, 5000), $taskId]);
    $id = (int) db()->lastInsertId();
    if ($taskId && function_exists('task_meta_set')) {
        task_meta_set($taskId, ['cm_scheduled' => $id]);   // návrh do programu je zařazený
    }
    return $id;
}
/** Hlas člena výboru k bodu. Hlasovat může jen přítomný člen; prázdná volba hlas smaže. */
function cm_vote(int $itemId, int $attendanceId, string $vote): bool
{
    cm_ready();
    $ok = one("SELECT a.id FROM cm_attendance a JOIN cm_items i ON i.meeting_id = a.meeting_id WHERE i.id = ? AND a.id = ? AND a.member = 1 AND a.status = 'present'", [$itemId, $attendanceId]);
    if (!$ok) {
        return false;
    }
    q('DELETE FROM cm_votes WHERE item_id = ? AND attendance_id = ?', [$itemId, $attendanceId]);
    if (isset(CM_VOTES[$vote])) {
        q('INSERT INTO cm_votes (item_id, attendance_id, vote) VALUES (?,?,?)', [$itemId, $attendanceId, $vote]);
    }
    return true;
}
/**
 * Výsledek hlasování o bodu: počty, jména a zda je usnesení přijato. Rozhoduje většina přítomných členů výboru
 * (pro musí být víc než polovina přítomných) a výbor musí být usnášeníschopný.
 */
function cm_result(int $itemId, ?array $att = null): array
{
    cm_ready();
    $item = one('SELECT * FROM cm_items WHERE id = ?', [$itemId]);
    $att ??= cm_attendance((int) ($item['meeting_id'] ?? 0));
    $count = ['yes' => 0, 'no' => 0, 'abstain' => 0];
    $names = ['yes' => [], 'no' => [], 'abstain' => []];
    $byAtt = [];
    foreach (all("SELECT v.attendance_id, v.vote, a.name FROM cm_votes v JOIN cm_attendance a ON a.id = v.attendance_id WHERE v.item_id = ? AND a.status = 'present' AND a.member = 1 ORDER BY a.id", [$itemId]) as $v) {
        if (isset($count[$v['vote']])) {
            $count[$v['vote']]++;
            $names[$v['vote']][] = $v['name'];
            $byAtt[(int) $v['attendance_id']] = $v['vote'];
        }
    }
    $voted = array_sum($count);
    $passed = $att['quorate'] && $count['yes'] * 2 > $att['present'];
    return ['count' => $count, 'names' => $names, 'by' => $byAtt, 'voted' => $voted, 'present' => $att['present'], 'quorate' => $att['quorate'], 'passed' => $passed,
        'verdict' => $voted === 0 ? 'zatím nehlasováno' : ($passed ? 'přijato' : 'nepřijato') . (!$att['quorate'] ? ' – výbor není usnášeníschopný' : '')];
}

// ---------- Pozvánka a zveřejnění ----------

function cm_when(array $m): string
{
    return cm_weekday($m['meet_date']) . ' ' . cz_date($m['meet_date'], true) . ($m['meet_time'] !== '' ? ' v ' . $m['meet_time'] : '');
}
function cm_weekday(string $date): string
{
    $t = strtotime($date);
    return $t ? WEEKDAYS[(int) date('w', $t)] : '';
}
/** Text pozvánky na schůzi výboru. */
function cm_invite_text(array $m, array $items): string
{
    $lines = ["Dobrý den,\n", 'zveme Vás na schůzi výboru ' . site('full') . '.', '', 'Kdy: ' . cm_when($m)];
    if ($m['place'] !== '') {
        $lines[] = 'Kde: ' . $m['place'];
    }
    if ($m['online_url'] !== '') {
        $lines[] = 'Připojit se online: ' . $m['online_url'];
    }
    if ($items) {
        $lines[] = '';
        $lines[] = 'Program:';
        foreach (array_values($items) as $i => $it) {
            $lines[] = ($i + 1) . '. ' . $it['title'];
        }
    }
    $lines[] = '';
    $lines[] = 'Podklady a program na webu: ' . absolute_url('/admin/schuze-vyboru/' . $m['id']);
    $lines[] = 'Pokud se nemůžete zúčastnit, dejte prosím vědět předsedovi výboru.';
    return implode("\n", $lines) . "\n";
}
/** Pošle pozvánku správcům a lidem s funkcí. Vrací počet odeslaných e-mailů. */
function cm_invite(int $meetingId): int
{
    $m = cm_get($meetingId);
    if (!$m) {
        return 0;
    }
    $text = cm_invite_text($m, cm_items($meetingId));
    $subject = 'Pozvánka na schůzi výboru ' . cz_date($m['meet_date']) . ' – ' . site('name');
    $sent = 0;
    foreach (cm_invitees() as $u) {
        if (send_mail($u['email'], $subject, $text)) {
            $sent++;
        }
    }
    q('UPDATE cm_meetings SET invited_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $meetingId]);
    return $sent;
}
/** Zveřejní zápis jako dokument pro přihlášené (kategorie Zápisy). $stored = [filename, original_name, size] ze store_upload(). */
function cm_publish(int $meetingId, array $stored, string $visibility = 'residents'): int
{
    $m = cm_get($meetingId);
    if (!$m) {
        return 0;
    }
    [$filename, $orig, $size] = $stored;
    q('INSERT INTO documents (title, category, visibility, filename, original_name, size, doc_date) VALUES (?,?,?,?,?,?,?)',
        ['Zápis ze schůze výboru ' . cz_date($m['meet_date']), 'zapisy', isset(VISIBILITY[$visibility]) ? $visibility : 'residents', $filename, mb_substr($orig, 0, 250), $size, $m['meet_date']]);
    $docId = (int) db()->lastInsertId();
    q('UPDATE cm_meetings SET doc_id = ? WHERE id = ?', [$docId, $meetingId]);
    return $docId;
}
function cm_delete(int $meetingId): void
{
    cm_ready();
    foreach (all('SELECT id FROM cm_items WHERE meeting_id = ?', [$meetingId]) as $it) {
        q('DELETE FROM cm_votes WHERE item_id = ?', [$it['id']]);
        if (function_exists('task_unschedule')) {
            task_unschedule((int) $it['id']);
        }
    }
    q('DELETE FROM cm_items WHERE meeting_id = ?', [$meetingId]);
    q('DELETE FROM cm_attendance WHERE meeting_id = ?', [$meetingId]);
    q('DELETE FROM cm_meetings WHERE id = ?', [$meetingId]);
}
/** Nejbližší schůze výboru, která ještě nebyla (dnes a později). */
function cm_next(): ?array
{
    cm_ready();
    return one('SELECT * FROM cm_meetings WHERE meet_date >= ? ORDER BY meet_date, meet_time, id LIMIT 1', [date('Y-m-d')]);
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'cm_ready', 'tables' => ['cm_meetings', 'cm_items', 'cm_attendance', 'cm_votes']];
