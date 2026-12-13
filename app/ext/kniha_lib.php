<?php
declare(strict_types=1);

/*
 * Kniha pohledávek (návrh 35, 12/2026) nad kontem bytu z účetnictví (app/ext/ledger_lib.php):
 *  - vlastník: všechny předpisy a vyúčtování své jednotky po letech se splatností, úhradou a tím, co zbývá, a přijaté platby;
 *  - výbor: přehled za dům – kolik která jednotka dluží, kolik je po splatnosti a jak dlouho (do 30 dnů, 31–90, přes 90);
 *  - nahrání z jakéhokoli účetnictví tabulkou CSV (ne jen XML z POHODY): správce exportuje pohledávky a platby do tabulky.
 * Nic nepočítá samo: zobrazuje doklady tak, jak je účetnictví poslalo. Stav „uhrazeno“ je z účetnictví.
 */

/** Roky, za které má jednotka doklady (nejnovější první). */
function kniha_years(int $unitId): array
{
    ledger_ready();
    $years = array_values(array_unique(array_filter(array_map(fn($d) => (int) substr((string) $d, 0, 4), array_column(all('SELECT DISTINCT doc_date FROM ledger_docs WHERE unit_id = ?', [$unitId]), 'doc_date')))));
    rsort($years);
    return $years;
}
/**
 * Kniha pohledávek jedné jednotky za rok: pohledávky (od nejstarší), platby a součty.
 * 'carried' = neuhrazené pohledávky z dřívějších let (aby dluh z minula z přehledu nezmizel).
 */
function kniha_unit(int $unitId, int $year, ?string $today = null): array
{
    ledger_ready();
    $today ??= date('Y-m-d');
    $from = sprintf('%04d-01-01', $year);
    $to = sprintf('%04d-12-31', $year);
    $prep = function (array $r) use ($today): array {
        $r['open'] = max(0.0, round((float) $r['amount'] - (float) $r['paid'], 2));
        $r['items'] = (array) json_decode((string) $r['items'], true);
        $due = $r['due_date'] !== '' ? $r['due_date'] : $r['doc_date'];
        $r['late_days'] = $r['open'] > 0 && $due < $today ? (int) floor((strtotime($today) - strtotime($due)) / 86400) : 0;
        return $r;
    };
    $rec = array_map($prep, all("SELECT * FROM ledger_docs WHERE unit_id = ? AND kind = 'receivable' AND doc_date BETWEEN ? AND ? ORDER BY doc_date, id", [$unitId, $from, $to]));
    $carried = array_map($prep, all("SELECT * FROM ledger_docs WHERE unit_id = ? AND kind = 'receivable' AND doc_date < ? AND paid + 0.005 < amount ORDER BY doc_date, id", [$unitId, $from]));
    $pay = all("SELECT * FROM ledger_docs WHERE unit_id = ? AND kind = 'payment' AND doc_date BETWEEN ? AND ? ORDER BY doc_date, id", [$unitId, $from, $to]);
    $sum = fn(array $rows, string $k) => round(array_sum(array_map(fn($r) => (float) $r[$k], $rows)), 2);
    return ['year' => $year, 'receivables' => $rec, 'carried' => $carried, 'payments' => $pay,
        'charged' => $sum($rec, 'amount'), 'paid' => $sum($rec, 'paid'), 'open' => $sum($rec, 'open'), 'carried_open' => $sum($carried, 'open'),
        'overdue' => round(array_sum(array_map(fn($r) => $r['late_days'] > 0 ? $r['open'] : 0.0, array_merge($rec, $carried))), 2), 'payments_sum' => $sum($pay, 'amount'),
        'as_of' => (string) (val('SELECT MAX(imported_at) FROM ledger_docs WHERE unit_id = ?', [$unitId]) ?? '')];
}
/**
 * Kniha pohledávek domu: jeden řádek na jednotku s doklady – co zbývá, co je po splatnosti a jak dlouho.
 * Vrací ['rows' => [...], 'total' => [...], 'unassigned' => [počet, částka], 'as_of'].
 */
