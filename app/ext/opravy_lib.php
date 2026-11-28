<?php
declare(strict_types=1);

/*
 * Opravy a pojistné události (Blok D, edice Standard, klíč 'opravy').
 *
 * Oprava vzniká ručně, nebo jedním tlačítkem ze závady (/admin/zavady → „Založit opravu“). Má popis, dodavatele
 * (z evidence Dodavatelé, nebo jen jméno), odhad a skutečnou cenu, stav poptávka → objednáno → hotovo, dotčené jednotky
 * a přílohy (nabídka, předávací protokol…). Volitelně je to pojistná událost: pojišťovna a číslo smlouvy (výběr
 * z modulu Smlouvy a pojištění), číslo škody, datum nahlášení, stav nahlášeno → likvidace → plnění / zamítnuto,
 * částka plnění a spoluúčast. Hotová oprava může ukončit položku Plánu oprav (app/ext/modf_fund_lib.php).
 * Přílohy se ukládají přes store_upload() a stahují jen v administraci (správci a kontrolní komise).
 * Tabulky opr_* zakládá opr_ready() při prvním použití.
 */

$GLOBALS['EXT_ADMIN_NAV']['/admin/opravy'] = ['Opravy a pojistné události', 'Provoz domu'];
$GLOBALS['EXT_TICKET_ACTIONS']['opravy'] = 'opr_ticket_action';
$GLOBALS['EXT_UNIT_PANELS']['opravy'] = 'opr_unit_panel';

const OPR_STATUS = ['poptavka' => 'Poptávka', 'objednano' => 'Objednáno', 'hotovo' => 'Hotovo'];
const OPR_CLAIM_STATUS = ['nahlaseno' => 'Nahlášeno', 'likvidace' => 'Likvidace', 'plneni' => 'Plnění', 'zamitnuto' => 'Zamítnuto'];
const OPR_FILE_KINDS = ['nabidka' => 'Nabídka', 'protokol' => 'Předávací protokol', 'foto' => 'Fotografie', 'jine' => 'Jiné'];

/** Třída štítku stavu (barvy jako u závad). */
function opr_status_class(string $status): string
{
    return 'status status-' . (['poptavka' => 'new', 'objednano' => 'in_progress', 'hotovo' => 'done', 'nahlaseno' => 'new', 'likvidace' => 'in_progress', 'plneni' => 'done', 'zamitnuto' => 'new'][$status] ?? 'new');
}

function opr_ready(?PDO $pdo = null): void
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
    $money = $mysql ? 'DECIMAL(14,2) NOT NULL DEFAULT 0' : 'REAL NOT NULL DEFAULT 0';
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS opr_repairs ($id, ticket_id $int, title {$s(191)}, description $text, supplier_id $int, supplier_name {$s(191)},"
        . " estimate $money, cost $money, status {$s(20)}, ordered_on {$s(10)}, done_on {$s(10)}, plan_repair_id $int,"
        . " is_claim $int, contract_id $int, insurer {$s(191)}, policy_no {$s(80)}, claim_no {$s(80)}, reported_on {$s(10)}, claim_status {$s(20)},"
        . " payout $money, deductible $money, created_at {$s(19)}, created_by $int, updated_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS opr_repair_units (repair_id $int, unit_id $int, PRIMARY KEY (repair_id, unit_id))$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS opr_files ($id, repair_id $int, kind {$s(20)}, filename {$s(80)}, original_name {$s(255)}, size $int, uploaded_at {$s(19)})$end");
}

/** Prázdná oprava (výchozí hodnoty formuláře). */
function opr_blank(): array
{
    return ['id' => 0, 'ticket_id' => 0, 'title' => '', 'description' => '', 'supplier_id' => 0, 'supplier_name' => '', 'estimate' => 0.0, 'cost' => 0.0, 'status' => 'poptavka',
        'ordered_on' => '', 'done_on' => '', 'plan_repair_id' => 0, 'plan_close' => 0, 'is_claim' => 0, 'contract_id' => 0, 'insurer' => '', 'policy_no' => '', 'claim_no' => '',
        'reported_on' => '', 'claim_status' => 'nahlaseno', 'payout' => 0.0, 'deductible' => 0.0, 'units' => []];
}

