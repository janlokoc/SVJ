<?php
declare(strict_types=1);

// Opakované termíny (app/ext/opakovani_lib.php).

$route('POST', '/admin/terminy/(\d+)/opakovat', function (int $id) {
    require_admin();
    one('SELECT id FROM events WHERE id = ?', [$id]) ?? not_found();
    if (post('delete_future') === '1') {
        $n = event_series_delete_future($id);
        audit('event_series_deleted', "$id: $n");
        flash("Smazáno budoucích opakování: $n.");
        redirect('/admin/terminy/' . $id);
    }
    $until = post('until');
    $max = date('Y-m-d', strtotime('+2 years'));
    if ($until > $max) {
        $until = $max;
    }
    $n = event_repeat_create($id, post('freq'), $until);
    audit('event_repeated', "$id: $n");
    flash($n ? "Založeno opakování: $n termínů." : 'Nic nepřibylo – zkontrolujte, jak často a do kdy se má termín opakovat.', $n ? 'ok' : 'error');
    redirect('/admin/terminy/' . $id);
});