function kniha_house(?string $today = null): array
{
    ledger_ready();
    $today ??= date('Y-m-d');
    $units = [];
    foreach (all_units() as $u) {
        $units[(int) $u['id']] = $u;
    }
    $acc = array_column(all('SELECT unit_id, prescribed, vs FROM unit_accounts'), null, 'unit_id');
    $rows = [];
    $blank = ['open' => 0.0, 'overdue' => 0.0, 'b30' => 0.0, 'b90' => 0.0, 'b90p' => 0.0, 'oldest' => '', 'days' => 0, 'docs' => 0];
    foreach (all("SELECT unit_id, doc_date, due_date, amount, paid FROM ledger_docs WHERE kind = 'receivable' AND unit_id > 0") as $d) {
        $id = (int) $d['unit_id'];
        if (!isset($units[$id])) {
            continue;
        }
        $rows[$id] ??= $blank;
        $rows[$id]['docs']++;
        $open = max(0.0, round((float) $d['amount'] - (float) $d['paid'], 2));
        if ($open <= 0) {
            continue;
        }
        $rows[$id]['open'] += $open;
        $due = $d['due_date'] !== '' ? $d['due_date'] : $d['doc_date'];
        if ($due < $today) {
            $days = (int) floor((strtotime($today) - strtotime($due)) / 86400);
            $rows[$id]['overdue'] += $open;
            $rows[$id][$days <= 30 ? 'b30' : ($days <= 90 ? 'b90' : 'b90p')] += $open;
            if ($rows[$id]['oldest'] === '' || $due < $rows[$id]['oldest']) {
                $rows[$id]['oldest'] = $due;
                $rows[$id]['days'] = $days;
            }
        }
    }
    $out = [];
    $total = ['open' => 0.0, 'overdue' => 0.0, 'b30' => 0.0, 'b90' => 0.0, 'b90p' => 0.0, 'units' => 0, 'debtors' => 0];
    foreach ($units as $id => $u) {
        if (!isset($rows[$id])) {
            continue;
        }
        $r = $rows[$id] + ['unit_id' => $id, 'unit' => unit_name($u), 'vs' => (string) ($acc[$id]['vs'] ?? ''), 'prescribed' => (float) ($acc[$id]['prescribed'] ?? 0)];
        foreach (['open', 'overdue', 'b30', 'b90', 'b90p'] as $k) {
            $r[$k] = round($r[$k], 2);
            $total[$k] = round($total[$k] + $r[$k], 2);
        }
        $total['units']++;
        $total['debtors'] += $r['overdue'] > 0 ? 1 : 0;
        $out[] = $r;
    }
    usort($out, fn($a, $b) => [$b['overdue'], $b['open']] <=> [$a['overdue'], $a['open']] ?: strnatcmp($a['unit'], $b['unit']));
    $un = one("SELECT COUNT(*) AS n, COALESCE(SUM(amount - paid), 0) AS s FROM ledger_docs WHERE kind = 'receivable' AND unit_id = 0");
    return ['rows' => $out, 'total' => $total, 'unassigned' => [(int) ($un['n'] ?? 0), round((float) ($un['s'] ?? 0), 2)], 'as_of' => (string) (val('SELECT MAX(imported_at) FROM ledger_docs') ?? '')];
}
/** Kniha pohledávek domu jako CSV (středník, UTF-8 s BOM pro Excel). */
function kniha_house_csv(array $book): string
{
    $num = fn(float $v) => str_replace('.', ',', number_format($v, 2, '.', ''));
    $cell = fn($v) => '"' . str_replace('"', '""', preg_replace('/^([=+\-@\t\r])/', "'$1", (string) $v)) . '"';
    $lines = [implode(';', array_map($cell, ['Jednotka', 'VS', 'Měsíční předpis', 'Zbývá uhradit', 'Po splatnosti', 'Do 30 dnů', '31–90 dnů', 'Přes 90 dnů', 'Nejstarší splatnost', 'Dnů po splatnosti']))];
    foreach ($book['rows'] as $r) {
        $lines[] = implode(';', array_map($cell, [$r['unit'], $r['vs'], $num($r['prescribed']), $num($r['open']), $num($r['overdue']), $num($r['b30']), $num($r['b90']), $num($r['b90p']), $r['oldest'], $r['days'] ?: '']));
    }
    return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
}

