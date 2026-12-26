<?php
declare(strict_types=1);

// Podklady výpočtu vyúčtování: vyplňování po sloupcích, tabulka pro Excel, odečty z webu, faktury za období a hotová PDF jednotek.

/** Sloupce, které výpočet podle zvolených služeb potřebuje: klíč => [název, jednotka, povinný?]. */
function rzu_columns(array $c): array
{
    $m = array_column($c['services'], 'method');
    $has = fn(string ...$x) => (bool) array_intersect($x, $m);
    $out = [];
    $nr = in_array('tv_voda', $m, true) && array_filter($c['units'], fn($u) => !empty($u['nr']['tv']));   // byt bez odečtu se počítá přes plochu
    if ($has('plocha', 'tv_ohrev', 'teplo') || $nr) {
        $out['plocha'] = ['Podlahová plocha', 'm²', true];
    }
    if ($has('teplo')) {
        $out['teplo-plocha'] = ['Započitatelná plocha pro teplo', 'm²', false];
    }
    if ($has('osoby')) {
        $out['osoby'] = ['Počet osob', 'osob', true];
    }
    foreach (RZU_READINGS as $k => [$n, $u]) {
        if (array_keys(array_intersect(RZU_NEEDS, [$k])) && $has(...array_keys(array_intersect(RZU_NEEDS, [$k])))) {
            $out['odecet-' . $k] = ['Odečet: ' . mb_strtolower($n), $u, true];
        }
    }
    foreach ($c['services'] as $sid => $s) {
        if ($s['method'] === 'rucne') {
            $out['castka-' . $sid] = ['Náklad jednotky: ' . $s['name'], 'Kč', true];
        }
    }
    foreach ($c['services'] as $sid => $s) {
        if (!$s['with']) {
            $out['zaloha-' . $sid] = ['Zálohy za období: ' . rzu_advance_name($c, $sid), 'Kč', false];
        }
    }
    return $out;
}
/** Záloha placená za víc služeb jednou částkou („Voda v teplé vodě + Ohřev teplé vody“). */
function rzu_advance_name(array $c, int $sid): string
{
    return implode(' + ', array_column(array_filter($c['services'], fn($s, $k) => $k === $sid || $s['with'] === $sid, ARRAY_FILTER_USE_BOTH), 'name'));
}
/** Jednotky, kterých se sloupec týká. */
function rzu_column_units(array $c, string $key, array $units): array
{
    [$k, $sid] = array_pad(explode('-', $key, 2), 2, '');
    $services = match (true) {
        $k === 'castka' => array_intersect_key($c['services'], [(int) $sid => 1]),
        $k === 'zaloha' => array_filter($c['services'], fn($s, $id) => $id === (int) $sid || $s['with'] === (int) $sid, ARRAY_FILTER_USE_BOTH),
        $k === 'osoby' => array_filter($c['services'], fn($s) => $s['method'] === 'osoby'),
        $k === 'plocha' => array_filter($c['services'], fn($s) => in_array($s['method'], ['plocha', 'tv_ohrev', 'tv_voda', 'teplo'], true)),
        $k === 'teplo' => array_filter($c['services'], fn($s) => $s['method'] === 'teplo'),
        default => array_filter($c['services'], fn($s) => (RZU_NEEDS[$s['method']] ?? '') === $sid),
    };
    return array_filter($units, fn($un) => (bool) array_filter($services, fn($s) => rzu_in_scope($s['scope'], $un)));
}
function rzu_cell(array $c, string $key, int $uid): ?float
{
    [$k, $x] = array_pad(explode('-', $key, 2), 2, '');
    $u = $c['units'][$uid] ?? [];
    return match ($k) {
        'plocha' => $u['area'] ?? null, 'teplo' => $u['heat'] ?? null, 'osoby' => $u['persons'] ?? null,
        'odecet' => $u['r'][$x] ?? null, 'castka' => $u['man'][(int) $x] ?? null, 'zaloha' => $u['adv'][(int) $x] ?? null, default => null,
    };
}
function rzu_cell_set(array &$c, string $key, int $uid, ?float $v): void
{
    [$k, $x] = array_pad(explode('-', $key, 2), 2, '');
    $c['units'][$uid] ??= ['area' => null, 'heat' => null, 'persons' => null, 'r' => [], 'nr' => [], 'adv' => [], 'man' => []];
    switch ($k) {
        case 'plocha': $c['units'][$uid]['area'] = $v; break;
        case 'teplo': $c['units'][$uid]['heat'] = $v; break;
        case 'osoby': $c['units'][$uid]['persons'] = $v; break;
        case 'odecet': $c['units'][$uid]['r'][$x] = $v; break;
        case 'castka': $c['units'][$uid]['man'][(int) $x] = $v; break;
        case 'zaloha': $c['units'][$uid]['adv'][(int) $x] = $v; break;
    }
}
/** Kolik jednotek má sloupec vyplněný: [vyplněno, celkem]. Byt bez odečtu se počítá jako vyplněný. */
function rzu_filled(array $c, string $key, array $units): array
{
    $in = rzu_column_units($c, $key, $units);
    $kind = str_starts_with($key, 'odecet-') ? substr($key, 7) : '';
    return [count(array_filter(array_keys($in), fn($id) => rzu_cell($c, $key, $id) !== null || ($kind !== '' && !empty($c['units'][$id]['nr'][$kind])))), count($in)];
}

