<?php
declare(strict_types=1);

// Konzole provozovatele: Návrhy zlepšení (app/ext/navrhy_lib.php) – rozhoduje provozovatel.

if ($PATH === '/navrhy' && $METHOD === 'GET') {
    $filter = (string) ($_GET['stav'] ?? '');
    render('ext/navrhy/console', ['title' => 'Návrhy zlepšení', 'items' => proposals_list($filter), 'filter' => $filter, 'all' => proposals_list()]);
    exit;
}
if ($METHOD === 'POST' && preg_match('~^/navrhy/(\d+)$~', $PATH, $nm)) {
    $err = proposal_set_status((int) $nm[1], post('status'), false, post('note'));
    flash($err ?? 'Uloženo.', $err ? 'error' : 'ok');
    platform_log('Návrh zlepšení', '#' . $nm[1] . ' → ' . post('status'));
    redirect('/navrhy#n' . $nm[1]);
}
