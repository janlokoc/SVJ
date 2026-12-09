<?php
declare(strict_types=1);

/*
 * Návrhy zlepšení služby (konzole → Návrhy zlepšení). Zapisuje je průzkum (naplánovaná úloha „SVJ – průzkum a návrhy
 * zlepšení“, pravidla docs/agent-zlepsovani.md) přes MCP nástroj add_proposal; o každém rozhoduje provozovatel.
 * Stavy: new (čeká na rozhodnutí), accepted (přijato – udělat), postponed (odloženo), rejected (zamítnuto),
 * in_progress (rozpracováno na stagingu), done (nasazeno).
 */
const PROPOSAL_STATUS = ['new' => 'Čeká na rozhodnutí', 'accepted' => 'Schváleno – čeká na zpracování', 'in_progress' => 'Rozpracováno', 'done' => 'Hotovo',
    'postponed' => 'Odloženo', 'rejected' => 'Zamítnuto'];
/** Stavy, které nastavuje jen provozovatel (agent je nezmění). */
const PROPOSAL_OPERATOR_STATUS = ['new', 'accepted', 'postponed', 'rejected'];
/** Stavy, které smí nastavit agent – jen u přijatých návrhů. */
const PROPOSAL_AGENT_STATUS = ['in_progress', 'done'];
const PROPOSAL_AREAS = ['legislativa' => 'Legislativa', 'agenda' => 'Agenda výboru', 'konkurence' => 'Konkurence', 'bezpecnost' => 'Bezpečnost',
    'trend' => 'Trendy', 'ux' => 'Použitelnost'];
const PROPOSAL_EFFORT = ['S' => 'malá', 'M' => 'střední', 'L' => 'velká'];
const PROPOSAL_CONFIDENCE = ['vysoká', 'střední', 'nízká'];

function proposals_ready(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    platform_db()->exec("CREATE TABLE IF NOT EXISTS proposals (
        id INTEGER PRIMARY KEY AUTOINCREMENT, area TEXT NOT NULL, title TEXT NOT NULL, benefit TEXT NOT NULL DEFAULT '', detail TEXT NOT NULL DEFAULT '',
        effort TEXT NOT NULL DEFAULT 'M', source TEXT NOT NULL DEFAULT '', confidence TEXT NOT NULL DEFAULT 'střední', status TEXT NOT NULL DEFAULT 'new',
        note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, decided_at TEXT)");
}

/** Nový návrh (od agenta). Vrací id, nebo chybu jako text. Stejný název, který ještě není zamítnutý/hotový, se nezakládá znovu. */
function proposal_add(array $a): int|string
{
    proposals_ready();
    $title = trim(mb_substr((string) ($a['title'] ?? ''), 0, 160));
    $area = (string) ($a['area'] ?? '');
    if ($title === '' || !isset(PROPOSAL_AREAS[$area])) {
        return 'Chybí název, nebo neznámá oblast (' . implode(', ', array_keys(PROPOSAL_AREAS)) . ').';
    }
    $dup = pq('SELECT id, status FROM proposals WHERE lower(title) = lower(?)', [$title])->fetch();
    if ($dup) {
        return 'Návrh se stejným názvem už existuje (#' . $dup['id'] . ', ' . (PROPOSAL_STATUS[$dup['status']] ?? $dup['status']) . ').';
    }
    $effort = isset(PROPOSAL_EFFORT[$a['effort'] ?? '']) ? (string) $a['effort'] : 'M';
    $conf = in_array($a['confidence'] ?? '', PROPOSAL_CONFIDENCE, true) ? (string) $a['confidence'] : 'střední';
    pq('INSERT INTO proposals (area, title, benefit, detail, effort, source, confidence, created_at) VALUES (?,?,?,?,?,?,?,?)', [
        $area, $title, trim(mb_substr((string) ($a['benefit'] ?? ''), 0, 1000)), trim(mb_substr((string) ($a['detail'] ?? ''), 0, 4000)),
        $effort, trim(mb_substr((string) ($a['source'] ?? ''), 0, 500)), $conf, date('Y-m-d H:i:s')]);
    return (int) platform_db()->lastInsertId();
}

/** Změna stavu: provozovatel (accepted/postponed/rejected/new), agent jen in_progress/done u přijatých. Chyba jako text, jinak null. */
function proposal_set_status(int $id, string $status, bool $byAgent, string $note = ''): ?string
{
    proposals_ready();
    $p = pq('SELECT * FROM proposals WHERE id = ?', [$id])->fetch();
    if (!$p) {
        return 'Návrh neexistuje.';
    }
    $allowed = $byAgent ? PROPOSAL_AGENT_STATUS : array_keys(PROPOSAL_STATUS);
    if (!in_array($status, $allowed, true)) {
        return $byAgent ? 'Agent smí nastavit jen in_progress nebo done; přijmout, odložit a zamítnout rozhoduje provozovatel.' : 'Neznámý stav.';
    }
    if ($byAgent && !in_array($p['status'], ['accepted', 'in_progress'], true)) {
        return 'Na návrhu se dá pracovat, až ho provozovatel přijme.';
    }
    $newNote = trim($note) === '' ? (string) $p['note'] : trim($p['note'] . "\n[" . date('Y-m-d H:i') . ($byAgent ? ', agent' : '') . '] ' . trim(mb_substr($note, 0, 2000)));
    pq('UPDATE proposals SET status = ?, note = ?, decided_at = ? WHERE id = ?', [$status, $newNote, date('Y-m-d H:i:s'), $id]);
    return null;
}

/** Návrhy pro výpis: čekající první, pak přijaté a rozpracované, nakonec ostatní. */
function proposals_list(string $status = ''): array
{
    proposals_ready();
    $order = "CASE status WHEN 'new' THEN 0 WHEN 'accepted' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'postponed' THEN 3 WHEN 'done' THEN 4 ELSE 5 END, CASE effort WHEN 'S' THEN 0 WHEN 'M' THEN 1 ELSE 2 END, id DESC";
    return $status !== '' && isset(PROPOSAL_STATUS[$status])
        ? pq("SELECT * FROM proposals WHERE status = ? ORDER BY $order", [$status])->fetchAll()
        : pq("SELECT * FROM proposals ORDER BY $order")->fetchAll();
}

/** Kolik návrhů čeká na rozhodnutí (štítek v menu konzole). */
function proposals_waiting(): int
{
    proposals_ready();
    return (int) pq("SELECT COUNT(*) FROM proposals WHERE status = 'new'")->fetchColumn();
}
