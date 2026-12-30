<?php
declare(strict_types=1);

/*
 * Faktury a výdaje SVJ (Blok D, edice Premium, klíč 'vydaje' – finanční agenda jako Platby na jednotku).
 *
 * Samostatná evidence přijatých faktur pro domy bez účetní: dodavatel, číslo, datum vystavení a splatnosti, částka,
 * příznak „s DPH“ (jen se uloží, daně web nepočítá), kategorie nákladu, vazba na opravu nebo smlouvu, soubor faktury
 * a stav nezaplaceno / zaplaceno s datem. Volitelné schválení: faktura „ke schválení“ čeká, až ji člen výboru
 * schválí (uloží se kdo a kdy); do té doby ji nelze označit jako zaplacenou. Změna částky nebo dodavatele
 * u schválené faktury schválení zruší.
 * Přehled nákladů za rok podle kategorií, export CSV pro účetní, upozornění správcům na blížící se splatnost.
 * S exportem do účetnictví a kontem bytu z POHODY (app/ext/acct_lib.php, app/ext/ledger_lib.php) se nemíchá:
 * ty pracují s předpisy a platbami vlastníků, tato evidence s náklady domu a nikam se nepřenáší.
 * Soubor faktury se ukládá přes store_upload() a stahuje jen v administraci (správci a kontrolní komise).
 */

$GLOBALS['EXT_ADMIN_NAV']['/admin/vydaje'] = ['Faktury a výdaje', 'Provoz domu'];
$GLOBALS['EXT_ADMIN_NAV']['/admin/vydaje/denik'] = ['Účetní deník', 'Provoz domu'];
$GLOBALS['EXT_DAILY'][] = 'vyd_daily';
$GLOBALS['EXT_UPCOMING']['vydaje'] = 'vyd_upcoming';

const VYD_CATEGORIES = ['sprava' => 'Správa', 'energie' => 'Energie', 'opravy' => 'Opravy', 'pojisteni' => 'Pojištění', 'uklid' => 'Úklid', 'revize' => 'Revize',
    'fond' => 'Fond oprav', 'jine' => 'Jiné'];
const VYD_STATUS = ['unpaid' => 'Nezaplaceno', 'paid' => 'Zaplaceno'];
/** Funkce ve společenství, které smějí schvalovat faktury (členové výboru). */
const VYD_APPROVER_POSITIONS = ['predseda_svj', 'predseda', 'mistopredseda', 'clen_vyboru'];
const VYD_REMIND_DAYS = 5;   // upozornění na splatnost tolik dní předem (a znovu po splatnosti)

function vyd_ready(?PDO $pdo = null): void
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
    // reminded = poslední odeslané upozornění na splatnost („soon:2026-12-01“, „late:2026-12-01“).
    $pdo->exec("CREATE TABLE IF NOT EXISTS vyd_invoices ($id, supplier_id $int, supplier_name {$s(191)}, number {$s(80)}, issued_on {$s(10)}, due_on {$s(10)},"
        . " amount $money, vat $int, category {$s(20)}, repair_id $int, contract_id $int, description $text,"
        . " filename {$s(80)}, original_name {$s(255)}, size $int, status {$s(10)}, paid_on {$s(10)},"
        . " approval {$s(10)}, requested_by $int, requested_name {$s(191)}, approved_by $int, approved_name {$s(191)}, approved_at {$s(19)},"
        . " reminded {$s(30)}, created_at {$s(19)}, created_by $int, updated_at {$s(19)})$end");
    // 12/2026 (Fio): účet dodavatele a VS pro platební příkaz, stav příkazu („sent:2026-12-03 10:00“), spárovaná odchozí platba.
    $cols = db_columns($pdo, 'vyd_invoices');
    // 12/2026: DIČ dodavatele a výsledek kontroly v registru plátců DPH (app/ext/dph_lib.php).
    foreach (['pay_account' => $s(40), 'pay_vs' => $s(10), 'pay_order' => $s(30), 'bank_tx_id' => $int, 'supplier_dic' => $s(12), 'dph_state' => $s(10), 'dph_text' => $s(255), 'dph_at' => $s(19)] as $c => $def) {
        if (!in_array($c, $cols, true)) {
            $pdo->exec("ALTER TABLE vyd_invoices ADD COLUMN $c $def");
        }
    }
}

