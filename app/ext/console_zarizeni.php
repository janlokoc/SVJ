<?php
declare(strict_types=1);

// Konzole provozovatele: Co je potřeba zařídit (app/ext/zarizeni_lib.php).

if ($PATH === '/zarizeni' && $METHOD === 'GET') {
    render('ext/zarizeni/console', ['title' => 'Co je potřeba zařídit', 'items' => operator_todo(), 'showDone' => ($_GET['vse'] ?? '') === '1',
        'showParked' => ($_GET['parkovane'] ?? '') === '1']);
    exit;
}
// Ruční potvrzení úkolu, který web sám nepozná (OPERATOR_TODO_MANUAL); undo=1 vrátí mezi čekající.
if ($METHOD === 'POST' && preg_match('~^/zarizeni/hotovo/([a-z0-9-]+)$~', $PATH, $zm) && in_array($zm[1], OPERATOR_TODO_MANUAL, true)) {
    pset_save('todo_done_' . $zm[1], post('undo') === '1' ? '' : (in_array($zm[1], OPERATOR_TODO_MONTHLY, true) ? date('Y-m-d') : '1'));
    redirect(post('undo') === '1' ? '/zarizeni#' . $zm[1] : '/zarizeni');   // splněný úkol se schová, kotva by nikam nevedla
}
// Zaparkovat (bez termínu) / vrátit mezi čekající; zaparkovaný úkol se nepočítá mezi čekající.
if ($METHOD === 'POST' && preg_match('~^/zarizeni/parkovat/([a-z0-9-]+)$~', $PATH, $zm) && isset(OPERATOR_TODO_ADDED[$zm[1]])) {
    $back = post('undo') === '1';
    pset_save('todo_parked_' . $zm[1], $back ? '0' : '1');
    flash($back ? 'Úkol je zpět mezi čekajícími.' : 'Úkol je zaparkovaný. Najdete ho pod „Zobrazit zaparkované“.', 'info');
    redirect($back ? '/zarizeni#' . $zm[1] : '/zarizeni');
}
