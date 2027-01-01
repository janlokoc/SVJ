<?php
declare(strict_types=1);

// Web služby: podklad pro účetní a pro právníka s odpověďmi (app/ext/ucetnidotaz_lib.php). Jen s odkazem z konzole; není v menu, v mapě webu ani ve vyhledávačích.
if (preg_match('~^/pro-(ucetni|pravnika)(?:/([a-f0-9]{32})(/smlouva)?)?$~D', $PATH, $um)) {
    $udotKind = $um[1] === 'ucetni' ? 'ucetni' : 'pravnik';
    $c = UDOT_KINDS[$udotKind];
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    $GLOBALS['PATH'] = $c['path'];   // návštěvnost a hlášení chyb: bez kódu z odkazu
    $GLOBALS['HEAD_EXTRA'] = '<meta name="robots" content="noindex, nofollow">';
    if (!udot_code_ok($um[2] ?? '', $udotKind)) {
        http_response_code(404);
        render('platform/message', ['title' => 'Odkaz neplatí', 'message' => 'Požádejte prosím o nový toho, kdo Vám ho poslal.', 'back' => [url('/'), 'Úvodní stránka']]);
        exit;
    }
    if (isset($um[3]) && $udotKind === 'pravnik') {   // návrh nového znění, zatím neplatí
        render('platform/text', ['title' => 'Návrh smlouvy o zpracování osobních údajů', 'body' => "**Návrh k posouzení. Zatím neplatí.**\n\n" . require dirname(__DIR__) . '/pravnik_navrh_smlouvy.php']);
        exit;
    }
    if ($METHOD === 'POST') {   // CSRF hlídá index.php
        if (post('item') !== '') {   // průběžné ukládání jednoho bodu ze skriptu
            $ok = udot_save(post('item'), post('answer'), post('note'), $udotKind);
            http_response_code($ok ? 200 : 422);
            header('Content-Type: application/json; charset=utf-8');
            $p = udot_progress(null, $udotKind);
            echo json_encode(['ok' => $ok, 'done' => $p['done'], 'total' => $p['total']]);
            exit;
        }
        udot_save_all((array) ($_POST['a'] ?? []), (array) ($_POST['n'] ?? []), $udotKind);
        if (post('do') === 'hotovo') {
            udot_finish($udotKind);
        }
        flash(post('do') === 'hotovo' ? 'Děkujeme, odpovědi jsou odeslané. Kdykoli je tu ještě můžete změnit.' : 'Odpovědi jsou uložené.');
        redirect($c['path'] . '/' . udot_code($udotKind));
    }
    render('ext/podklad/stranka', ['title' => $c['title'], 'c' => $c, 'sections' => udot_sections($udotKind), 'answers' => udot_answers($udotKind), 'p' => udot_progress(null, $udotKind), 'general' => udot_general($udotKind),
        'action' => url($c['path'] . '/' . udot_code($udotKind))]);
    exit;
}