/** Pojistné smlouvy z modulu Smlouvy a pojištění (id => [title, insurer, number]); bez modulu prázdné. */
function opr_insurance_contracts(): array
{
    if (!function_exists('modf_contracts') || (function_exists('plan_has') && !plan_has('smlouvy'))) {
        return [];
    }
    $out = [];
    foreach (modf_contracts('insurance') as $c) {
        $out[(int) $c['id']] = ['title' => modf_contract_title($c), 'insurer' => $c['supplier'] !== '' ? $c['supplier'] : (string) $c['party'], 'number' => (string) $c['number']];
    }
    return $out;
}
/** Neukončené položky Plánu oprav (id => název), jen má-li dům plán oprav. */
function opr_plan_items(int $keep = 0): array
{
    if (!function_exists('modf_repairs') || (function_exists('plan_has') && !plan_has('plan-oprav'))) {
        return [];
    }
    $out = [];
    foreach (modf_repairs() as $r) {
        if ($r['status'] !== 'done' || (int) $r['id'] === $keep) {
            $out[(int) $r['id']] = $r['title'] . ' (' . (int) $r['year'] . ')';
        }
    }
    return $out;
}

/** Kontrola formuláře opravy: [data, chyby]. */
function opr_validate(array $in, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $err = [];
    $num = function (string $field, string $label) use ($in, &$err): float {
        $raw = trim((string) ($in[$field] ?? ''));
        $v = modf_number($raw);
        if ($raw !== '' && ($v === null || $v < 0 || $v > 1e10)) {
            $err[] = $label . ' zadejte jako částku v korunách.';
            return 0.0;
        }
        return round((float) $v, 2);
    };
    $d = opr_blank();
    $d['ticket_id'] = (int) ($in['ticket_id'] ?? 0);
    $d['title'] = mb_substr(trim((string) ($in['title'] ?? '')), 0, 191);
    $d['description'] = mb_substr(trim((string) ($in['description'] ?? '')), 0, 5000);
    $d['supplier_id'] = (int) ($in['supplier_id'] ?? 0);
    $d['supplier_name'] = mb_substr(trim((string) ($in['supplier_name'] ?? '')), 0, 191);
    $d['estimate'] = $num('estimate', 'Odhad ceny');
    $d['cost'] = $num('cost', 'Skutečnou cenu');
    $d['status'] = (string) ($in['status'] ?? 'poptavka');
    $d['ordered_on'] = trim((string) ($in['ordered_on'] ?? ''));
    $d['done_on'] = trim((string) ($in['done_on'] ?? ''));
    $d['plan_repair_id'] = (int) ($in['plan_repair_id'] ?? 0);
    $d['plan_close'] = !empty($in['plan_close']) ? 1 : 0;
    $d['is_claim'] = !empty($in['is_claim']) ? 1 : 0;
    $d['units'] = array_values(array_unique(array_filter(array_map('intval', (array) ($in['units'] ?? [])))));

    if ($d['title'] === '') {
        $err[] = 'Vyplňte, o jakou opravu jde.';
    }
    if (!isset(OPR_STATUS[$d['status']])) {
        $err[] = 'Vyberte stav opravy.';
        $d['status'] = 'poptavka';
    }
    if ($d['supplier_id'] && !isset(modf_suppliers()[$d['supplier_id']])) {
        $d['supplier_id'] = 0;
        $err[] = 'Vybraný dodavatel už neexistuje.';
    }
    foreach (['ordered_on' => 'Datum objednání', 'done_on' => 'Datum dokončení'] as $f => $label) {
        if ($d[$f] !== '' && !valid_date($d[$f])) {
            $err[] = $label . ' není platné datum.';
            $d[$f] = '';
        }
    }
    if ($d['status'] === 'hotovo' && $d['done_on'] === '') {
        $d['done_on'] = $today;   // hotovo bez data = hotovo dnes
    }
    if ($d['status'] !== 'hotovo') {
        $d['plan_close'] = 0;
    }
    if ($d['units']) {
        $known = array_map('intval', array_column(all('SELECT id FROM units'), 'id'));
        $d['units'] = array_values(array_intersect($d['units'], $known));
    }
    if ($d['plan_repair_id'] && !isset(opr_plan_items($d['plan_repair_id'])[$d['plan_repair_id']])) {
        $d['plan_repair_id'] = 0;
        $d['plan_close'] = 0;
    }
    if ($d['is_claim']) {
        $d['contract_id'] = (int) ($in['contract_id'] ?? 0);
        $d['insurer'] = mb_substr(trim((string) ($in['insurer'] ?? '')), 0, 191);
        $d['policy_no'] = mb_substr(trim((string) ($in['policy_no'] ?? '')), 0, 80);
        $d['claim_no'] = mb_substr(trim((string) ($in['claim_no'] ?? '')), 0, 80);
        $d['reported_on'] = trim((string) ($in['reported_on'] ?? ''));
        $d['claim_status'] = (string) ($in['claim_status'] ?? 'nahlaseno');
        $d['payout'] = $num('payout', 'Plnění');
        $d['deductible'] = $num('deductible', 'Spoluúčast');
        $contracts = opr_insurance_contracts();
        if ($d['contract_id'] && !isset($contracts[$d['contract_id']])) {
            $d['contract_id'] = 0;
            $err[] = 'Vybraná pojistná smlouva už neexistuje.';
        }
        if ($d['contract_id']) {
            // Pojišťovna a číslo smlouvy se doplní ze smlouvy, pokud je správce nevyplnil.
            $d['insurer'] = $d['insurer'] !== '' ? $d['insurer'] : $contracts[$d['contract_id']]['insurer'];
            $d['policy_no'] = $d['policy_no'] !== '' ? $d['policy_no'] : $contracts[$d['contract_id']]['number'];
        }
        if ($d['insurer'] === '') {
            $err[] = 'U pojistné události vyberte pojistnou smlouvu, nebo vyplňte pojišťovnu.';
        }
        if ($d['reported_on'] !== '' && !valid_date($d['reported_on'])) {
            $err[] = 'Datum nahlášení pojistné události není platné datum.';
            $d['reported_on'] = '';
        } elseif ($d['reported_on'] > $today) {
            $err[] = 'Datum nahlášení nemůže být v budoucnosti.';
        }
        if (!isset(OPR_CLAIM_STATUS[$d['claim_status']])) {
            $err[] = 'Vyberte stav pojistné události.';
            $d['claim_status'] = 'nahlaseno';
        }
        if ($d['claim_status'] === 'zamitnuto' && $d['payout'] > 0) {
            $err[] = 'Zamítnutá pojistná událost nemůže mít plnění.';
        }
    }
    return [$d, $err];
}

