<?php
declare(strict_types=1);

/*
 * Úkoly a usnesení – rozšíření stávající evidence (tabulka tasks, funkce 'ukoly', edice Standard):
 * - řešitel jako účet (task_meta.assignee_id; text tasks.assignee zůstává kvůli dřívějším záznamům a záloze),
 * - podúkoly (zaškrtávací seznam), přílohy, poznámky s datem a autorem,
 * - připomínka e-mailem řešiteli X dní před termínem a v den termínu (jednou denně, $GLOBALS['EXT_DAILY']),
 * - vazba na závadu, na bod schůze výboru a na usnesení shromáždění (úkol odtud jde rovnou založit),
 * - „navrhnout do programu příští schůze výboru“ (app/ext/vybor_lib.php nabídne návrhy u schůze).
 * Doplňující údaje jsou ve vlastních tabulkách (task_meta, task_items, task_files, task_notes) – tabulka tasks se nemění.
 */

const TASK_FILTERS = ['otevrene' => 'Otevřené', 'moje' => 'Moje', 'po-terminu' => 'Po termínu', 'vse' => 'Všechny'];
const TASK_REMIND_DEFAULT = 3;

$GLOBALS['EXT_DAILY'][] = 'task_daily';

function task_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'task_meta'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'task_meta'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_meta (task_id $int NOT NULL PRIMARY KEY, assignee_id $int NOT NULL DEFAULT 0, remind_days $int NOT NULL DEFAULT " . TASK_REMIND_DEFAULT . ","
        . " reminded_pre {$s(10)}, reminded_due {$s(10)}, ticket_id $int NOT NULL DEFAULT 0, cm_item_id $int NOT NULL DEFAULT 0, motion_id $int NOT NULL DEFAULT 0,"
        . " proposed $int NOT NULL DEFAULT 0, cm_scheduled $int NOT NULL DEFAULT 0)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_items (id $id, task_id $int NOT NULL, text {$s(300)}, done $int NOT NULL DEFAULT 0, sort $int NOT NULL DEFAULT 0)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_files (id $id, task_id $int NOT NULL, filename {$s(80)}, original_name {$s(250)}, size $int NOT NULL DEFAULT 0, user_id $int NOT NULL DEFAULT 0, created_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_notes (id $id, task_id $int NOT NULL, at {$s(19)}, user_id $int NOT NULL DEFAULT 0, user_name {$s(191)}, text $text)$end");
    $pdo->exec('CREATE INDEX task_items_task ON task_items (task_id, sort)');
    $pdo->exec('CREATE INDEX task_notes_task ON task_notes (task_id, id)');
}

