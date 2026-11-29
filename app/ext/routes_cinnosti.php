<?php
declare(strict_types=1);

// Blok C: opakované činnosti s potvrzením přes QR kód (funkce app/ext/cinnosti_lib.php).
// /admin/cinnosti… hlídá edice ('cinnosti'); veřejná stránka /hotovo/{token} kontroluje edici sama.

$route('GET', '/admin/cinnosti', function () {
    require_admin();
    $tasks = cin_tasks();
    $today = date('Y-m-d');
    $grid = [];
    foreach ($tasks as $t) {
        // Posledních šest termínů (nejnovější vpravo) a další termín.
        $span = $t['freq'] === 'monthly' ? 200 : ($t['freq'] === 'biweekly' ? 90 : 45);
        $grid[$t['id']] = array_reverse(array_slice(cin_history($t, date('Y-m-d', strtotime("-$span days")), $today), 0, 6));
    }
    render('ext/cinnosti/admin', ['title' => 'Práce dodavatelů s potvrzením QR', 'tasks' => $tasks, 'grid' => $grid,
        'suppliers' => all('SELECT id, name, field FROM suppliers ORDER BY name'), 'pins' => cin_pin_suppliers()]);
});
$route('POST', '/admin/cinnosti/pin', function () {
    require_admin();
    $err = cin_pin_set((int) post('supplier_id'), post('pin'));
    if ($err === null) {
        audit('Práce dodavatelů: nastaven PIN firmy', (string) val('SELECT name FROM suppliers WHERE id = ?', [(int) post('supplier_id')]));
    }
    flash($err ?? 'PIN firmy je uložený. Sdělte ho firmě – web ho už nikde neukáže.', $err ? 'error' : 'ok');
    redirect('/admin/cinnosti#piny');
});

$cinForm = function (int $id = 0) {
    require_admin();
    $t = $id ? (cin_task($id) ?? not_found()) : ['id' => 0, 'title' => '', 'place' => '', 'supplier_id' => 0, 'freq' => 'weekly', 'day' => 5, 'start_date' => date('Y-m-d'),
        'active' => 1, 'public_last' => 1, 'note' => ''];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        [$d, $errors] = cin_input($_POST);
        if (!$errors) {
            $id = cin_save($d, $id);
            flash('Činnost je uložená.' . (isset(cin_pin_suppliers()[$d['supplier_id']]) ? '' : ' Nezapomeňte firmě nastavit PIN.'));
            redirect('/admin/cinnosti/' . $id);
        }
        $t = array_merge($t, $d);
        http_response_code(422);
    }
    $history = $id ? cin_history($t, date('Y-m-d', strtotime('-120 days')), date('Y-m-d', strtotime('+14 days'))) : [];
    render('ext/cinnosti/form', ['title' => $id ? $t['title'] : 'Nová činnost', 't' => $t, 'errors' => $errors, 'history' => $history,
        'suppliers' => array_column(all('SELECT id, name FROM suppliers ORDER BY name'), 'name', 'id'), 'pins' => cin_pin_suppliers()]);
};
$route('GET', '/admin/cinnosti/nova', $cinForm);
$route('POST', '/admin/cinnosti/nova', $cinForm);
$route('GET', '/admin/cinnosti/(\d+)', $cinForm);
$route('POST', '/admin/cinnosti/(\d+)', $cinForm);
$route('POST', '/admin/cinnosti/(\d+)/smazat', function (int $id) {
    require_admin();
    cin_task($id) ?? not_found();
    cin_delete($id);
    flash('Činnost i její potvrzení jsou smazané.');
    redirect('/admin/cinnosti');
});
$route('POST', '/admin/cinnosti/(\d+)/nova-adresa', function (int $id) {
    require_admin();
    cin_task($id) ?? not_found();
    cin_token_renew($id);
    audit('Práce dodavatelů: nový QR kód', (string) $id);
    flash('QR kód je nový – vytiskněte list znovu a vyměňte ho na místě. Starý kód už nefunguje.');
    redirect('/admin/cinnosti/' . $id);
});
// A5 list s QR kódem k vytištění.
$route('GET', '/admin/cinnosti/(\d+)/tisk', function (int $id) {
    require_admin();
    $t = cin_task($id) ?? not_found();
    $GLOBALS['LAYOUT'] = 'layout_bare';
    $link = absolute_url('/hotovo/' . $t['token']);
    render('ext/cinnosti/print', ['title' => 'QR list – ' . $t['title'], 't' => $t, 'link' => $link, 'qr' => qr_svg($link, 'QR kód pro potvrzení: ' . $t['title'])]);
});
// Fotka k potvrzení – jen pro správce a kontrolní komisi.
$route('GET', '/admin/cinnosti/foto/(\d+)', function (int $cid) {
    require_admin();
    cin_ready();
    $c = one('SELECT photo FROM cin_confirms WHERE id = ?', [$cid]);
    $name = (string) ($c['photo'] ?? '');
    $path = preg_match('/^[a-f0-9]{32}\.jpg$/', $name) ? cin_photo_dir() . '/' . $name : '';
    if ($path === '' || !is_file($path)) {
        not_found();
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
});

// ---------- Stránka z QR kódu: bez přihlášení, jen PIN firmy ----------

$cinPublic = function (string $token) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    $t = function_exists('plan_has') && !plan_has('cinnosti') ? null : cin_task_by_token($token);
    if (!$t) {
        not_found();
    }
    $GLOBALS['LAYOUT'] = 'layout_bare';
    $result = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        $photo = null;
        $f = $_FILES['photo'] ?? null;
        if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || (int) $f['size'] > CIN_PHOTO_BYTES) {
                $result = ['ok' => false, 'error' => 'Fotku se nepodařilo nahrát (možná je příliš velká). Zkuste to bez fotky.'];
            } else {
                $photo = $f['tmp_name'];
            }
        }
        $result ??= cin_confirm($t, preg_replace('/\D/', '', post('pin')), post('note'), $photo);
        if (!$result['ok']) {
            http_response_code(!empty($result['blocked']) ? 429 : 422);
        }
    }
    render('ext/cinnosti/confirm', ['title' => 'Potvrzení: ' . $t['title'], 't' => $t, 'result' => $result, 'note' => $result && !$result['ok'] ? post('note') : '']);
};
$route('GET', '/hotovo/([a-f0-9]{40})', $cinPublic);
$route('POST', '/hotovo/([a-f0-9]{40})', $cinPublic);

// ---------- Pro obyvatele: kdy se naposledy uklízelo ----------

$route('GET', '/uklid', function () {
    require_login();
    if (!cin_public_visible()) {
        not_found();
    }
    $rows = [];
    foreach (cin_tasks(true) as $t) {
        if ((int) $t['public_last']) {
            $rows[] = ['t' => $t, 'last' => cin_last_confirm((int) $t['id']), 'next' => cin_next_due($t)];
        }
    }
    render('ext/cinnosti/residents', ['title' => 'Práce v domě', 'rows' => $rows]);
});
