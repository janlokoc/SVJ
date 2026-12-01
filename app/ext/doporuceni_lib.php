<?php
declare(strict_types=1);

/*
 * Doporučení dodavatelů mezi domy (návrh #16). Výbor ohodnotí své dodavatele (spokojenost 1–5, dodržení termínu) a u
 * jednotlivých firem se může rozhodnout hodnocení sdílet s ostatními domy na platformě. Sdílí se jen IČO, název firmy,
 * obor a hodnocení – žádné texty, kontakty ani údaje obyvatel, a ani to, který dům hodnotil. Výbor jiného domu pak
 * při hledání dodavatele vidí průměr hodnocení a počet domů.
 *
 * Data domu: supplier_ratings (v záloze domu). Sdílená data: platformní tabulka shared_supplier_ratings (tenant, ico),
 * kterou suprate_sync() po každé změně srovná s tím, co dům sdílí (smazaný dodavatel nebo zrušené sdílení zmizí).
 * Ukázkový web na platformu nezapisuje.
 */
$GLOBALS['EXT_ADMIN_NAV']['/admin/dodavatele/doporuceni'] = ['Doporučení dodavatelů', 'Provoz domu'];
const SUPRATE_SCORES = [5 => 'výborná', 4 => 'dobrá', 3 => 'průměrná', 2 => 'slabá', 1 => 'nedoporučuji'];
const SUPRATE_ON_TIME = [0 => 'nevím', 1 => 'ano', 2 => 'ne'];

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'suprate_ready', 'tables' => ['supplier_ratings']];
function suprate_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    aif_create($pdo, 'supplier_ratings', ['supplier_id' => 'i', 'ico' => 's', 'score' => 'i', 'on_time' => 'i', 'shared' => 'i', 'updated_at' => 's'], 'supplier_id');
}
function suprate_platform_ready(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    platform_db()->exec("CREATE TABLE IF NOT EXISTS shared_supplier_ratings (tenant TEXT NOT NULL, ico TEXT NOT NULL, name TEXT NOT NULL DEFAULT '',
        field TEXT NOT NULL DEFAULT '', score INTEGER NOT NULL DEFAULT 0, on_time INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL DEFAULT '', PRIMARY KEY (tenant, ico))");
}

/** Platné české IČO (8 číslic a kontrolní číslice podle modulu 11). */
function suprate_ico_ok(string $ico): bool
{
    if (!preg_match('/^\d{8}$/', $ico)) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 7; $i++) {
        $sum += (int) $ico[$i] * (8 - $i);
    }
    $r = $sum % 11;
    $check = $r === 0 ? 1 : ($r === 1 ? 0 : 11 - $r);
    return (int) $ico[7] === $check;
}

/** Dodavatelé domu s hodnocením. */
function suprate_rows(): array
{
    suprate_ready();
    return all('SELECT s.id, s.name, s.field, r.ico, r.score, r.on_time, r.shared, r.updated_at FROM suppliers s LEFT JOIN supplier_ratings r ON r.supplier_id = s.id ORDER BY s.field, s.name');
}

/** Uloží hodnocení dodavatele. Vrací seznam chyb. */
function suprate_save(int $supplierId, array $in): array
{
    suprate_ready();
    if (!val('SELECT 1 FROM suppliers WHERE id = ?', [$supplierId])) {
        return ['Dodavatel neexistuje.'];
    }
    $ico = preg_replace('/\s+/', '', (string) ($in['ico'] ?? ''));
    $score = (int) ($in['score'] ?? 0);
    $onTime = (int) ($in['on_time'] ?? 0);
    $shared = !empty($in['shared']);
    $err = [];
    if ($ico !== '' && !suprate_ico_ok($ico)) {
        $err[] = 'IČO „' . $ico . '“ není platné (8 číslic).';
    }
    if ($score !== 0 && !isset(SUPRATE_SCORES[$score])) {
        $err[] = 'Vyberte hodnocení.';
    }
    if ($shared && ($ico === '' || !$score)) {
        $err[] = 'Ke sdílení s ostatními domy je potřeba IČO a hodnocení.';
    }
    if ($err) {
        return $err;
    }
    q('DELETE FROM supplier_ratings WHERE supplier_id = ?', [$supplierId]);
    q('INSERT INTO supplier_ratings (supplier_id, ico, score, on_time, shared, updated_at) VALUES (?,?,?,?,?,?)',
        [$supplierId, $ico, $score, isset(SUPRATE_ON_TIME[$onTime]) ? $onTime : 0, $shared ? 1 : 0, date('Y-m-d')]);
    suprate_sync();
    return [];
}

