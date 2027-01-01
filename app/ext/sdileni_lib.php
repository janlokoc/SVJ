<?php
declare(strict_types=1);

/*
 * Sdílení elektřiny ze střechy domu (01/2027, edice Standard, klíč 'sdileni'). Výbor nahraje CSV z portálu Elektroenergetického
 * datového centra (EDC: Správa dat → Zobrazení a export dat), web ho sečte po měsících a každý byt uvidí, kolik elektřiny dostal.
 *
 * NEOVĚŘENO NA SKUTEČNÉM SOUBORU: EDC sloupce CSV nikde nepopisuje. Předpoklad z veřejných zdrojů:
 *   Datum;Cas od;Cas do;IN-<EAN>-D;OUT-<EAN>-D;IN-<EAN>-O;OUT-<EAN>-O;…   (D = výrobna, O = odběr, hodnoty v kWh po 15 minutách)
 * nebo přehled dvojic výrobna a odběr s dvěma EAN v záhlaví sloupce. Čtení je proto shovívavé (záhlaví i na více řádcích, popisky
 * jako na obrazovce portálu) a samo se kontroluje: co z výrobny odešlo, musí byty dostat. Dokud to nesedí, obyvatelé čísla nevidí
 * a výbor je musí potvrdit.
 *
 * IN = naměřeno, OUT = hodnota po vyhodnocení sdílení, sdíleno = rozdíl. Kdyby OUT bylo rovnou sdílené množství, pozná se to podle součtů.
 * Ukládají se jen měsíční součty (ve Wh), ne čtvrthodiny: z těch by šlo poznat, kdy je kdo doma.
 */
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'sdi_ready', 'tables' => ['sdi_eans', 'sdi_months', 'sdi_ok']];

const SDI_MAX_BYTES = 30 * 1024 * 1024;
const SDI_MAX_EANS = 400;
const SDI_NO_UNIT = -1;   // odběrné místo, které výbor ještě nepřiřadil
const SDI_COMMON = 0;     // společné prostory domu

function sdi_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[pdo_key($pdo)])) {
        return;
    }
    $done[pdo_key($pdo)] = true;
    aif_create($pdo, 'sdi_eans', ['ean' => 's', 'kind' => 's', 'unit_id' => 'i'], 'ean');
    // measured = -1: soubor s dvojicemi naměřenou hodnotu neobsahuje.
    aif_create($pdo, 'sdi_months', ['id' => 's', 'ean' => 's', 'ym' => 's', 'days' => 'i', 'measured' => 'i', 'shared' => 'i'], 'id');
    aif_create($pdo, 'sdi_ok', ['ym' => 's', 'confirmed_at' => 's'], 'ym');
}

// ---------- Čtení souboru ----------

/** Datum z buňky (31.12.2026 i 2026-12-31, i s časem), nebo ''. */
function sdi_date(string $s): string
{
    if (preg_match('~^\D{0,3}(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})\b~u', trim($s), $m)) {
        $d = [(int) $m[3], (int) $m[2], (int) $m[1]];
    } elseif (preg_match('~^\D{0,3}(\d{4})-(\d{2})-(\d{2})~u', trim($s), $m)) {
        $d = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } else {
        return '';
    }
    return checkdate($d[1], $d[2], $d[0]) ? sprintf('%04d-%02d-%02d', ...$d) : '';
}
/** Číslo z buňky v kWh: null = prázdná, false = není to číslo. */
function sdi_number(string $s): float|null|false
{
    $s = str_replace([' ', "\u{a0}", ','], ['', '', '.'], trim($s));
    return $s === '' || $s === '-' ? null : (is_numeric($s) ? (float) $s : false);
}
/** Sedí dva součty (kWh)? Rozdíl do 2 % nebo 2 kWh je zaokrouhlení čtvrthodin. */
function sdi_close(float $a, float $b): bool
{
    return abs($a - $b) <= max(2.0, 0.02 * max(abs($a), abs($b)));
}

/**
 * Přečte CSV z portálu EDC. Vrací text chyby, nebo
 * ['eans' => [EAN => 'D'|'O'], 'months' => [EAN => [RRRR-MM => ['days', 'measured' (kWh|null), 'shared' (kWh)]]], 'from', 'to'].
 * $known = druh EAN z dřívějška, když ho záhlaví neuvádí.
 */
