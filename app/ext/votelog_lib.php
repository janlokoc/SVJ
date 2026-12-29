<?php
declare(strict_types=1);

/*
 * Kniha hlasů ze shromáždění (12/2026): každý hlas a každá jeho změna, v sále i online, a každý krok řízení hlasování
 * (puštění online, prodloužení, ukončení, uzavření, znovuotevření, žádost o víc času). Záznamy se nemažou ani nepřepisují –
 * slouží jako důkaz pro zápis a pro případný spor o platnost usnesení (§ 1209 OZ, návrh soudu do 3 měsíců).
 *
 * meeting_log: event_id, motion_id, unit_id (0 = celý návrh), user_id (kdo krok udělal: člen výboru, nebo vlastník online),
 *   action (vote | open | extend | end | stop | close | reopen | more_time), choice (yes/no/abstain u hlasu),
 *   method (site = zapsal výbor v sále, online = vlastník přes web, phone = vlastník v sále mobilem, cards = počty karet po skupinách),
 *   detail, ip, at (s přesností na sekundy).
 */

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'votelog_ready', 'tables' => ['meeting_log']];

const VOTELOG_ACTIONS = ['vote' => 'hlas', 'open' => 'hlasování online spuštěno', 'extend' => 'prodlouženo', 'end' => 'hlasování online ukončeno',
    'stop' => 'hlasování online zastaveno', 'close' => 'hlasování uzavřeno', 'reopen' => 'znovu otevřeno', 'more_time' => 'žádost o víc času', 'cards' => 'počty karet zapsány'];

function votelog_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'meeting_log'")->fetch()
        : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'meeting_log'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $pdo->exec("CREATE TABLE meeting_log ($id, event_id $int, motion_id $int, unit_id $int, user_id $int, action {$s(12)}, choice {$s(10)},"
        . " method {$s(10)}, detail {$s(300)}, ip {$s(45)}, at {$s(19)})" . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX meeting_log_motion ON meeting_log (motion_id, unit_id, id)');
}

/** Zapíše krok do knihy hlasů. $r: event_id, motion_id, [unit_id, user_id, action, choice, method, detail]. */
function votelog(array $r): void
{
    votelog_ready();
    q('INSERT INTO meeting_log (event_id, motion_id, unit_id, user_id, action, choice, method, detail, ip, at) VALUES (?,?,?,?,?,?,?,?,?,?)', [
        (int) ($r['event_id'] ?? 0), (int) ($r['motion_id'] ?? 0), (int) ($r['unit_id'] ?? 0), (int) ($r['user_id'] ?? (user()['id'] ?? 0)),
        (string) ($r['action'] ?? 'vote'), (string) ($r['choice'] ?? ''), (string) ($r['method'] ?? ''), mb_substr((string) ($r['detail'] ?? ''), 0, 300),
        mb_substr((string) ($r['ip'] ?? (function_exists('client_ip') ? client_ip() : '')), 0, 45), date('Y-m-d H:i:s')]);
}

/** Záznamy k návrhu (nejstarší první) s jménem toho, kdo krok udělal. */
function votelog_motion(int $motionId): array
{
    votelog_ready();
    return all('SELECT l.*, u.name AS user_name FROM meeting_log l LEFT JOIN users u ON u.id = l.user_id WHERE l.motion_id = ? ORDER BY l.id', [$motionId]);
}

/**
 * Protokol hlasování termínu: pro každý návrh výsledek a jmenovitý seznam přítomných jednotek s hlasem, způsobem účasti,
 * kdo hlas zaznamenal a kdy, a s historií změn. U uzavřeného návrhu podle stavu zafixovaného při uzavření.
 */
function votelog_protocol(int $eventId): array
{
    votelog_ready();
    $p = presence($eventId);
    $rowsById = array_column($p['rows'], null, 'id');
    $out = [];
    foreach (meeting_motions($eventId, $p) as $m) {
        $res = $m['res'];
        $log = votelog_motion((int) $m['id']);
        $byUnit = [];
        foreach ($log as $l) {
            if ($l['action'] === 'vote' && (int) $l['unit_id']) {
                $byUnit[(int) $l['unit_id']][] = $l;
            }
        }
        $units = $res['units'] ?? null;   // stav zafixovaný při uzavření
        if ($units === null) {
            $units = [];
            foreach ($p['rows'] as $r) {
                if (in_array($r['mode'], ['self', 'proxy', 'online'], true)) {
                    $units[(int) $r['id']] = ['mode' => $r['mode'], 'choice' => $res['votes'][(int) $r['id']] ?? ($r['mode'] === 'online' ? 'abstain' : 'yes'), 'pct' => (float) ($r['pct'] ?? 0)];
                }
            }
        }
        $lines = [];
        foreach ($units as $uid => $u) {
            $hist = $byUnit[(int) $uid] ?? [];
            $last = $hist ? end($hist) : null;
            $explicit = isset($res['votes'][(int) $uid]);
            $phone = ($u['via'] ?? '') === 'phone';
            $grant = ($u['via'] ?? '') === 'grant';   // zmocněnec ze svého účtu
            $card = ($u['choice'] ?? '') === 'card';
            $group = $card ? ($res['cards'][$u['group'] ?? 0]['label'] ?? '') : '';
            $lines[] = ['unit' => isset($rowsById[$uid]) ? voter_name($rowsById[$uid]) : '#' . $uid, 'owner' => (string) ($rowsById[$uid]['owner_note'] ?? ''),
                'pct' => (float) ($u['pct'] ?? 0), 'mode' => $grant ? 'grant' : ($phone ? 'phone' : (string) $u['mode']),
                'proxy' => $u['mode'] === 'proxy' ? (string) ($u['proxy'] ?? (($rowsById[$uid]['mode'] ?? '') === 'proxy' ? $rowsById[$uid]['p_proxy'] : '')) : '', 'choice' => (string) $u['choice'],
                'how' => match (true) {
                    $card => 'kartou skupiny ' . $group . ' – hlasy sečteny po skupinách (počty u návrhu)',
                    $grant => $explicit ? 'zmocněnec hlasoval ze svého účtu' : 'zmocněnec nehlasoval – zdržel se',
                    $phone => $explicit ? 'hlasoval(a) mobilem v sále' : 'mobilem nehlasoval(a) – zdržel se',
                    $u['mode'] === 'online' => $explicit ? 'hlasoval(a) online' : 'nepotvrdil(a) online – zdržel se',
                    default => $explicit ? 'zapsal výbor v sále' : (!empty($res['negative']) ? 'v sále se nepřihlásil(a) jako proti ani zdržel se – pro (negativní hlasování podle stanov)' : 'v sále hlas nezapsán – zdržel se'),
                },
                'by' => $card ? '' : ($last['user_name'] ?? ''), 'at' => $card ? '' : ($last['at'] ?? ''), 'ip' => $u['mode'] === 'online' || $phone || $grant ? ($last['ip'] ?? '') : '',
                'changes' => $card ? 0 : max(0, count($hist) - 1), 'history' => $card ? [] : $hist];
        }
        usort($lines, fn($a, $b) => strnatcmp($a['unit'], $b['unit']));
        $out[] = ['m' => $m, 'res' => $res, 'lines' => $lines, 'steps' => array_values(array_filter($log, fn($l) => $l['action'] !== 'vote'))];
    }
    return $out;
}
