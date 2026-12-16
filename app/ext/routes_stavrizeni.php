<?php
declare(strict_types=1);

// Stavební řízení (app/ext/stavrizeni_lib.php): evidence vyrozumění a hlídání lhůty pro námitky.

$route('GET', '/admin/stavebni-rizeni', function () {
    require_admin();
    render('ext/stavrizeni/page', ['title' => 'Stavební řízení', 'rows' => stav_list(), 'errors' => [], 'in' => [], 'today' => date('Y-m-d')]);
});
$route('POST', '/admin/stavebni-rizeni', function () {
    $u = require_admin();
    $id = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'status') {
        if (stav_set_status($id, (string) ($_POST['status'] ?? ''))) {
            audit('Stavební řízení: stav', '#' . $id . ' → ' . (string) $_POST['status']);
            flash('Stav uložen.');
        }
        redirect('/admin/stavebni-rizeni#r' . $id);
    }
    if ($action === 'delete') {
        stav_delete($id);
        audit('Stavební řízení: smazáno', '#' . $id);
        flash('Smazáno.');
        redirect('/admin/stavebni-rizeni');
    }
    $r = stav_save($_POST, (string) ($u['name'] ?? ''), $id);
    if (is_array($r)) {
        render('ext/stavrizeni/page', ['title' => 'Stavební řízení', 'rows' => stav_list(), 'errors' => $r, 'in' => $_POST, 'today' => date('Y-m-d')]);
        return;
    }
    audit($id ? 'Stavební řízení: upraveno' : 'Stavební řízení: zapsáno', '#' . $r);
    flash('Uloženo. Lhůtu pro námitky web hlídá v Co je potřeba.');
    redirect('/admin/stavebni-rizeni#r' . $r);
});
