<?php
declare(strict_types=1);

// Revize domu pro vlastníky (app/ext/revizedomu_lib.php).

$route('GET', '/revize-domu', function () {
    require_login();
    if (!revdom_on()) {
        not_found();
    }
    render('ext/revizedomu/page', ['title' => 'Revize domu', 'rows' => revdom_rows()]);
});
