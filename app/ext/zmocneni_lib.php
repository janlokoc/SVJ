<?php
declare(strict_types=1);

/*
 * Plné moci u hlasování: zmocněnec hlasuje ze svého účtu (12/2026).
 *
 * - Vlastník zmocněnce uvede a plnou moc doloží: u shromáždění v potvrzení účasti (event_rsvp, event_proxy_files), u hlasování
 *   mimo zasedání na stránce hlasování. Výbor plnou moc zkontroluje a potvrdí účet, ze kterého se smí za jednotku hlasovat.
 *   Bez potvrzení výborem účet zmocněnce nesmí nic.
 * - Za každou zastoupenou jednotku se hlasuje zvlášť (vlastníci mohou dát různé pokyny); hlas má váhu podílu té jednotky.
 * - Zmocnitel smí plnou moc kdykoli odvolat (§ 442 obč. zák.): změna účasti, jména nebo souboru potvrzení zruší.
 * - Hlasování mimo zasedání žádá písemnou formu, proto musí být písemná i plná moc (§ 441 odst. 2, § 1212 obč. zák.).
 */

const GRANT_SCOPES = ['event' => 'shromáždění', 'poll' => 'hlasování'];

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'grant_ready', 'tables' => ['proxy_grants']];
function grant_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'proxy_grants'")->fetch()
        : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'proxy_grants'")->fetch();
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    // status: waiting = čeká na výbor, ok = potvrzeno. user_id 0 = zmocněnec nemá účet (podepisuje papírový lístek).
    $pdo->exec("CREATE TABLE proxy_grants ($id, scope {$s(10)}, ref_id $int, unit_id $int, user_id $int, proxy_name {$s(190)}, file {$s(80)}, file_name {$s(255)},"
        . " status {$s(10)}, requested_by $int, requested_at {$s(19)}, confirmed_by $int, confirmed_at {$s(19)}, UNIQUE (scope, ref_id, unit_id))"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX proxy_grants_user ON proxy_grants (user_id, scope, ref_id)');
}

// ---------- Čtení ----------

