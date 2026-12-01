<?php
declare(strict_types=1);

// Fotogalerie (app/ext/galerie_lib.php).

$route('GET', '/galerie', function () {
    render('ext/galerie/list', ['title' => 'Fotogalerie', 'albums' => array_filter(gallery_albums(), fn($a) => (int) $a['n'] > 0)]);
});
$route('GET', '/galerie/(\d+)', function (int $id) {
    gallery_ready();
    $a = one('SELECT * FROM gallery_albums WHERE id = ?', [$id]) ?? not_found();
    if (!gallery_can_see($a)) {
        user() ? not_found() : redirect('/prihlaseni');
    }
    render('ext/galerie/album', ['title' => $a['title'], 'a' => $a, 'photos' => all('SELECT * FROM gallery_photos WHERE album_id = ? ORDER BY id', [$id])]);
});
$route('GET', '/galerie/foto/(\d+)(-t)?', function (int $id, string $thumb = '') {
    gallery_ready();
    $p = one('SELECT p.*, a.visibility FROM gallery_photos p JOIN gallery_albums a ON a.id = p.album_id WHERE p.id = ?', [$id]) ?? not_found();
    if (!gallery_can_see($p)) {
        not_found();
    }
    $file = gallery_dir() . '/' . basename($p['file']) . ($thumb !== '' ? '-t' : '') . '.jpg';
    if (!is_file($file)) {
        not_found();
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: ' . ($p['visibility'] === 'public' ? 'public' : 'private') . ', max-age=86400');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
});
$route('GET', '/admin/galerie', function () {
    require_admin();
    render('ext/galerie/admin', ['title' => 'Fotogalerie', 'albums' => gallery_albums(true)]);
});
$route('POST', '/admin/galerie', function () {
    require_admin();
    if (trim(post('title')) === '') {
        flash('Vyplňte název alba.', 'error');
        redirect('/admin/galerie');
    }
    $id = gallery_album_save($_POST);
    redirect('/admin/galerie/' . $id);
});
$route('GET', '/admin/galerie/(\d+)', function (int $id) {
    require_admin();
    gallery_ready();
    $a = one('SELECT * FROM gallery_albums WHERE id = ?', [$id]) ?? not_found();
    render('ext/galerie/admin_album', ['title' => $a['title'], 'a' => $a, 'photos' => all('SELECT * FROM gallery_photos WHERE album_id = ? ORDER BY id', [$id])]);
});
$route('POST', '/admin/galerie/(\d+)', function (int $id) {
    require_admin();
    gallery_ready();
    one('SELECT id FROM gallery_albums WHERE id = ?', [$id]) ?? not_found();
    if (post('delete_album') === '1') {
        gallery_album_delete($id);
        flash('Album smazáno.');
        redirect('/admin/galerie');
    }
    if (($pid = (int) post('delete_photo')) > 0) {
        if (one('SELECT 1 FROM gallery_photos WHERE id = ? AND album_id = ?', [$pid, $id])) {
            gallery_photo_delete($pid);
        }
        redirect('/admin/galerie/' . $id);
    }
    if (post('title') !== '') {
        gallery_album_save($_POST, $id);
    }
    $errors = [];
    $n = 0;
    $files = $_FILES['photos'] ?? null;
    if ($files && is_array($files['tmp_name'] ?? null)) {
        foreach ($files['tmp_name'] as $i => $tmp) {
            if (($files['error'][$i] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                continue;
            }
            $err = gallery_photo_add($id, $tmp);
            $err ? $errors[] = basename((string) $files['name'][$i]) . ': ' . $err : $n++;
        }
    }
    flash(($n ? "Přidáno fotek: $n." : 'Uloženo.') . ($errors ? ' ' . implode(' ', array_slice($errors, 0, 3)) : ''), $errors && !$n ? 'error' : 'ok');
    redirect('/admin/galerie/' . $id);
});
