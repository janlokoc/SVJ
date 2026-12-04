<?php
declare(strict_types=1);

// Konzole provozovatele: návštěvnost veřejného webu služby po dnech, stránkách a zdrojích (app/ext/navstevnost_lib.php).

if ($PATH === '/navstevnost') {
    $days = in_array((int) ($_GET['dni'] ?? 30), [7, 30, 90, 365], true) ? (int) $_GET['dni'] : 30;
    render('ext/navstevnost/console', ['title' => 'Návštěvnost webu', 'days' => $days, 'v' => visits_summary($days)]);
    exit;
}