/** Úprava služeb z formuláře. Vrací [služby, chyby]. Prázdný název službu odebere. */
function rzu_services_validate(array $rows, array $old): array
{
    $out = $err = [];
    $next = max([0, ...array_keys($old), ...array_map('intval', array_keys($rows))]) + 1;
    foreach (array_slice($rows, 0, 30, true) as $id => $r) {
        $r = is_array($r) ? $r : [];
        $name = mb_substr(trim((string) ($r['name'] ?? '')), 0, 80);
        if ($name === '') {
            continue;
        }
        $id = isset($old[(int) $id]) ? (int) $id : $next++;
        $cost = rzu_num($r['cost'] ?? '');
        if ($cost === false) {
            $err[] = 'Náklad služby „' . $name . '“ není platná částka.';
        }
        $method = (string) ($r['method'] ?? '');
        $scope = (string) ($r['scope'] ?? '');
        $out[$id] = ['name' => $name, 'cost' => $cost ? round($cost, 2) : 0.0, 'method' => isset(RZU_METHODS[$method]) ? $method : 'plocha', 'scope' => isset(RZU_SCOPES[$scope]) ? $scope : 'byty',
            'base' => min(100, max(0, (int) ($r['base'] ?? 50))), 'with' => (int) ($r['with'] ?? 0)];
    }
    foreach (array_keys($out) as $id) {   // společná záloha jen s jinou službou, která má zálohu vlastní
        if ($out[$id]['with'] === $id || !isset($out[$out[$id]['with']])) {
            $out[$id]['with'] = 0;
        }
    }
    foreach (array_keys($out) as $id) {
        if ($out[$id]['with'] && $out[$out[$id]['with']]['with']) {
            $out[$id]['with'] = 0;
        }
    }
    return [$out, $err];
}

/** Údaje smazaných a nových služeb: číslo služby se může použít znovu a nová nesmí zdědit cizí zálohy ani částky. */
function rzu_services_set(array $c, array $services): array
{
    $keep = array_intersect_key($c['services'], $services);
    foreach ($c['units'] as &$u) {
        foreach (['adv', 'man'] as $k) {
            $u[$k] = array_intersect_key($u[$k] ?? [], $keep);
        }
    }
    unset($u);
    $c['invoices'] = array_filter($c['invoices'] ?? [], fn($sid) => isset($keep[(int) $sid]));
    $c['services'] = $services;
    return $c;
}
/** Spotřeba vody za období z odečtů na webu: jednotka => m³. Jen když je u měřidla stav kolem začátku i konce období. */
function rzu_water_from_readings(string $kind, string $from, string $to): array
{
    $tol = 20;
    $sum = $bad = [];
    foreach (all('SELECT DISTINCT unit_id, meter_no FROM readings WHERE kind = ?', [$kind]) as $m) {
        $near = function (string $day) use ($m, $kind, $tol) {
            $r = all('SELECT amount, read_date FROM readings WHERE unit_id = ? AND kind = ? AND meter_no = ? AND read_date BETWEEN ? AND ? ORDER BY read_date', [$m['unit_id'], $kind, $m['meter_no'], modf_add_days($day, -$tol), modf_add_days($day, $tol)]);
            usort($r, fn($a, $b) => abs(strtotime((string) $a['read_date']) - strtotime($day)) <=> abs(strtotime((string) $b['read_date']) - strtotime($day)));
            return $r ? (float) $r[0]['amount'] : null;
        };
        $a = $near($from);
        $b = $near($to);
        if ($a === null || $b === null || $b < $a) {
            if ($a !== null || $b !== null || one('SELECT unit_id FROM readings WHERE unit_id = ? AND kind = ? AND meter_no = ? AND read_date BETWEEN ? AND ?', [$m['unit_id'], $kind, $m['meter_no'], $from, $to])) {
                $bad[(int) $m['unit_id']] = true;   // výměna měřidla nebo chybějící stav: raději zadat ručně než tiše podhodnotit
            }
            continue;
        }
        $sum[(int) $m['unit_id']] = round(($sum[(int) $m['unit_id']] ?? 0) + $b - $a, 3);
    }
    return array_diff_key($sum, $bad);
}