function vyd_blank(): array
{
    return ['id' => 0, 'supplier_id' => 0, 'supplier_name' => '', 'number' => '', 'issued_on' => date('Y-m-d'), 'due_on' => '', 'amount' => 0.0, 'vat' => 0, 'category' => 'jine',
        'repair_id' => 0, 'contract_id' => 0, 'description' => '', 'filename' => '', 'original_name' => '', 'status' => 'unpaid', 'paid_on' => '', 'approval' => '',
        'approved_name' => '', 'approved_at' => '', 'requested_name' => '', 'needs_approval' => 0, 'pay_account' => '', 'pay_vs' => '', 'pay_order' => '', 'bank_tx_id' => 0, 'supplier_dic' => '', 'dph_state' => '', 'dph_text' => '', 'dph_at' => ''];
}
/** Opravy k výběru (id => název), má-li dům modul Opravy. */
function vyd_repairs(): array
{
    if (!function_exists('opr_ready') || !plan_has('opravy')) {
        return [];
    }
    opr_ready();
    return array_column(all('SELECT id, title FROM opr_repairs ORDER BY id DESC LIMIT 300'), 'title', 'id');
}
/** Smlouvy k výběru (id => název), má-li dům modul Smlouvy a pojištění. */
function vyd_contracts(): array
{
    if (!function_exists('modf_contracts') || !plan_has('smlouvy')) {
        return [];
    }
    $out = [];
    foreach (modf_contracts() as $c) {
        $out[(int) $c['id']] = modf_contract_title($c);
    }
    return $out;
}

