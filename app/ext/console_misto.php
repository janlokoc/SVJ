<?php
declare(strict_types=1);

// Konzole provozovatele: Místo na hostingu (app/ext/misto_lib.php).

if ($PATH === '/misto') {
    if ($METHOD === 'POST') {
        misto_save(misto_measure());
        flash('Změřeno.');
        redirect('/misto');
    }
    render('ext/misto/console', ['title' => 'Místo na hostingu', 'm' => misto_state()]);
    exit;
}
