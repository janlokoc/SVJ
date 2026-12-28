<?php
declare(strict_types=1);

// Konzole provozovatele: Odpovědi na dopisy (app/ext/nazor_lib.php).
if ($PATH === '/odpovedi' && $METHOD === 'GET') {
    render('ext/nazor/console', ['title' => 'Odpovědi na dopisy', 'rows' => opinions_all()]);
    exit;
}
if ($METHOD === 'POST' && preg_match('~^/odpovedi/(\d+)/smazat$~', $PATH, $om)) {
    if (opinion_delete((int) $om[1])) {
        platform_log('Smazání odpovědi na dopis', 'odpověď ' . $om[1]);
        flash('Odpověď je smazaná.');
    }
    redirect('/odpovedi');
}