/** Kontrola formuláře faktury: [data, chyby]. */
function vyd_validate(array $in, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $err = [];
    $amountRaw = trim((string) ($in['amount'] ?? ''));
    $amount = modf_number($amountRaw);
    $d = vyd_blank();
    $d['supplier_id'] = (int) ($in['supplier_id'] ?? 0);
    $d['supplier_name'] = mb_substr(trim((string) ($in['supplier_name'] ?? '')), 0, 191);
    $d['number'] = mb_substr(trim((string) ($in['number'] ?? '')), 0, 80);
    $d['issued_on'] = trim((string) ($in['issued_on'] ?? ''));
    $d['due_on'] = trim((string) ($in['due_on'] ?? ''));
    $d['amount'] = round((float) $amount, 2);
    $d['vat'] = !empty($in['vat']) ? 1 : 0;
    $d['category'] = (string) ($in['category'] ?? '');
    $d['repair_id'] = (int) ($in['repair_id'] ?? 0);
    $d['contract_id'] = (int) ($in['contract_id'] ?? 0);
    $d['description'] = mb_substr(trim((string) ($in['description'] ?? '')), 0, 2000);
    $d['status'] = (string) ($in['status'] ?? 'unpaid');
    $d['paid_on'] = trim((string) ($in['paid_on'] ?? ''));
    $d['needs_approval'] = !empty($in['needs_approval']) ? 1 : 0;
    $d['pay_account'] = preg_replace('/\s+/', '', (string) ($in['pay_account'] ?? ''));
    $d['pay_vs'] = preg_replace('/\s+/', '', (string) ($in['pay_vs'] ?? ''));
    if ($d['pay_account'] !== '') {
        $norm = function_exists('bank_account_norm') ? bank_account_norm($d['pay_account']) : '';
        if ($norm === '' || !cz_iban($norm)) {
            $err[] = 'Číslo účtu dodavatele zadejte ve tvaru 123456789/0800 (případně s předčíslím 19-123456789/0800) – takové číslo účtu neexistuje.';
        } else {
            $d['pay_account'] = $norm;
        }
    }
    $d['supplier_dic'] = strtoupper(preg_replace('/\s+/', '', (string) ($in['supplier_dic'] ?? '')));
    if ($d['supplier_dic'] !== '' && !preg_match('/^(CZ)?\d{8,10}$/', $d['supplier_dic'])) {
        $err[] = 'DIČ dodavatele zadejte ve tvaru CZ12345678 (8 až 10 číslic).';
    } elseif ($d['supplier_dic'] !== '' && !str_starts_with($d['supplier_dic'], 'CZ')) {
        $d['supplier_dic'] = 'CZ' . $d['supplier_dic'];
    }
    if ($d['pay_vs'] !== '' && !preg_match('/^\d{1,10}$/', $d['pay_vs'])) {
        $err[] = 'Variabilní symbol může mít jen číslice (nejvýš 10).';
    }

    // Jedno pole Dodavatel s našeptávačem: název z evidence dodavatelů se uloží jako odkaz na dodavatele, jiný název jako „jiný dodavatel“.
    if (!$d['supplier_id'] && $d['supplier_name'] !== '' && ($sid = vyd_supplier_match($d['supplier_name']))) {
        $d['supplier_id'] = $sid;
        $d['supplier_name'] = '';
    }
    if ($d['supplier_id'] && !isset(modf_suppliers()[$d['supplier_id']])) {
        $d['supplier_id'] = 0;
        $err[] = 'Vybraný dodavatel už neexistuje.';
    }
    if (!$d['supplier_id'] && $d['supplier_name'] === '') {
        $err[] = 'Vyberte dodavatele, nebo vyplňte jeho název.';
    }
    if (!valid_date($d['issued_on'])) {
        $err[] = 'Zadejte datum vystavení faktury.';
        $d['issued_on'] = '';
    }
    if ($d['due_on'] !== '' && !valid_date($d['due_on'])) {
        $err[] = 'Datum splatnosti není platné datum.';
        $d['due_on'] = '';
    } elseif ($d['due_on'] !== '' && $d['issued_on'] !== '' && $d['due_on'] < $d['issued_on']) {
        $err[] = 'Splatnost nemůže být před datem vystavení.';
    }
    if ($amount === null || abs($amount) < 0.005 || abs($amount) > 1e10) {
        $err[] = 'Zadejte částku faktury v korunách (dobropis se zápornou částkou).';
    }
    if (!isset(VYD_CATEGORIES[$d['category']])) {
        $err[] = 'Vyberte kategorii nákladu.';
        $d['category'] = 'jine';
    }
    if ($d['repair_id'] && !isset(vyd_repairs()[$d['repair_id']])) {
        $d['repair_id'] = 0;
    }
    if ($d['contract_id'] && !isset(vyd_contracts()[$d['contract_id']])) {
        $d['contract_id'] = 0;
    }
    if (!isset(VYD_STATUS[$d['status']])) {
        $d['status'] = 'unpaid';
    }
    if ($d['status'] === 'paid') {
        if ($d['paid_on'] === '') {
            $d['paid_on'] = $today;
        } elseif (!valid_date($d['paid_on'])) {
            $err[] = 'Datum úhrady není platné datum.';
            $d['paid_on'] = '';
        } elseif ($d['paid_on'] > $today) {
            $err[] = 'Datum úhrady nemůže být v budoucnosti.';
        }
    } else {
        $d['paid_on'] = '';
    }
    return [$d, $err];
}

/**
 * Uloží fakturu; vrací [id, chyba|null]. Nová faktura „ke schválení“ dostane stav pending a schvalovatelé e-mail.
 * Faktura čekající na schválení nemůže být zaplacená. U schválené faktury změna částky, dodavatele nebo účtu, na který se platí, schválení zruší.
 * $file = [filename, original_name, size] ze store_upload() (nahradí dosavadní soubor).
 */
