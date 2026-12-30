<?php
declare(strict_types=1);

// Web domu založený z papírového dopisu (app/ext/dopisweb_lib.php): převzetí a krátké otázky výboru.

$route('GET', '/prevzeti', function () {
    require_admin();
    if (!letter_unclaimed()) {
        redirect('/admin');
    }
    render('ext/dopisweb/prevzeti', ['title' => 'Uložte si přístup', 'errors' => [], 'officers' => letter_officers(), 'person' => '', 'email' => '']);
});
$route('POST', '/prevzeti', function () {
    require_admin();
    if (!letter_unclaimed()) {
        redirect('/admin');
    }
    $err = letter_claim(post('person'), post('email'), $sent, $gift);
    if ($err !== '') {
        http_response_code(422);
        render('ext/dopisweb/prevzeti', ['title' => 'Uložte si přístup', 'errors' => [$err], 'officers' => letter_officers(), 'person' => post('person'), 'email' => post('email')]);
        return;
    }
    // Kam odešel odkaz na heslo, říká upozornění hned pod tím (founder_notice_html).
    $sent ? flash('Přístup je uložený.' . ($gift !== '' ? ' ' . $gift : '')) : flash('Přístup je uložený, ale e-mail s odkazem na heslo se nepodařilo odeslat. Zkontrolujte adresu a pošlete ho znovu.', 'error');
    redirect('/admin/start');
});
$route('POST', '/admin/otazka-vyboru', function () {
    require_admin();
    if (($q = letter_question()) !== null) {
        if (isset($_POST['ne'])) {
            letter_question_done('');
        } elseif (trim(post('answer')) !== '') {
            letter_question_done(post('answer'));
            flash('Děkujeme, odpověď máme.');
        }
    }
    redirect('/admin');
});