/** Kdo může úkol řešit: správci a lidé s funkcí ve společenství. */
function task_people(): array
{
    return all("SELECT id, name, email FROM users WHERE active = 1 AND (role = 'admin' OR position <> '') ORDER BY name");
}
/** Doplňující údaje úkolu (výchozí, když ještě nejsou uložené). */
function task_meta(int $taskId): array
{
    task_ready();
    return one('SELECT * FROM task_meta WHERE task_id = ?', [$taskId]) ?? ['task_id' => $taskId, 'assignee_id' => 0, 'remind_days' => TASK_REMIND_DEFAULT, 'reminded_pre' => '', 'reminded_due' => '',
        'ticket_id' => 0, 'cm_item_id' => 0, 'motion_id' => 0, 'proposed' => 0, 'cm_scheduled' => 0];
}
function task_meta_set(int $taskId, array $values): void
{
    task_ready();
    $allowed = ['assignee_id', 'remind_days', 'reminded_pre', 'reminded_due', 'ticket_id', 'cm_item_id', 'motion_id', 'proposed', 'cm_scheduled'];
    $values = array_intersect_key($values, array_flip($allowed));
    if (!$values) {
        return;
    }
    if (!val('SELECT 1 FROM task_meta WHERE task_id = ?', [$taskId])) {
        q('INSERT INTO task_meta (task_id) VALUES (?)', [$taskId]);
    }
    q('UPDATE task_meta SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($values))) . ' WHERE task_id = ?', [...array_values($values), $taskId]);
}
/** Úkol s doplňujícími údaji, nebo null. */
function task_get(int $id): ?array
{
    task_ready();
    $t = one('SELECT * FROM tasks WHERE id = ?', [$id]);
    return $t ? $t + task_meta($id) : null;
}

/** Kontrola formuláře úkolu; vrací [data, chyby]. */
function task_validate(array $in): array
{
    $d = [
        'title' => mb_substr(trim((string) ($in['title'] ?? '')), 0, 250),
        'note' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($in['note'] ?? ''))), 0, 5000),
        'due_date' => trim((string) ($in['due_date'] ?? '')),
        'source' => mb_substr(trim((string) ($in['source'] ?? '')), 0, 250),
        'assignee_id' => (int) ($in['assignee_id'] ?? 0),
        'remind_days' => max(0, min(60, (int) ($in['remind_days'] ?? TASK_REMIND_DEFAULT))),
        'done' => !empty($in['done']) ? 1 : 0,
    ];
    $errors = [];
    if ($d['title'] === '') {
        $errors[] = 'Napište, co je potřeba udělat.';
    }
    if ($d['due_date'] !== '' && !valid_date($d['due_date'])) {
        $errors[] = 'Termín: zadejte platné datum.';
    }
    if ($d['assignee_id'] && !val("SELECT 1 FROM users WHERE id = ? AND active = 1 AND (role = 'admin' OR position <> '')", [$d['assignee_id']])) {
        $errors[] = 'Řešitele vyberte ze seznamu.';
    }
    return [$d, $errors];
}
/** Uloží úkol (nový při $id = 0) i s doplňujícími údaji a vazbami. Vrací id. */
function task_save(array $d, int $id = 0, array $links = []): int
{
    task_ready();
    $assignee = $d['assignee_id'] ? (string) val('SELECT name FROM users WHERE id = ?', [$d['assignee_id']]) : '';
    $due = $d['due_date'] === '' ? null : $d['due_date'];
    if ($id) {
        $old = task_get($id);
        q('UPDATE tasks SET title = ?, note = ?, assignee = ?, due_date = ?, source = ?, done = ? WHERE id = ?', [$d['title'], $d['note'], $assignee, $due, $d['source'], $d['done'], $id]);
        // Nový termín nebo řešitel: připomínky se pošlou znovu.
        $reset = $old && ((string) $old['due_date'] !== (string) $due || (int) $old['assignee_id'] !== $d['assignee_id']) ? ['reminded_pre' => '', 'reminded_due' => ''] : [];
        task_meta_set($id, ['assignee_id' => $d['assignee_id'], 'remind_days' => $d['remind_days']] + $reset);
    } else {
        q('INSERT INTO tasks (title, note, assignee, due_date, done, source, created_at) VALUES (?,?,?,?,?,?,?)', [$d['title'], $d['note'], $assignee, $due, $d['done'], $d['source'], date('Y-m-d H:i:s')]);
        $id = (int) db()->lastInsertId();
        task_meta_set($id, ['assignee_id' => $d['assignee_id'], 'remind_days' => $d['remind_days']]
            + array_map('intval', array_intersect_key($links, array_flip(['ticket_id', 'cm_item_id', 'motion_id']))));
    }
    return $id;
}
function task_delete(int $id): void
{
    task_ready();
    foreach (all('SELECT filename FROM task_files WHERE task_id = ?', [$id]) as $f) {
        if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $f['filename'])) {
            @unlink(UPLOAD_DIR . '/' . $f['filename']);
        }
    }
    foreach (['task_files', 'task_items', 'task_notes', 'task_meta'] as $t) {
        q("DELETE FROM $t WHERE task_id = ?", [$id]);
    }
    q('DELETE FROM tasks WHERE id = ?', [$id]);
}

// ---------- Předvyplnění z jiných částí webu ----------