/** Srovná sdílená hodnocení tohoto domu na platformě s tím, co dům sdílí. */
function suprate_sync(): void
{
    if (!empty($GLOBALS['DEMO']) || !defined('TENANT')) {
        return;
    }
    suprate_ready();
    suprate_platform_ready();
    $mine = all("SELECT r.ico, r.score, r.on_time, r.updated_at, s.name, s.field FROM supplier_ratings r JOIN suppliers s ON s.id = r.supplier_id WHERE r.shared = 1 AND r.ico <> '' AND r.score > 0");
    $pdo = platform_db();
    $pdo->beginTransaction();
    pq('DELETE FROM shared_supplier_ratings WHERE tenant = ?', [TENANT]);
    foreach ($mine as $m) {
        pq('INSERT OR REPLACE INTO shared_supplier_ratings (tenant, ico, name, field, score, on_time, updated_at) VALUES (?,?,?,?,?,?,?)',
            [TENANT, $m['ico'], mb_substr((string) $m['name'], 0, 120), mb_substr((string) $m['field'], 0, 80), (int) $m['score'], (int) $m['on_time'], (string) $m['updated_at']]);
    }
    $pdo->commit();
}

/**
 * Doporučení z ostatních domů: po firmách (IČO) průměr hodnocení, počet domů a kolik domů potvrdilo dodržení termínu.
 * $field filtruje podle oboru (část textu). Vlastní dům se nepočítá.
 */
function suprate_recommendations(string $field = '', string $tenant = ''): array
{
    suprate_platform_ready();
    $tenant = $tenant !== '' ? $tenant : (defined('TENANT') ? TENANT : '');
    // Jen existující domy (hodnocení zrušeného domu se nezobrazuje).
    $rows = pq('SELECT * FROM shared_supplier_ratings WHERE tenant <> ? AND tenant IN (SELECT slug FROM tenants) ORDER BY updated_at DESC', [$tenant])->fetchAll();
    $by = [];
    foreach ($rows as $r) {
        $k = $r['ico'];
        $by[$k] ??= ['ico' => $k, 'name' => $r['name'], 'fields' => [], 'scores' => [], 'on_time_yes' => 0, 'on_time_known' => 0, 'updated_at' => $r['updated_at']];
        if ($r['field'] !== '') {
            $by[$k]['fields'][mb_strtolower($r['field'])] = $r['field'];
        }
        $by[$k]['scores'][] = (int) $r['score'];
        if ((int) $r['on_time']) {
            $by[$k]['on_time_known']++;
            $by[$k]['on_time_yes'] += (int) $r['on_time'] === 1 ? 1 : 0;
        }
    }
    $needle = mb_strtolower(trim($field));
    $out = [];
    foreach ($by as $f) {
        $f['field'] = implode(', ', $f['fields']);
        if ($needle !== '' && !str_contains(mb_strtolower($f['field'] . ' ' . $f['name']), $needle)) {
            continue;
        }
        $f['houses'] = count($f['scores']);
        $f['avg'] = round(array_sum($f['scores']) / $f['houses'], 1);
        unset($f['scores'], $f['fields']);
        $out[] = $f;
    }
    usort($out, fn($a, $b) => [$b['avg'], $b['houses']] <=> [$a['avg'], $a['houses']]);
    return $out;
}
