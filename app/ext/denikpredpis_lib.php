<?php
declare(strict_types=1);

/*
 * Účetní deník, část 2 (12/2026): měsíční předpisy záloh a příspěvků, počáteční stavy účtů a zúčtování záloh na opravy.
 *
 * Domům se nezapne, dokud účtování nepotvrdí účetní (rozhodnutí provozovatele 30. 12. 2026, podklad v app/ucetni_podklad_data.php).
 * Do té doby běží jen na stagingu, viz ucp_on(). Sporná místa jdou změnit bez zásahu do kódu: účty v „Číslech účtů“
 * (příspěvek na opravy 955, 951 nebo 911, příspěvek na správu 324, nebo rovnou výnos 649) a zúčtování záloh na opravy přepínačem.
 *
 * Předpis se ukládá za každý měsíc a jednotku zvlášť, pozdější změna záloh starší měsíce nezmění. Počítá se v haléřích.
 */
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'ucp_ready', 'tables' => ['ucd_presc', 'ucd_opening']];

/** Složky předpisu: klíč => [název, text zápisu, klíč účtu]. */
const UCP_PARTS = ['sluzby' => ['Služby', 'zálohy na služby', 'predpis_sluzby'], 'opravy' => ['Opravy', 'příspěvky na opravy', 'predpis_opravy'], 'sprava' => ['Správa', 'příspěvky na správu', 'predpis_sprava']];
/** Účty navíc: klíč => [název, výchozí účet]. */
const UCP_ACCOUNTS = ['predpis_sluzby' => ['Zálohy vlastníků na služby', '324.1'], 'predpis_opravy' => ['Zálohy vlastníků na opravy', '955'], 'predpis_sprava' => ['Zálohy vlastníků na správu', '324.2'],
    'cerpani' => ['Zúčtované zálohy na opravy', '649'], 'pocatek' => ['Počáteční účet rozvažný', '961']];
/** Druhy zápisů, které nejsou v UCD_KINDS. */
const UCP_KINDS = ['predpis' => 'Předpis', 'cerpani' => 'Zúčtování záloh', 'pocatek' => 'Počáteční stav'];

function ucp_on(): bool
{
    return is_staging() || (function_exists('platform_enabled') && platform_enabled() && pset('ucd_predpisy') === '1');
}
function ucp_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    aif_create($pdo, 'ucd_presc', ['month' => 's', 'unit_id' => 'i', 'sluzby' => 'i', 'opravy' => 'i', 'sprava' => 'i'], 'month, unit_id');
    aif_create($pdo, 'ucd_opening', ['year' => 'i', 'account' => 's', 'amount' => 'i'], 'year, account');   // amount: Má dáti kladně, Dal záporně
}
/** Zúčtují se zálohy na opravy s každou fakturou za opravu? */
function ucp_draw_on(): bool
{
    return setting('ucd_cerpani') !== '0';
}

// ---------- Předpisy ----------

/** Uložené měsíce roku: 'RRRR-MM' => ['sluzby', 'opravy', 'sprava', 'units'] (haléře za dům). */
function ucp_months(int $year): array
{
    ucp_ready();
    $out = [];
    foreach (all('SELECT month, SUM(sluzby) sluzby, SUM(opravy) opravy, SUM(sprava) sprava, COUNT(*) units FROM ucd_presc WHERE month BETWEEN ? AND ? GROUP BY month ORDER BY month', [$year . '-01', $year . '-12']) as $r) {
        $out[$r['month']] = array_map('intval', array_diff_key($r, ['month' => 1]));
    }
    return $out;
}
/**
 * Návrh předpisu na měsíc (haléře): poslední uložený měsíc, jinak měsíční předpis ze stránky Platby na jednotku celý jako služby.
 * $repairs = příspěvek na opravy za celý dům (rozdělí se podle podílů, § 1180 odst. 1 OZ), $admin = na správu za jednotku (všem stejně,
 * § 1180 odst. 2 OZ); služby jsou zbytek předpisu. Vrací [id => ['label', 'total', 'sluzby', 'opravy', 'sprava']], nebo text chyby.
 */