/** Návrh nového úkolu ze závady, bodu schůze výboru nebo usnesení shromáždění: [data formuláře, vazby] nebo null. */
function task_prefill(string $kind, int $id): ?array
{
    task_ready();
    if ($kind === 'zavada') {
        $t = one('SELECT * FROM tickets WHERE id = ?', [$id]);
        return $t ? [['title' => $t['subject'], 'note' => $t['body'], 'source' => 'Závada: ' . $t['subject'] . ($t['location'] !== '' ? ' (' . $t['location'] . ')' : ''),
            'due_date' => (string) ($t['due_date'] ?? '')], ['ticket_id' => $id]] : null;
    }
    if ($kind === 'bod' && function_exists('cm_ready')) {
        cm_ready();
        $it = one('SELECT i.*, m.meet_date FROM cm_items i JOIN cm_meetings m ON m.id = i.meeting_id WHERE i.id = ?', [$id]);
        return $it ? [['title' => $it['resolution'] !== '' ? mb_substr($it['resolution'], 0, 250) : $it['title'], 'note' => '',
            'source' => 'Schůze výboru ' . cz_date($it['meet_date']) . ': ' . $it['title'], 'due_date' => ''], ['cm_item_id' => $id]] : null;
    }
    if ($kind === 'usneseni') {
        $m = one('SELECT m.*, e.title event_title, e.event_date FROM meeting_motions m JOIN events e ON e.id = m.event_id WHERE m.id = ?', [$id]);
        return $m ? [['title' => mb_substr($m['title'], 0, 250), 'note' => '', 'source' => 'Usnesení shromáždění ' . cz_date($m['event_date']) . ' (' . $m['event_title'] . ')', 'due_date' => ''],
            ['motion_id' => $id]] : null;
    }
    return null;
}
/** Odkud úkol vzešel: [popis, adresa] pro vazby, které stále existují. */
function task_links(array $t): array
{
    $out = [];
    if ((int) $t['ticket_id'] && ($tk = one('SELECT id, subject FROM tickets WHERE id = ?', [$t['ticket_id']]))) {
        $out[] = ['Závada: ' . $tk['subject'], '/admin/zavady?f=vse#z' . $tk['id']];
    }
    if ((int) $t['cm_item_id'] && function_exists('cm_ready')) {
        cm_ready();
        if ($it = one('SELECT i.id, i.title, i.meeting_id, m.meet_date FROM cm_items i JOIN cm_meetings m ON m.id = i.meeting_id WHERE i.id = ?', [$t['cm_item_id']])) {
            $out[] = ['Schůze výboru ' . cz_date($it['meet_date']) . ': ' . $it['title'], '/admin/schuze-vyboru/' . $it['meeting_id'] . '#bod' . $it['id']];
        }
    }
    if ((int) $t['motion_id'] && ($m = one('SELECT m.id, m.title, m.event_id FROM meeting_motions m WHERE m.id = ?', [$t['motion_id']]))) {
        $out[] = ['Usnesení shromáždění: ' . $m['title'], '/admin/terminy/' . $m['event_id'] . '/prezence-na-miste#m' . $m['id']];
    }
    if ((int) $t['cm_scheduled'] && function_exists('cm_ready')) {
        cm_ready();
        if ($it = one('SELECT i.id, i.meeting_id, m.meet_date FROM cm_items i JOIN cm_meetings m ON m.id = i.meeting_id WHERE i.id = ?', [$t['cm_scheduled']])) {
            $out[] = ['Zařazeno do programu schůze výboru ' . cz_date($it['meet_date']), '/admin/schuze-vyboru/' . $it['meeting_id'] . '#bod' . $it['id']];
        }
    }
    return $out;
}

// ---------- Přehled ----------

