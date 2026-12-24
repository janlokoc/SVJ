<?php
declare(strict_types=1);

// Brigády (app/ext/brigady_lib.php): správa u termínu a přihlášky obyvatel.

$route('GET', '/admin/brigady', function () {
    require_admin();
    render('ext/brigady/admin', ['title' => 'Brigády'] + brigade_lists());
});
/** Založení (id 0) i úprava: datum, místo, úkoly a poučení v jednom formuláři; termín v kalendáři domu vznikne sám. */
$brigadeForm = function (int $id = 0) {
    require_admin();
    $ev = $id ? (one('SELECT * FROM events WHERE id = ?', [$id]) ?? not_found()) : ['id' => 0, 'title' => 'Brigáda', 'event_date' => '', 'event_time' => '', 'place' => ''];
    $b = $id ? brigade($id) : null;
    $f = ['tasks' => implode("\n", $b['tasks'] ?? []), 'safety' => $b && (string) $b['safety'] !== '' ? (string) $b['safety'] : BRIGADE_SAFETY_DEFAULT];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        if ($id && post('remove') === '1') {
            brigade_remove($id);
            audit('brigade_removed', (string) $id);
            flash('Brigáda je zrušená i s přihláškami. Termín v kalendáři zůstal.');
            redirect('/admin/brigady');
        }
        $ev = array_merge($ev, ['title' => mb_substr(post('title'), 0, 200), 'event_date' => post('event_date'), 'event_time' => post('event_time'), 'place' => mb_substr(post('place'), 0, 200)]);
        $f = ['tasks' => post('tasks'), 'safety' => post('safety')];
        $errors = brigade_event_errors($ev);
        if (!$errors) {
            $id = brigade_event_save($ev);
            brigade_save($id, $f['tasks'], $f['safety']);
            audit('brigade_saved', (string) $id);
            flash($b ? 'Uloženo.' : 'Brigáda je založená. Obyvatelé ji najdou v Termínech a mohou se přihlásit.');
            redirect('/admin/brigady/' . $id);
        }
        http_response_code(422);
    }
    render('ext/brigady/edit', ['title' => $id ? 'Brigáda – ' . $ev['title'] : 'Nová brigáda', 'ev' => $ev, 'b' => $b, 'f' => $f, 'errors' => $errors,
        'signups' => $id ? brigade_signups($id) : [], 'print' => $id && isset($_GET['tisk'])]);
};
$route('GET', '/admin/brigady/nova', $brigadeForm);
$route('POST', '/admin/brigady/nova', $brigadeForm);
$route('GET', '/admin/brigady/(\d+)', $brigadeForm);
$route('POST', '/admin/brigady/(\d+)', $brigadeForm);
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
