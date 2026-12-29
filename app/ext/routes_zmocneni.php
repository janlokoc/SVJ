<?php
declare(strict_types=1);

// Plné moci u hlasování (app/ext/zmocneni_lib.php): vlastník zmocněnce uvede a plnou moc doloží, výbor ji potvrdí.

// ---------- Vlastník: hlasování mimo zasedání ----------

$route('POST', '/hlasovani/(\d+)/zmocneni', function (int $id) {
    $u = require_login();
    $poll = one('SELECT * FROM polls WHERE id = ?', [$id]) ?? not_found();
    $unitId = (int) post('unit_id');
    $back = '/hlasovani/' . $id . '#zmocneni-' . $unitId;
    if ($u['kind'] !== 'owner' || !in_array($unitId, user_unit_ids((int) $u['id']), true)) {
        flash('Zmocnit někoho může jen vlastník za svou jednotku.', 'error');
        redirect('/hlasovani/' . $id);
    }
    if (!grant_poll_ok($poll) || poll_state($poll) !== 'open') {
        flash('Zmocněnce teď u tohoto hlasování uvést nejde.', 'error');
        redirect('/hlasovani/' . $id);
    }
    if (rollam_unit_votes($id, $unitId)) {
        flash('Za tuto jednotku už bylo odhlasováno.', 'error');
        redirect('/hlasovani/' . $id);
    }
    if (post('do') === 'cancel') {
        grant_revoke('poll', $id, $unitId, 'odvolal vlastník');
        flash('Plná moc je zrušená. Hlasovat můžete sami.');
        redirect($back);
    }
    if (post('do') === 'file') {
        $g = grant_get('poll', $id, $unitId) ?? not_found();
        $f = $_FILES['file'] ?? [];
        if (!in_array(strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            flash('Plnou moc nahrajte jako PDF nebo fotografii (JPG, PNG).', 'error');
            redirect($back);
        }
        $up = store_upload($f);
        if (is_string($up)) {
            flash($up, 'error');
            redirect($back);
        }
        grant_poll_file($id, $unitId, $up);
        $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
        audit('Plná moc nahrána', $poll['title'] . ' · ' . unit_name($unit));
        if ($g['file'] === '') {   // oprava téhož souboru už výbor znovu neobesílá
            grant_notify_board($poll, $unit, (string) $g['proxy_name']);
        }
        flash('Děkujeme, plná moc je nahraná. Až ji výbor potvrdí, bude moci zmocněnec hlasovat.');
        redirect($back);
    }
    if ($err = grant_poll_request($poll, $unitId, post('proxy_name'), (int) $u['id'])) {
        flash($err, 'error');
    } else {
        flash('Zmocněnec je zapsaný. Teď plnou moc vytiskněte, podepište a nahrajte.');
    }
    redirect($back);
});
$route('GET', '/hlasovani/(\d+)/plna-moc', function (int $id) {
    $u = require_login();
    $poll = one('SELECT * FROM polls WHERE id = ?', [$id]) ?? not_found();
    $unitId = (int) ($_GET['jednotka'] ?? 0);
    if (!grant_poll_ok($poll) || (!is_admin() && !in_array($unitId, my_unit_ids(), true)) || (poll_state($poll) === 'planned' && !is_admin())) {
        not_found();
    }
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]) ?? not_found();
    render('ext/zmocneni/poll_print', ['title' => 'Plná moc', 'poll' => $poll, 'unit' => $unit, 'owner' => grant_owner_label($unit) ?: $u['name'],
        'items' => all('SELECT * FROM poll_items WHERE poll_id = ? ORDER BY sort, id', [$id]), 'proxy' => (string) (grant_get('poll', $id, $unitId)['proxy_name'] ?? '')]);
});
$route('GET', '/hlasovani/(\d+)/plna-moc/soubor', function (int $id) {
    $u = require_login();
    $unitId = (int) ($_GET['jednotka'] ?? 0);
    if (!is_admin() && !in_array($unitId, my_unit_ids(), true) && !in_array($unitId, grant_unit_ids('poll', $id, (int) $u['id']), true)) {
        not_found();
    }
    $g = grant_get('poll', $id, $unitId) ?? not_found();
    $path = UPLOAD_DIR . '/' . $g['file'];
    if (!preg_match('/^[a-f0-9]{32}\.[a-z]+$/', (string) $g['file']) || !is_file($path)) {
        not_found();
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $inline = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    header_remove('Content-Security-Policy');
    header('X-Frame-Options: SAMEORIGIN');   // náhled v prohlížeči souborů (assets/app.js)
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($inline[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . (isset($inline[$ext]) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($g['file_name'] ?: 'plna-moc.' . $ext));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
});

// ---------- Výbor: kontrola a potvrzení ----------

$grantBoard = function (string $scope, int $id) {
    $admin = require_admin();
    $back = $scope === 'event' ? '/admin/terminy/' . $id . '/ucast#plne-moci' : '/admin/hlasovani/' . $id . '/vysledky#plne-moci';
    one('SELECT id FROM ' . ($scope === 'event' ? 'events' : 'polls') . ' WHERE id = ?', [$id]) ?? not_found();
    $unitId = (int) post('unit_id');
    if (post('do') === 'revoke') {
        if ($scope === 'poll' && rollam_unit_votes($id, $unitId)) {
            flash('Za tuto jednotku už bylo odhlasováno, plná moc zůstává doložená u hlasu.', 'error');
        } else {
            grant_revoke($scope, $id, $unitId, 'zrušil výbor') ? flash('Plná moc je zrušená, zmocněnec už ze svého účtu za jednotku hlasovat nemůže.') : flash('Plná moc už potvrzená není.', 'info');
        }
        redirect($back);
    }
    if (post('checked') !== '1') {
        flash('Potvrďte prosím, že jste podepsanou plnou moc viděli.', 'error');
        redirect($back);
    }
    $userId = (int) post('user_id');
    $err = grant_confirm($scope, $id, $unitId, $userId, post('proxy_name'), $admin);
    $err ? flash($err, 'error') : flash($userId ? 'Potvrzeno. Zmocněnec dostal e-mail a může za jednotku hlasovat ze svého účtu.' : 'Potvrzeno. Zmocněnec nemá účet, hlasuje na papírovém lístku.');
    redirect($back);
};
$route('POST', '/admin/terminy/(\d+)/plne-moci', fn(int $id) => $grantBoard('event', $id));
$route('POST', '/admin/hlasovani/(\d+)/plne-moci', fn(int $id) => $grantBoard('poll', $id));
