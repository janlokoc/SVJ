<?php
declare(strict_types=1);

// Web služby: Novinky (change log) a stav pro nasazení (app/ext/novinky_lib.php).

if ($METHOD === 'GET' && $PATH === '/novinky') {
    render('ext/novinky/list', ['title' => 'Novinky', 'rows' => changelog(), 'admin' => false]);
    exit;
}
// Nasazení do produkce (GitHub Actions) se ptá, jestli neprobíhá online shromáždění. Odpověď je jen ano/ne, bez údajů domů.
if ($METHOD === 'GET' && $PATH === '/provoz/shromazdeni') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['live' => meeting_live_anywhere(), 'version' => app_version()]);
    exit;
}