/** Úkoly podle filtru (otevrene, moje, po-terminu, vse) a počty pro všechny filtry. */
function task_list(string $filter, int $userId): array
{
    task_ready();
    $today = date('Y-m-d');
    $rows = all('SELECT t.*, COALESCE(m.assignee_id, 0) assignee_id, COALESCE(m.proposed, 0) proposed, COALESCE(m.cm_scheduled, 0) cm_scheduled, u.name assignee_name,'
        . ' (SELECT COUNT(*) FROM task_items i WHERE i.task_id = t.id) items_total, (SELECT COUNT(*) FROM task_items i WHERE i.task_id = t.id AND i.done = 1) items_done,'
        . ' (SELECT COUNT(*) FROM task_files f WHERE f.task_id = t.id) files, (SELECT COUNT(*) FROM task_notes n WHERE n.task_id = t.id) notes'
        . ' FROM tasks t LEFT JOIN task_meta m ON m.task_id = t.id LEFT JOIN users u ON u.id = m.assignee_id ORDER BY t.done, t.due_date IS NULL, t.due_date, t.id DESC LIMIT 2000');
    $match = [
        'otevrene' => fn($t) => !(int) $t['done'],
        'moje' => fn($t) => !(int) $t['done'] && (int) $t['assignee_id'] === $userId,
        'po-terminu' => fn($t) => task_overdue($t, $today),
        'vse' => fn($t) => true,
    ];
    $counts = array_map(fn($f) => count(array_filter($rows, $f)), $match);
    return [array_values(array_filter($rows, $match[$filter] ?? $match['otevrene'])), $counts];
}
function task_overdue(array $t, ?string $today = null): bool
{
    return !(int) $t['done'] && !empty($t['due_date']) && (string) $t['due_date'] < ($today ?? date('Y-m-d'));
}

// ---------- Podúkoly, poznámky, přílohy ----------

