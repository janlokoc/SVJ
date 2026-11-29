<?php
declare(strict_types=1);

// Rozpoznání havárie u závad (app/ext/havarie_lib.php): správce mění prioritu a přiřazuje navrženého dodavatele.

$route('POST', '/admin/zavady/(\d+)/priorita', function (int $id) {
    $me = require_admin();
    ticket_ready();
    $t = one('SELECT * FROM tickets WHERE id = ?', [$id]) ?? not_found();
    switch (post('do')) {
        case 'urgent':
            havarie_set($id, true, $me);
            flash('Hlášení je označené jako naléhavé.');
            break;
        case 'normal':
            havarie_set($id, false, $me);
            flash('Hlášení má běžnou prioritu.');
            break;
        case 'supplier':
            $sid = (int) post('supplier_id');
            $s = one('SELECT id, name FROM suppliers WHERE id = ?', [$sid]) ?? not_found();
            if ((int) $t['supplier_id'] !== $sid) {
                q("UPDATE tickets SET supplier_id = ?, updated_at = datetime('now','localtime') WHERE id = ?", [$sid, $id]);
                ticket_log_add($id, 'supplier', $s['name'], $me);
            }
            flash('Dodavatel je přiřazený k hlášení.');
            break;
        default:
            not_found();
    }
    redirect('/admin/zavady#z' . $id);
});