/** Tabulka k vyplnění v Excelu: záhlaví a řádky jednotek. */
function rzu_csv_rows(array $c, array $units): array
{
    $cols = rzu_columns($c);
    $rows = [];
    foreach ($units as $id => $un) {
        $row = [(preg_match('~^\d{1,4}/\d{1,4}$~', unit_name($un)) ? 'č. ' : '') . unit_name($un)];   // „1/12“ by Excel změnil na datum
        foreach (array_keys($cols) as $k) {
            $v = isset(rzu_column_units($c, $k, [$id => $un])[$id]) ? rzu_cell($c, $k, $id) : null;
            $row[] = $v === null ? '' : str_replace('.', ',', (string) $v);
        }
        $rows[] = $row;
    }
    return [array_merge(['Jednotka'], array_map(fn($x) => $x[0] . ' (' . $x[1] . ')', array_values($cols))), $rows];
}
/** Načte vyplněnou tabulku (CSV nebo XLSX). Vrací [upravený výpočet, počet hodnot, chyby]; prázdné buňky nic nemění. */
function rzu_table_import(array $c, string $data, array $units): array
{
    if (str_starts_with($data, "PK\x03\x04")) {
        $rows = acct_read_xlsx($data) ?? [];
    } else {
        $data = preg_replace('/^\xEF\xBB\xBF/', '', $data);
        if (!mb_check_encoding($data, 'UTF-8')) {
            $data = (string) @iconv('Windows-1250', 'UTF-8//IGNORE', $data);
        }
        $lines = array_values(array_filter(preg_split('/\R/', $data) ?: [], fn($l) => trim($l) !== ''));
        $sep = substr_count($lines[0] ?? '', "\t") > 0 ? "\t" : (substr_count($lines[0] ?? '', ';') > 0 ? ';' : ',');
        $rows = array_map(fn($l) => str_getcsv($l, $sep, '"', ''), array_slice($lines, 0, 5000));
    }
    $rows = array_values($rows);
    $norm = fn(string $s) => mb_strtolower(preg_replace('/\s+/u', '', $s));
    $head = function (string $s) use (&$cols, $norm) { return $cols[$norm($s)] ?? $cols[$norm(preg_replace('/\s*\([^()]*\)\s*$/u', '', $s))] ?? null; };   // bez jednotky v závorce na konci
    $cols = [];
    foreach (rzu_columns($c) as $k => [$name]) {
        $cols[$norm($name)] = $k;
    }
    $map = [];
    foreach (array_slice((array) ($rows[0] ?? []), 1, null, true) as $i => $h) {
        if (($k = $head((string) $h)) !== null) {
            $map[$i] = $k;
        }
    }
    if (!$map) {
        return [$c, 0, ['V prvním řádku tabulky není žádný známý sloupec. Stáhněte si naši tabulku a vyplňte ji.']];
    }
    $byName = [];
    foreach ($units as $id => $un) {
        $byName[$norm(unit_name($un))] = $byName[$norm($un['entrance'] . '/' . $un['number'])] = $id;
    }
    $n = 0;
    $err = [];
    foreach (array_slice($rows, 1) as $line => $r) {
        $label = trim((string) ($r[0] ?? ''));
        $id = $byName[$norm($label)] ?? rzd_unit($label, $units);
        if ($id === null) {
            if ($label !== '') {
                $err[] = 'Řádek ' . ($line + 2) . ': jednotku „' . mb_substr($label, 0, 40) . '“ v domě neznáme.';
            }
            continue;
        }
        foreach ($map as $i => $k) {
            $v = rzu_num($r[$i] ?? '');
            if ($v === false) {
                $err[] = 'Řádek ' . ($line + 2) . ', sloupec „' . trim((string) $rows[0][$i]) . '“: „' . mb_substr((string) $r[$i], 0, 20) . '“ není číslo.';
            } elseif ($v !== null && isset(rzu_column_units($c, $k, [$id => $units[$id]])[$id])) {
                rzu_cell_set($c, $k, $id, $v);
                if (str_starts_with($k, 'odecet-')) {
                    unset($c['units'][$id]['nr'][substr($k, 7)]);
                }
                $n++;
            }
        }
    }
    return [$c, $n, $err];
}

