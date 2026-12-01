<?php
declare(strict_types=1);

// Brigády (app/ext/brigady_lib.php): správa u termínu a přihlášky obyvatel.

$route('GET', '/admin/brigady', function () {
    require_admin();
    brigade_ready();
    $events = all("SELECT e.*, (SELECT COUNT(*) FROM brigade_signups s WHERE s.event_id = e.id) AS n, (SELECT 1 FROM brigades b WHERE b.event_id = e.id) AS is_brigade
        FROM events e WHERE e.event_date >= ? ORDER BY e.event_date LIMIT 100", [date('Y-m-d', strtotime('-60 days'))]);
    render('ext/brigady/admin', ['title' => 'Brigády', 'events' => $events]);
});
$route('GET', '/admin/brigady/(\d+)', function (int $id) {
    require_admin();
    $ev = one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found();
    render('ext/brigady/edit', ['title' => 'Brigáda – ' . $ev['title'], 'ev' => $ev, 'b' => brigade($id), 'signups' => brigade_signups($id), 'print' => isset($_GET['tisk'])]);
});
$route('POST', '/admin/brigady/(\d+)', function (int $id) {
    require_admin();
    one('SELECT id FROM events WHERE id = ?', [$id]) ?? not_found();
    if (post('remove') === '1') {
        brigade_remove($id);
        flash('Brigáda u termínu zrušena.');
        redirect('/admin/brigady');
    }
    brigade_save($id, post('tasks'), post('safety'));
    audit('brigade_saved', (string) $id);
    flash('Uloženo. Obyvatelé se mohou přihlásit na stránce termínu.');
    redirect('/admin/brigady/' . $id);
});
$route('POST', '/terminy/(\d+)/brigada', function (int $id) {
    $u = require_login();
    if (post('cancel') === '1') {
        brigade_cancel($id, (int) $u['id']);
        flash('Přihláška na brigádu zrušena.');
    } else {
        $err = brigade_signup($id, (int) $u['id'], post('task'), post('safety') === '1');
        flash($err ?? 'Děkujeme, jste přihlášen(a) na brigádu.', $err ? 'error' : 'ok');
    }
    redirect('/terminy/' . $id . '#brigada');
});
