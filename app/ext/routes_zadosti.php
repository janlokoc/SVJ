<?php
declare(strict_types=1);

// Žádosti a formuláře (app/ext/zadosti_lib.php): obyvatel podá a vidí stav, výbor schválí / vrátí.

$zadostGuard = function (): array {
    $u = require_login();
    if (!zadost_enabled()) {
        not_found();
    }
    zadost_ready();
    return $u;
};

$route('GET', '/zadosti', function () use ($zadostGuard) {
    $u = $zadostGuard();
    render('ext/zadosti/list', ['title' => 'Žádosti', 'types' => zadost_types_for($u), 'rows' => zadost_mine($u), 'units' => zadost_my_units($u)]);
});

$zadostForm = function (string $type) use ($zadostGuard) {
    $u = $zadostGuard();
    $types = zadost_types_for($u);
    if (!isset($types[$type])) {
        not_found();
    }
    $error = '';
    if ($GLOBALS['METHOD'] === 'POST') {
        $files = unitcase_store_files($_FILES['files'] ?? []);
        if (is_string($files)) {
            $error = $files . ' Nic nebylo odesláno.';
        } else {
            $r = zadost_create($u, $type, (int) post('unit_id'), $_POST, $files);
            if (is_int($r)) {
                flash('Žádost je odeslaná. Výbor dostal upozornění; o vyřízení Vám přijde e-mail.');
                redirect('/zadosti/' . $r);
            }
            foreach ($files as $f) {
                @unlink(UPLOAD_DIR . '/' . $f[0]);
            }
            $error = $r;
        }
        http_response_code(422);
    }
    render('ext/zadosti/form', ['title' => ZADOST_TYPES[$type][0], 'type' => $type, 'fields' => zadost_fields($type), 'units' => zadost_my_units($u), 'error' => $error]);
};
$route('GET', '/zadosti/nova/([a-z-]+)', $zadostForm);
$route('POST', '/zadosti/nova/([a-z-]+)', $zadostForm);

$route('GET', '/zadosti/(\d+)', function (int $id) use ($zadostGuard) {
    $u = $zadostGuard();
    $z = zadost_get($id);
    if (!$z || (int) $z['user_id'] !== (int) $u['id']) {
        not_found();
    }
    render('ext/zadosti/show', ['title' => zadost_title($z), 'z' => $z, 'files' => zadost_files($id)]);
});

// Příloha: autor žádosti a správci webu.
$route('GET', '/zadosti/priloha/(\d+)', function (int $fileId) use ($zadostGuard) {
    $u = $zadostGuard();
    $f = one('SELECT f.*, z.user_id FROM zadost_files f JOIN zadosti z ON z.id = f.zadost_id WHERE f.id = ?', [$fileId]);
    $path = $f ? UPLOAD_DIR . '/' . basename($f['filename']) : '';
    if (!$f || ((int) $f['user_id'] !== (int) $u['id'] && ($u['role'] ?? '') !== 'admin') || !is_file($path)) {
        not_found();
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $inline = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');   // náhled v prohlížeči souborů (assets/app.js)
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($inline[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . (isset($inline[$ext]) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($f['original_name'] ?: 'priloha.' . $ext));
    header('Content-Length: ' . filesize($path));
    file_cache(false);
    readfile($path);
});

// ---------- Výbor ----------

$route('GET', '/admin/zadosti', function () {
    require_admin();
    $f = in_array($_GET['f'] ?? '', ['vyrizene', 'vse'], true) ? $_GET['f'] : 'cekaji';
    render('ext/zadosti/admin', ['title' => 'Žádosti obyvatel', 'rows' => zadost_admin_list($f), 'f' => $f, 'pending' => zadost_pending(), 'enabled' => zadost_enabled(), 'none' => !zadost_admin_list('vse')]);
});
$route('GET', '/admin/zadosti/(\d+)', function (int $id) {
    require_admin();
    $z = zadost_get($id) ?? not_found();
    render('ext/zadosti/admin_show', ['title' => zadost_title($z), 'z' => $z, 'files' => zadost_files($id), 'current' => zadost_current($z)]);
});
$route('POST', '/admin/zadosti/(\d+)', function (int $id) {
    $admin = require_admin();
    $action = post('action');
    if ($action === 'return' && trim(post('note')) === '') {
        flash('Napište obyvateli, proč žádost vracíte a co má upravit.', 'error');
        redirect('/admin/zadosti/' . $id);
    }
    if (!zadost_decide($id, $action, post('note'), $admin)) {
        flash('Žádost už je vyřízená.', 'info');
        redirect('/admin/zadosti/' . $id);
    }
    $z = zadost_get($id);
    flash($action === 'return' ? 'Žádost je vrácená, obyvatel dostal e-mail.' : ($z['applied'] !== '' ? 'Schváleno a zapsáno do evidence: ' . $z['applied'] . '.' : 'Vyřízeno, obyvatel dostal e-mail.'));
    redirect('/admin/zadosti');
});