/** Faktury za období (podle data vystavení) s navrženou službou: uložená volba, jinak stejná jako u téhož dodavatele. */
function rzu_invoices(array $s, array $c): array
{
    if (!function_exists('vyd_ready') || !plan_has('vydaje')) {
        return [];
    }
    vyd_ready();
    $rows = all('SELECT id, supplier_id, supplier_name, number, issued_on, amount, description, category FROM vyd_invoices WHERE issued_on BETWEEN ? AND ? ORDER BY issued_on, id', [$s['period_from'], modf_add_months($s['period_to'], 2)]);
    $last = [];
    $sup = fn(array $r) => (int) $r['supplier_id'] ?: mb_strtolower($r['supplier_name']);
    foreach ($rows as $r) {
        if (!empty($c['invoices'][(int) $r['id']])) {
            $last[$sup($r)] = (int) $c['invoices'][(int) $r['id']];
        }
    }
    return array_map(fn($r) => $r + ['service' => array_key_exists((int) $r['id'], $c['invoices']) ? (int) $c['invoices'][(int) $r['id']] : ($r['issued_on'] <= $s['period_to'] ? ($last[$sup($r)] ?? 0) : 0)], $rows);
}

function rzu_kc(int $h, int $dec = 2): string
{
    return number_format($h / 100, $dec, ',', "\u{a0}");
}
function rzu_qty(?float $v): string
{
    return $v === null ? '' : rtrim(rtrim(number_format($v, 2, ',', "\u{a0}"), '0'), ',');
}
/** Věta o tom, jak se služba rozdělila (do PDF i na obrazovku). */
function rzu_method_text(array $s): string
{
    $who = $s['scope'] === 'vse' ? 'všechny jednotky včetně garáží' : ($s['scope'] === 'garaze' ? 'garáže' : 'byty a nebytové prostory');
    return match ($s['method']) {
        'plocha' => "podle podlahové plochy na $who",
        'osoby' => "podle počtu osob rozhodných pro rozúčtování na $who",
        'jednotka' => "stejným dílem na $who",
        'podil' => "podle spoluvlastnických podílů na $who",
        'sv' => 'podle vodoměrů na studenou vodu',
        'tv_voda' => 'podle vodoměrů na teplou vodu (§ 4 vyhlášky č. 269/2015 Sb.)',
        'tv_ohrev' => '30 % podle podlahové plochy a 70 % podle vodoměrů na teplou vodu (§ 4 vyhlášky č. 269/2015 Sb.)',
        'teplo' => $s['base'] . ' % podle započitatelné plochy a ' . (100 - $s['base']) . ' % podle měřidel, v hranicích 70 až 200 % průměru domu na 1 m² (§ 3 vyhlášky č. 269/2015 Sb.)',
        default => 'podle rozúčtování od firmy, která odečítá měřidla',
    };
}