function grant_get(string $scope, int $refId, int $unitId): ?array
{
    grant_ready();
    return one('SELECT * FROM proxy_grants WHERE scope = ? AND ref_id = ? AND unit_id = ?', [$scope, $refId, $unitId]);
}
/** Všechny plné moci ke shromáždění nebo hlasování: unit_id => řádek (s jménem účtu a s tím, kdo potvrdil). */
function grant_list(string $scope, int $refId): array
{
    grant_ready();
    return array_column(all('SELECT g.*, u.name AS account_name, u.active AS account_active, c.name AS confirmed_name FROM proxy_grants g
        LEFT JOIN users u ON u.id = g.user_id LEFT JOIN users c ON c.id = g.confirmed_by WHERE g.scope = ? AND g.ref_id = ?', [$scope, $refId]), null, 'unit_id');
}
/** Jednotky, za které smí účet hlasovat jako zmocněnec (jen potvrzené výborem, aktivní účet, ne vlastní jednotky). */
function grant_unit_ids(string $scope, int $refId, int $userId): array
{
    grant_ready();
    $ids = array_map('intval', array_column(all("SELECT g.unit_id FROM proxy_grants g JOIN users u ON u.id = g.user_id AND u.active = 1 JOIN units un ON un.id = g.unit_id
        WHERE g.scope = ? AND g.ref_id = ? AND g.user_id = ? AND g.status = 'ok' ORDER BY un.entrance, un.number + 0, un.number", [$scope, $refId, $userId]), 'unit_id'));
    return array_values(array_diff($ids, user_unit_ids($userId)));
}
/** Jako grant_unit_ids() pro shromáždění; sloučená jednotka (garáž s bytem) hlasuje jen přes hlavní jednotku. */
function grant_event_units(int $eventId, int $userId): array
{
    $ids = grant_unit_ids('event', $eventId, $userId);
    return array_values(array_intersect($ids, unit_vote_ids($ids)));
}
function grant_units_rows(array $ids): array
{
    return $ids ? all('SELECT * FROM units WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY entrance, number + 0, number') : [];
}
/** Vlastník jednotky pro texty: podle evidence, jinak jména účtů vlastníků. */
function grant_owner_label(array $unit): string
{
    return (string) (rollam_ballot_units((int) $unit['id'])[0]['owner_label'] ?? '');
}
/** Jednoznačný účet se stejným jménem (nezávisle na pořadí slov a diakritice), nebo 0. */
function grant_match_account(string $name): int
{
    $key = function (string $s): string {
        $w = bankid_name_words($s);
        sort($w);
        return implode(' ', $w);
    };
    $want = $key($name);
    $hit = $want === '' ? [] : array_filter(all('SELECT id, name FROM users WHERE active = 1'), fn($u) => $key((string) $u['name']) === $want);
    return count($hit) === 1 ? (int) reset($hit)['id'] : 0;
}
/** Hlasování, kde se dá zastoupit: mimo zasedání (per rollam) ve společenství; u spolků a družstev rozhodují jejich stanovy. */
function grant_poll_ok(array $poll): bool
{
    return empty($poll['event_id']) && obor() === '';
}

// ---------- Potvrzení a zrušení výborem ----------

/**
 * Výbor potvrdí plnou moc a účet zmocněnce. U hlasování mimo zasedání smí být účet prázdný (zmocněnec podepíše papírový lístek).
 * Vrací text chyby, nebo null.
 */
function grant_confirm(string $scope, int $refId, int $unitId, int $userId, string $name, array $admin): ?string
{
    grant_ready();
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    $ref = isset(GRANT_SCOPES[$scope]) ? one('SELECT * FROM ' . ($scope === 'event' ? 'events' : 'polls') . ' WHERE id = ?', [$refId]) : null;
    if (!$unit || !$ref) {
        return 'Vyberte jednotku.';
    }
    if ($scope === 'event' && $ref['event_date'] < date('Y-m-d')) {
        return 'Shromáždění už proběhlo.';
    }
    if ($scope === 'event' && unit_vote_ids([$unitId]) !== [$unitId]) {
        return 'Tato jednotka hlasuje společně s hlavní jednotkou. Potvrďte plnou moc u ní.';
    }
    if ($scope === 'poll' && (!grant_poll_ok($ref) || poll_state($ref) === 'closed')) {
        return 'Hlasování už skončilo, nebo se u něj zastoupit nedá.';
    }
    if ($scope === 'poll' && rollam_unit_votes($refId, $unitId)) {
        return 'Za jednotku ' . unit_name($unit) . ' už bylo odhlasováno.';
    }
    $user = $userId ? one('SELECT * FROM users WHERE id = ? AND active = 1', [$userId]) : null;
    if ($userId && !$user) {
        return 'Vybraný účet neexistuje nebo je vypnutý.';
    }
    if ($scope === 'event' && !$user) {
        return 'Vyberte účet zmocněnce. Kdo účet nemá, hlasuje v sále kartou.';
    }
    if ($user && in_array($unitId, user_unit_ids($userId), true)) {
        return $user['name'] . ' má jednotku ' . unit_name($unit) . ' u svého účtu, plnou moc nepotřebuje.';
    }
    $name = mb_substr(trim($name) !== '' ? trim($name) : (string) ($user['name'] ?? ''), 0, 190);
    if ($name === '') {
        return 'Napište jméno zmocněnce podle plné moci.';
    }
    $old = grant_get($scope, $refId, $unitId);
    if ($old && $scope === 'event' && (int) $old['user_id'] !== $userId) {
        grant_close_remote($refId, $unitId);
    }
    $now = date('Y-m-d H:i:s');
    q("INSERT INTO proxy_grants (scope, ref_id, unit_id, user_id, proxy_name, status, requested_by, requested_at, confirmed_by, confirmed_at) VALUES (?,?,?,?,?,'ok',?,?,?,?)
        ON CONFLICT(scope, ref_id, unit_id) DO UPDATE SET user_id = excluded.user_id, proxy_name = excluded.proxy_name, status = excluded.status, confirmed_by = excluded.confirmed_by, confirmed_at = excluded.confirmed_at",
        [$scope, $refId, $unitId, $userId, $name, (int) $admin['id'], $now, (int) $admin['id'], $now]);
    if ($scope === 'event') {
        q("INSERT INTO event_rsvp (event_id, unit_id, user_id, status, proxy_name) VALUES (?,?,?,'proxy',?)
            ON CONFLICT(event_id, unit_id) DO UPDATE SET status = excluded.status, proxy_name = excluded.proxy_name, updated_at = datetime('now','localtime')", [$refId, $unitId, (int) $admin['id'], $name]);
    }
    audit('Plná moc potvrzena', $ref['title'] . ' · ' . unit_name($unit) . ' · ' . $name . ($user ? ' · hlasuje z účtu ' . $user['name'] : ' · papírový lístek'));
    if ($user && !($old && $old['status'] === 'ok' && (int) $old['user_id'] === $userId)) {
        grant_mail($scope, $ref, $unit, $user);
    }
    return null;
}
/** Zpráva zmocněnci, že smí za jednotku hlasovat ze svého účtu. */
function grant_mail(string $scope, array $ref, array $unit, array $user): bool
{
    $path = $scope === 'event' ? assembly_event_path((int) $ref['id']) : '/hlasovani/' . $ref['id'];
    $how = $scope === 'event'
        ? 'Hlasovat můžete ze svého účtu v den shromáždění, tedy ' . cz_date((string) $ref['event_date'], true) . '. V sále řekněte u prezence, že chcete hlasovat mobilem. Koná-li se shromáždění i online, připojte se na webu.'
        : 'Hlasovat můžete ze svého účtu do ' . cz_date((string) $ref['closes_at'], true) . '.';
    return send_mail((string) $user['email'], 'Zastupujete jednotku ' . unit_name($unit) . ': ' . $ref['title'],
        "Dobrý den,\n\nvýbor potvrdil plnou moc, podle které zastupujete jednotku " . unit_name($unit) . ".\n\n" . $ref['title'] . "\n\n" . $how
        . " Za každou zastoupenou jednotku se hlasuje zvlášť.\n\n" . absolute_url($path) . "\n\nPokud o zastoupení nevíte, dejte prosím vědět výboru.\n\n" . site('name'));
}
/** Zruší plnou moc (odvolal ji vlastník nebo výbor). Online připojený zmocněnec přestane být přítomen; uzavřená hlasování se nemění. */
function grant_revoke(string $scope, int $refId, int $unitId, string $why = ''): bool
{
    $g = grant_get($scope, $refId, $unitId);
    if (!$g) {
        return false;
    }
    if ($scope === 'event') {
        grant_close_remote($refId, $unitId);
    }
    grant_file_delete($g);
    q('DELETE FROM proxy_grants WHERE id = ?', [$g['id']]);
    audit('Plná moc zrušena', GRANT_SCOPES[$scope] . ' · ' . unit_name(one('SELECT * FROM units WHERE id = ?', [$unitId]) ?? ['entrance' => '', 'number' => '?']) . ' · ' . $g['proxy_name'] . ($why !== '' ? ' · ' . $why : ''));
    return true;
}
/** Po změně účasti na shromáždění: když jednotka už zmocněnce nemá, nebo má jiného, potvrzení výboru přestává platit. */
function grant_event_sync(int $eventId, int $unitId): void
{
    $g = grant_get('event', $eventId, $unitId);
    $r = $g ? one('SELECT status, proxy_name FROM event_rsvp WHERE event_id = ? AND unit_id = ?', [$eventId, $unitId]) : null;
    if ($g && (!$r || $r['status'] !== 'proxy' || trim((string) $r['proxy_name']) !== trim((string) $g['proxy_name']))) {
        grant_revoke('event', $eventId, $unitId, 'změna účasti');
    }
}
/** Smaže plné moci (i soubory) ke smazanému shromáždění nebo hlasování. */
function grant_cleanup(string $scope, int $refId): void
{
    foreach (grant_list($scope, $refId) as $g) {
        grant_file_delete($g);
    }
    q('DELETE FROM proxy_grants WHERE scope = ? AND ref_id = ?', [$scope, $refId]);
}
function grant_file_delete(array $g): void
{
    if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', (string) $g['file'])) {
        @unlink(UPLOAD_DIR . '/' . $g['file']);
    }
}

// ---------- Hlasování mimo zasedání ----------

/** Vlastník uvede zmocněnce k hlasování (nebo jméno změní – pak plná moc znovu čeká na výbor). Vrací text chyby, nebo null. */
function grant_poll_request(array $poll, int $unitId, string $name, int $userId): ?string
{
    $name = mb_substr(trim($name), 0, 190);
    if (!grant_poll_ok($poll) || poll_state($poll) !== 'open') {
        return 'Zmocněnce teď u tohoto hlasování uvést nejde.';
    }
    if ($name === '') {
        return 'Napište jméno toho, kdo za Vás bude hlasovat.';
    }
    if (rollam_unit_votes((int) $poll['id'], $unitId)) {
        return 'Za tuto jednotku už bylo odhlasováno.';
    }
    $old = grant_get('poll', (int) $poll['id'], $unitId);
    if ($old && $old['proxy_name'] === $name) {
        return null;
    }
    if ($old) {
        grant_revoke('poll', (int) $poll['id'], $unitId, 'jiný zmocněnec');   // stará plná moc zní na někoho jiného
    }
    q("INSERT INTO proxy_grants (scope, ref_id, unit_id, user_id, proxy_name, status, requested_by, requested_at) VALUES ('poll',?,?,0,?,'waiting',?,?)",
        [(int) $poll['id'], $unitId, $name, $userId, date('Y-m-d H:i:s')]);
    return null;
}
/** Připojí sken podepsané plné moci; $up = [filename, original_name] ze store_upload(). $keep = nechat potvrzení (soubor doplnil výbor). */
function grant_poll_file(int $pollId, int $unitId, array $up, bool $keep = false): bool
{
    $g = grant_get('poll', $pollId, $unitId);
    if (!$g) {
        return false;
    }
    grant_file_delete($g);
    q('UPDATE proxy_grants SET file = ?, file_name = ? WHERE id = ?', [(string) $up[0], mb_substr((string) $up[1], 0, 250), $g['id']]);
    if (!$keep) {
        q("UPDATE proxy_grants SET status = 'waiting', user_id = 0, confirmed_by = 0, confirmed_at = '' WHERE id = ?", [$g['id']]);
    }
    return true;
}
/** Papírový lístek podepsal zmocněnec: plná moc se uloží k hlasování i se skenem (účet, byl-li potvrzený na stejné jméno, zůstává). */
function grant_paper(int $pollId, int $unitId, string $name, array $admin, ?array $scan = null): void
{
    $old = grant_get('poll', $pollId, $unitId);
    $same = $old && $old['proxy_name'] === $name;
    if ($old && !$same) {
        grant_file_delete($old);
    }
    $now = date('Y-m-d H:i:s');
    q("INSERT INTO proxy_grants (scope, ref_id, unit_id, user_id, proxy_name, file, file_name, status, requested_by, requested_at, confirmed_by, confirmed_at) VALUES ('poll',?,?,?,?,?,?,'ok',?,?,?,?)
        ON CONFLICT(scope, ref_id, unit_id) DO UPDATE SET user_id = excluded.user_id, proxy_name = excluded.proxy_name, file = excluded.file, file_name = excluded.file_name, status = excluded.status, confirmed_by = excluded.confirmed_by, confirmed_at = excluded.confirmed_at",
        [$pollId, $unitId, $same ? (int) $old['user_id'] : 0, $name, $same ? (string) $old['file'] : '', $same ? (string) $old['file_name'] : '', (int) $admin['id'], $now, (int) $admin['id'], $now]);
    if ($scan) {
        grant_poll_file($pollId, $unitId, $scan, true);
    }
}
/** Vlastník nahrál plnou moc: výbor dostane e-mail s odkazem na potvrzení. */
function grant_notify_board(array $poll, array $unit, string $proxyName): void
{
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        send_mail((string) $a['email'], 'Plná moc ke kontrole: jednotka ' . unit_name($unit),
            "Dobrý den,\n\nvlastník jednotky " . unit_name($unit) . ' nahrál plnou moc k hlasování „' . $poll['title'] . '“. Zmocněnec: ' . $proxyName
            . ".\n\nZkontrolujte ji prosím a potvrďte. Do té doby zmocněnec přes web hlasovat nemůže.\n\n" . absolute_url('/admin/hlasovani/' . $poll['id'] . '/vysledky#plne-moci') . "\n\n" . site('name'));
    }
}
/** Údaje do záznamu o hlasu, když hlasuje zmocněnec; prázdné pole, když účet za jednotku jako zmocněnec hlasovat nesmí. */
function grant_vote_meta(array $poll, int $unitId, int $userId): array
{
    if (!grant_poll_ok($poll) || !in_array($unitId, grant_unit_ids('poll', (int) $poll['id'], $userId), true)) {
        return [];
    }
    $g = grant_get('poll', (int) $poll['id'], $unitId);
    return ['note' => grant_note(one('SELECT * FROM units WHERE id = ?', [$unitId]), 'plné moci potvrzené výborem ' . cz_date(substr((string) $g['confirmed_at'], 0, 10)))];
}
/** „v zastoupení vlastníka … na základě plné moci …“ do protokolu (sloupec má 255 znaků). */
function grant_note(array $unit, string $basis): string
{
    return 'v zastoupení vlastníka ' . mb_strimwidth(grant_owner_label($unit), 0, 90, '…') . ' na základě ' . $basis;
}
/** Hlasování mimo zasedání, kde účet za někoho ještě nehlasoval (připomínka na úvodní stránce). */
function grant_polls_waiting(int $userId): array
{
    grant_ready();
    $out = [];
    foreach (all("SELECT DISTINCT p.* FROM polls p JOIN proxy_grants g ON g.scope = 'poll' AND g.ref_id = p.id AND g.user_id = ? AND g.status = 'ok' WHERE p.online = 1 AND p.published = 1 ORDER BY p.closes_at", [$userId]) as $p) {
        if (poll_state($p) === 'open' && grant_poll_ok($p) && array_filter(grant_unit_ids('poll', (int) $p['id'], $userId), fn($id) => !rollam_unit_votes((int) $p['id'], $id))) {
            $out[] = $p;
        }
    }
    return $out;
}

// ---------- Shromáždění: přítomnost ----------

/** Zmocněnci v prezenci, kteří hlasují ze svého účtu (mobilem v sále nebo online): unit_id => true. */
function grant_phone_units(int $eventId): array
{
    grant_ready();
    assembly_ready();
    $out = [];
    foreach (all("SELECT i.unit_id FROM meeting_inroom i JOIN event_presence p ON p.event_id = i.event_id AND p.unit_id = i.unit_id AND p.mode = 'proxy'
        JOIN proxy_grants g ON g.scope = 'event' AND g.ref_id = i.event_id AND g.unit_id = i.unit_id AND g.status = 'ok'
        JOIN users u ON u.id = g.user_id AND u.active = 1 WHERE i.event_id = ? AND i.via = 'phone'", [$eventId]) as $r) {
        $out[(int) $r['unit_id']] = true;
    }
    return $out;
}
/** Zmocněnci připojení online: unit_id => user_id. */
function grant_remote_units(int $eventId): array
{
    hybrid_ready();
    $on = grant_phone_units($eventId);
    $out = [];
    foreach (all("SELECT a.unit_id, a.user_id FROM hybrid_attendance a JOIN proxy_grants g ON g.scope = 'event' AND g.ref_id = a.event_id AND g.unit_id = a.unit_id AND g.user_id = a.user_id
        WHERE a.event_id = ? AND a.left_at = ''", [$eventId]) as $r) {
        if (isset($on[(int) $r['unit_id']])) {
            $out[(int) $r['unit_id']] = (int) $r['user_id'];
        }
    }
    return $out;
}
/** Zastoupené jednotky, za které účet na shromáždění právě teď hlasuje (zapsané v prezenci). */
function grant_present_units(int $eventId, int $userId): array
{
    $on = grant_phone_units($eventId);
    return array_values(array_filter(grant_event_units($eventId, $userId), fn($id) => isset($on[$id])));
}
/** Zastoupené jednotky, které účet může připojit online (nikdo je zatím v prezenci nemá). */
function grant_joinable_units(int $eventId, int $userId): array
{
    return array_values(array_filter(grant_event_units($eventId, $userId), fn($id) => !val("SELECT 1 FROM event_presence WHERE event_id = ? AND unit_id = ? AND mode <> ''", [$eventId, $id])));
}
/** Online připojený zmocněnec: zapíše zastoupené jednotky do prezence jako „v zastoupení“. Vrací ID jednotek. */
function grant_join(int $eventId, array $user, string $verified, string $ip): array
{
    $ids = grant_joinable_units($eventId, (int) $user['id']);
    $now = date('Y-m-d H:i:s');
    foreach ($ids as $unitId) {
        $g = grant_get('event', $eventId, $unitId);
        q("INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,'proxy',?,1,?,?)
            ON CONFLICT(event_id, unit_id) DO UPDATE SET mode = excluded.mode, proxy_name = excluded.proxy_name, proxy_ok = excluded.proxy_ok, checked_by = excluded.checked_by, checked_at = excluded.checked_at",
            [$eventId, $unitId, $g['proxy_name'], (int) $user['id'], $now]);
        inroom_set($eventId, $unitId, true);
        q("INSERT INTO hybrid_attendance (event_id, unit_id, user_id, joined_at, left_at, ip, verified) VALUES (?,?,?,?,'',?,?)",
            [$eventId, $unitId, (int) $user['id'], $now, mb_substr($ip, 0, 45), $verified === 'email' ? 'email' : 'login']);
    }
    return $ids;
}
/** Ukončí online účast zmocněnce za jednotku (odešel, plná moc zrušena, přišel vlastník). */
function grant_close_remote(int $eventId, int $unitId): bool
{
    $uid = grant_remote_units($eventId)[$unitId] ?? null;
    if ($uid === null) {
        return false;
    }
    q("DELETE FROM event_presence WHERE event_id = ? AND unit_id = ? AND mode = 'proxy'", [$eventId, $unitId]);
    inroom_set($eventId, $unitId, false);
    q("UPDATE hybrid_attendance SET left_at = ? WHERE event_id = ? AND unit_id = ? AND user_id = ? AND left_at = ''", [date('Y-m-d H:i:s'), $eventId, $unitId, $uid]);
    return true;
}
/** Zmocněnec odchází z online shromáždění; vrací počet zastoupených jednotek. */
function grant_leave(int $eventId, int $userId): int
{
    $n = 0;
    foreach (grant_remote_units($eventId) as $unitId => $uid) {
        $n += $uid === $userId && grant_close_remote($eventId, $unitId) ? 1 : 0;
    }
    return $n;
}

// ---------- Shromáždění: hlas ----------

/** Hlas zmocněnce za jednu zastoupenou jednotku. Vrací text chyby, nebo null. */
function grant_vote(int $eventId, int $motionId, array $user, int $unitId, string $choice): ?string
{
    hybrid_ready();
    if (!isset(MOTION_CHOICES[$choice])) {
        return 'Vyberte pro, proti, nebo zdržel se.';
    }
    $live = array_column(hybrid_live_motions($eventId), null, 'id');
    if (!isset($live[$motionId])) {
        return 'O tomto návrhu se teď nehlasuje – hlasování ještě nezačalo, nebo už skončilo.';
    }
    if (!in_array($unitId, grant_present_units($eventId, (int) $user['id']), true)) {
        return 'Za tuto jednotku teď hlasovat nemůžete. Obraťte se prosím na výbor u prezence.';
    }
    q("INSERT INTO meeting_votes (motion_id, unit_id, choice, method, voted_at) VALUES (?,?,?,'grant',?)
        ON CONFLICT(motion_id, unit_id) DO UPDATE SET choice = excluded.choice, method = excluded.method, voted_at = excluded.voted_at", [$motionId, $unitId, $choice, date('Y-m-d H:i:s')]);
    votelog(['event_id' => $eventId, 'motion_id' => $motionId, 'unit_id' => $unitId, 'user_id' => (int) $user['id'], 'action' => 'vote', 'choice' => $choice, 'method' => 'grant']);
    audit('Hlas zmocněnce', $live[$motionId]['title'] . ' · ' . mb_strtolower(MOTION_CHOICES[$choice]) . ' · ' . unit_name(one('SELECT * FROM units WHERE id = ?', [$unitId])), (int) $user['id']);
    return null;
}
/** Hlasy zmocněnce: motion_id => [unit_id => choice]. */
function grant_my_votes(int $eventId, int $userId): array
{
    hybrid_ready();
    $ids = grant_present_units($eventId, $userId);
    $out = [];
    foreach ($ids ? all("SELECT v.motion_id, v.unit_id, v.choice FROM meeting_votes v JOIN meeting_motions m ON m.id = v.motion_id WHERE m.event_id = ? AND v.method = 'grant' AND v.unit_id IN (" . implode(',', $ids) . ')', [$eventId]) : [] as $v) {
        $out[(int) $v['motion_id']][(int) $v['unit_id']] = $v['choice'];
    }
    return $out;
}

// ---------- Obrazovky ----------

/** Stránka shromáždění: komu výbor potvrdil zastoupení (zmocněnci i vlastníkovi). */
function grant_event_note(array $ev, array $user): void
{
    if ($ev['event_date'] < date('Y-m-d')) {
        return;
    }
    $eventId = (int) $ev['id'];
    $represents = grant_units_rows(grant_event_units($eventId, (int) $user['id']));
    $mine = array_filter(grant_list('event', $eventId), fn($g) => $g['status'] === 'ok' && in_array((int) $g['unit_id'], user_unit_ids((int) $user['id']), true));
    $remote = (bool) hybrid_remote($eventId);
    require __DIR__ . '/../views/ext/zmocneni/_event_note.php';
}
/** Část „Plné moci“ pro výbor (účast na shromáždění, výsledky hlasování mimo zasedání). */
function grant_board_panel(string $scope, array $ref): void
{
    $refId = (int) $ref['id'];
    $open = $scope === 'event' ? $ref['event_date'] >= date('Y-m-d') : grant_poll_ok($ref) && poll_state($ref) !== 'closed';
    $grants = grant_list($scope, $refId);
    $units = array_column($scope === 'event' ? voting_units() : all_units(), null, 'id');
    $files = [];
    $rows = [];
    if ($scope === 'event') {
        foreach (all('SELECT unit_id, original_name FROM event_proxy_files WHERE event_id = ?', [$refId]) as $f) {
            $files[(int) $f['unit_id']] = (string) $f['original_name'];
        }
        foreach (all("SELECT unit_id, proxy_name FROM event_rsvp WHERE event_id = ? AND status = 'proxy'", [$refId]) as $r) {
            $rows[(int) $r['unit_id']] = ['name' => (string) $r['proxy_name'], 'grant' => null];
        }
    }
    foreach ($grants as $unitId => $g) {
        $rows[(int) $unitId] = ['name' => (string) $g['proxy_name'], 'grant' => $g];
        if ($g['file'] !== '') {
            $files[(int) $unitId] = (string) $g['file_name'];
        }
    }
    $rows = array_intersect_key($rows, $units);
    $voted = $scope === 'poll' ? array_flip(array_map('intval', array_column(all('SELECT DISTINCT v.unit_id FROM poll_votes v JOIN poll_items i ON i.id = v.item_id WHERE i.poll_id = ?', [$refId]), 'unit_id'))) : [];
    if (!$rows && !$open) {
        return;
    }
    $accounts = all('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name');
    $action = '/admin/' . ($scope === 'event' ? 'terminy/' : 'hlasovani/') . $refId . '/plne-moci';
    $fileUrl = fn(int $unitId) => $scope === 'event' ? '/terminy/' . $refId . '/plna-moc/soubor?jednotka=' . $unitId : '/hlasovani/' . $refId . '/plna-moc/soubor?jednotka=' . $unitId;
    require __DIR__ . '/../views/ext/zmocneni/_board.php';
}
