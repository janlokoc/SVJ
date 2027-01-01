<?php
declare(strict_types=1);

// Konzole provozovatele: Kontrola záloh hostingu (app/ext/zalohy_lib.php).
if ($PATH === '/zalohy') {
    if ($METHOD === 'POST' && post('co') === 'uloziste') {
        $err = kopie_try();
        pset_save('kopie_zkouska', $err === null ? date('Y-m-d H:i:s') : '');
        platform_log('Zkouška úložiště záloh', $err ?? 'v pořádku');
        flash($err ?? 'Úložiště funguje: zkušební soubor se uložil, načetl a smazal.', $err === null ? 'ok' : 'error');
        redirect('/zalohy#kopie');
    }
    if ($METHOD === 'POST') {
        $r = zalohy_state();
        if (post('co') === 'dal') {
            $r = $r ? zalohy_step($r) : null;
            if ($r === null) {
                flash('Záloha už není připojená, nebo na ni web nevidí. Připojte ji a spusťte kontrolu znovu.', 'error');
                redirect('/zalohy');
            }
        } else {
            $r = zalohy_check();
        }
        pset_save('zalohy_kontrola', (string) json_encode($r));
        if (!empty($r['todo'])) {
            redirect('/zalohy?dal=1');
        }
        platform_log('Kontrola zálohy hostingu', !$r['found'] ? (!empty($r['blocked']) ? 'složku se zálohou nesmí číst (open_basedir)' : 'záloha není připojená') : (zalohy_ok($r) ? 'v pořádku' : 'nalezeny nedostatky'));
        redirect('/zalohy');
    }
    render('ext/zalohy/console', ['title' => 'Kontrola záloh', 'r' => zalohy_state(), 'auto' => ($_GET['dal'] ?? '') === '1' && (zalohy_state()['at'] ?? 0) > time() - 60, 'copy' => kopie_state(), 'copyOn' => kopie_on(), 'copyFrom' => dpaz_from('r2'), 'copySet' => kopie_config() !== null, 'copyProblem' => kopie_problem()]);
    exit;
}
