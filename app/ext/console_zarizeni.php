<?php
declare(strict_types=1);

// Konzole provozovatele: Co je potřeba zařídit (app/ext/zarizeni_lib.php).

if ($PATH === '/zarizeni' && $METHOD === 'GET') {
    render('ext/zarizeni/console', ['title' => 'Co je potřeba zařídit', 'items' => operator_todo()]);
    exit;
}
