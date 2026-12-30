<?php
declare(strict_types=1);

// Konzole provozovatele: Kontrola záloh hostingu (app/ext/zalohy_lib.php).
if ($PATH === '/zalohy') {
    if ($METHOD === 'POST') {
        $r = zalohy_check();
        pset_save('zalohy_kontrola', (string) json_encode($r));
        platform_log('Kontrola zálohy hostingu', !$r['found'] ? 'záloha není připojená' : (zalohy_ok($r) ? 'v pořádku' : 'nalezeny nedostatky'));
        redirect('/zalohy');
    }
    render('ext/zalohy/console', ['title' => 'Kontrola záloh', 'r' => zalohy_state()]);
    exit;
}
