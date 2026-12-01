<?php
declare(strict_types=1);

// Odeslané e-maily a SMS (app/ext/odeslane_lib.php) – přehled pro výbor.

$route('GET', '/admin/odeslane', function () {
    require_admin();
    $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
    $days = in_array((int) ($_GET['dni'] ?? 90), [30, 90, 365], true) ? (int) $_GET['dni'] : 90;
    render('ext/odeslane/list', ['title' => 'Odeslané e-maily a SMS', 'rows' => sentlog_list($q, $days), 'q' => $q, 'days' => $days]);
});
