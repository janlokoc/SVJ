<?php
declare(strict_types=1);

/*
 * Hospodaření SVJ za rok (12/2026, edice Premium – patří k Platbám na jednotku, klíč 'platby').
 *
 * Spojuje to, co web už má, do jedné roční zprávy: bankovní účty (Fio, app/ext/fio_lib.php), příjmy z plateb (bank_tx),
 * výdaje podle kategorií (Faktury a výdaje, app/ext/vydaje_lib.php), fond oprav (Plán oprav, app/ext/modf_fund_lib.php)
 * a stav účtů jednotek k 31. 12. (unit_accounts + platby po dni evidence).
 *
 * · Kontrola, že to sedí: nespárované platby, odchozí platby bez faktury, nezaplacené a neschválené faktury, chybějící nebo
 *   neúplné pohyby v bance, stav účtů jednotek, který není k 31. 12. Každou věc jde vyřešit, nebo vysvětlit poznámkou;
 *   rok jde uzavřít, až je vše vyřešené nebo vysvětlené.
 * · Uzavřený rok má zmrazený obsah (snapshot v hosp_years): pozdější změny dat ho nepřepíšou. Do schválení jde znovu otevřít.
 * · Rozpočet (hosp_budget): plán příjmů a výdajů po kategoriích, plnění podle skutečnosti.
 * · Shromáždění: body „Zpráva o hospodaření“, „Rozpočet“ a „Příspěvek do fondu oprav“ s návrhem usnesení; po schválení
 *   shromážděním se rok zamkne.
 * · Vlastníkům se zveřejňují jen součty (bez stavu účtů jednotlivých bytů – osobní údaje); seznam jednotek vidí jen
 *   správci webu a kontrolní komise.
 *
 * Co web neví: účetní závěrku (rozvahu a výsledovku) sestavuje účetní; zpráva ji nenahrazuje, je podkladem k ní a ke shromáždění.
 */

$GLOBALS['EXT_ADMIN_NAV']['/admin/hospodareni'] = ['Hospodaření za rok', 'Provoz domu', fn() => !function_exists('plan_has') || plan_has('platby')];
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'hosp_ready', 'tables' => ['hosp_years', 'hosp_budget']];
// Vlastníkům odkaz v menu, jen když výbor nějakou zprávu zveřejnil.
$GLOBALS['EXT_RESIDENT_NAV']['/hospodareni'] = ['Hospodaření', fn() => (!function_exists('plan_has') || plan_has('platby')) && ((bool) hosp_published_years() || (function_exists('hosp_bank_public') && hosp_bank_public()))];

const HOSP_INCOME = ['zalohy' => 'Platby vlastníků (zálohy a předpisy)', 'fond' => 'Platby na účet fondu oprav', 'jine' => 'Ostatní příjmy'];
const HOSP_EXPENSE_FALLBACK = ['sprava' => 'Správa', 'energie' => 'Energie', 'opravy' => 'Opravy', 'pojisteni' => 'Pojištění', 'uklid' => 'Úklid',
    'revize' => 'Revize', 'fond' => 'Fond oprav', 'jine' => 'Jiné'];
const HOSP_STATUS = ['draft' => 'Rozpracováno', 'closed' => 'Uzavřeno', 'approved' => 'Schváleno shromážděním'];
const HOSP_NOTE_MAX = 500;
const HOSP_COMMENT_MAX = 4000;

function hosp_ready(?PDO $pdo = null): void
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
    $text = $mysql ? 'MEDIUMTEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    // notes = JSON {klíč kontroly: vysvětlení}; snapshot = JSON zprávy v okamžiku uzavření.
    $pdo->exec("CREATE TABLE IF NOT EXISTS hosp_years (year $int PRIMARY KEY, status {$s(10)}, comment $text, notes $text, snapshot $text,"
        . " closed_at {$s(19)}, closed_by {$s(191)}, published $int, event_id $int, approved_on {$s(10)}, updated_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS hosp_budget (year $int, kind {$s(10)}, category {$s(20)}, amount $money, PRIMARY KEY (year, kind, category))$end");
}