// ---------- Nahrání z účetnictví tabulkou (CSV) ----------

/** Názvy sloupců, které web v záhlaví tabulky pozná (malými písmeny, bez diakritiky). */
const KNIHA_CSV_COLS = [
    'type' => ['typ', 'druh', 'type'],
    'ext_id' => ['doklad', 'cislo dokladu', 'cislo', 'ext_id', 'id'],
    'vs' => ['vs', 'variabilni symbol', 'var. symbol', 'var symbol'],
    'date' => ['datum', 'datum vystaveni', 'datum platby', 'date'],
    'due' => ['splatnost', 'datum splatnosti', 'due'],
    'text' => ['text', 'popis', 'nazev', 'poznamka'],
    'amount' => ['castka', 'predpis', 'amount', 'celkem'],
    'paid' => ['uhrazeno', 'zaplaceno', 'paid'],
    'items' => ['polozky', 'rozpis', 'items'],
];
const KNIHA_CSV_EXPECTED = ' Tabulka musí mít v prvním řádku názvy sloupců: Typ (pohledávka nebo platba), Doklad, VS, Datum, Splatnost, Text, Částka, Uhrazeno a volitelně Položky. Vzorovou tabulku si stáhněte u formuláře.';

function kniha_csv_norm(string $s): string
{
    $s = mb_strtolower(trim(trim($s), "\"' \t"));
    return strtr($s, ['á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z']);
}
/** Datum z tabulky: RRRR-MM-DD nebo D.M.RRRR; jinak ''. */
function kniha_csv_date(string $s): string
{
    $s = trim($s);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
        $iso = "$m[1]-$m[2]-$m[3]";
    } elseif (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $s, $m)) {
        $iso = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    } else {
        return '';
    }
    return valid_date($iso) ? $iso : '';
}
/** Částka z tabulky: „1 234,50“, „1234.50“, „1 234,50 Kč“; jinak null. */
function kniha_csv_money(string $s): ?float
{
    $s = preg_replace('/[\s\x{00A0}]|kč|czk/iu', '', trim($s));
    if ($s === '') {
        return null;
    }
    if (str_contains($s, ',')) {
        $s = str_replace(',', '.', str_replace('.', '', $s));
    }
    return is_numeric($s) ? round((float) $s, 2) : null;
}
/**
 * Přečte tabulku CSV z účetnictví. Vrací pole pro ledger_import ['receivables', 'payments', 'skipped', 'errors' => [[řádek, text]]],
 * nebo text chyby, když soubor nejde použít vůbec.
 */
