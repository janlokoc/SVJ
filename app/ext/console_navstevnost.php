<?php
declare(strict_types=1);

// Konzole provozovatele: návštěvnost veřejného webu služby po dnech, stránkách a zdrojích (app/ext/navstevnost_lib.php).

if ($PATH === '/navstevnost') {
    $days = isset(STATS_PERIODS[(int) ($_GET['dni'] ?? 30)]) ? (int) ($_GET['dni'] ?? 30) : 30;
    render('ext/navstevnost/console', ['title' => 'Statistiky: návštěvnost webu', 'days' => $days, 'v' => visits_summary($days), 'f' => visits_funnel($days), 'h' => house_visits_summary($days)]);
    exit;
}
