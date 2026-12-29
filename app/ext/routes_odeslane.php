<?php
declare(strict_types=1);

// Odeslané e-maily a SMS (app/ext/odeslane_lib.php) – přehled pro výbor.

$route('GET', '/admin/odeslane', function () {
    require_admin();
    $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
    $days = sentlog_days($_GET['dni'] ?? null);
    render('ext/odeslane/list', ['title' => 'Odeslané e-maily a SMS', 'rows' => sentlog_list($q, $days), 'q' => $q, 'days' => $days]);
});