function kniha_csv_parse(string $data): array|string
{
    $data = preg_replace('/^\xEF\xBB\xBF/', '', $data);
    if (!mb_check_encoding($data, 'UTF-8')) {
        $data = (string) @iconv('Windows-1250', 'UTF-8//IGNORE', $data);
    }
    $lines = array_values(array_filter(preg_split('/\R/', $data) ?: [], fn($l) => trim($l) !== ''));
    if (count($lines) < 2) {
        return 'Soubor je prázdný nebo má jen záhlaví.' . KNIHA_CSV_EXPECTED;
    }
    $col = null;
    $sep = ';';
    foreach ([';', ',', "\t"] as $try) {
        $h = array_map('kniha_csv_norm', str_getcsv($lines[0], $try, '"', ''));
        $found = [];
        foreach (KNIHA_CSV_COLS as $key => $names) {
            foreach ($h as $i => $name) {
                if (in_array($name, $names, true)) {
                    $found[$key] = $i;
                    break;
                }
            }
        }
        if (isset($found['vs'], $found['date'], $found['amount'])) {
            $col = $found;
            $sep = $try;
            break;
        }
    }
    if ($col === null) {
        return 'V prvním řádku jsme nenašli sloupce VS, Datum a Částka.' . KNIHA_CSV_EXPECTED;
    }
    $out = ['receivables' => [], 'payments' => [], 'skipped' => 0, 'errors' => []];
    $seen = [];
    foreach (array_slice($lines, 1, 20000) as $n => $line) {
        $c = str_getcsv($line, $sep, '"', '');
        $get = fn(string $k) => isset($col[$k]) ? trim((string) ($c[$col[$k]] ?? '')) : '';
        $row = $n + 2;
        $type = kniha_csv_norm($get('type'));
        $payment = in_array($type, ['platba', 'uhrada', 'payment', 'prijem'], true);
        if ($type !== '' && !$payment && !in_array($type, ['pohledavka', 'predpis', 'vyuctovani', 'receivable'], true)) {
            $out['skipped']++;
            continue;
        }
        $vs = ledger_vs($get('vs'));
        $date = kniha_csv_date($get('date'));
        $amount = kniha_csv_money($get('amount'));
        $due = $get('due') !== '' ? kniha_csv_date($get('due')) : '';
        $err = match (true) {
            $vs === '' => 'chybí variabilní symbol',
            $date === '' => 'datum není ve tvaru 31.12.2026 ani 2026-12-31',
            $amount === null => 'částka není číslo',
            !$payment && $get('due') !== '' && $due === '' => 'splatnost není platné datum',
            default => '',
        };
        if ($err !== '') {
            $out['errors'][] = [$row, $err];
            continue;
        }
        $paidRaw = $get('paid');
        $paid = $paidRaw === '' ? 0.0 : kniha_csv_money($paidRaw);
        if (!$payment && $paid === null) {
            $out['errors'][] = [$row, 'uhrazeno není číslo'];
            continue;
        }
        $items = [];
        foreach (array_slice(array_filter(array_map('trim', explode('|', $get('items')))), 0, 50) as $it) {
            // „Fond oprav=1200“ nebo „Fond oprav: 1200“
            if (preg_match('/^(.*?)\s*[=:]\s*([\-0-9\s.,]+)$/u', $it, $m) && ($p = kniha_csv_money($m[2])) !== null) {
                $items[] = [mb_substr(trim($m[1]), 0, 120), $p];
            }
        }
        $ext = mb_substr($get('ext_id'), 0, 60);
        if ($ext === '') {
            $ext = ($payment ? 'p' : 'r') . '-' . $vs . '-' . $date . '-' . number_format((float) $amount, 2, '.', '');   // bez čísla dokladu: stejný řádek se při dalším nahrání přepíše
        }
        $key = ($payment ? 'p:' : 'r:') . $ext;
        if (isset($seen[$key])) {
            $out['errors'][] = [$row, 'doklad „' . $ext . '“ je v tabulce dvakrát (řádek ' . $seen[$key] . ')'];
            continue;
        }
        $seen[$key] = $row;
        $out[$payment ? 'payments' : 'receivables'][] = ['ext_id' => $ext, 'number' => mb_substr($get('ext_id') !== '' ? $get('ext_id') : '', 0, 40), 'vs' => $vs, 'doc_date' => $date, 'due_date' => $payment ? '' : $due,
            'text' => mb_substr($get('text'), 0, 255), 'amount' => (float) $amount, 'paid' => $payment ? (float) $amount : (float) $paid, 'items' => $items];
    }
    if (!$out['receivables'] && !$out['payments']) {
        return 'V tabulce není žádný použitelný řádek' . ($out['errors'] ? ' (první chyba na řádku ' . $out['errors'][0][0] . ': ' . $out['errors'][0][1] . ')' : '') . '.' . KNIHA_CSV_EXPECTED;
    }
    return $out;
}
/** Vzorová tabulka ke stažení. */
function kniha_csv_sample(): string
{
    $y = (int) date('Y');
    return "\xEF\xBB\xBF" . implode("\r\n", [
        'Typ;Doklad;VS;Datum;Splatnost;Text;Částka;Uhrazeno;Položky',
        "pohledávka;PZ-$y-01-0101;0101;1.1.$y;15.1.$y;Předpis záloh 01/$y;3200;3200;Fond oprav=1200|Správa=400|Teplo=1000|Voda=600",
        "pohledávka;PZ-$y-02-0101;0101;1.2.$y;15.2.$y;Předpis záloh 02/$y;3200;0;Fond oprav=1200|Správa=400|Teplo=1000|Voda=600",
        "platba;BV-$y-0007;0101;12.1.$y;;Záloha leden;3200;;",
    ]) . "\r\n";
}