/** Uloží opravu (a dotčené jednotky); vrací id. Hotová oprava s volbou „ukončit položku plánu“ položku v Plánu oprav označí jako hotovou. */
function opr_save(array $d, int $id = 0, ?array $by = null): int
{
    opr_ready();
    $cols = ['ticket_id', 'title', 'description', 'supplier_id', 'supplier_name', 'estimate', 'cost', 'status', 'ordered_on', 'done_on', 'plan_repair_id',
        'is_claim', 'contract_id', 'insurer', 'policy_no', 'claim_no', 'reported_on', 'claim_status', 'payout', 'deductible'];
    if (!(int) $d['is_claim']) {
        $d = array_merge($d, ['contract_id' => 0, 'insurer' => '', 'policy_no' => '', 'claim_no' => '', 'reported_on' => '', 'claim_status' => '', 'payout' => 0.0, 'deductible' => 0.0]);
    }
    $vals = array_map(fn($c) => $d[$c], $cols);
    $now = date('Y-m-d H:i:s');
    if ($id) {
        q('UPDATE opr_repairs SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ', updated_at = ? WHERE id = ?', [...$vals, $now, $id]);
    } else {
        q('INSERT INTO opr_repairs (' . implode(', ', $cols) . ', created_at, created_by, updated_at) VALUES (' . str_repeat('?,', count($cols)) . '?,?,?)',
            [...$vals, $now, (int) ($by['id'] ?? 0), $now]);
        $id = (int) db()->lastInsertId();
    }
    q('DELETE FROM opr_repair_units WHERE repair_id = ?', [$id]);
    foreach ($d['units'] as $u) {
        q('INSERT INTO opr_repair_units (repair_id, unit_id) VALUES (?,?)', [$id, (int) $u]);
    }
    if ($d['status'] === 'hotovo' && !empty($d['plan_close']) && (int) $d['plan_repair_id'] && function_exists('modf_ready')) {
        modf_ready();
        q("UPDATE modf_repairs SET status = 'done' WHERE id = ?", [(int) $d['plan_repair_id']]);
    }
    return $id;
}

function opr_get(int $id): ?array
{
    opr_ready();
    $r = one('SELECT * FROM opr_repairs WHERE id = ?', [$id]);
    if (!$r) {
        return null;
    }
    $r['units'] = array_map('intval', array_column(all('SELECT unit_id FROM opr_repair_units WHERE repair_id = ?', [$id]), 'unit_id'));
    $r['plan_close'] = 0;
    return $r;
}

/** Rok, do kterého oprava patří: dokončení, jinak objednání, jinak založení. */
function opr_year(array $r): int
{
    return (int) substr($r['done_on'] !== '' ? $r['done_on'] : ($r['ordered_on'] !== '' ? $r['ordered_on'] : (string) $r['created_at']), 0, 4);
}
/** Dodavatel opravy do seznamů. */
function opr_supplier_label(array $r, ?array $suppliers = null): string
{
    $suppliers ??= modf_suppliers();
    return (int) $r['supplier_id'] && isset($suppliers[(int) $r['supplier_id']]) ? $suppliers[(int) $r['supplier_id']] : (string) $r['supplier_name'];
}

/**
 * Seznam oprav s filtrem: ['rok' => 2026 | 0, 'stav' => klíč OPR_STATUS | '', 'pojistne' => bool, 'q' => text].
 * Každá oprava má navíc 'year', 'supplier', 'unit_names'.
 */
function opr_list(array $f = []): array
{
    opr_ready();
    $suppliers = modf_suppliers();
    $names = [];
    foreach (all_units() as $u) {
        $names[(int) $u['id']] = unit_name($u);
    }
    $units = [];
    foreach (all('SELECT repair_id, unit_id FROM opr_repair_units') as $ru) {
        if (isset($names[(int) $ru['unit_id']])) {
            $units[(int) $ru['repair_id']][] = $names[(int) $ru['unit_id']];
        }
    }
    $year = (int) ($f['rok'] ?? 0);
    $status = (string) ($f['stav'] ?? '');
    $needle = mb_strtolower(trim((string) ($f['q'] ?? '')));
    $out = [];
    foreach (all('SELECT * FROM opr_repairs ORDER BY id DESC') as $r) {
        $r['year'] = opr_year($r);
        $r['supplier'] = opr_supplier_label($r, $suppliers);
        $r['unit_names'] = $units[(int) $r['id']] ?? [];
        if (($year && $r['year'] !== $year) || ($status !== '' && $r['status'] !== $status) || (!empty($f['pojistne']) && !(int) $r['is_claim'])) {
            continue;
        }
        if ($needle !== '' && !str_contains(mb_strtolower($r['title'] . ' ' . $r['description'] . ' ' . $r['supplier'] . ' ' . $r['claim_no'] . ' ' . implode(' ', $r['unit_names'])), $needle)) {
            continue;
        }
        $out[] = $r;
    }
    usort($out, fn($a, $b) => [array_search($a['status'], array_keys(OPR_STATUS), true), $b['id']] <=> [array_search($b['status'], array_keys(OPR_STATUS), true), $a['id']]);
    return $out;
}
/** Roky, ve kterých jsou opravy (sestupně; vždy i letošek). */
function opr_years(): array
{
    opr_ready();
    $years = [(int) date('Y') => true];
    foreach (all('SELECT done_on, ordered_on, created_at FROM opr_repairs') as $r) {
        $years[opr_year($r)] = true;
    }
    krsort($years);
    return array_keys($years);
}
/**
 * Součty nákladů: počet, skutečné náklady (cena hotových i rozpracovaných oprav, kde je zadaná), odhad dosud
 * nedokončených, plnění pojišťovny, spoluúčast a čistý náklad (skutečné náklady minus plnění).
 */
function opr_totals(array $rows): array
{
    $t = ['count' => count($rows), 'cost' => 0.0, 'estimate_open' => 0.0, 'payout' => 0.0, 'deductible' => 0.0, 'claims' => 0, 'net' => 0.0];
    foreach ($rows as $r) {
        $t['cost'] += (float) $r['cost'];
        if ($r['status'] !== 'hotovo') {
            $t['estimate_open'] += (float) $r['estimate'];
        }
        if ((int) $r['is_claim']) {
            $t['claims']++;
            $t['payout'] += (float) $r['payout'];
            $t['deductible'] += (float) $r['deductible'];
        }
    }
    $t['net'] = $t['cost'] - $t['payout'];
    return array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $t);
}

