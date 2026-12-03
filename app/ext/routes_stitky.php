<?php
declare(strict_types=1);

// Štítky na zvonky a schránky (app/ext/stitky_lib.php): šablony, ruční texty, tisk a CSS tisku.

$route('GET', '/admin/jednotky/stitky', function () {
    require_admin();
    $list = stitky_templates();
    redirect($list ? '/admin/jednotky/stitky/' . array_key_first($list) : '/admin/jednotky/stitky/nova');
});

$stitkyForm = function (int $id = 0) {
    require_admin();
    $templates = stitky_templates();
    if ($id && !isset($templates[$id])) {
        not_found();
    }
    $t = $id ? $templates[$id] : ['id' => 0] + STITKY_DEFAULT;
    if (!$id && $templates) {
        $t['name'] = 'Poštovní schránky';
    }
    $error = '';
    if ($GLOBALS['METHOD'] === 'POST') {
        $in = $_POST;
        foreach (['bold', 'all', 'family', 'number', 'tenant', 'marks'] as $k) {
            $in[$k] = isset($_POST[$k]) ? '1' : '0';   // nezaškrtnuté políčko se neposílá
        }
        $r = stitky_save($id, $in);
        if (is_int($r)) {
            $shown = array_map('intval', (array) ($_POST['units'] ?? []));
            stitky_overrides_save($shown, (array) ($_POST['text'] ?? []), (array) ($_POST['skip'] ?? []));
            flash('Šablona „' . stitky_template($r)['name'] . '“ je uložená.');
            redirect('/admin/jednotky/stitky/' . $r . (post('go') === 'tisk' ? '/tisk' : ''));
        }
        $error = $r;
        $t = ['id' => $id] + stitky_normalize($in);
        http_response_code(422);
    }
    if (!$id && !stitky_can_add() && !$error) {
        flash('Edice ' . EDITIONS[plan_edition()] . ' má jednu šablonu štítků – upravte stávající.', 'info');
        redirect('/admin/jednotky/stitky/' . array_key_first($templates));
    }
    render('ext/stitky/admin', ['title' => 'Štítky na zvonky a schránky', 't' => $t, 'templates' => $templates, 'labels' => stitky_labels($t),
        'warnings' => stitky_warnings($t), 'error' => $error, 'canAdd' => stitky_can_add()]);
};
$route('GET', '/admin/jednotky/stitky/nova', $stitkyForm);
$route('POST', '/admin/jednotky/stitky/nova', $stitkyForm);
$route('GET', '/admin/jednotky/stitky/(\d+)', $stitkyForm);
$route('POST', '/admin/jednotky/stitky/(\d+)', $stitkyForm);

$route('POST', '/admin/jednotky/stitky/(\d+)/smazat', function (int $id) {
    require_admin();
    $t = stitky_template($id) ?? not_found();
    stitky_delete($id);
    flash('Šablona „' . $t['name'] . '“ je smazaná.');
    redirect('/admin/jednotky/stitky');
});

$route('GET', '/admin/jednotky/stitky/(\d+)/tisk', function (int $id) {
    require_admin();
    $t = stitky_template($id) ?? not_found();
    // Každý vchod zvlášť (vlastní arch / PDF): ?vchod=… u šablony pro všechny vchody.
    $ents = $t['entrance'] === '*' ? entrances() : [];
    $vchod = isset($_GET['vchod']) && in_array((string) $_GET['vchod'], $ents, true) ? (string) $_GET['vchod'] : null;
    if ($vchod !== null) {
        $t['entrance'] = $vchod;
    }
    $labels = stitky_print_labels($t, stitky_labels($t));
    $GLOBALS['LAYOUT'] = 'layout_bare';
    $GLOBALS['HEAD_EXTRA'] = ($GLOBALS['HEAD_EXTRA'] ?? '') . '<link rel="stylesheet" href="' . e(url('/admin/jednotky/stitky/' . $id . '/styl.css?v=' . substr(md5(json_encode($t)), 0, 8))) . '">'
        . '<script src="' . e(asset('stitky.js')) . '" defer></script>';
    render('ext/stitky/print', ['title' => 'Tisk: ' . $t['name'] . ($vchod !== null ? ' – ' . trim(unit_prefix() . ' ' . $vchod) : ''), 't' => $t, 'ents' => count($ents) > 1 ? $ents : [], 'vchod' => $vchod, 'sheets' => stitky_sheets($t, $labels), 'count' => count($labels), 'marks' => count(stitky_marks($t))]);
});

$route('GET', '/admin/jednotky/stitky/(\d+)/styl\.css', function (int $id) {
    require_admin();
    $t = stitky_template($id) ?? not_found();
    header('Content-Type: text/css; charset=utf-8');
    header('Cache-Control: private, max-age=0');
    echo stitky_css($t);
    exit;
});

// Obyvatel: co má být na jeho zvonku a schránce (Můj účet).
$route('POST', '/muj-ucet/zvonek', function () {
    $u = require_login();
    if (support_mode() || !empty($_SESSION['partner'])) {
        not_found();
    }
    $err = stitky_pref_save((int) $u['id'], (int) post('unit_id'), post('choice'), post('text'));
    flash($err !== '' ? $err : 'Uloženo. Výbor podle toho připraví jmenovku na zvonek a schránku.', $err !== '' ? 'error' : 'ok');
    redirect('/muj-ucet#zvonek');
});