function task_items(int $taskId): array
{
    task_ready();
    return all('SELECT * FROM task_items WHERE task_id = ? ORDER BY sort, id', [$taskId]);
}
function task_item_add(int $taskId, string $text): int
{
    task_ready();
    $text = mb_substr(trim($text), 0, 300);
    if ($text === '') {
        return 0;
    }
    q('INSERT INTO task_items (task_id, text, done, sort) VALUES (?,?,0,?)', [$taskId, $text, (int) val('SELECT COALESCE(MAX(sort), 0) + 1 FROM task_items WHERE task_id = ?', [$taskId])]);
    return (int) db()->lastInsertId();
}
function task_item_toggle(int $taskId, int $itemId, bool $done): bool
{
    task_ready();
    return q('UPDATE task_items SET done = ? WHERE id = ? AND task_id = ?', [$done ? 1 : 0, $itemId, $taskId])->rowCount() > 0;
}
function task_item_delete(int $taskId, int $itemId): void
{
    task_ready();
    q('DELETE FROM task_items WHERE id = ? AND task_id = ?', [$itemId, $taskId]);
}
function task_notes(int $taskId): array
{
    task_ready();
    return all('SELECT * FROM task_notes WHERE task_id = ? ORDER BY id', [$taskId]);
}
function task_note_add(int $taskId, string $text, ?array $by = null): int
{
    task_ready();
    $text = mb_substr(trim(str_replace("\r\n", "\n", $text)), 0, 5000);
    if ($text === '') {
        return 0;
    }
    $by ??= user();
    q('INSERT INTO task_notes (task_id, at, user_id, user_name, text) VALUES (?,?,?,?,?)', [$taskId, date('Y-m-d H:i:s'), (int) ($by['id'] ?? 0), (string) ($by['name'] ?? ''), $text]);
    return (int) db()->lastInsertId();
}
function task_files(int $taskId): array
{
    task_ready();
    return all('SELECT * FROM task_files WHERE task_id = ? ORDER BY id', [$taskId]);
}
/** Zapíše uloženou přílohu ([filename, original_name, size] ze store_upload). */
function task_file_add(int $taskId, array $stored, int $userId = 0): int
{
    task_ready();
    [$filename, $orig, $size] = $stored;
    q('INSERT INTO task_files (task_id, filename, original_name, size, user_id, created_at) VALUES (?,?,?,?,?,?)', [$taskId, $filename, mb_substr($orig, 0, 250), $size, $userId, date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
function task_file_delete(int $taskId, int $fileId): void
{
    task_ready();
    $f = one('SELECT * FROM task_files WHERE id = ? AND task_id = ?', [$fileId, $taskId]);
    if ($f) {
        if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', $f['filename'])) {
            @unlink(UPLOAD_DIR . '/' . $f['filename']);
        }
        q('DELETE FROM task_files WHERE id = ?', [$fileId]);
    }
}

// ---------- Návrhy do programu schůze výboru ----------

/** Navrhne úkol do programu příští schůze výboru (nebo návrh zruší). */
function task_propose(int $taskId, bool $on): void
{
    task_meta_set($taskId, ['proposed' => $on ? 1 : 0] + ($on ? ['cm_scheduled' => 0] : []));
}
/** Úkoly navržené do programu, které ještě nejsou zařazené do žádné schůze. */
function task_proposals(): array
{
    task_ready();
    return all('SELECT t.*, m.assignee_id, u.name assignee_name FROM tasks t JOIN task_meta m ON m.task_id = t.id LEFT JOIN users u ON u.id = m.assignee_id'
        . ' WHERE m.proposed = 1 AND m.cm_scheduled = 0 ORDER BY t.id');
}
/** Bod schůze byl smazán: navržený úkol se znovu nabídne do příští schůze. */
function task_unschedule(int $cmItemId): void
{
    task_ready();
    q('UPDATE task_meta SET cm_scheduled = 0 WHERE cm_scheduled = ?', [$cmItemId]);
}

// ---------- Připomínky ----------

/**
 * Jednou denně: řešiteli úkolu e-mail X dní před termínem (remind_days, 0 = jen v den termínu) a v den termínu.
 * Když web v ten den nikdo neotevřel, připomínka odejde při první další návštěvě. Každá jen jednou pro daný termín.
 * Vrací počet odeslaných e-mailů.
 */
function task_daily(?string $today = null): int
{
    task_ready();
    $today ??= date('Y-m-d');
    $sent = 0;
    $rows = all("SELECT t.*, m.remind_days, m.reminded_pre, m.reminded_due, u.email, u.name assignee_name FROM tasks t JOIN task_meta m ON m.task_id = t.id"
        . " JOIN users u ON u.id = m.assignee_id WHERE t.done = 0 AND t.due_date IS NOT NULL AND t.due_date <> '' AND u.active = 1");
    foreach ($rows as $t) {
        $due = (string) $t['due_date'];
        if (!filter_var($t['email'], FILTER_VALIDATE_EMAIL) || !valid_date($due)) {
            continue;
        }
        $link = absolute_url('/admin/ukoly/' . $t['id']);
        if ($today >= $due) {
            if ($t['reminded_due'] === $due) {
                continue;
            }
            $when = $today === $due ? 'dnes (' . cz_date($due) . ')' : cz_date($due);
            send_mail($t['email'], 'Termín úkolu: ' . $t['title'] . ' – ' . site('name'), "Dobrý den,\n\ntermín úkolu „" . $t['title'] . '“ je ' . $when . ".\n"
                . ($t['source'] !== '' ? 'Z čeho vzešel: ' . $t['source'] . "\n" : '') . "\nZapsat stav nebo označit jako hotový: $link\n");
            task_meta_set((int) $t['id'], ['reminded_due' => $due, 'reminded_pre' => $due]);
            $sent++;
            continue;
        }
        $days = (int) $t['remind_days'];
        if ($days > 0 && $t['reminded_pre'] !== $due && $today >= date('Y-m-d', strtotime($due . " -$days days"))) {
            send_mail($t['email'], 'Blíží se termín úkolu: ' . $t['title'] . ' – ' . site('name'), "Dobrý den,\n\núkol „" . $t['title'] . '“ má termín ' . cz_date($due) . ".\n"
                . ($t['source'] !== '' ? 'Z čeho vzešel: ' . $t['source'] . "\n" : '') . "\nPodrobnosti a podúkoly: $link\n");
            task_meta_set((int) $t['id'], ['reminded_pre' => $due]);
            $sent++;
        }
    }
    return $sent;
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'task_ready', 'tables' => ['task_meta', 'task_items', 'task_files', 'task_notes']];
