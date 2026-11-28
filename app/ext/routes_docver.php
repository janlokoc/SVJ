<?php
declare(strict_types=1);

// Verze dokumentů (app/ext/docver_lib.php): nahrání nové verze, smazání starší, volba pro obyvatele, stažení starší verze.

$route('POST', '/admin/dokumenty/(\d+)/verze', function (int $id) {
    require_admin();
    $doc = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    if (($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        flash('Vyberte soubor s novou verzí.', 'error');
        redirect('/admin/dokumenty/' . $id . '#verze');
    }
    $up = store_upload($_FILES['file']);
    if (is_string($up)) {
        flash($up, 'error');
        redirect('/admin/dokumenty/' . $id . '#verze');
    }
    docver_add($id, $up, post('note'));
    audit('Nová verze dokumentu', $doc['title'] . ($doc['filename'] ? ' (předchozí verze je v historii)' : ''));
    flash('Nová verze je nahraná' . ($doc['filename'] ? ' – předchozí najdete v historii verzí.' : '.'));
    redirect('/admin/dokumenty/' . $id . '#verze');
});

$route('POST', '/admin/dokumenty/(\d+)/verze/(\d+)/smazat', function (int $id, int $vid) {
    require_admin();
    $doc = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    if (docver_delete($id, $vid)) {
        audit('Smazání starší verze dokumentu', $doc['title']);
        flash('Starší verze byla smazána.');
    }
    redirect('/admin/dokumenty/' . $id . '#verze');
});

$route('POST', '/admin/dokumenty/(\d+)/verze/obyvatele', function (int $id) {
    require_admin();
    one('SELECT id FROM documents WHERE id = ?', [$id]) ?? not_found();
    $on = post('show_old') === '1';
    docver_info_save($id, ['show_old' => $on ? 1 : 0]);
    flash($on ? 'Obyvatelé teď u dokumentu uvidí i starší verze.' : 'Starší verze teď vidí jen správci.');
    redirect('/admin/dokumenty/' . $id . '#verze');
});

// Historie verzí pro obyvatele (když ji správce u dokumentu povolil); správce ji má i v úpravě dokumentu.
$route('GET', '/dokumenty/(\d+)/verze', function (int $id) {
    require_login();
    $doc = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    if (!docver_can_see($doc)) {
        not_found();
    }
    render('ext/docver/history', ['title' => 'Verze: ' . $doc['title'], 'doc' => $doc, 'info' => docver_info($doc), 'versions' => docver_list($id)]);
});

$route('GET', '/soubor/(\d+)/verze/(\d+)', function (int $id, int $vid) {
    require_login();
    $doc = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    if (!docver_can_see($doc)) {
        not_found();
    }
    docver_ready();
    $v = one('SELECT * FROM doc_versions WHERE id = ? AND document_id = ?', [$vid, $id]) ?? not_found();
    $file = UPLOAD_DIR . '/' . basename((string) $v['filename']);
    if (!is_file($file)) {
        not_found();
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $inline = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $name = $v['original_name'] ?: $doc['title'] . '.' . $ext;
    header_remove('Content-Security-Policy');
    header('Content-Type: ' . ($inline[$ext] ?? 'application/octet-stream'));
    header('X-Frame-Options: SAMEORIGIN');
    header('Content-Disposition: ' . (isset($inline[$ext]) && !isset($_GET['stahnout']) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=3600');
    readfile($file);
    exit;
});
