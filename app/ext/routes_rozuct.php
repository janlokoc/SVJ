<?php
// Výpočet ročního vyúčtování služeb (Premium, klíč vyuctovani-vypocet). Logika: app/ext/rozuct_lib.php a rozuct_data_lib.php.

$rzuLoad = function (int $id): array {
    require_admin();
    $s = modf_settlement($id) ?? not_found();
    return [$s, rzu_get($id), array_column(all_units(), null, 'id')];
};
$rzuCsv = function (string $name, array $header, array $rows): never {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
    header('Cache-Control: private, no-store');
    echo acct_csv($header, $rows);
    exit;
};

$route('GET', '/admin/vyuctovani/(\d+)/vypocet', function (int $id) use ($rzuLoad) {
    [$s, $c, $units] = $rzuLoad($id);
    render('ext/rozuct/calc', ['title' => 'Výpočet vyúčtování', 's' => $s, 'c' => $c, 'units' => $units, 'r' => $c ? rzu_compute($c, $units) : null, 'prev' => rzu_previous($id),
        'invoices' => $c ? rzu_invoices($s, $c) : [], 'errors' => []]);
});
$route('POST', '/admin/vyuctovani/(\d+)/vypocet', function (int $id) use ($rzuLoad) {
    [$s, $c, $units] = $rzuLoad($id);
    $back = '/admin/vyuctovani/' . $id . '/vypocet';
    $say = function (string $msg, string $type = 'ok', string $hash = '') use ($back): never {
        flash($msg, $type);
        redirect($back . $hash);
    };
    if ($s['published_at'] !== '') {
        $say('Vyúčtování už je zveřejněné, výpočet v něm nejde měnit.', 'error');
    }
    if (post('action') === 'start') {
        if (!$c) {
            rzu_start($id);
            audit('Založení výpočtu vyúčtování', $s['title']);
        }
        redirect($back);
    }
    if (!$c) {
        not_found();
    }
    switch (post('action')) {
        case 'services':
            [$services, $errors] = rzu_services_validate((array) ($_POST['s'] ?? []), $c['services']);
            if ($errors) {
                http_response_code(422);
                $c['services'] = $services;
                render('ext/rozuct/calc', ['title' => 'Výpočet vyúčtování', 's' => $s, 'c' => $c, 'units' => $units, 'r' => rzu_compute($c, $units), 'prev' => rzu_previous($id), 'invoices' => rzu_invoices($s, $c), 'errors' => $errors]);
                return;
            }
            $c = rzu_services_set($c, $services);
            rzu_update($id, $c);
            $say('Služby jsou uložené.', 'ok', '#podklady');
        case 'house':
            foreach (['gj_teplo', 'gj_tv'] as $k) {
                $v = rzu_num(post($k));
                if ($v === false) {
                    $say('Spotřeba tepla není platné číslo.', 'error', '#sdeleni');
                }
                $c['house'][$k] = $v;
            }
            $c['note'] = mb_substr(post('note'), 0, 1500);
            rzu_update($id, $c);
            $say('Uloženo.', 'ok', '#sdeleni');
        case 'invoices':
            $sum = $old = [];
            foreach (rzu_invoices($s, $c) as $inv) {
                if ($was = (int) ($c['invoices'][(int) $inv['id']] ?? 0)) {
                    $old[$was] = ($old[$was] ?? 0) + (float) $inv['amount'];
                }
            }
            $c['invoices'] = [];
            $pick = (array) ($_POST['inv'] ?? []);
            foreach (rzu_invoices($s, $c) as $inv) {
                $sid = (int) ($pick[$inv['id']] ?? 0);
                $sid = isset($c['services'][$sid]) ? $sid : 0;
                $c['invoices'][(int) $inv['id']] = $sid;
                if ($sid) {
                    $sum[$sid] = ($sum[$sid] ?? 0) + (float) $inv['amount'];
                }
            }
            foreach ($sum as $sid => $v) {
                $c['services'][$sid]['cost'] = round(max(0, $v), 2);
            }
            foreach (array_diff_key($old, $sum) as $sid => $v) {   // všechny faktury služby se přesunuly jinam: její dřívější součet už neplatí
                if (isset($c['services'][$sid]) && abs($c['services'][$sid]['cost'] - $v) < 0.01) {
                    $c['services'][$sid]['cost'] = 0.0;
                }
            }
            rzu_update($id, $c);
            $say($sum ? 'Náklady jsou sečtené z faktur u služeb: ' . implode(', ', array_map(fn($x) => $c['services'][$x]['name'], array_keys($sum))) . '.' : 'Žádná faktura není přiřazená ke službě.', $sum ? 'ok' : 'error', '#sluzby');
        case 'readings':
            $n = 0;
            foreach (['sv', 'tv'] as $kind) {
                if (!isset(rzu_columns($c)['odecet-' . $kind])) {
                    continue;
                }
                foreach (array_intersect_key(rzu_water_from_readings($kind, $s['period_from'], $s['period_to']), rzu_column_units($c, 'odecet-' . $kind, $units)) as $uid => $v) {
                    rzu_cell_set($c, 'odecet-' . $kind, $uid, $v);
                    unset($c['units'][$uid]['nr'][$kind]);
                    $n++;
                }
            }
            if (!$n) {
                $say('Na webu nejsou odečty vody kolem začátku i konce období. Zapište je ručně nebo tabulkou.', 'error', '#podklady');
            }
            rzu_update($id, $c);
            $say('Doplnili jsme ' . $n . ' odečtů z webu. Chybějící jednotky zapište ručně.', 'ok', '#podklady');
        case 'table':
            $f = $_FILES['file'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 3_000_000) {
                $say('Vyberte vyplněnou tabulku (CSV nebo XLSX, nejvýše 3 MB).', 'error', '#podklady');
            }
            [$c, $n, $errors] = rzu_table_import($c, (string) file_get_contents($f['tmp_name']), $units);
            if ($n) {
                rzu_update($id, $c);
            }
            $say(($n ? 'Načteno ' . $n . ' hodnot. ' : 'Z tabulky se nic nenačetlo. ') . implode(' ', array_slice($errors, 0, 6)) . (count($errors) > 6 ? ' A další chyby (' . (count($errors) - 6) . ').' : ''), $errors ? 'error' : 'ok', '#podklady');
        case 'generate':
            $n = rzu_generate($id);
            if (is_string($n)) {
                $say($n, 'error', '#vysledek');
            }
            audit('Výpočet vyúčtování služeb', $s['title'] . ' · ' . $n . ' jednotek');
            flash('Hotovo, vyúčtování má ' . $n . ' jednotek. Projděte je a pak je zveřejněte.');
            redirect('/admin/vyuctovani/' . $id);
        case 'reset':
            rzu_files_remove($id, $c);
            rzu_delete($id);
            audit('Smazání výpočtu vyúčtování', $s['title']);
            $say('Výpočet je smazaný. Ručně nahrané soubory zůstaly.');
        default:
            not_found();
    }
});
$route('GET', '/admin/vyuctovani/(\d+)/vypocet/sloupec/([a-z0-9-]+)', function (int $id, string $key) use ($rzuLoad) {
    [$s, $c, $units] = $rzuLoad($id);
    $col = $c ? (rzu_columns($c)[$key] ?? null) : null;
    $col ?? not_found();
    render('ext/rozuct/column', ['title' => $col[0], 's' => $s, 'c' => $c, 'key' => $key, 'col' => $col, 'rows' => rzu_column_units($c, $key, $units), 'bad' => [], 'in' => null, 'months' => rzu_months($s)]);
});
$route('POST', '/admin/vyuctovani/(\d+)/vypocet/sloupec/([a-z0-9-]+)', function (int $id, string $key) use ($rzuLoad) {
    [$s, $c, $units] = $rzuLoad($id);
    $col = $c ? (rzu_columns($c)[$key] ?? null) : null;
    $col ?? not_found();
    if ($s['published_at'] !== '') {
        flash('Vyúčtování už je zveřejněné, výpočet v něm nejde měnit.', 'error');
        redirect('/admin/vyuctovani/' . $id . '/vypocet');
    }
    $rows = rzu_column_units($c, $key, $units);
    $in = (array) ($_POST['v'] ?? []);
    $nr = (array) ($_POST['nr'] ?? []);
    $kind = str_starts_with($key, 'odecet-') ? substr($key, 7) : '';
    $same = rzu_num(post('same'));
    $mult = str_starts_with($key, 'zaloha-') && post('monthly') === '1' ? rzu_months($s) : 1;
    $bad = $same === false ? [0] : [];
    foreach ($rows as $uid => $un) {
        $v = rzu_num($in[$uid] ?? '');
        if ($v === false) {
            $bad[] = $uid;
            continue;
        }
        $v ??= $same === false ? null : $same;
        $now = rzu_cell($c, $key, $uid);   // beze změny = už uložená částka za celé období, znovu se nenásobí
        rzu_cell_set($c, $key, $uid, $v === null ? null : ($now !== null && abs($now - $v) < 0.0001 ? $now : round($v * $mult, 4)));
        if ($kind !== '') {
            unset($c['units'][$uid]['nr'][$kind]);
            if (isset($nr[$uid]) && $kind !== 'sv') {
                $c['units'][$uid]['nr'][$kind] = 1;
            }
        }
    }
    if ($bad) {
        http_response_code(422);
        render('ext/rozuct/column', ['title' => $col[0], 's' => $s, 'c' => rzu_get($id), 'key' => $key, 'col' => $col, 'rows' => $rows, 'bad' => $bad, 'in' => $in, 'months' => rzu_months($s)]);
        return;
    }
    rzu_update($id, $c);
    $keys = array_keys(rzu_columns($c));
    $next = $keys[array_search($key, $keys, true) + 1] ?? '';
    flash('Uloženo: ' . $col[0] . '.');
    redirect('/admin/vyuctovani/' . $id . '/vypocet' . (post('next') === '1' && $next !== '' ? '/sloupec/' . $next : '#podklady'));
});
$route('GET', '/admin/vyuctovani/(\d+)/vypocet/tabulka\.csv', function (int $id) use ($rzuLoad, $rzuCsv) {
    [$s, $c, $units] = $rzuLoad($id);
    $c ?? not_found();
    $rzuCsv('podklady-vyuctovani-' . substr($s['period_to'], 0, 4) . '.csv', ...rzu_csv_rows($c, $units));
});
$route('GET', '/admin/vyuctovani/(\d+)/vypocet/vysledek\.csv', function (int $id) use ($rzuLoad, $rzuCsv) {
    [$s, $c, $units] = $rzuLoad($id);
    $c ?? not_found();
    $r = rzu_compute($c, $units);
    $num = fn(int $h) => number_format($h / 100, 2, ',', '');
    $rows = [];
    foreach ($units as $uid => $un) {
        $x = $r['rows'][$uid];
        $rows[] = [unit_name($un), ...array_map(fn($sid) => $num($x['lines'][$sid]['cost'] ?? 0), array_keys($c['services'])), $num($x['cost']), $num($x['adv']), $num($x['result']), rzu_next_advance($x['cost'], rzu_months($s))];
    }
    $rzuCsv('vysledek-vyuctovani-' . substr($s['period_to'], 0, 4) . '.csv', ['Jednotka', ...array_column($c['services'], 'name'), 'Náklad celkem', 'Zálohy celkem', 'Výsledek (přeplatek +, nedoplatek -)', 'Návrh měsíční zálohy'], $rows);
});
$route('GET', '/admin/vyuctovani/(\d+)/vypocet/nahled/(\d+)', function (int $id, int $uid) use ($rzuLoad) {
    [$s, $c, $units] = $rzuLoad($id);
    if (!$c || !isset($units[$uid])) {
        not_found();
    }
    $r = rzu_compute($c, $units);
    if ($r['errors']) {
        flash($r['errors'][0][0], 'error');
        redirect('/admin/vyuctovani/' . $id . '/vypocet#vysledek');
    }
    $pdf = rzu_unit_pdf($s, $c, $r, $units[$uid], array_column(modf_unit_owners($uid), 'name'));
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/pdf');
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode('nahled-' . str_replace('/', '-', unit_name($units[$uid])) . '.pdf'));
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
});