/** Kategorie výdajů: z Faktur a výdajů, jinak výchozí seznam. */
function hosp_expense_cats(): array
{
    return defined('VYD_CATEGORIES') ? VYD_CATEGORIES : HOSP_EXPENSE_FALLBACK;
}
function hosp_money(float|int $v, int $dec = 0): string
{
    return function_exists('modf_money') ? modf_money($v, $dec) : number_format((float) $v, $dec, ',', "\u{a0}") . "\u{a0}Kč";
}
/** Rok, který výbor nejspíš řeší: do konce června loňský, potom letošní. */
function hosp_default_year(?string $today = null): int
{
    $today ??= date('Y-m-d');
    $y = (int) substr($today, 0, 4);
    return (int) substr($today, 5, 2) <= 6 ? $y - 1 : $y;
}
/** Český tvar podle čísla: hosp_plural(2, 'jednotka', 'jednotky', 'jednotek'). */
function hosp_plural(int $n, string $one, string $few, string $many): string
{
    return $n === 1 ? $one : ($n >= 2 && $n <= 4 ? $few : $many);
}
function hosp_year_ok(int $y): bool
{
    return $y >= 2000 && $y <= 2100;
}

// ---------- Záznam roku ----------

function hosp_year(int $y): array
{
    hosp_ready();
    $r = one('SELECT * FROM hosp_years WHERE year = ?', [$y]);
    $r = ($r ?? []) + ['year' => $y, 'status' => 'draft', 'comment' => '', 'notes' => '', 'snapshot' => '', 'closed_at' => '', 'closed_by' => '',
        'published' => 0, 'event_id' => 0, 'approved_on' => ''];
    if (!isset(HOSP_STATUS[$r['status']])) {
        $r['status'] = 'draft';
    }
    $r['notes'] = json_decode((string) $r['notes'], true) ?: [];
    $r['snapshot'] = json_decode((string) $r['snapshot'], true) ?: null;
    $r['published'] = (int) $r['published'];
    $r['event_id'] = (int) $r['event_id'];
    return $r;
}
function hosp_year_put(int $y, array $fields): void
{
    hosp_ready();
    $cur = hosp_year($y);
    $row = array_merge($cur, $fields);
    $row['notes'] = json_encode((array) $row['notes'], JSON_UNESCAPED_UNICODE);
    $row['snapshot'] = $row['snapshot'] === null ? '' : (is_string($row['snapshot']) ? $row['snapshot'] : json_encode($row['snapshot'], JSON_UNESCAPED_UNICODE));
    $row['updated_at'] = date('Y-m-d H:i:s');
    q('DELETE FROM hosp_years WHERE year = ?', [$y]);
    q('INSERT INTO hosp_years (year, status, comment, notes, snapshot, closed_at, closed_by, published, event_id, approved_on, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$y, $row['status'], (string) $row['comment'], $row['notes'], $row['snapshot'], (string) $row['closed_at'], (string) $row['closed_by'],
            (int) $row['published'], (int) $row['event_id'], (string) $row['approved_on'], $row['updated_at']]);
}
/** Poznámky výboru: komentář ke zprávě a vysvětlení ke kontrolám. Jen u rozpracovaného roku. */
function hosp_notes_save(int $y, string $comment, array $notes): ?string
{
    if (hosp_year($y)['status'] !== 'draft') {
        return 'Rok je uzavřený – nejdřív ho znovu otevřete.';
    }
    $clean = [];
    foreach ($notes as $k => $v) {
        $k = (string) $k;
        $v = trim(mb_substr((string) $v, 0, HOSP_NOTE_MAX));
        if ($v !== '' && preg_match('/^[a-z_]{2,30}$/', $k)) {
            $clean[$k] = $v;
        }
    }
    hosp_year_put($y, ['comment' => trim(mb_substr($comment, 0, HOSP_COMMENT_MAX)), 'notes' => $clean]);
    return null;
}

// ---------- Výpočet zprávy ----------

/** Pohyby v bance (bank_tx) – tabulka existuje jen s Platbami na jednotku. */
function hosp_bank_ok(): bool
{
    if (!function_exists('bank_ready')) {
        return false;
    }
    bank_ready();
    return true;
}
function hosp_accounts_ok(): bool
{
    if (!function_exists('fio_ready')) {
        return false;
    }
    fio_ready();
    return true;
}