function sdi_parse(string $path, array $known = []): array|string
{
    $h = @fopen($path, 'rb');
    if (!$h) {
        return 'Soubor se nepodařilo otevřít.';
    }
    try {
        $start = (string) fread($h, 4096);
        if (str_starts_with($start, 'PK') || str_starts_with($start, "\xD0\xCF")) {
            return 'Tohle je sešit Excelu. Nahrajte prosím přímo soubor CSV, jak jste ho stáhli z portálu.';
        }
        if (trim($start) === '') {
            return 'Soubor je prázdný.';
        }
        rewind($h);
        if (str_starts_with($start, "\xEF\xBB\xBF")) {
            fseek($h, 3);
        }
        $n = array_map(fn($s) => substr_count($start, $s), [';' => ';', "\t" => "\t", ',' => ',']);
        $sep = $n[';'] > 0 ? ';' : ($n["\t"] > 0 ? "\t" : ',');
        $wrong = 'V souboru jsme nenašli sloupce s daty o sdílení. Stáhněte prosím v portálu EDC soubor CSV ze stránky Zobrazení a export dat.';
        // Záhlaví = všechno před prvním řádkem s datem; popisky sloupce z více řádků se spojí.
        $head = [];
        $row = false;
        for ($i = 0; $i < 30 && ($row = fgetcsv($h, null, $sep, '"', '')) !== false; $i++) {
            if (sdi_date((string) ($row[0] ?? '')) !== '') {
                break;
            }
            foreach ($row as $c => $v) {
                $head[$c] = trim(($head[$c] ?? '') . ' ' . bank_utf8((string) $v));
            }
            $row = false;
        }
        if (!$row) {
            return $wrong;
        }
        $cols = [];
        $kinds = [];
        foreach ($head as $c => $t) {
            if (preg_match('~\d[.,]\d+E\+?1\d~i', $t)) {
                return 'Soubor byl uložený v Excelu a čísla odběrných míst se v něm zkrátila. Stáhněte ho prosím z portálu znovu a nahrajte ho bez otevření.';
            }
            if (!preg_match_all('~(?<!\d)(\d{18})(?!\d)(?:\s*[-_]\s*([DO])\b)?~i', $t, $m, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as $x) {
                if (($x[2] ?? '') !== '') {
                    $kinds[$x[1]] = strtoupper($x[2]);
                }
            }
            $eans = array_values(array_unique(array_column($m, 1)));
            $plain = mb_strtolower(strip_accents($t));
            if (count($eans) === 2) {
                // Dvojice: výrobna je podle přípony, bez ní první (tak ji ukazuje portál).
                $cols[$c] = ($kinds[$eans[0]] ?? '') === 'O' || ($kinds[$eans[1]] ?? '') === 'D' ? ['pair', $eans[1], $eans[0]] : ['pair', $eans[0], $eans[1]];
                $kinds[$cols[$c][1]] = 'D';
                $kinds[$cols[$c][2]] = 'O';
            } elseif (count($eans) === 1 && preg_match('~\bin\b|namer~', str_replace('_', ' ', $plain))) {
                $cols[$c] = ['in', $eans[0]];
            } elseif (count($eans) === 1 && preg_match('~\bout\b|vysled|vyhodnoc|uprav~', str_replace('_', ' ', $plain))) {
                $cols[$c] = ['out', $eans[0]];
            } else {
                return 'Sloupci „' . mb_substr($t, 0, 60) . '“ nerozumíme. Pošlete nám prosím první řádek souboru, čtení doplníme.';
            }
        }
        if (!$cols) {
            return $wrong;
        }
        $types = array_unique(array_column($cols, 0));
        if (in_array('pair', $types, true) ? count($types) > 1 : count($types) < 2) {
            return 'V souboru chybí naměřené hodnoty nebo výsledky sdílení. Stáhněte prosím v portálu celý přehled skupiny sdílení.';
        }
        $pairs = $types === ['pair'];
        $sum = $days = [];
        $from = $to = '';
        $line = $i + 1;
        do {
            $d = sdi_date((string) ($row[0] ?? ''));
            if ($d !== '') {
                $ym = substr($d, 0, 7);
                $from = $from === '' || $d < $from ? $d : $from;
                $to = max($to, $d);
                foreach ($cols as $c => $def) {
                    $v = sdi_number((string) ($row[$c] ?? ''));
                    if ($v === false) {
                        return 'Na řádku ' . $line . ' je místo čísla „' . mb_substr(bank_utf8((string) $row[$c]), 0, 30) . '“. Nic jsme neuložili.';
                    }
                    if ($v === null) {
                        continue;
                    }
                    foreach ($pairs ? [$def[1], $def[2]] : [$def[1]] as $ean) {
                        $sum[$ean][$ym][$def[0]] = ($sum[$ean][$ym][$def[0]] ?? 0.0) + $v;
                        $days[$ean][$ym][$d] = true;
                    }
                }
            }
            $line++;
        } while (($row = fgetcsv($h, null, $sep, '"', '')) !== false);
    } finally {
        fclose($h);
    }
    if (!$sum) {
        return 'Soubor má záhlaví, ale žádné hodnoty. Zkontrolujte prosím v portálu zvolené období.';
    }
    if (count($sum) > SDI_MAX_EANS) {
        return 'V souboru je víc než ' . SDI_MAX_EANS . ' odběrných míst. Stáhněte prosím jen skupinu sdílení svého domu.';
    }
    $total = ['a' => ['D' => 0.0, 'O' => 0.0], 'b' => ['D' => 0.0, 'O' => 0.0]];
    $negative = false;
    $out = ['eans' => [], 'months' => [], 'from' => $from, 'to' => $to];
    foreach ($sum as $ean => $ms) {
        $ean = (string) $ean;
        // Bez přípony: odběr je v portálu se znaménkem minus, dodávka do sítě s plusem.
        $k = $kinds[$ean] ?? $known[$ean] ?? (array_sum(array_column($ms, 'in')) > 0 ? 'D' : 'O');
        $out['eans'][$ean] = $k;
        foreach ($ms as $x) {
            if ($pairs) {
                continue;
            }
            if (!isset($x['in'], $x['out'])) {
                return 'U odběrného místa ' . $ean . ' chybí naměřené hodnoty nebo výsledky sdílení. Nic jsme neuložili.';
            }
            $diff = abs($x['in']) - abs($x['out']);
            $negative = $negative || ($diff < 0 && !sdi_close(abs($x['in']), abs($x['out'])));
            $total['a'][$k] += $diff;
            $total['b'][$k] += abs($x['out']);
        }
    }
    // Jsou ve sloupcích OUT rovnou sdílené kWh? Jen když tak součty sedí a rozdílem ne.
    $direct = !$pairs && $total['b']['D'] > 0 && !sdi_close($total['a']['D'], $total['a']['O']) && sdi_close($total['b']['D'], $total['b']['O']);
    if ($negative && !$direct) {
        return 'Výsledky sdílení jsou vyšší než naměřené hodnoty, takže soubor nejspíš čteme špatně. Nic jsme neuložili. Napište nám prosím, čtení opravíme.';
    }
    foreach ($sum as $ean => $ms) {
        foreach ($ms as $ym => $x) {
            $shared = $pairs ? abs($x['pair']) : ($direct ? abs($x['out']) : abs($x['in']) - abs($x['out']));
            $out['months'][(string) $ean][$ym] = ['days' => count($days[$ean][$ym]), 'measured' => $pairs ? null : abs($x['in']), 'shared' => max(0.0, $shared)];
        }
    }
    return $out;
}

/**
 * Uloží přečtený soubor. Novější soubor měsíc nahradí, jen když pro dané místo nemá méně dní než uložený.
 * Vrací ['months' => uložené měsíce, 'kept' => měsíce, kde zůstal úplnější starší soubor, 'new' => počet nových odběrných míst].
 */
function sdi_save(array $p): array
{
    sdi_ready();
    $have = array_column(all('SELECT * FROM sdi_months'), null, 'id');
    $known = array_column(all('SELECT ean, kind FROM sdi_eans'), 'kind', 'ean');
    $res = ['months' => [], 'kept' => [], 'new' => 0];
    $pdo = db();
    $own = !$pdo->inTransaction();
    $own && $pdo->beginTransaction();
    try {
        foreach ($p['eans'] as $ean => $kind) {
            $ean = (string) $ean;
            if (!isset($known[$ean])) {
                q('INSERT INTO sdi_eans (ean, kind, unit_id) VALUES (?,?,?)', [$ean, $kind, SDI_NO_UNIT]);
                $res['new'] += $kind === 'O' ? 1 : 0;
            } elseif ($known[$ean] !== $kind) {
                q('UPDATE sdi_eans SET kind = ? WHERE ean = ?', [$kind, $ean]);
            }
            foreach ($p['months'][$ean] ?? [] as $ym => $m) {
                $id = $ean . '|' . $ym;
                $old = $have[$id] ?? null;
                if ($old && (int) $old['days'] > $m['days']) {
                    $res['kept'][$ym] = true;
                    continue;
                }
                // Soubor s dvojicemi naměřené hodnoty nemá: nechají se ty z dřívějška.
                $measured = $m['measured'] === null ? (int) ($old['measured'] ?? -1) : (int) round($m['measured'] * 1000);
                q('DELETE FROM sdi_months WHERE id = ?', [$id]);
                q('INSERT INTO sdi_months (id, ean, ym, days, measured, shared) VALUES (?,?,?,?,?,?)', [$id, $ean, $ym, $m['days'], $measured, (int) round($m['shared'] * 1000)]);
                $res['months'][$ym] = true;
            }
        }
        foreach (array_keys($res['months']) as $ym) {
            q('DELETE FROM sdi_ok WHERE ym = ?', [$ym]);   // nová čísla výbor potvrzuje znovu
        }
        $own && $pdo->commit();
    } catch (Throwable $e) {
        $own && $pdo->rollBack();
        throw $e;
    }
    foreach (['months', 'kept'] as $k) {
        ksort($res[$k]);
        $res[$k] = array_keys($res[$k]);
    }
    return $res;
}

// ---------- Přehled ----------

/** Odběrná místa a výrobny: [EAN => ['ean', 'kind', 'unit_id']]; jednotka, která už neexistuje, se bere jako nepřiřazená. */
function sdi_eans(): array
{
    sdi_ready();
    $units = unit_options();
    $out = [];
    foreach (all('SELECT * FROM sdi_eans ORDER BY kind, ean') as $r) {
        $id = (int) $r['unit_id'];
        $out[(string) $r['ean']] = ['ean' => (string) $r['ean'], 'kind' => (string) $r['kind'], 'unit_id' => $id > 0 && !isset($units[$id]) ? SDI_NO_UNIT : $id];
    }
    return $out;
}
/**
 * Měsíce domu, nejnovější první: [RRRR-MM => ['made' (Wh|null), 'out' (Wh z výrobny), 'in' (Wh do odběrných míst), 'days', 'full', 'sits', 'visible']].
 * sits = součty výrobny a odběrů sedí; visible = obyvatelé čísla vidí (sedí, nebo je výbor potvrdil).
 */
function sdi_months(): array
{
    sdi_ready();
    $ok = array_column(all('SELECT ym FROM sdi_ok'), 'ym');
    $out = [];
    foreach (all('SELECT m.*, e.kind FROM sdi_months m JOIN sdi_eans e ON e.ean = m.ean ORDER BY m.ym DESC') as $r) {
        $x = &$out[$r['ym']];
        $x ??= ['made' => null, 'out' => 0, 'in' => 0, 'days' => 0, 'plants' => 0];
        $x['days'] = max($x['days'], (int) $r['days']);
        if ($r['kind'] === 'D') {
            $x['plants']++;
            $x['out'] += (int) $r['shared'];
            $x['made'] = (int) $r['measured'] >= 0 ? (int) $x['made'] + (int) $r['measured'] : $x['made'];
        } else {
            $x['in'] += (int) $r['shared'];
        }
        unset($x);
    }
    foreach ($out as $ym => &$x) {
        $x['full'] = $x['days'] >= (int) date('t', (int) strtotime($ym . '-01'));
        $x['sits'] = $x['plants'] > 0 && sdi_close($x['out'] / 1000, $x['in'] / 1000);
        $x['visible'] = $x['sits'] || in_array($ym, $ok, true);
    }
    unset($x);
    return $out;
}
/** Jeden měsíc po jednotkách: [jednotka => ['shared' (Wh), 'measured' (Wh|null)]], včetně společných prostor (0) a nepřiřazených (-1). */
function sdi_by_unit(string $ym): array
{
    $eans = sdi_eans();
    $out = [];
    foreach (all('SELECT * FROM sdi_months WHERE ym = ?', [$ym]) as $r) {
        $e = $eans[(string) $r['ean']] ?? null;
        if (!$e || $e['kind'] !== 'O') {
            continue;
        }
        $x = $out[$e['unit_id']] ?? ['shared' => 0, 'measured' => 0];
        $x['shared'] += (int) $r['shared'];
        $x['measured'] = $x['measured'] === null || (int) $r['measured'] < 0 ? null : $x['measured'] + (int) $r['measured'];
        $out[$e['unit_id']] = $x;
    }
    $order = array_flip([...array_keys(unit_options()), SDI_COMMON, SDI_NO_UNIT]);
    uksort($out, fn($a, $b) => ($order[$a] ?? 0) <=> ($order[$b] ?? 0));
    return $out;
}
/** Kolik Kč ušetří jedna sdílená kWh (zadává výbor); 0 = úspora se neukazuje. */
function sdi_price(): float
{
    return max(0.0, (float) setting('sdi_price', '0'));
}
function sdi_kwh(int $wh): string
{
    $k = $wh / 1000;
    return number_format($k, $k >= 100 || $k == 0 ? 0 : 1, ',', "\u{a0}") . "\u{a0}kWh";
}
function sdi_kc(int $wh): string
{
    return number_format($wh / 1000 * sdi_price(), 0, ',', "\u{a0}") . "\u{a0}Kč";
}
function sdi_on(): bool
{
    return !function_exists('plan_has') || plan_has('sdileni');
}
/**
 * Pro obyvatele: jeho jednotky s posledními 12 měsíci [['unit', 'months' => [RRRR-MM => ['shared', 'measured', 'full']], 'total']].
 * Jen měsíce, které sedí nebo je výbor potvrdil.
 */
function sdi_for_units(array $unitIds): array
{
    if (!$unitIds || !sdi_on()) {
        return [];
    }
    $mine = array_filter(sdi_eans(), fn($e) => $e['kind'] === 'O' && in_array($e['unit_id'], $unitIds, true));
    if (!$mine) {
        return [];
    }
    $months = array_slice(array_filter(sdi_months(), fn($m) => $m['visible']), 0, 12, true);
    $out = [];
    foreach (all('SELECT * FROM sdi_months WHERE ean IN (' . implode(',', array_fill(0, count($mine), '?')) . ') ORDER BY ym DESC', array_map('strval', array_keys($mine))) as $r) {
        if (!isset($months[$r['ym']])) {
            continue;
        }
        $u = $mine[(string) $r['ean']]['unit_id'];
        $out[$u] ??= ['unit' => $u, 'months' => [], 'total' => 0];
        $x = $out[$u]['months'][$r['ym']] ?? ['shared' => 0, 'measured' => 0, 'full' => $months[$r['ym']]['full']];
        $x['shared'] += (int) $r['shared'];
        $x['measured'] = $x['measured'] === null || (int) $r['measured'] < 0 ? null : $x['measured'] + (int) $r['measured'];
        $out[$u]['months'][$r['ym']] = $x;
        $out[$u]['total'] += (int) $r['shared'];
    }
    return array_values($out);
}
/** Uloží přiřazení odběrných míst a úsporu na kWh. Vrací text chyby, nebo null. */
function sdi_settings_save(array $units, string $price): ?string
{
    $v = sdi_number($price);
    if ($v === false || ($v !== null && ($v < 0 || $v > 50))) {
        return 'Úsporu na jedné kWh zadejte jako číslo od 0 do 50, třeba 5,20.';
    }
    $valid = unit_options();
    foreach (sdi_eans() as $ean => $e) {
        $id = $units[$ean] ?? null;
        if ($e['kind'] !== 'O' || !is_string($id) || !preg_match('/^-?\d+$/', $id)) {
            continue;
        }
        if (isset($valid[(int) $id]) || in_array((int) $id, [SDI_COMMON, SDI_NO_UNIT], true)) {
            q('UPDATE sdi_eans SET unit_id = ? WHERE ean = ?', [(int) $id, (string) $ean]);
        }
    }
    meter_setting('sdi_price', (string) ($v ?? 0.0));
    return null;
}