/** Opravy, které se týkaly jednotky (nejnovější první). */
function opr_for_unit(int $unitId): array
{
    opr_ready();
    $rows = all('SELECT r.* FROM opr_repairs r JOIN opr_repair_units ru ON ru.repair_id = r.id WHERE ru.unit_id = ? ORDER BY r.id DESC', [$unitId]);
    foreach ($rows as &$r) {
        $r['year'] = opr_year($r);
    }
    unset($r);
    usort($rows, fn($a, $b) => [$b['year'], $b['id']] <=> [$a['year'], $a['id']]);
    return $rows;
}
/** Oprava založená ze závady (nebo null). */
function opr_for_ticket(int $ticketId): ?array
{
    opr_ready();
    return one('SELECT * FROM opr_repairs WHERE ticket_id = ? ORDER BY id LIMIT 1', [$ticketId]);
}

/** Založí opravu ze závady (název, popis, místo a dodavatel se převezmou); už založenou jen vrátí. Vrací id opravy. */
function opr_from_ticket(int $ticketId, ?array $by = null): ?int
{
    ticket_ready();
    $t = one('SELECT * FROM tickets WHERE id = ?', [$ticketId]);
    if (!$t) {
        return null;
    }
    if ($have = opr_for_ticket($ticketId)) {
        return (int) $have['id'];
    }
    $d = opr_blank();
    $d['ticket_id'] = $ticketId;
    $d['title'] = mb_substr((string) $t['subject'], 0, 191);
    $d['description'] = trim((string) $t['body'] . ((string) $t['location'] !== '' ? "\n\nMísto: " . $t['location'] : ''));
    $d['supplier_id'] = (int) ($t['supplier_id'] ?? 0) && isset(modf_suppliers()[(int) $t['supplier_id']]) ? (int) $t['supplier_id'] : 0;
    $id = opr_save($d, 0, $by);
    ticket_log_add($ticketId, 'repair', 'Založena oprava „' . $d['title'] . '“.', $by);
    return $id;
}

