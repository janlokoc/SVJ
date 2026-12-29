<?php
declare(strict_types=1);

// Web služby: stránka domu z QR kódu v papírovém dopise (app/ext/dopisweb_lib.php). Vyhledávače ji nemají ukazovat.
if (preg_match('~^/pro(/|$)~', $PATH)) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    $letter = letter_try_ok() ? letter_by_path($PATH) : null;
    $letterPath = $letter ? letter_path($letter) : '';
    $GLOBALS['PATH'] = '/pro';   // návštěvnost a odkaz na hlášení chyb: jen souhrnně, bez kódu domu
    if (!$letter) {
        letter_try_ok(true);
        http_response_code(404);
        render('platform/message', ['title' => 'Kód z dopisu jsme nenašli', 'message' => 'Zkontrolujte prosím adresu, nebo si svůj dům najděte podle ulice a založte web zdarma.', 'back' => [url('/registrace'), 'Najít svůj dům']]);
        exit;
    }
    [$letterState, $letterSite] = letter_state($letter);
    if ($METHOD === 'POST') {   // CSRF hlídá index.php
        if ($letterState === 'new' && $open) {
            [$err, $letterSite] = letter_site_create($letter);
            if ($err !== '') {
                flash($err, 'error');
                redirect($letterPath);
            }
            $letterState = 'mine';
        }
        if ($letterState === 'mine') {
            redirect_external(letter_site_entry($letterSite), 'Pokračovat na web domu');
        }
        redirect($letterPath);
    }
    // Údaje z rejstříku si relace pamatuje, ať je obnovení stránky nečte znovu.
    $letterHouse = $_SESSION['letter_house'][$letter['id']] ?? null;
    if ($letterState !== 'taken' && !$letterHouse) {
        $letterHouse = letter_house(ares_rate_ok() ? $letter : ['ico' => ''] + $letter);
        $_SESSION['letter_house'] = [$letter['id'] => $letterHouse];
    }
    render('ext/dopisweb/stranka', ['title' => 'Web pro Váš dům', 'l' => $letter, 'h' => $letterHouse, 'state' => $letterState, 'site' => $letterSite, 'open' => $open, 'path' => $letterPath, 'demo' => demo_tenant()]);
    exit;
}