function vyd_save(array $d, int $id = 0, ?array $by = null, ?array $file = null): array
{
    vyd_ready();
    $old = $id ? vyd_get($id) : null;
    $approval = $old ? (string) $old['approval'] : '';
    $reset = false;
    if ($old && $approval === 'approved' && (abs((float) $old['amount'] - $d['amount']) > 0.004 || ($old['status'] !== 'paid' && isset($d['pay_account']) && (string) $old['pay_account'] !== (string) $d['pay_account']) || (int) $old['supplier_id'] !== $d['supplier_id']
        || ((int) $d['supplier_id'] ? false : $old['supplier_name'] !== $d['supplier_name']))) {   // u dodavatele z evidence rozhoduje jen on (starší faktury mívají i text)
        $approval = 'pending';
        $reset = true;
    }
    // Faktury od účetní schvaluje výbor vždy: nová nezaplacená, změna peněz nebo příjemce, i když účetní zaplacenou vrátí mezi nezaplacené
    // (jinak by šlo u zaplacené změnit účet a poslat ji do banky znovu). Dříve zaplacené faktury jen eviduje, peníze už odešly.
    if (($by['role'] ?? '') === 'ucetni' && $approval !== 'pending') {
        $changed = !$old || $old['status'] === 'paid' || abs((float) $old['amount'] - $d['amount']) > 0.004 || (int) $old['supplier_id'] !== (int) $d['supplier_id']
            || (!(int) $d['supplier_id'] && (string) $old['supplier_name'] !== (string) $d['supplier_name']) || (string) $old['pay_account'] !== (string) ($d['pay_account'] ?? '');
        $d['needs_approval'] = $d['status'] !== 'paid' && $changed ? 1 : 0;
        $reset = $reset || ($d['needs_approval'] && $approval === 'approved');
        $approval = $d['needs_approval'] ? '' : $approval;
    }
    if (!empty($d['needs_approval']) && $approval === '') {
        $approval = 'pending';
    }
    if ($approval === 'pending' && $d['status'] === 'paid') {
        return [$id, 'Faktura čeká na schválení výborem – jako zaplacenou ji označte až po schválení.'];
    }
    if ($old && $old['status'] === 'paid' && $d['status'] === 'paid' && ($by['role'] ?? '') === 'ucetni') {
        $d['pay_account'] = (string) $old['pay_account'];   // u zaplacené faktury účetní účet nemění: převzaly by ho další faktury dodavatele
    }
    // Účet dodavatele se u nové faktury převezme z jeho poslední faktury, když ho výbor nevyplnil. Účet, který zapsala účetní a výbor ho neschválil, se nepřebírá.
    if (!$old && ($d['pay_account'] ?? '') === '' && (int) $d['supplier_id']) {
        $d['pay_account'] = (string) val("SELECT pay_account FROM vyd_invoices WHERE supplier_id = ? AND pay_account <> ''"
            . " AND (approval = 'approved' OR created_by NOT IN (SELECT id FROM users WHERE role = 'ucetni')) ORDER BY id DESC LIMIT 1", [(int) $d['supplier_id']]);
    }
    if (!$old && ($d['supplier_dic'] ?? '') === '' && (int) $d['supplier_id']) {
        $d['supplier_dic'] = (string) val("SELECT supplier_dic FROM vyd_invoices WHERE supplier_id = ? AND supplier_dic <> '' ORDER BY id DESC LIMIT 1", [(int) $d['supplier_id']]);
    }
    $d += ['pay_account' => '', 'pay_vs' => '', 'supplier_dic' => ''];
    $cols = ['supplier_id', 'supplier_name', 'number', 'issued_on', 'due_on', 'amount', 'vat', 'category', 'repair_id', 'contract_id', 'description', 'status', 'paid_on', 'pay_account', 'pay_vs', 'supplier_dic'];
    $vals = array_map(fn($c) => $d[$c], $cols);
    $now = date('Y-m-d H:i:s');
    $requested = $approval === 'pending' && (!$old || $old['approval'] !== 'pending');
    if ($id) {
        q('UPDATE vyd_invoices SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ', approval = ?, updated_at = ? WHERE id = ?', [...$vals, $approval, $now, $id]);
        if ($reset) {
            q("UPDATE vyd_invoices SET approved_by = 0, approved_name = '', approved_at = '' WHERE id = ?", [$id]);
        }
        if ($old['due_on'] !== $d['due_on']) {
            q("UPDATE vyd_invoices SET reminded = '' WHERE id = ?", [$id]);
        }
    } else {
        q('INSERT INTO vyd_invoices (' . implode(', ', $cols) . ', approval, created_at, created_by, updated_at) VALUES (' . str_repeat('?,', count($cols)) . '?,?,?,?)',
            [...$vals, $approval, $now, (int) ($by['id'] ?? 0), $now]);
        $id = (int) db()->lastInsertId();
    }
    if ($requested) {
        q('UPDATE vyd_invoices SET requested_by = ?, requested_name = ? WHERE id = ?', [(int) ($by['id'] ?? 0), (string) ($by['name'] ?? ''), $id]);
        vyd_notify_approvers(vyd_get($id), $by);
    }
    if ($file) {
        vyd_file_remove($id);
        q('UPDATE vyd_invoices SET filename = ?, original_name = ?, size = ? WHERE id = ?', [(string) $file[0], mb_substr((string) $file[1], 0, 255), (int) $file[2], $id]);
    }
    return [$id, null];
}

function vyd_get(int $id): ?array
{
    vyd_ready();
    return one('SELECT * FROM vyd_invoices WHERE id = ?', [$id]);
}
/** Dodavatel z evidence se stejným názvem (bez ohledu na velikost písmen a mezery navíc), nebo 0. */
function vyd_supplier_match(string $name, ?array $suppliers = null): int
{
    $want = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    if ($want === '') {
        return 0;
    }
    foreach ($suppliers ?? modf_suppliers() as $sid => $sname) {
        if (mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $sname))) === $want) {
            return (int) $sid;
        }
    }
    return 0;
}
/** Dodavatel faktury do seznamů. */
function vyd_supplier_label(array $v, ?array $suppliers = null): string
{
    $suppliers ??= modf_suppliers();
    return (int) $v['supplier_id'] && isset($suppliers[(int) $v['supplier_id']]) ? $suppliers[(int) $v['supplier_id']] : (string) $v['supplier_name'];
}
function vyd_overdue(array $v, ?string $today = null): bool
{
    return $v['status'] !== 'paid' && $v['due_on'] !== '' && $v['due_on'] < ($today ?? date('Y-m-d'));
}

