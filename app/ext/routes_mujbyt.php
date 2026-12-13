<?php
declare(strict_types=1);

// Můj byt: přehled obyvatele za jeho jednotky (app/ext/mujbyt_lib.php).

$route('GET', '/muj-byt', function () {
    $u = require_login();
    render('ext/mujbyt/page', ['title' => 'Můj byt', 'rows' => mujbyt_data($u), 'aiOn' => function_exists('api_personal_on') && api_personal_on(),
        'aiGrants' => function_exists('oauth_grants_of') && function_exists('api_personal_on') && api_personal_on() ? oauth_grants_of((int) $u['id']) : [], 'tickets' => feature_on('zavady')
        ? (int) val("SELECT COUNT(*) FROM tickets WHERE user_id = ? AND status <> 'done'", [(int) $u['id']]) : null]);
});
// Odpojení vlastní aplikace (osobní přístup z AI asistenta): jen připojení přihlášeného.
$route('POST', '/muj-byt/aplikace', function () {
    $u = require_login();
    $g = function_exists('oauth_grants_of') ? array_column(oauth_grants_of((int) $u['id']), null, 'id')[(int) post('id')] ?? null : null;
    flash($g && oauth_grant_revoke((int) $g['id'], 'odpojil uživatel') ? 'Aplikace je odpojená – k Vašim údajům se už nedostane.' : 'Aplikace už odpojená je.', 'info');
    redirect('/muj-byt#asistent');
});
