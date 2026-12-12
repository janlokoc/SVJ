<?php
declare(strict_types=1);

// Můj byt: přehled obyvatele za jeho jednotky (app/ext/mujbyt_lib.php).

$route('GET', '/muj-byt', function () {
    $u = require_login();
    render('ext/mujbyt/page', ['title' => 'Můj byt', 'rows' => mujbyt_data($u), 'tickets' => feature_on('zavady')
        ? (int) val("SELECT COUNT(*) FROM tickets WHERE user_id = ? AND status <> 'done'", [(int) $u['id']]) : null]);
});