// ---------- Schvalování ----------

/** Schvalovatelé: správci webu s funkcí ve výboru; nemá-li funkci zadanou nikdo, všichni správci. */
function vyd_approvers(): array
{
    $admins = all("SELECT id, name, email, position FROM users WHERE role = 'admin' AND active = 1 ORDER BY name");
    $committee = array_values(array_filter($admins, fn($a) => in_array((string) $a['position'], VYD_APPROVER_POSITIONS, true)));
    return $committee ?: $admins;
}
function vyd_can_approve(?array $u): bool
{
    return $u && ($u['role'] ?? '') === 'admin' && in_array((int) $u['id'], array_map('intval', array_column(vyd_approvers(), 'id')), true);
}
/** Schválí fakturu: vrací null, nebo text chyby. */
function vyd_approve(int $id, array $u): ?string
{
    $v = vyd_get($id);
    if (!$v) {
        return 'Faktura neexistuje.';
    }
    if ($v['approval'] !== 'pending') {
        return 'Faktura na schválení nečeká.';
    }
    if (!vyd_can_approve($u)) {
        return 'Fakturu může schválit jen člen výboru (správce webu s funkcí ve výboru).';
    }
    q("UPDATE vyd_invoices SET approval = 'approved', approved_by = ?, approved_name = ?, approved_at = ?, updated_at = ? WHERE id = ?",
        [(int) $u['id'], (string) $u['name'], date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
    return null;
}
/** E-mail schvalovatelům (kromě toho, kdo o schválení požádal). */
function vyd_notify_approvers(array $v, ?array $by): int
{
    $n = 0;
    foreach (vyd_approvers() as $a) {
        if ((int) $a['id'] === (int) ($by['id'] ?? 0) || !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $n += send_mail($a['email'], 'Faktura ke schválení: ' . vyd_supplier_label($v) . ' – ' . site('name'), "Dobrý den,\n\n"
            . (($by['name'] ?? '') !== '' ? $by['name'] . ' žádá' : 'Web žádá') . ' o schválení faktury ' . ($v['number'] !== '' ? 'č. ' . $v['number'] . ' ' : '')
            . 'od ' . vyd_supplier_label($v) . ' na ' . modf_money((float) $v['amount'], 2) . ($v['due_on'] !== '' ? ', splatnost ' . cz_date($v['due_on']) : '') . ".\n\n"
            . 'Schválit: ' . absolute_url('/admin/vydaje/' . (int) $v['id'])) ? 1 : 0;
    }
    return $n;
}
/** Označí fakturu jako zaplacenou: vrací null, nebo text chyby. */
function vyd_mark_paid(int $id, string $date, ?string $today = null): ?string
{
    $today ??= date('Y-m-d');
    $v = vyd_get($id);
    if (!$v) {
        return 'Faktura neexistuje.';
    }
    if ($v['approval'] === 'pending') {
        return 'Faktura čeká na schválení výborem – jako zaplacenou ji označte až po schválení.';
    }
    $date = $date !== '' ? $date : $today;
    if (!valid_date($date) || $date > $today) {
        return 'Zadejte datum úhrady (nejpozději dnes).';
    }
    q("UPDATE vyd_invoices SET status = 'paid', paid_on = ?, updated_at = ? WHERE id = ?", [$date, date('Y-m-d H:i:s'), $id]);
    return null;
}

// ---------- Soubor faktury ----------

function vyd_file_remove(int $id): void
{
    $v = one('SELECT filename FROM vyd_invoices WHERE id = ?', [$id]);
    if ($v && preg_match('/^[a-f0-9]{32}\.[a-z]+$/', (string) $v['filename'])) {
        @unlink(UPLOAD_DIR . '/' . $v['filename']);
    }
    q("UPDATE vyd_invoices SET filename = '', original_name = '', size = 0 WHERE id = ?", [$id]);
}
function vyd_delete(int $id): void
{
    vyd_ready();
    vyd_file_remove($id);
    q('DELETE FROM vyd_invoices WHERE id = ?', [$id]);
}

// ---------- Přehledy ----------

/** Faktury s filtrem: ['rok' => 2026 | 0, 'kategorie' => klíč | '', 'stav' => unpaid|paid|pending|late|'']; nejnovější první. */
function vyd_list(array $f = [], ?string $today = null): array
{
    vyd_ready();
    $today ??= date('Y-m-d');
    $where = ['1 = 1'];
    $args = [];
    if ((int) ($f['rok'] ?? 0)) {
        $where[] = 'issued_on >= ? AND issued_on <= ?';
        array_push($args, (int) $f['rok'] . '-01-01', (int) $f['rok'] . '-12-31');
    }
    if (isset(VYD_CATEGORIES[$f['kategorie'] ?? ''])) {
        $where[] = 'category = ?';
        $args[] = $f['kategorie'];
    }
    $stav = (string) ($f['stav'] ?? '');
    if ($stav === 'unpaid' || $stav === 'paid') {
        $where[] = 'status = ?';
        $args[] = $stav;
    } elseif ($stav === 'pending') {
        $where[] = "approval = 'pending'";
    } elseif ($stav === 'late') {
        $where[] = "status <> 'paid' AND due_on <> '' AND due_on < ?";
        $args[] = $today;
    }
    $suppliers = modf_suppliers();
    $rows = all('SELECT * FROM vyd_invoices WHERE ' . implode(' AND ', $where) . ' ORDER BY issued_on DESC, id DESC', $args);
    foreach ($rows as &$r) {
        $r['supplier'] = vyd_supplier_label($r, $suppliers);
        $r['late'] = vyd_overdue($r, $today);
    }
    unset($r);
    return $rows;
}
function vyd_years(): array
{
    vyd_ready();
    $years = [(int) date('Y') => true];
    foreach (all("SELECT DISTINCT substr(issued_on, 1, 4) y FROM vyd_invoices WHERE issued_on <> ''") as $r) {
        $years[(int) $r['y']] = true;
    }
    krsort($years);
    return array_keys($years);
}
/**
 * Náklady roku podle kategorií (podle data vystavení): ['cats' => [klíč => ['label', 'sum', 'count']], 'total', 'paid', 'unpaid', 'count'].
 * Všechny kategorie jsou v pořadí VYD_CATEGORIES, i nulové.
 */
function vyd_summary(int $year): array
{
    vyd_ready();
    $cats = [];
    foreach (VYD_CATEGORIES as $k => $label) {
        $cats[$k] = ['label' => $label, 'sum' => 0.0, 'count' => 0];
    }
    $out = ['cats' => $cats, 'total' => 0.0, 'paid' => 0.0, 'unpaid' => 0.0, 'count' => 0];
    foreach (all('SELECT category, amount, status FROM vyd_invoices WHERE issued_on >= ? AND issued_on <= ?', [$year . '-01-01', $year . '-12-31']) as $r) {
        $k = isset(VYD_CATEGORIES[$r['category']]) ? $r['category'] : 'jine';
        $a = (float) $r['amount'];
        $out['cats'][$k]['sum'] += $a;
        $out['cats'][$k]['count']++;
        $out['total'] += $a;
        $out[$r['status'] === 'paid' ? 'paid' : 'unpaid'] += $a;
        $out['count']++;
    }
    foreach ($out['cats'] as &$c) {
        $c['sum'] = round($c['sum'], 2);
    }
    unset($c);
    foreach (['total', 'paid', 'unpaid'] as $k) {
        $out[$k] = round($out[$k], 2);
    }
    return $out;
}
/** Faktury navázané na opravu. */
function vyd_for_repair(int $repairId): array
{
    vyd_ready();
    return all('SELECT * FROM vyd_invoices WHERE repair_id = ? ORDER BY issued_on, id', [$repairId]);
}

/** Řádky CSV pro účetní (záhlaví + faktury roku podle data vystavení). Částky s desetinnou čárkou. */
function vyd_csv_rows(int $year): array
{
    $repairs = function_exists('opr_ready') ? (function () {
        opr_ready();
        return array_column(all('SELECT id, title FROM opr_repairs'), 'title', 'id');
    })() : [];
    $contracts = [];
    if (function_exists('modf_ready')) {
        modf_ready();
        foreach (all('SELECT * FROM modf_contracts') as $c) {
            $contracts[(int) $c['id']] = modf_contract_title($c);
        }
    }
    $rows = [['Datum vystavení', 'Splatnost', 'Dodavatel', 'Číslo faktury', 'Kategorie', 'Popis', 'Částka (Kč)', 'S DPH', 'Stav', 'Datum úhrady', 'Schválil', 'Schváleno', 'Oprava', 'Smlouva']];
    foreach (array_reverse(vyd_list(['rok' => $year])) as $v) {
        $rows[] = [cz_date($v['issued_on']), $v['due_on'] !== '' ? cz_date($v['due_on']) : '', $v['supplier'], $v['number'], VYD_CATEGORIES[$v['category']] ?? '', $v['description'],
            number_format((float) $v['amount'], 2, ',', ''), (int) $v['vat'] ? 'ano' : 'ne', VYD_STATUS[$v['status']] ?? '', $v['paid_on'] !== '' ? cz_date($v['paid_on']) : '',
            $v['approval'] === 'approved' ? $v['approved_name'] : ($v['approval'] === 'pending' ? 'čeká na schválení' : ''), $v['approved_at'] !== '' ? cz_datetime($v['approved_at']) : '',
            $repairs[(int) $v['repair_id']] ?? '', $contracts[(int) $v['contract_id']] ?? ''];
    }
    return $rows;
}
/** CSV jako text (středník, UTF-8 s BOM pro Excel; buňka začínající znakem vzorce dostane apostrof). */
function vyd_csv(array $rows): string
{
    $out = fopen('php://temp', 'w+');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && !preg_match('/^-\d+(,\d+)?$/', (string) $v) ? "'" . $v : (string) $v, $r), ';', '"', '');
    }
    rewind($out);
    return (string) stream_get_contents($out);
}

