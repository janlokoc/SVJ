<?php
declare(strict_types=1);

// Konzole provozovatele: Co je potřeba zařídit (app/ext/zarizeni_lib.php).

if ($PATH === '/zarizeni' && $METHOD === 'GET') {
    render('ext/zarizeni/console', ['title' => 'Co je potřeba zařídit', 'items' => operator_todo(), 'showDone' => ($_GET['vse'] ?? '') === '1']);
    exit;
}
// Ruční potvrzení úkolu, který web sám nepozná (OPERATOR_TODO_MANUAL); undo=1 vrátí mezi čekající.
if ($METHOD === 'POST' && preg_match('~^/zarizeni/hotovo/([a-z0-9-]+)$~', $PATH, $zm) && in_array($zm[1], OPERATOR_TODO_MANUAL, true)) {
    pset_save('todo_done_' . $zm[1], post('undo') === '1' ? '' : '1');
    redirect(post('undo') === '1' ? '/zarizeni#' . $zm[1] : '/zarizeni');   // splněný úkol se schová, kotva by nikam nevedla
}
