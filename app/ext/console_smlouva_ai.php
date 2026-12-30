<?php
declare(strict_types=1);

// Konzole provozovatele: oznámení změny smlouvy o zpracování kvůli AI v účetním deníku (app/ext/smlouva_ai_lib.php).
if ($PATH === '/nastaveni/smlouva-ai') {
    if ($METHOD === 'POST') {
        [$n, $left] = dpaz_announce();
        platform_log('Oznámena změna smlouvy o zpracování', 'domů ' . $n . ', zbývá ' . $left);
        flash('Oznámení odešlo domům: ' . $n . '.' . ($left ? ' Zbývá ' . $left . ', klikněte na „Poslat zbývajícím“.' : ''), $left ? 'info' : 'ok');
        redirect('/nastaveni/smlouva-ai');
    }
    render('ext/denik/console_smlouva', ['title' => 'Změna smlouvy kvůli AI', 'from' => dpaz_from(), 'sent' => count(dpaz_sent()), 'waiting' => dpaz_waiting()]);
    exit;
}
