<?php
declare(strict_types=1);

/*
 * Brigády a dobrovolné práce (návrh #20): u termínu výbor zapne brigádu, napíše úkoly a poučení o bezpečnosti; obyvatel se
 * přihlásí na úkol a potvrdí, že poučení četl. Listina přihlášených s časem potvrzení slouží jako doklad poučení.
 * Text poučení je vzor – co přesně musí obsahovat, závisí na pracích (právní požadavky BOZP u dobrovolníků neověřeny).
 */
$GLOBALS['EXT_ADMIN_NAV']['/admin/brigady'] = ['Brigády', 'Dům a lidé'];
const BRIGADE_SAFETY_DEFAULT = "Práce děláte dobrovolně a na vlastní odpovědnost; dělejte jen to, na co si troufáte.\nPoužívejte rukavice a vhodnou obuv, u práce s nářadím ochranné brýle.\nNelezte na žebřík ani do výšky bez druhé osoby, nepracujte na elektrických rozvodech.\nDěti mohou pomáhat jen pod dohledem dospělého.\nÚraz nebo škodu hned nahlaste organizátorovi brigády.";

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'brigade_ready', 'tables' => ['brigades', 'brigade_signups']];
function brigade_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $have = $mysql ? array_map('strval', $pdo->query("SHOW TABLES LIKE 'brigade%'")->fetchAll(PDO::FETCH_COLUMN))
        : array_map('strval', $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'brigade%'")->fetchAll(PDO::FETCH_COLUMN));
    if (!in_array('brigades', $have, true)) {
        $pdo->exec("CREATE TABLE brigades (event_id $int PRIMARY KEY, tasks $text, safety $text, created_at {$s(19)})$end");
    }
    if (!in_array('brigade_signups', $have, true)) {
        $pdo->exec("CREATE TABLE brigade_signups (event_id $int, user_id $int, task {$s(200)}, safety_at {$s(19)}, at {$s(19)}, PRIMARY KEY (event_id, user_id))$end");
    }
}

/** Brigáda u termínu: ['tasks' => [úkoly], 'safety' => text], nebo null. */
function brigade(int $eventId): ?array
{
    brigade_ready();
    $b = one('SELECT * FROM brigades WHERE event_id = ?', [$eventId]);
    if (!$b) {
        return null;
    }
    $b['tasks'] = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $b['tasks']))));
    return $b;
}
function brigade_save(int $eventId, string $tasks, string $safety): void
{
    brigade_ready();
    q('DELETE FROM brigades WHERE event_id = ?', [$eventId]);
    q('INSERT INTO brigades (event_id, tasks, safety, created_at) VALUES (?,?,?,?)', [$eventId, mb_substr(trim($tasks), 0, 3000), mb_substr(trim($safety), 0, 4000), date('Y-m-d H:i:s')]);
}
function brigade_remove(int $eventId): void
{
    brigade_ready();
    q('DELETE FROM brigades WHERE event_id = ?', [$eventId]);
    q('DELETE FROM brigade_signups WHERE event_id = ?', [$eventId]);
}
/** Přihláška: bez potvrzení poučení se nepřihlásí. Vrací chybu jako text, nebo null. */
function brigade_signup(int $eventId, int $userId, string $task, bool $safetyOk): ?string
{
    $b = brigade($eventId);
    if (!$b) {
        return 'U tohoto termínu brigáda není.';
    }
    if (!$safetyOk) {
        return 'Potvrďte, že jste si přečetl(a) poučení o bezpečnosti.';
    }
    $task = in_array($task, $b['tasks'], true) ? $task : '';
    q('DELETE FROM brigade_signups WHERE event_id = ? AND user_id = ?', [$eventId, $userId]);
    q('INSERT INTO brigade_signups (event_id, user_id, task, safety_at, at) VALUES (?,?,?,?,?)', [$eventId, $userId, $task, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
    return null;
}
function brigade_cancel(int $eventId, int $userId): void
{
    brigade_ready();
    q('DELETE FROM brigade_signups WHERE event_id = ? AND user_id = ?', [$eventId, $userId]);
}
/** Přihlášení (jméno, jednotky, úkol, kdy potvrdil poučení). */
function brigade_signups(int $eventId): array
{
    brigade_ready();
    return all('SELECT s.*, u.name, ' . units_sql('u') . ' AS units FROM brigade_signups s JOIN users u ON u.id = s.user_id WHERE s.event_id = ? ORDER BY s.task, u.name', [$eventId]);
}

/** Rámeček na stránce termínu pro obyvatele: úkoly, poučení a přihláška. */
function brigade_event_box(array $ev): void
{
    $b = brigade((int) $ev['id']);
    if (!$b) {
        return;
    }
    $u = user();
    $mine = $u ? one('SELECT * FROM brigade_signups WHERE event_id = ? AND user_id = ?', [(int) $ev['id'], (int) $u['id']]) : null;
    $count = (int) val('SELECT COUNT(*) FROM brigade_signups WHERE event_id = ?', [(int) $ev['id']]);
    require __DIR__ . '/../views/ext/brigady/_box.php';
}