// ---------- Splatnost: upozornění správcům a „Co se blíží“ ----------

/**
 * Denně: správcům jeden souhrnný e-mail o nezaplacených fakturách, které jsou splatné do VYD_REMIND_DAYS dní,
 * nebo jsou po splatnosti. Každá faktura v každé fázi (předem / po splatnosti) jen jednou. Vrací počet faktur v e-mailu.
 */
function vyd_daily(?string $today = null): int
{
    $today ??= date('Y-m-d');
    if (function_exists('plan_has') && !plan_has('vydaje')) {
        return 0;
    }
    vyd_ready();
    $soon = $late = [];
    foreach (all("SELECT * FROM vyd_invoices WHERE status <> 'paid' AND due_on <> '' AND due_on <= ?", [modf_add_days($today, VYD_REMIND_DAYS)]) as $v) {
        $stage = ($v['due_on'] < $today ? 'late:' : 'soon:') . $v['due_on'];
        if ($v['reminded'] === $stage) {
            continue;
        }
        q('UPDATE vyd_invoices SET reminded = ? WHERE id = ?', [$stage, (int) $v['id']]);
        $line = '– ' . vyd_supplier_label($v) . ($v['number'] !== '' ? ', faktura č. ' . $v['number'] : '') . ': ' . modf_money((float) $v['amount'], 2) . ', splatnost ' . cz_date($v['due_on'])
            . ($v['approval'] === 'pending' ? ' (čeká na schválení)' : '');
        $v['due_on'] < $today ? $late[] = $line : $soon[] = $line;
    }
    if (!$soon && !$late) {
        return 0;
    }
    $body = ($late ? "Po splatnosti a stále nezaplacené:\n" . implode("\n", $late) . "\n\n" : '') . ($soon ? 'Splatné do ' . VYD_REMIND_DAYS . " dnů:\n" . implode("\n", $soon) . "\n\n" : '')
        . 'Po zaplacení fakturu označte jako zaplacenou, upozornění pak už nepřijde.';
    modf_mail_admins($late ? 'Faktury po splatnosti' : 'Blíží se splatnost faktur', $body, '/admin/vydaje?stav=unpaid');
    return count($soon) + count($late);
}
/** Nezaplacené faktury pro „Co se blíží“ v Přehledu správy (nad databází domu $pdo). */
function vyd_upcoming(PDO $pdo, string $today, int $days = 30): array
{
    vyd_ready($pdo);
    $st = $pdo->prepare("SELECT * FROM vyd_invoices WHERE status <> 'paid' AND due_on <> '' AND due_on <= ? ORDER BY due_on LIMIT 5");
    $st->execute([modf_add_days($today, $days)]);
    $out = [];
    try {
        $sup = $pdo->query('SELECT id, name FROM suppliers')->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable) {
        $sup = [];
    }
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $v) {
        $out[] = ['date' => $v['due_on'], 'title' => 'Splatnost faktury: ' . ((string) ($sup[$v['supplier_id']] ?? '') ?: $v['supplier_name']) . ', ' . modf_money((float) $v['amount']), 'late' => $v['due_on'] < $today];
    }
    return $out;
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'vyd_ready', 'tables' => ['vyd_invoices']];
