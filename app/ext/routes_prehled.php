<?php
declare(strict_types=1);

// Přehled administrace (app/ext/prehled_lib.php): „Příště nezobrazovat“ u upozornění na Přehledu.
$route('POST', '/admin/prehled/skryt', function () {
    require_admin();
    $key = post('key');
    if (isset(DASH_NOTICES[$key])) {
        dash_hide($key, post('sig'));
        flash('Upozornění na ' . DASH_NOTICES[$key] . ' se Vám na Přehledu už nezobrazí' . (post('sig') !== '' ? ', dokud se nezmění' : '') . '.');
    }
    redirect('/admin');
});
