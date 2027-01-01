<?php
declare(strict_types=1);

// Sdílení elektřiny ze střechy (app/ext/sdileni_lib.php). Edici hlídá adresa /admin/odecty/sdileni (klíč 'sdileni').

$route('GET', '/admin/odecty/sdileni', function () {
    require_admin();
    $months = sdi_months();
    $ym = (string) ($_GET['mesic'] ?? '');
    $ym = isset($months[$ym]) ? $ym : (string) array_key_first($months);
    render('ext/sdileni/admin', ['title' => 'Sdílení elektřiny', 'months' => $months, 'ym' => $ym, 'rows' => $ym !== '' ? sdi_by_unit($ym) : [],
        'eans' => sdi_eans(), 'units' => unit_options()]);
});
$route('POST', '/admin/odecty/sdileni', function () {
    require_admin();
    $f = $_FILES['soubor'] ?? null;
    if (!is_array($f) || !is_string($f['tmp_name'] ?? null) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > SDI_MAX_BYTES) {
        flash(is_array($f) && in_array($f['error'] ?? null, [UPLOAD_ERR_NO_FILE, null], true) ? 'Vyberte soubor CSV z portálu EDC.' : 'Soubor se nepodařilo nahrát, nejspíš je moc velký. Stáhněte v portálu kratší období, třeba jeden měsíc.', 'error');
        redirect('/admin/odecty/sdileni');
    }
    $p = sdi_parse($f['tmp_name'], array_column(sdi_eans(), 'kind', 'ean'));
    if (is_string($p)) {
        flash($p, 'error');
        redirect('/admin/odecty/sdileni');
    }
    $r = sdi_save($p);
    audit('Nahrání dat o sdílení elektřiny', cz_date($p['from']) . ' až ' . cz_date($p['to']));
    $label = fn(array $x) => implode(', ', array_map('month_label', $x));
    $all = sdi_months();
    $hidden = array_filter($r['months'], fn($m) => !$all[$m]['visible']);
    flash(implode(' ', array_filter([   // web ukazuje jednu hlášku, proto je všechno v jedné
        $r['months'] ? 'Uloženo: ' . $label($r['months']) . '.' : '',
        $hidden ? 'Obyvatelům zatím neukazujeme: ' . $label($hidden) . '. Součty nesedí, zkontrolujte je v tabulce.' : '',
        $r['kept'] ? 'Úplnější data už na webu byla a zůstala: ' . $label($r['kept']) . '.' : '',
        $r['new'] ? 'Teď přiřaďte odběrná místa k bytům.' : '',
    ])), $hidden ? 'error' : 'ok');
    redirect('/admin/odecty/sdileni' . ($r['new'] ? '#mista' : ''));
});
$route('POST', '/admin/odecty/sdileni/mista', function () {
    require_admin();
    $err = sdi_settings_save(is_array($_POST['unit'] ?? null) ? $_POST['unit'] : [], post('price'));
    $err === null && audit('Sdílení elektřiny: byty a úspora', 'úspora na kWh: ' . str_replace('.', ',', (string) sdi_price()) . ' Kč');
    flash($err ?? 'Uloženo.', $err ? 'error' : 'ok');
    redirect('/admin/odecty/sdileni' . ($err ? '#mista' : ''));
});
$route('POST', '/admin/odecty/sdileni/mesic', function () {
    require_admin();
    $ym = post('mesic');
    isset(sdi_months()[$ym]) || not_found();
    if (post('action') === 'delete') {
        q('DELETE FROM sdi_months WHERE ym = ?', [$ym]);
        q('DELETE FROM sdi_ok WHERE ym = ?', [$ym]);
        q('DELETE FROM sdi_eans WHERE unit_id = ? AND ean NOT IN (SELECT ean FROM sdi_months)', [SDI_NO_UNIT]);
        audit('Smazání dat o sdílení elektřiny', month_label($ym));
        flash('Smazáno: ' . month_label($ym) . '.');
    } else {
        q('DELETE FROM sdi_ok WHERE ym = ?', [$ym]);
        q('INSERT INTO sdi_ok (ym, confirmed_at) VALUES (?,?)', [$ym, date('Y-m-d H:i:s')]);
        audit('Potvrzení dat o sdílení elektřiny', month_label($ym));
        flash('Obyvatelé teď vidí i ' . month_label($ym) . '.');
    }
    redirect('/admin/odecty/sdileni');
});
