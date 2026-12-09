<?php
declare(strict_types=1);

// Konzole provozovatele: Novinky (verze služby) a ohlášení servisního okna (app/ext/novinky_lib.php).

if ($PATH === '/provoz') {
    if ($METHOD === 'POST') {
        $from = trim(post('maint_from'));
        $to = trim(post('maint_to'));
        if (post('action') === 'clear') {
            foreach (['maint_from', 'maint_to', 'maint_note'] as $k) {
                pset_save($k, '');
            }
            platform_log('Servisní okno zrušeno');
            flash('Servisní okno je zrušené.', 'info');
        } elseif (($a = strtotime($from)) === false || ($b = strtotime($to)) === false || $b <= $a) {
            flash('Zadejte začátek a konec servisního okna (konec po začátku).', 'error');
        } else {
            pset_save('maint_from', date('Y-m-d H:i', $a));
            pset_save('maint_to', date('Y-m-d H:i', $b));
            pset_save('maint_note', mb_substr(trim(post('maint_note')), 0, 200));
            platform_log('Servisní okno ohlášeno', date('Y-m-d H:i', $a) . ' – ' . date('Y-m-d H:i', $b));
            flash('Servisní okno je ohlášené. Pruh se na webech ukáže 24 hodin předem a zmizí po jeho konci.'
                . ($a < time() + 86400 ? ' Pozor: do začátku zbývá méně než 24 hodin.' : ''), $a < time() + 86400 ? 'info' : 'ok');
        }
        redirect('/provoz');
    }
    render('ext/novinky/console', ['title' => 'Provoz a novinky', 'w' => ['from' => pset('maint_from'), 'to' => pset('maint_to'), 'note' => pset('maint_note')],
        'active' => maintenance_window(), 'rows' => changelog(true), 'live' => meeting_live_anywhere()]);
    exit;
}

// Statistiky → Pomalé požadavky (přesunuto ze stránky Provoz a novinky, 12/2026).
if ($PATH === '/pomale' && $METHOD === 'GET') {
    render('platform/slow', ['title' => 'Pomalé požadavky']);
    exit;
}
