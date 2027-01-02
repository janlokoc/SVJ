<?php
declare(strict_types=1);

// Konzole provozovatele: Co je potřeba zařídit (app/ext/zarizeni_lib.php).

if ($PATH === '/zarizeni' && $METHOD === 'GET') {
    render('ext/zarizeni/console', ['title' => 'Co je potřeba zařídit', 'items' => operator_todo(), 'showDone' => ($_GET['vse'] ?? '') === '1',
        'showParked' => ($_GET['parkovane'] ?? '') === '1']);
    exit;
}
// Ruční potvrzení úkolu, který web sám nepozná; undo=1 vrátí mezi čekající.
if ($METHOD === 'POST' && preg_match('~^/zarizeni/hotovo/([a-z0-9-]+)$~', $PATH, $zm) && !empty(operator_todo()[$zm[1]]['manual'])) {
    operator_todo_set($zm[1], post('undo') === '1' ? 'open' : 'done');
    redirect(post('undo') === '1' ? '/zarizeni#' . $zm[1] : '/zarizeni');   // splněný úkol se schová, kotva by nikam nevedla
}
// Zaparkovat (bez termínu) / vrátit mezi čekající; zaparkovaný úkol se nepočítá mezi čekající.
if ($METHOD === 'POST' && preg_match('~^/zarizeni/parkovat/([a-z0-9-]+)$~', $PATH, $zm) && isset(operator_todo()[$zm[1]])) {
    $back = post('undo') === '1';
    pset_save('todo_parked_' . $zm[1], $back ? '0' : '1');
    flash($back ? 'Úkol je zpět mezi čekajícími.' : 'Úkol je zaparkovaný. Najdete ho pod „Zobrazit zaparkované“.', 'info');
    redirect($back ? '/zarizeni#' . $zm[1] : '/zarizeni');
}
// Zahodit úpravu, kterou přes MCP udělala AI (úkol jen od AI se smaže).
if ($METHOD === 'POST' && preg_match('~^/zarizeni/vratit/([a-z0-9-]+)$~', $PATH, $zm)) {
    $own = !empty(operator_todo()[$zm[1]]['own']);
    $err = operator_todo_revert($zm[1]);
    if ($err === '') {
        platform_log('Úkol provozovatele: ' . ($own ? 'smazán' : 'vráceno původní znění'), $zm[1]);
    }
    flash($err !== '' ? $err : ($own ? 'Úkol je smazaný.' : 'Úkol má zase původní znění.'), $err !== '' ? 'error' : 'info');
    redirect($err === '' && !$own ? '/zarizeni#' . $zm[1] : '/zarizeni');
}