// ---------- Přílohy ----------

function opr_files(int $repairId): array
{
    opr_ready();
    return all('SELECT * FROM opr_files WHERE repair_id = ? ORDER BY id', [$repairId]);
}
/** Přidá uložený soubor ([filename, original_name, size] ze store_upload) k opravě. */
function opr_file_add(int $repairId, string $kind, array $stored): int
{
    opr_ready();
    q('INSERT INTO opr_files (repair_id, kind, filename, original_name, size, uploaded_at) VALUES (?,?,?,?,?,?)',
        [$repairId, isset(OPR_FILE_KINDS[$kind]) ? $kind : 'jine', (string) $stored[0], mb_substr((string) $stored[1], 0, 255), (int) $stored[2], date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
function opr_file_delete(int $fileId): ?array
{
    opr_ready();
    $f = one('SELECT * FROM opr_files WHERE id = ?', [$fileId]);
    if (!$f) {
        return null;
    }
    if (preg_match('/^[a-f0-9]{32}\.[a-z]+$/', (string) $f['filename'])) {
        @unlink(UPLOAD_DIR . '/' . $f['filename']);
    }
    q('DELETE FROM opr_files WHERE id = ?', [$fileId]);
    return $f;
}
/** Pošle uložený soubor (PDF a obrázky k zobrazení, ostatní ke stažení). Oprávnění hlídá volající. */
function opr_send_file(string $filename, string $name): never
{
    $path = UPLOAD_DIR . '/' . basename($filename);
    if (!preg_match('/^[a-f0-9]{32}\.[a-z]+$/', basename($filename)) || !is_file($path)) {
        not_found();
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $inline = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    header_remove('Content-Security-Policy');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($inline[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . (isset($inline[$ext]) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name !== '' ? $name : 'soubor.' . $ext));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}
/** Smaže opravu i s přílohami; faktury navázané na opravu zůstanou, jen bez vazby. */
function opr_delete(int $id): void
{
    opr_ready();
    foreach (opr_files($id) as $f) {
        opr_file_delete((int) $f['id']);
    }
    q('DELETE FROM opr_repair_units WHERE repair_id = ?', [$id]);
    q('DELETE FROM opr_repairs WHERE id = ?', [$id]);
    if (function_exists('vyd_ready')) {
        vyd_ready();
        q('UPDATE vyd_invoices SET repair_id = 0 WHERE repair_id = ?', [$id]);
    }
}

// ---------- Napojení na obrazovky jádra (závady, jednotka) ----------

/** U závady v administraci: tlačítko „Založit opravu“, nebo odkaz na už založenou opravu. */
function opr_ticket_action(array $t): string
{
    if (!plan_has('opravy')) {
        return '';
    }
    $r = opr_for_ticket((int) $t['id']);
    if ($r) {
        return '<p class="opr-ticket-link">Oprava: <a href="' . url('/admin/opravy/' . (int) $r['id']) . '">' . e($r['title']) . '</a> <span class="' . opr_status_class($r['status']) . '">' . e(OPR_STATUS[$r['status']] ?? '') . '</span></p>';
    }
    return '<form method="post" action="' . url('/admin/opravy/ze-zavady/' . (int) $t['id']) . '" class="opr-ticket-link">' . csrf_field()
        . '<button class="btn btn-small btn-ghost" type="submit">Založit opravu</button> <small class="muted">převezme popis i dodavatele; doplníte cenu, jednotky a přílohy</small></form>';
}
/** Na stránce jednotky v administraci: historie oprav, které se jednotky týkaly. */
function opr_unit_panel(int $unitId): string
{
    if (!$unitId || !plan_has('opravy')) {
        return '';
    }
    $rows = opr_for_unit($unitId);
    ob_start();
    require dirname(__DIR__) . '/views/ext/opravy/_unit.php';
    return (string) ob_get_clean();
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'opr_ready', 'tables' => ['opr_repairs', 'opr_repair_units', 'opr_files']];
