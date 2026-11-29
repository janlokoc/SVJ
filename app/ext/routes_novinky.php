<?php
declare(strict_types=1);

// Administrace domu: Co je nového (change log služby); otevřením se novinky označí jako přečtené.

$route('GET', '/admin/novinky', function () {
    $u = require_admin();
    $unseen = novinky_unseen_for($u);
    novinky_mark_seen($u);
    render('ext/novinky/list', ['title' => 'Co je nového', 'rows' => changelog(), 'admin' => true, 'unseen' => $unseen]);
});
