<?php
declare(strict_types=1);

// „Souhlasím, chci hned“: změny smlouvy o zpracování, které dům může odsouhlasit dřív (app/ext/souhlas_lib.php). Kontrolní komise je jen vidí.

$route('GET', '/admin/data-domu/souhlas', function () {
    $me = require_admin();
    moda_dpa() ?? not_found();
    $offers = souhlas_offers();
    render('ext/souhlas/page', ['title' => 'Změny smlouvy', 'me' => $me, 'offers' => $offers, 'done' => souhlas_done(), 'registry' => $offers && souhlas_may($me) ? souhlas_registry() : '']);
});
$route('POST', '/admin/data-domu/souhlas', function () {
    $me = require_admin();
    $key = post('zmena');
    $c = souhlas_changes()[$key] ?? not_found();
    if (post('do') === 'zpet') {
        flash(souhlas_take_back($key, $me) ? 'Souhlas jste vzali zpět. Nic se nezměnilo.' : 'Tady už není co vzít zpět.', 'info');
        redirect('/admin/data-domu/souhlas');
    }
    $r = souhlas_give($key, $me, post('jednani'));
    if (isset($r['error'])) {
        flash($r['error'], 'error');
        redirect('/admin/data-domu/souhlas#' . $key);
    }
    flash($r['state'] === 'done' ? 'Hotovo, smlouva je doplněná a funkci můžete hned používat. Potvrzení jsme poslali správcům webu e-mailem.'
        : 'Děkujeme, Váš souhlas máme.' . (souhlas_others($me) ? ' Ostatní členy výboru jsme požádali e-mailem o druhý.' : ''));
    redirect($r['state'] === 'done' ? $c['href'] : '/admin/data-domu/souhlas#' . $key);
});
