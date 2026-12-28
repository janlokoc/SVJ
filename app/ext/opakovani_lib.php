<?php
declare(strict_types=1);

/*
 * Opakované termíny (návrh #24): z termínu se založí jeho opakování (týdně, po 2 týdnech, měsíčně, ročně) do zvoleného
 * data jako samostatné termíny – odběr kalendáře, připomínky a přehledy tak fungují beze změn. Řada se dá zrušit celá.
 * Opakování nesbírá účast (to je pro shromáždění).
 */
const EVENT_REPEAT_FREQ = ['week' => 'každý týden', '2weeks' => 'každé 2 týdny', 'month' => 'každý měsíc', 'year' => 'každý rok'];
const EVENT_REPEAT_MAX = 104;

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'event_series_ready', 'tables' => ['event_series']];
function event_series_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'event_series'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'event_series'")->fetch();
    if (!$exists) {
        $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $pdo->exec("CREATE TABLE event_series (event_id $int PRIMARY KEY, series_id $int)" . ($mysql ? ' ENGINE=InnoDB' : ''));
        $pdo->exec('CREATE INDEX event_series_s ON event_series (series_id)');
    }
}
/** Data opakování po $date (bez něj) do $until včetně. */
function event_repeat_dates(string $date, string $freq, string $until): array
{
    if (!isset(EVENT_REPEAT_FREQ[$freq]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) || $until <= $date) {
        return [];
    }
    $out = [];
    $start = new DateTimeImmutable($date);
    for ($i = 1; $i <= EVENT_REPEAT_MAX; $i++) {
        $d = match ($freq) {
            'week' => $start->modify('+' . $i . ' weeks'),
            '2weeks' => $start->modify('+' . (2 * $i) . ' weeks'),
            'month' => event_repeat_month($start, $i),
            default => event_repeat_month($start, 12 * $i),
        };
        if ($d->format('Y-m-d') > $until) {
            break;
        }
        $out[] = $d->format('Y-m-d');
    }
    return $out;
}
/** Stejný den v měsíci; když neexistuje (31.), poslední den měsíce. */
function event_repeat_month(DateTimeImmutable $start, int $months): DateTimeImmutable
{
    $first = $start->modify('first day of this month')->modify("+$months months");
    $day = min((int) $start->format('j'), (int) $first->format('t'));
    return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
}
/** Založí opakování termínu; vrací počet nových termínů. */
function event_repeat_create(int $eventId, string $freq, string $until): int
{
    event_series_ready();
    $ev = one('SELECT * FROM events WHERE id = ?', [$eventId]);
    if (!$ev) {
        return 0;
    }
    $series = (int) (val('SELECT series_id FROM event_series WHERE event_id = ?', [$eventId]) ?: $eventId);
    if (!one('SELECT 1 FROM event_series WHERE event_id = ?', [$eventId])) {
        q('INSERT INTO event_series (event_id, series_id) VALUES (?,?)', [$eventId, $series]);
    }
    $have = array_column(all('SELECT e.event_date FROM events e JOIN event_series s ON s.event_id = e.id WHERE s.series_id = ?', [$series]), 'event_date');
    $cols = array_values(array_filter(array_keys($ev), fn($c) => $c !== 'id'));
    $n = 0;
    foreach (event_repeat_dates((string) $ev['event_date'], $freq, $until) as $d) {
        if (in_array($d, $have, true)) {
            continue;
        }
        $row = $ev;
        $row['event_date'] = $d;
        if (array_key_exists('rsvp', $row)) {
            $row['rsvp'] = 0;
        }
        q('INSERT INTO events (' . implode(', ', array_map(fn($c) => "`$c`", $cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_map(fn($c) => $row[$c], $cols));
        q('INSERT INTO event_series (event_id, series_id) VALUES (?,?)', [(int) db()->lastInsertId(), $series]);
        $n++;
    }
    return $n;
}
/** Termíny řady (bez $eventId) od dneška. */
function event_series_future(int $eventId, ?string $today = null): array
{
    event_series_ready();
    $series = (int) val('SELECT series_id FROM event_series WHERE event_id = ?', [$eventId]);
    if (!$series) {
        return [];
    }
    return all('SELECT e.* FROM events e JOIN event_series s ON s.event_id = e.id WHERE s.series_id = ? AND e.id <> ? AND e.event_date >= ? ORDER BY e.event_date',
        [$series, $eventId, $today ?? date('Y-m-d')]);
}
/** Smaže budoucí termíny řady (kromě $eventId); vrací počet. */
function event_series_delete_future(int $eventId): int
{
    $rows = event_series_future($eventId);
    foreach ($rows as $r) {
        grant_cleanup('event', (int) $r['id']);
        q('DELETE FROM events WHERE id = ?', [$r['id']]);
        q('DELETE FROM event_series WHERE event_id = ?', [$r['id']]);
    }
    return count($rows);
}
