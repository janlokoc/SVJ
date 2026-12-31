<?php
declare(strict_types=1);

// Nabídka funkce na zkoušku (app/ext/nabidka_lib.php): „Ne, děkuji“.
$route('POST', '/admin/nabidka/ne', function () {
    require_admin();
    $page = post('page');
    if (!isset(FEATURE_TIPS[$page])) {
        redirect('/admin');
    }
    if (feature_tip_refuse($page, post('feature'))) {
        flash('Dobře, tuto funkci Vám už nabízet nebudeme.');
    }
    redirect($page);
});