/** PDF vyúčtování jedné jednotky. */
function rzu_unit_pdf(array $s, array $c, array $r, array $un, array $owners = []): string
{
    $row = $r['rows'][(int) $un['id']];
    $u = $c['units'][(int) $un['id']] ?? [];
    $pdf = new PdfDoc($s['title'] . ' – ' . unit_name($un), site('name'));
    $L = 42.0;
    $R = PdfDoc::W - 42;
    $y = 52.0;
    $grey = '#616e7c';
    $brand = '#1d5c4a';
    $house = site('full') !== '' ? site('full') : site('name');
    foreach (PdfDoc::wrap($house, 330, 11, true) as $l) {
        $pdf->text($L, $y, $l, 11, true);
        $y += 14;
    }
    foreach (array_filter([setting('address', ''), setting('ico', '') !== '' ? 'IČO ' . setting('ico', '') : '']) as $l) {
        $pdf->text($L, $y, $l, 8.5, false, 'l', $grey);
        $y += 12;
    }
    $pdf->text($R, 52, 'Jednotka ' . unit_name($un), 11, true, 'r');
    $ry = 66.0;
    foreach (array_slice($owners, 0, 3) as $o) {
        $pdf->text($R, $ry, mb_strimwidth($o, 0, 44, '…'), 8.5, false, 'r', $grey);
        $ry += 12;
    }
    $y = max($y, $ry) + 18;
    foreach (PdfDoc::wrap($s['title'], $R - $L, 17, true) as $l) {
        $pdf->text($L, $y, $l, 17, true, 'l', $brand);
        $y += 21;
    }
    $pdf->text($L, $y, 'Zúčtovací období ' . cz_date($s['period_from']) . ' – ' . cz_date($s['period_to']), 9.5, false, 'l', $grey);
    $y += 20;

    // Tabulka služeb
    $cols = [['Služba', $L + 6, 'l'], ['Náklad domu', 270.0, 'r'], ['Dům celkem', 336.0, 'r'], ['Vaše jednotka', 402.0, 'r'], ['Váš náklad', 470.0, 'r'], ['Zálohy', $R - 6, 'r']];
    $head = function () use (&$y, $pdf, $L, $R, $cols, $brand): void {
        $pdf->rect($L, $y, $R - $L, 19, $brand);
        foreach ($cols as [$t, $x, $a]) {
            $pdf->text($x, $y + 12.8, $t, 8, true, $a, '#ffffff');
        }
        $y += 19;
    };
    $room = function (float $h, bool $table = false) use (&$y, $pdf, $head): void {
        if ($y + $h > PdfDoc::H - 60) {
            $pdf->addPage();
            $y = 50;
            if ($table) {
                $head();
            }
        }
    };
    $head();
    $odd = false;
    foreach ($c['services'] as $sid => $sv) {
        $line = $row['lines'][$sid] ?? null;
        if (!$line) {
            continue;
        }
        $names = PdfDoc::wrap($sv['name'], 160, 9);
        $h = 9 + 11.0 * count($names);
        $room($h, true);
        if ($odd) {
            $pdf->rect($L, $y, $R - $L, $h, '#f4f7f6');
        }
        $odd = !$odd;
        foreach ($names as $i => $l) {
            $pdf->text($L + 6, $y + 13 + 11 * $i, $l, 9);
        }
        $info = $r['services'][$sid] ?? ['total' => 0, 'units_sum' => 0, 'unit' => ''];
        $unit = $info['unit'] !== '' ? ' ' . $info['unit'] : '';
        $pdf->text(270, $y + 13, rzu_kc($info['total']), 9, false, 'r');
        if ($info['unit'] !== '' && $line['use'] !== null) {
            $pdf->text(336, $y + 13, rzu_qty($info['units_sum']) . $unit, 8, false, 'r', $grey);
            $pdf->text(402, $y + 13, rzu_qty($line['use']) . ($info['unit'] === 'jednotek' ? '' : $unit), 8, false, 'r', $grey);
        } elseif ($line['nr']) {
            $pdf->text(402, $y + 13, 'bez odečtu', 8, false, 'r', $grey);
        }
        $pdf->text(470, $y + 13, rzu_kc($line['cost']), 9, true, 'r');
        $pdf->text($R - 6, $y + 13, $sv['with'] ? 'společně' : rzu_kc($line['adv'] ?? 0), 9, false, 'r', $sv['with'] ? $grey : '#1f2933');
        $y += $h;
    }
    $room(90);
    $pdf->line($L, $y, $R, $y, $brand, 1);
    $pdf->text($L + 6, $y + 14, 'Celkem', 9.5, true);
    $pdf->text(470, $y + 14, rzu_kc($row['cost']), 9.5, true, 'r');
    $pdf->text($R - 6, $y + 14, rzu_kc($row['adv']), 9.5, true, 'r');
    $y += 22;
    if ($row['rounding']) {
        $pdf->text($L + 6, $y + 8, 'Zaokrouhlení výsledku na celé koruny', 8.5, false, 'l', $grey);
        $pdf->text($R - 6, $y + 8, rzu_kc($row['rounding']), 8.5, false, 'r', $grey);
        $y += 14;
    }
    $y += 8;
    $over = $row['result'] >= 0;
    $pdf->rect($L, $y, $R - $L, 40, $over ? '#e6f2ed' : '#fdeeea');
    $pdf->text($L + 12, $y + 25, $row['result'] === 0 ? 'Vyrovnáno, nic se nedoplácí' : ($over ? 'Přeplatek, který Vám společenství vrátí' : 'Nedoplatek k úhradě'), 11.5, true);
    $pdf->text($R - 12, $y + 26, rzu_kc(abs($row['result']), 0) . "\u{a0}Kč", 16, true, 'r', $over ? $brand : '#a63a21');
    $y += 58;

    $h2 = function (string $t) use (&$y, $pdf, $room, $L): void {
        $room(40);
        $pdf->text($L, $y, $t, 10.5, true);
        $y += 15;
    };
    $para = function (string $t, bool $bullet = false) use (&$y, $pdf, $room, $L, $R): void {
        foreach (PdfDoc::wrap($t, $R - $L - ($bullet ? 10 : 0), 8.5) as $i => $l) {
            $room(12);
            if ($bullet && $i === 0) {
                $pdf->text($L, $y, '•', 8.5);
            }
            $pdf->text($L + ($bullet ? 10 : 0), $y, $l, 8.5);
            $y += 11.5;
        }
        $y += 2;
    };
    $h2('Jak se náklady rozdělily');
    foreach ($c['services'] as $sid => $sv) {
        if (!isset($row['lines'][$sid]) || !isset($r['services'][$sid])) {
            continue;
        }
        $i = $r['services'][$sid];
        $line = $row['lines'][$sid];
        $t = $sv['name'] . ': ' . rzu_method_text($sv) . '.';
        if ($i['base_sum']) {
            $t .= ' Základní složka domu ' . rzu_kc($i['base_sum']) . ' Kč, spotřební ' . rzu_kc($i['total'] - $i['base_sum']) . ' Kč. Vaše základní složka ' . rzu_kc($line['base']) . ' Kč, spotřební '
                . rzu_kc($line['cost'] - $line['base']) . ' Kč.';
        } elseif ($i['unit'] !== '' && $i['units_sum'] > 0 && $sv['method'] !== 'podil' && !array_filter($r['rows'], fn($x) => !empty($x['lines'][$sid]['nr']))) {
            $t .= ' Vychází ' . rzu_kc((int) round($i['total'] / $i['units_sum'])) . ' Kč na 1 ' . ['m²' => 'm²', 'm³' => 'm³', 'osob' => 'osobu', 'jednotek' => 'jednotku'][$i['unit']] . '.';
        }
        if ($line['limit'] !== '') {
            $t .= ' Náklad Vaší jednotky je upravený na ' . ($line['limit'] === 'min' ? 'dolní hranici 70 %' : 'horní hranici 200 %') . ' průměru domu.';
        }
        if ($line['nr']) {
            $t .= ' Vaše jednotka nemá odečet, spotřební složka je proto trojnásobek průměru ostatních na 1 m² (příloha č. 2 vyhlášky).';
        }
        $para($t, true);
    }
    $det = [];
    if (($u['area'] ?? null) !== null) {
        $det[] = 'podlahová plocha ' . rzu_qty($u['area']) . ' m²';
    }
    if (($u['heat'] ?? null) !== null) {
        $det[] = 'započitatelná plocha pro teplo ' . rzu_qty($u['heat']) . ' m²';
    }
    if (($u['persons'] ?? null) !== null && in_array('osoby', array_column($c['services'], 'method'), true)) {
        $det[] = 'počet osob ' . rzu_qty($u['persons']);
    }
    if ($det) {
        $para('Údaje Vaší jednotky: ' . implode(', ', $det) . '.');
    }
    foreach (['gj_teplo' => ['teplo', 'vytápění'], 'gj_tv' => ['tv_ohrev', 'ohřev vody']] as $k => [$m, $label]) {
        $gj = $c['house'][$k] ?? null;
        $cost = array_sum(array_map(fn($sid) => $c['services'][$sid]['method'] === $m || ($m === 'teplo' && preg_match('/^teplo/iu', $c['services'][$sid]['name'])) ? $r['services'][$sid]['total'] : 0, array_keys($r['services'])));
        if ($gj && $cost) {
            $para('Spotřeba tepla domu na ' . $label . ' ' . rzu_qty($gj) . ' GJ, cena ' . rzu_kc((int) round($cost / $gj)) . ' Kč za 1 GJ.');
        }
    }
    if (trim($c['note']) !== '') {
        $y += 6;
        $h2('Sdělení výboru');
        $para(trim($c['note']));
    }
    $y += 6;
    $h2('Lhůty');
    $para('Doložení nákladů a způsobu rozúčtování můžete písemně žádat do 30 dnů od doručení. Námitky podejte do 30 dnů od doručení vyúčtování nebo od doložení podkladů, nejlépe na webu domu v části Moje vyúčtování.');
    $para('Přeplatek i nedoplatek se vyrovná nejpozději do 4 měsíců od doručení (§ 7 a § 8 zákona č. 67/2013 Sb.).');
    $n = $pdf->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $pdf->text($L, PdfDoc::H - 30, $house . ' · ' . unit_name($un), 7.5, false, 'l', $grey, $i);
        $pdf->text($R, PdfDoc::H - 30, 'Strana ' . ($i + 1) . ' z ' . $n, 7.5, false, 'r', $grey, $i);
    }
    return $pdf->output();
}