/**
 * Zpráva o hospodaření za rok – vždy čerstvě z dat webu. Klíče: year, from, to, made_at, accounts, income, expense, fund,
 * units, budget, checks (+ summary: počty).
 */
function hosp_report(int $y, ?string $today = null): array
{
    hosp_ready();
    $today ??= date('Y-m-d');
    $from = sprintf('%04d-01-01', $y);
    $to = sprintf('%04d-12-31', $y);
    $bank = hosp_bank_ok();

    // Bankovní účty: zůstatek na začátku a konci roku dopočtený z posledního zůstatku a pohybů po něm.
    $accounts = [];
    $fundAcc = [];
    if (hosp_accounts_ok() && $bank) {
        foreach (all('SELECT * FROM bank_accounts ORDER BY id') as $a) {
            $id = (int) $a['id'];
            $bal = (float) $a['balance'];
            $at = (string) $a['balance_at'];
            $first = (string) val('SELECT MIN(tx_date) FROM bank_tx WHERE account_id = ?', [$id]);
            $hasBalance = $at !== '';
            $start = $hasBalance && $at >= $from ? round($bal - (float) val('SELECT COALESCE(SUM(amount), 0) FROM bank_tx WHERE account_id = ? AND tx_date >= ? AND tx_date <= ?', [$id, $from, $at]), 2) : null;
            $end = $hasBalance && $at >= $to ? round($bal - (float) val('SELECT COALESCE(SUM(amount), 0) FROM bank_tx WHERE account_id = ? AND tx_date > ? AND tx_date <= ?', [$id, $to, $at]), 2) : null;
            $in = (float) val('SELECT COALESCE(SUM(amount), 0) FROM bank_tx WHERE account_id = ? AND amount > 0 AND tx_date BETWEEN ? AND ?', [$id, $from, $to]);
            $out = (float) val('SELECT COALESCE(SUM(amount), 0) FROM bank_tx WHERE account_id = ? AND amount < 0 AND tx_date BETWEEN ? AND ?', [$id, $from, $to]);
            // Úplné pohyby: první stažený pohyb nejpozději v lednu (Fio bez odemčení dává jen 90 dní zpět) a zůstatek po konci roku.
            $complete = $first !== '' && $first <= sprintf('%04d-01-31', $y) && $hasBalance && $at >= $to;
            $row = ['id' => $id, 'name' => (string) $a['name'], 'kind' => (string) $a['kind'], 'number' => trim($a['number'] . '/' . $a['bank_code'], '/'),
                'start' => $start, 'end' => $end, 'in' => round($in, 2), 'out' => round($out, 2), 'complete' => $complete, 'first' => $first, 'balance_at' => $at];
            $accounts[] = $row;
            if ($row['kind'] === 'fond') {
                $fundAcc[] = $row;
            }
        }
    }

    // Příjmy: platby v roce podle účtu a spárování s jednotkou.
    $fundIds = array_column($fundAcc, 'id');
    $income = ['zalohy' => 0.0, 'fond' => 0.0, 'jine' => 0.0, 'prescribed' => 0.0, 'unmatched_count' => 0, 'total' => 0.0];
    $outNoInvoice = ['count' => 0, 'sum' => 0.0];
    $bankOut = 0.0;
    if ($bank) {
        foreach (all('SELECT amount, unit_id, account_id, invoice_id FROM bank_tx WHERE tx_date BETWEEN ? AND ?', [$from, $to]) as $t) {
            $a = (float) $t['amount'];
            if ($a > 0) {
                if (in_array((int) $t['account_id'], $fundIds, true)) {
                    $income['fond'] += $a;
                } elseif ((int) $t['unit_id'] > 0) {
                    $income['zalohy'] += $a;
                } else {
                    $income['jine'] += $a;
                    $income['unmatched_count']++;
                }
            } elseif ($a < 0) {
                $bankOut += -$a;
                if ((int) $t['invoice_id'] === 0) {
                    $outNoInvoice['count']++;
                    $outNoInvoice['sum'] += -$a;
                }
            }
        }
        $income['prescribed'] = round(12 * (float) val('SELECT COALESCE(SUM(prescribed), 0) FROM unit_accounts'), 2);
    }
    foreach (['zalohy', 'fond', 'jine'] as $k) {
        $income[$k] = round($income[$k], 2);
    }
    $income['total'] = round($income['zalohy'] + $income['fond'] + $income['jine'], 2);

    // Výdaje: faktury podle data vystavení (Faktury a výdaje); bez modulu jen odchozí platby z banky.
    $cats = [];
    foreach (hosp_expense_cats() as $k => $label) {
        $cats[$k] = ['label' => $label, 'sum' => 0.0, 'count' => 0];
    }
    $expense = ['cats' => $cats, 'total' => 0.0, 'paid' => 0.0, 'unpaid' => 0.0, 'count' => 0, 'bank_out' => round($bankOut, 2), 'source' => 'bank',
        'unpaid_count' => 0, 'pending_count' => 0];
    if (function_exists('vyd_summary')) {
        $sum = vyd_summary($y);
        $expense = array_merge($expense, ['cats' => $sum['cats'], 'total' => $sum['total'], 'paid' => $sum['paid'], 'unpaid' => $sum['unpaid'], 'count' => $sum['count'], 'source' => 'invoices']);
        $expense['unpaid_count'] = (int) val("SELECT COUNT(*) FROM vyd_invoices WHERE issued_on BETWEEN ? AND ? AND (status <> 'paid' OR paid_on > ?)", [$from, $to, $to]);
        $expense['pending_count'] = (int) val("SELECT COUNT(*) FROM vyd_invoices WHERE issued_on BETWEEN ? AND ? AND approval = 'pending'", [$from, $to]);
    } else {
        $expense['cats']['jine']['sum'] = round($bankOut, 2);
        $expense['total'] = $expense['paid'] = round($bankOut, 2);
    }

    // Fond oprav: z účtu fondu, jinak z Plánu oprav (příspěvek × 12 a faktury kategorie Fond oprav / k opravám).
    $fund = ['source' => '', 'start' => null, 'contrib' => 0.0, 'spent' => 0.0, 'end' => null, 'monthly' => 0.0, 'repairs' => []];
    if (function_exists('modf_fund_settings')) {
        $fs = modf_fund_settings();
        $fund['monthly'] = $fs['monthly'] > 0 ? (float) modf_fund_monthly_total($fs, max(1, (int) val('SELECT COUNT(*) FROM units'))) : 0.0;
        if (function_exists('modf_repairs')) {
            foreach (modf_repairs() as $r) {
                if ((int) $r['year'] === $y && $r['status'] === 'done') {
                    $fund['repairs'][] = ['title' => (string) $r['title'], 'cost' => (int) $r['cost']];
                }
            }
        }
    }
    if ($fundAcc) {
        $fund['source'] = 'bank';
        $all = fn(string $k) => array_sum(array_map(fn($a) => (float) ($a[$k] ?? 0), $fundAcc));
        $known = fn(string $k) => count(array_filter($fundAcc, fn($a) => $a[$k] === null)) === 0;
        $fund['start'] = $known('start') ? round($all('start'), 2) : null;
        $fund['end'] = $known('end') ? round($all('end'), 2) : null;
        $fund['contrib'] = round($all('in'), 2);
        $fund['spent'] = round(-$all('out'), 2);
    } elseif ($fund['monthly'] > 0 || $fund['repairs']) {
        $fund['source'] = 'plan';
        $fund['contrib'] = round($fund['monthly'] * 12, 2);
        if (function_exists('vyd_summary')) {
            $fund['spent'] = round((float) val("SELECT COALESCE(SUM(amount), 0) FROM vyd_invoices WHERE issued_on BETWEEN ? AND ? AND (category = 'fond' OR repair_id > 0)", [$from, $to]), 2);
        } else {
            $fund['spent'] = (float) array_sum(array_column($fund['repairs'], 'cost'));
        }
        if (isset($fs) && $fs['balance_date'] !== '' && substr($fs['balance_date'], 0, 4) === (string) $y && $fs['balance_date'] >= sprintf('%04d-12-01', $y)) {
            $fund['end'] = round((float) $fs['balance'], 2);
        }
    }

    // Jednotky: stav účtu k 31. 12. (evidovaný stav + platby po dni evidence do konce roku).
    $units = [];
    $debt = $over = 0.0;
    $debtors = $stale = $unknown = 0;
    if ($bank) {
        // Platby po dni evidence do konce roku, za všechny jednotky najednou.
        $paid = array_column(all("SELECT a.unit_id, SUM(t.amount) paid FROM unit_accounts a JOIN bank_tx t ON t.unit_id = a.unit_id AND t.tx_date > a.as_of
            WHERE a.as_of <> '' AND a.as_of <= ? AND t.amount > 0 AND t.tx_date <= ? GROUP BY a.unit_id", [$to, $to]), 'paid', 'unit_id');
        foreach (all('SELECT un.*, a.prescribed, a.balance, a.as_of FROM units un LEFT JOIN unit_accounts a ON a.unit_id = un.id ORDER BY un.entrance, un.number + 0, un.number') as $u) {
            $asOf = (string) ($u['as_of'] ?? '');
            $row = ['name' => unit_name($u), 'prescribed' => (float) ($u['prescribed'] ?? 0), 'balance' => null, 'as_of' => $asOf, 'stale' => false];
            if ($asOf === '') {
                $unknown++;
            } else {
                $bal = (float) $u['balance'];
                $bal += (float) ($paid[(int) $u['id']] ?? 0);
                // Stav je k 31. 12. jen tehdy, když evidence je z prosince nebo z 31. 12. (předpisy po dni evidence web nezná).
                $row['stale'] = $asOf < sprintf('%04d-12-01', $y) || $asOf > $to;
                $row['balance'] = round($bal, 2);
                if ($row['stale']) {
                    $stale++;
                }
                if ($bal < -0.005) {
                    $debt += $bal;
                    $debtors++;
                } elseif ($bal > 0.005) {
                    $over += $bal;
                }
            }
            $units[] = $row;
        }
    }

    $r = ['year' => $y, 'from' => $from, 'to' => $to, 'made_at' => date('Y-m-d H:i'), 'accounts' => $accounts, 'income' => $income, 'expense' => $expense,
        'fund' => $fund, 'units' => $units, 'unit_totals' => ['debt' => round($debt, 2), 'over' => round($over, 2), 'debtors' => $debtors, 'stale' => $stale, 'unknown' => $unknown],
        'out_no_invoice' => ['count' => $outNoInvoice['count'], 'sum' => round($outNoInvoice['sum'], 2)]];
    $r['budget'] = hosp_budget_compare($y, $r);
    $r['checks'] = hosp_checks($r, $today);
    return $r;
}

/**
 * Kontroly před uzavřením roku: [klíč => ['text', 'link', 'count']]. Prázdné pole = vše sedí.
 * Klíče jsou stálé (k nim se váže vysvětlení výboru).
 */
function hosp_checks(array $r, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $y = (int) $r['year'];
    $out = [];
    $add = function (string $k, int $count, string $text, string $link) use (&$out) {
        if ($count > 0) {
            $out[$k] = ['text' => $text, 'link' => $link, 'count' => $count];
        }
    };
    if ($today <= $r['to']) {
        $add('rok_bezi', 1, "Rok $y ještě neskončil – čísla se mohou změnit.", '');
    }
    $n = (int) $r['income']['unmatched_count'];
    $add('nesparovane', $n, "$n " . hosp_plural($n, 'příchozí platba není přiřazená', 'příchozí platby nejsou přiřazené', 'příchozích plateb není přiřazeno')
        . ' k jednotce (' . hosp_money($r['income']['jine']) . '). Přiřaďte je, nebo vysvětlete (např. úroky, pojistné plnění).', '/admin/platby');
    if (function_exists('vyd_summary')) {
        $n = (int) $r['out_no_invoice']['count'];
        $add('bez_faktury', $n, "$n " . hosp_plural($n, 'odchozí platba', 'odchozí platby', 'odchozích plateb') . ' za ' . hosp_money($r['out_no_invoice']['sum']) . ' ' . hosp_plural($n, 'nemá', 'nemají', 'nemá') . ' fakturu ve Výdajích. Zapište fakturu, nebo vysvětlete (např. bankovní poplatky).', '/admin/vydaje');
        $n = (int) $r['expense']['unpaid_count'];
        $add('nezaplacene', $n, "$n " . hosp_plural($n, 'faktura z roku nebyla zaplacena', 'faktury z roku nebyly zaplaceny', 'faktur z roku nebylo zaplaceno') . " do 31. 12. $y.", '/admin/vydaje?rok=' . $y . '&stav=unpaid');
        $n = (int) $r['expense']['pending_count'];
        $add('neschvalene', $n, "$n " . hosp_plural($n, 'faktura čeká', 'faktury čekají', 'faktur čeká') . ' na schválení výborem.', '/admin/vydaje?rok=0&stav=pending');
    }
    if (!$r['accounts']) {
        $add('banka', 1, 'Web nezná zůstatky na bankovních účtech – zpráva bude bez nich. Připojte účet Fio (Bankovní účty), nebo zůstatky uveďte v komentáři.', '/admin/banka');
    } else {
        $bad = array_filter($r['accounts'], fn($a) => !$a['complete']);
        $add('banka', count($bad), 'U účtu ' . implode(', ', array_map(fn($a) => $a['name'], $bad)) . " nemá web všechny pohyby za rok $y nebo zůstatek po jeho konci – zůstatky nemusí sedět. Stáhněte pohyby za celý rok (Fio: tlačítko Stáhnout starší historii; jiná banka: nahrajte výpis za celý rok), nebo vysvětlete.", '/admin/banka#historie');
    }
    $t = $r['unit_totals'];
    $nu = (int) $t['stale'] + (int) $t['unknown'];
    $add('jednotky', $nu, $nu . ' ' . hosp_plural($nu, 'jednotka nemá', 'jednotky nemají', 'jednotek nemá') . " stav účtu k 31. 12. $y. Nahrajte stav z účetnictví k 31. 12. (Platby na jednotku), jinak nedoplatky a přeplatky nemusí sedět.", '/admin/platby');
    if ($r['fund']['source'] === '') {
        $add('fond', 1, 'Fond oprav není nastavený (účet fondu ani příspěvek v Plánu oprav).', '/admin/plan-oprav');
    }
    return $out;
}
/** Nevyřešené kontroly: bez vysvětlení výboru. */
function hosp_open_checks(array $checks, array $notes): array
{
    return array_filter($checks, fn($c, $k) => trim((string) ($notes[$k] ?? '')) === '', ARRAY_FILTER_USE_BOTH);
}

// ---------- Rozpočet ----------

/** Plán roku: ['income' => [kat => částka], 'expense' => [kat => částka]]. */
function hosp_budget(int $y): array
{
    hosp_ready();
    $out = ['income' => [], 'expense' => []];
    foreach (all('SELECT kind, category, amount FROM hosp_budget WHERE year = ?', [$y]) as $b) {
        if (isset($out[$b['kind']])) {
            $out[$b['kind']][(string) $b['category']] = (float) $b['amount'];
        }
    }
    return $out;
}
function hosp_budget_has(int $y): bool
{
    hosp_ready();
    return (int) val('SELECT COUNT(*) FROM hosp_budget WHERE year = ? AND amount <> 0', [$y]) > 0;
}
/** Uloží plán z formuláře (income[kat], expense[kat]; „12 500“, „12500,50“). Vrací chyby. */
function hosp_budget_save(int $y, array $in): array
{
    hosp_ready();
    $rows = [];
    $errors = [];
    foreach (['income' => HOSP_INCOME, 'expense' => hosp_expense_cats()] as $kind => $cats) {
        foreach ($cats as $k => $label) {
            $raw = trim((string) ($in[$kind][$k] ?? ''));
            if ($raw === '') {
                continue;
            }
            $v = str_replace([' ', "\u{a0}", 'Kč'], '', $raw);
            $v = str_replace(',', '.', $v);
            if (!is_numeric($v) || (float) $v < 0 || (float) $v > 100000000) {
                $errors[] = $label . ': zadejte částku v Kč (např. 12 500).';
                continue;
            }
            $rows[] = [$kind, $k, round((float) $v, 2)];
        }
    }
    if ($errors) {
        return $errors;
    }
    q('DELETE FROM hosp_budget WHERE year = ?', [$y]);
    foreach ($rows as [$kind, $k, $v]) {
        q('INSERT INTO hosp_budget (year, kind, category, amount) VALUES (?,?,?,?)', [$y, $kind, $k, $v]);
    }
    return [];
}
/** Návrh rozpočtu ze skutečnosti jiného roku (zaokrouhleno na stovky nahoru). */
function hosp_budget_from_actual(array $report): array
{
    $up = fn(float $v) => $v > 0 ? (float) (ceil($v / 100) * 100) : 0.0;
    $out = ['income' => [], 'expense' => []];
    foreach (HOSP_INCOME as $k => $_) {
        $out['income'][$k] = $up((float) $report['income'][$k]);
    }
    foreach ($report['expense']['cats'] as $k => $c) {
        $out['expense'][$k] = $up((float) $c['sum']);
    }
    return $out;
}
/** Plnění rozpočtu: řádky [kind, key, label, plan, actual, pct] a součty. */
function hosp_budget_compare(int $y, array $report): array
{
    $plan = hosp_budget($y);
    $rows = [];
    $tot = ['income' => ['plan' => 0.0, 'actual' => 0.0], 'expense' => ['plan' => 0.0, 'actual' => 0.0]];
    foreach (HOSP_INCOME as $k => $label) {
        $a = (float) $report['income'][$k];
        $p = (float) ($plan['income'][$k] ?? 0);
        $rows[] = ['kind' => 'income', 'key' => $k, 'label' => $label, 'plan' => $p, 'actual' => $a, 'pct' => $p > 0 ? (int) round($a / $p * 100) : null];
        $tot['income']['plan'] += $p;
        $tot['income']['actual'] += $a;
    }
    foreach ($report['expense']['cats'] as $k => $c) {
        $a = (float) $c['sum'];
        $p = (float) ($plan['expense'][$k] ?? 0);
        $rows[] = ['kind' => 'expense', 'key' => $k, 'label' => $c['label'], 'plan' => $p, 'actual' => $a, 'pct' => $p > 0 ? (int) round($a / $p * 100) : null];
        $tot['expense']['plan'] += $p;
        $tot['expense']['actual'] += $a;
    }
    return ['has' => hosp_budget_has($y), 'rows' => $rows, 'totals' => $tot];
}

// ---------- Uzavření, zveřejnění, schválení ----------

/** Uzavře rok: zmrazí zprávu. Nevyřešené kontroly bez vysvětlení uzavření zastaví (vrací chybu). */
function hosp_close(int $y, array $by, ?string $today = null): ?string
{
    $rec = hosp_year($y);
    if ($rec['status'] !== 'draft') {
        return 'Rok už je uzavřený.';
    }
    $report = hosp_report($y, $today);
    $open = hosp_open_checks($report['checks'], $rec['notes']);
    if ($open) {
        return 'Nejdřív vyřešte nebo vysvětlete ' . count($open) . ' ' . hosp_plural(count($open), 'bod', 'body', 'bodů') . ' kontroly.';
    }
    hosp_year_put($y, ['status' => 'closed', 'snapshot' => $report, 'closed_at' => date('Y-m-d H:i:s'), 'closed_by' => (string) ($by['name'] ?? '')]);
    return null;
}
function hosp_reopen(int $y): ?string
{
    $rec = hosp_year($y);
    if ($rec['status'] === 'approved') {
        return 'Schválený rok už nejde otevřít – změny patří do dalšího roku.';
    }
    hosp_year_put($y, ['status' => 'draft', 'snapshot' => null, 'closed_at' => '', 'closed_by' => '', 'published' => 0]);
    return null;
}
function hosp_publish(int $y, bool $on): ?string
{
    $rec = hosp_year($y);
    if ($rec['status'] === 'draft') {
        return 'Zveřejnit jde jen uzavřený rok.';
    }
    hosp_year_put($y, ['published' => $on ? 1 : 0]);
    return null;
}
function hosp_approve(int $y, string $date, int $eventId = 0): ?string
{
    $rec = hosp_year($y);
    if ($rec['status'] === 'draft') {
        return 'Schválit jde jen uzavřený rok.';
    }
    if (!valid_date($date) || $date < sprintf('%04d-01-01', $y)) {
        return 'Zadejte datum shromáždění, které zprávu schválilo.';
    }
    hosp_year_put($y, ['status' => 'approved', 'approved_on' => $date, 'event_id' => $eventId ?: $rec['event_id']]);
    return null;
}
/** Zpráva k zobrazení: u uzavřeného roku zmrazená, jinak čerstvá. */
function hosp_view(int $y, ?string $today = null): array
{
    $rec = hosp_year($y);
    $report = $rec['status'] !== 'draft' && $rec['snapshot'] ? $rec['snapshot'] : hosp_report($y, $today);
    return [$rec, $report];
}
/** Zveřejněné roky (pro vlastníky), nejnovější první. */
function hosp_published_years(): array
{
    hosp_ready();
    return array_map('intval', array_column(all("SELECT year FROM hosp_years WHERE published = 1 AND status <> 'draft' ORDER BY year DESC"), 'year'));
}
/** Verze pro vlastníky: bez seznamu jednotek (stav účtů jednotlivých bytů je osobní údaj). */
function hosp_public(array $report): array
{
    unset($report['units']);
    return $report;
}

// ---------- Shromáždění ----------

/** Body programu z hospodaření: [['title', 'body', 'motion']]. */
function hosp_assembly_points(int $y, string $reportUrl): array
{
    [$rec, $r] = hosp_view($y);
    $pts = [['title' => "Zpráva o hospodaření za rok $y",
        'body' => "Příjmy " . hosp_money($r['income']['total']) . ', výdaje ' . hosp_money($r['expense']['total'])
            . ($r['fund']['end'] !== null ? ', fond oprav k 31. 12. ' . hosp_money($r['fund']['end']) : '') . ".\nPodklad: " . $reportUrl,
        'motion' => "Shromáždění schvaluje zprávu o hospodaření společenství za rok $y."]];
    $next = $y + 1;
    if (hosp_budget_has($next)) {
        $b = hosp_budget($next);
        $pts[] = ['title' => "Rozpočet na rok $next",
            'body' => 'Plánované příjmy ' . hosp_money(array_sum($b['income'])) . ', plánované výdaje ' . hosp_money(array_sum($b['expense'])) . '.',
            'motion' => "Shromáždění schvaluje rozpočet na rok $next s příjmy " . hosp_money(array_sum($b['income'])) . ' a výdaji ' . hosp_money(array_sum($b['expense'])) . '.'];
    }
    if ((float) $r['fund']['monthly'] > 0) {
        $pts[] = ['title' => 'Příspěvek do fondu oprav',
            'body' => 'Současný příspěvek domu je ' . hosp_money($r['fund']['monthly']) . ' měsíčně (výhled fondu je v Plánu oprav).',
            'motion' => 'Shromáždění schvaluje příspěvek do fondu oprav ve výši ' . hosp_money($r['fund']['monthly']) . ' měsíčně za dům, rozpočítaný podle Plánu oprav.'];
    }
    return $pts;
}
/** Přidá body na konec programu shromáždění (body se stejným názvem přeskočí). Vrací počet přidaných. */
function hosp_add_to_assembly(int $y, int $eventId, string $reportUrl): int
{
    if (!function_exists('assembly_points') || !assembly_is($eventId)) {
        return 0;
    }
    $have = array_map(fn($p) => mb_strtolower((string) $p['title']), assembly_points($eventId));
    $sort = (int) val('SELECT COALESCE(MAX(sort), 0) FROM meeting_points WHERE event_id = ?', [$eventId]);
    $n = 0;
    foreach (hosp_assembly_points($y, $reportUrl) as $p) {
        if (in_array(mb_strtolower($p['title']), $have, true)) {
            continue;
        }
        q('INSERT INTO meeting_points (event_id, sort, title, vote, body, motion, majority) VALUES (?,?,?,?,?,?,?)', [$eventId, ++$sort, $p['title'], 1, $p['body'], $p['motion'], 'half']);
        $n++;
    }
    if ($n) {
        hosp_year_put($y, ['event_id' => $eventId]);
    }
    return $n;
}
/** Nadcházející shromáždění k výběru. */
function hosp_upcoming_assemblies(?string $today = null): array
{
    if (!function_exists('assembly_list')) {
        return [];
    }
    return assembly_list()['upcoming'];
}
