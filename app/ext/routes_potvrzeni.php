<?php
declare(strict_types=1);

// Potvrzení o dluzích při prodeji jednotky (app/ext/potvrzeni_lib.php) – tisk pro výbor.

$route('GET', '/admin/jednotky/(\d+)/potvrzeni-dluhy', function (int $id) {
    require_admin();
    $c = debt_certificate($id) ?? not_found();
    audit('potvrzeni_dluhy', unit_name($c['unit']));
    render('ext/potvrzeni/print', ['title' => 'Potvrzení o dluzích – ' . unit_name($c['unit']), 'c' => $c]);
});
