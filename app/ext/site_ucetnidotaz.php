<?php
declare(strict_types=1);

// Web služby: podklad pro účetní s odpověďmi (app/ext/ucetnidotaz_lib.php). Jen s odkazem z konzole; není v menu, v mapě webu ani ve vyhledávačích.
if (preg_match('~^/pro-ucetni(?:/([a-f0-9]{32}))?$~D', $PATH, $um)) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    $GLOBALS['PATH'] = '/pro-ucetni';   // návštěvnost a hlášení chyb: bez kódu z odkazu
    $GLOBALS['HEAD_EXTRA'] = '<meta name="robots" content="noindex, nofollow">';
    if (!udot_code_ok($um[1] ?? '')) {
        http_response_code(404);
        render('platform/message', ['title' => 'Odkaz neplatí', 'message' => 'Požádejte prosím o nový toho, kdo Vám ho poslal.', 'back' => [url('/'), 'Úvodní stránka']]);
        exit;
    }
    if ($METHOD === 'POST') {   // CSRF hlídá index.php
        if (post('item') !== '') {   // průběžné ukládání jednoho bodu ze skriptu
            $ok = udot_save(post('item'), post('answer'), post('note'));
            http_response_code($ok ? 200 : 422);
            header('Content-Type: application/json; charset=utf-8');
            $p = udot_progress();
            echo json_encode(['ok' => $ok, 'done' => $p['done'], 'total' => $p['total']]);
            exit;
        }
        udot_save_all((array) ($_POST['a'] ?? []), (array) ($_POST['n'] ?? []));
        if (post('do') === 'hotovo') {
            udot_finish();
        }
        flash(post('do') === 'hotovo' ? 'Děkujeme, odpovědi jsou odeslané. Kdykoli je tu ještě můžete změnit.' : 'Odpovědi jsou uložené.');
        redirect('/pro-ucetni/' . udot_code());
    }
    render('ext/podklad/stranka', ['title' => 'Podklad pro účetní', 'sections' => udot_sections(), 'answers' => udot_answers(), 'p' => udot_progress(), 'action' => url('/pro-ucetni/' . udot_code())]);
    exit;
}