function ucp_draft(?float $repairs = null, ?float $admin = null): array|string
{
    ucp_ready();
    $units = all('SELECT un.*, a.prescribed FROM units un LEFT JOIN unit_accounts a ON a.unit_id = un.id ORDER BY un.entrance, un.number + 0, un.number');
    $last = $repairs === null && $admin === null ? array_column(all('SELECT * FROM ucd_presc WHERE month = (SELECT MAX(month) FROM ucd_presc)'), null, 'unit_id') : [];
    $out = $weights = [];
    foreach ($units as $un) {
        $id = (int) $un['id'];
        $total = (int) round((float) $un['prescribed'] * 100);
        $out[$id] = ['label' => unit_name($un), 'total' => $total, 'sluzby' => $last ? (int) ($last[$id]['sluzby'] ?? 0) : $total, 'opravy' => (int) ($last[$id]['opravy'] ?? 0), 'sprava' => (int) ($last[$id]['sprava'] ?? 0)];
        $weights[$id] = share_value((string) $un['share']);
    }
    if ($repairs === null && $admin === null) {
        return $out;
    }
    if ($repairs > 0 && in_array(0.0, array_map('floatval', $weights), true)) {
        return 'Některým jednotkám chybí spoluvlastnický podíl, příspěvek na opravy podle něj rozdělit nejde. Doplňte podíly, nebo částky zapište do tabulky ručně.';
    }
    $split = $repairs > 0 ? rzu_split((int) round($repairs * 100), $weights) : [];
    foreach ($out as $id => &$r) {
        $r['opravy'] = $split[$id] ?? 0;
        $r['sprava'] = (int) round((float) $admin * 100);
        $r['sluzby'] = max(0, $r['total'] - $r['opravy'] - $r['sprava']);
    }
    return $out;
}
/** Uloží předpis pro měsíce od–do (RRRR-MM, nejvýš rok). $rows = [id jednotky => ['sluzby' => text, …]]. Vrací počet měsíců, nebo text chyby. */
function ucp_save(string $from, string $to, array $rows): int|string
{
    $ok = fn(string $m) => preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $m) === 1;
    if (!$ok($from) || !$ok($to) || $from > $to || substr($from, 0, 4) !== substr($to, 0, 4)) {
        return 'Vyberte měsíce od a do ve stejném roce.';
    }
    ucp_ready();
    $units = [];
    foreach (all('SELECT * FROM units') as $un) {
        $units[(int) $un['id']] = unit_name($un);
    }
    $clean = [];
    foreach ($units as $id => $label) {
        $row = is_array($rows[$id] ?? null) ? $rows[$id] : [];
        foreach (array_keys(UCP_PARTS) as $k) {
            $v = rzu_num(is_string($row[$k] ?? null) ? $row[$k] : '');
            if ($v === false || $v > 1e6) {
                return 'U jednotky ' . $label . ' zkontrolujte částku ve sloupci ' . UCP_PARTS[$k][0] . '.';
            }
            $clean[$id][$k] = (int) round((float) $v * 100);
        }
    }
    if (!array_sum(array_map('array_sum', $clean))) {
        return 'Předpis je prázdný, zapište aspoň jednu částku.';
    }
    $n = 0;
    db()->beginTransaction();
    try {
        for ($m = $from; $m <= $to; $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
            q('DELETE FROM ucd_presc WHERE month = ?', [$m]);
            foreach ($clean as $id => $r) {
                if (array_sum($r)) {
                    q('INSERT INTO ucd_presc (month, unit_id, sluzby, opravy, sprava) VALUES (?,?,?,?,?)', [$m, $id, $r['sluzby'], $r['opravy'], $r['sprava']]);
                }
            }
            $n++;
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    return $n;
}
function ucp_delete(string $month): bool
{
    ucp_ready();
    return q('DELETE FROM ucd_presc WHERE month = ?', [$month])->rowCount() > 0;
}

// ---------- Počáteční stavy ----------

/** Počáteční stavy roku v haléřích: účet => částka (Má dáti kladně, Dal záporně). */
function ucp_opening(int $year): array
{
    ucp_ready();
    $out = [];
    foreach (all('SELECT account, amount FROM ucd_opening WHERE year = ? ORDER BY account', [$year]) as $r) {
        $out[(string) $r['account']] = (int) $r['amount'];
    }
    return $out;
}
/** Uloží počáteční stavy; prázdné řádky vynechá, prázdný formulář stavy smaže. $rows = [['account', 'md', 'd'], …]. Vrací null, nebo text chyby. */
function ucp_opening_save(int $year, array $rows): ?string
{
    $out = [];
    foreach ($rows as $r) {
        $get = fn(string $k) => trim(is_array($r) && is_string($r[$k] ?? null) ? $r[$k] : '');
        $acc = $get('account');
        [$md, $d] = [rzu_num($get('md')), rzu_num($get('d'))];
        if ($md === false || $d === false) {
            return 'U účtu ' . mb_substr($acc, 0, 20) . ' zkontrolujte částku.';
        }
        if (!(float) $md && !(float) $d) {
            continue;
        }
        if (!ucd_account_ok($acc) || in_array($acc[0], ['5', '6'], true) || str_starts_with($acc, '96')) {
            return 'Účet „' . mb_substr($acc, 0, 20) . '“ počáteční stav mít nemůže. Opište jen účty z rozvahy.';
        }
        if ((float) $md && (float) $d) {
            return 'U účtu ' . $acc . ' vyplňte jen jednu stranu.';
        }
        if (isset($out[$acc])) {
            return 'Účet ' . $acc . ' je zapsaný dvakrát.';
        }
        $out[$acc] = (int) round((float) $md * 100) - (int) round((float) $d * 100);
    }
    if (($diff = array_sum($out)) !== 0) {
        return 'Strany se nerovnají, ' . ($diff > 0 ? 'Má dáti' : 'Dal') . ' je o ' . modf_money(abs($diff) / 100, 2) . ' víc. Zkontrolujte, jestli nějaký účet nechybí.';
    }
    ucp_ready();
    q('DELETE FROM ucd_opening WHERE year = ?', [$year]);
    foreach ($out as $acc => $a) {
        q('INSERT INTO ucd_opening (year, account, amount) VALUES (?,?,?)', [$year, (string) $acc, $a]);
    }
    return null;
}

// ---------- Zápisy do deníku ----------

/** Zápisy navíc: počáteční stavy, předpisy a zúčtování záloh na opravy k zápisům $base (faktury a platby). */
function ucp_journal(int $year, array $base, array $acc): array
{
    $row = fn(string $date, string $doc, string $text, string $md, string $d, int $h, string $kind) => ['date' => $date, 'doc' => $doc, 'text' => $text, 'md' => $h >= 0 ? $md : $d, 'd' => $h >= 0 ? $d : $md,
        'amount' => abs($h) / 100, 'bank' => '', 'kind' => $kind, 'by' => '', 'tx' => 0, 'invoice' => 0];
    $out = [];
    $n = 0;
    foreach (ucp_opening($year) as $a => $h) {
        $out[] = $row($year . '-01-01', 'P' . ++$n, 'Počáteční stav účtu ' . $a, (string) $a, $acc['pocatek'], $h, 'pocatek');
    }
    foreach (ucp_months($year) as $m => $s) {
        $i = 0;
        foreach (UCP_PARTS as $k => [, $text, $key]) {
            $i++;
            if ($s[$k]) {
                $out[] = $row($m . '-01', 'Z' . str_replace('-', '', $m) . $i, 'Předpis: ' . $text . ' ' . (int) substr($m, 5) . '/' . $year, $acc['vlastnik'], $acc[$key], $s[$k], 'predpis');
            }
        }
    }
    // Zálohy na opravy účtované rovnou do výnosů se už zúčtovávat nemají.
    if (ucp_draw_on() && $acc['predpis_opravy'][0] !== '6') {
        foreach ($base as $r) {
            if (in_array($r['kind'], ['opravy', 'fond'], true)) {
                $cost = $r['doc'][0] === 'F' ? $r['md'] !== $acc['faktura'] : true;   // dobropis zúčtování vrací
                $out[] = $row($r['date'], 'C' . ($r['doc'][0] === 'F' ? '1' : '2') . substr($r['doc'], 1), 'Zúčtování záloh na opravy: ' . $r['text'], $acc['predpis_opravy'], $acc['cerpani'],
                    (int) round($r['amount'] * 100) * ($cost ? 1 : -1), 'cerpani');
            }
        }
    }
    return $out;
}
/** Co chybí v předpisech a počátečních stavech: seznam ['text', 'link'] pro ucd_checks(). */
function ucp_checks(int $year, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $out = [];
    if (!ucp_opening($year)) {
        $out[] = ['text' => 'Chybí počáteční stavy účtů k 1. 1. ' . $year . '.', 'link' => '/admin/vydaje/denik/pocatek?rok=' . $year];
    }
    $have = ucp_months($year);
    $miss = [];
    for ($m = 1; $m <= 12 && ($k = sprintf('%d-%02d', $year, $m)) <= substr($today, 0, 7); $m++) {
        if (!isset($have[$k])) {
            $miss[] = $m;
        }
    }
    if ($miss) {
        $out[] = ['text' => 'Chybí předpisy záloh za ' . (count($miss) === 1 ? 'měsíc ' : 'měsíce ') . implode(', ', $miss) . '.', 'link' => '/admin/vydaje/denik/predpisy?rok=' . $year];
    }
    return $out;
}
