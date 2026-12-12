<?php
declare(strict_types=1);

// Konzole provozovatele: Přehled – co čeká na Vás, služba v číslech, provoz (app/views/platform/overview.php).

if ($PATH === '/prehled' && $METHOD === 'GET') {
    render('platform/overview', ['title' => 'Přehled'] + console_overview());
    exit;
}
