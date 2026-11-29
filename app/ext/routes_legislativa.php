<?php
declare(strict_types=1);

// Blok J: legislativní novinky od provozovatele služby v administraci domu (funkce app/ext/legislativa_lib.php).

$route('GET', '/admin/novinky-legislativa', function () {
    require_admin();
    if (!law_on()) {
        not_found();
    }
    render('ext/legislativa/admin', ['title' => 'Legislativní novinky', 'rows' => law_for_house()]);
});

$route('POST', '/admin/novinky-legislativa', function () {
    $me = require_admin();
    if (!law_on()) {
        not_found();
    }
    $id = (int) post('id');
    $state = post('state');
    if (law_mark($id, $state, (int) $me['id'])) {
        audit('Legislativní novinka: ' . ($state === '' ? 'vráceno mezi nevyřízené' : LAW_HOUSE_STATES[$state]), '#' . $id);
        flash($state === '' ? 'Novinka je znovu mezi nevyřízenými.' : 'Označeno: ' . LAW_HOUSE_STATES[$state] . '.');
    }
    redirect('/admin/novinky-legislativa' . ($state === '' ? '#n' . $id : ''));
});