/** Vytvoří PDF všech jednotek a přidá je k vyúčtování; dříve vytvořená (nedoručená) nahradí. Vrací počet, nebo chybu. */
function rzu_generate(int $sid): int|string
{
    $s = modf_settlement($sid);
    $c = rzu_get($sid);
    if (!$s || !$c) {
        return 'Výpočet neexistuje.';
    }
    if ($s['published_at'] !== '') {
        return 'Vyúčtování už je zveřejněné, výpočet v něm nejde měnit.';
    }
    $units = array_column(all_units(), null, 'id');
    $r = rzu_compute($c, $units);
    if ($r['errors']) {
        return $r['errors'][0][0];
    }
    $files = [];
    foreach ($units as $id => $un) {
        if (!$r['rows'][$id]['lines']) {
            continue;
        }
        $name = 'vyuctovani_' . preg_replace('/[^\p{L}\p{N}]+/u', '-', trim(unit_name($un), '/ ')) . '.pdf';
        $f = store_file_data($name, rzu_unit_pdf($s, $c, $r, $un, array_column(modf_unit_owners($id), 'name')));
        if (is_string($f)) {
            foreach ($files as $x) {
                @unlink(UPLOAD_DIR . '/' . $x[0]);
            }
            return $f;
        }
        $files[$id] = $f;
    }
    if (!$files) {
        return 'Žádná jednotka nemá co vyúčtovat.';
    }
    rzu_files_remove($sid, $c);
    $c['items'] = [];
    foreach ($files as $id => $f) {
        $c['items'][] = (int) modf_settlement_add_file($sid, $f, $id)['id'];
    }
    rzu_save($sid, $c, date('Y-m-d H:i:s'));
    return count($files);
}
/** Odebere PDF vytvořená výpočtem, dokud nejsou doručená (ručně nahrané soubory nechá). */
function rzu_files_remove(int $sid, array $c): void
{
    foreach ($c['items'] ?? [] as $itemId) {
        $it = modf_item((int) $itemId);
        if ($it && (int) $it['settlement_id'] === $sid) {
            modf_item_delete((int) $itemId);
        }
    }
}
/** Uloží změnu podkladů: hotová PDF už neplatí, proto se odeberou. */
function rzu_update(int $sid, array $c): void
{
    rzu_files_remove($sid, $c);
    unset($c['items']);
    rzu_save($sid, $c);
}
