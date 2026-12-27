<?php
declare(strict_types=1);

// Web služby: stránky oborů mimo SVJ (app/ext/obory_lib.php). Zájemce nechá kontakt, uloží se do Obchodu jako „Ozveme se“ z registrace.
foreach (OBORY as $oborKey => $oborDef) {
    if ($PATH !== $oborDef['path']) {
        continue;
    }
    if ($METHOD === 'POST') {   // CSRF hlídá index.php
        if (post('website') !== '') {
            flash('Děkujeme, ozveme se.');   // skryté pole vyplnil robot: nic neukládat
            redirect($oborDef['path']);
        }
        $err = signup_lead_save(post('lead_name'), post('lead_contact'), post('lead_house'), 'zájem o web pro ' . $oborDef['for'] . (post('lead_note') !== '' ? '. ' . mb_substr(post('lead_note'), 0, 400) : ''));
        if ($err === '') {
            flash('Děkujeme, ozveme se Vám.');
            redirect($oborDef['path']);
        }
        http_response_code(422);
    } else {
        obor_demos_ensure();
    }
    $oborPage = (require dirname(__DIR__) . '/obory_data.php')[$oborKey];
    render('ext/obory/stranka', ['title' => $oborPage['h1'], 'kind' => $oborKey, 'o' => $oborDef, 'p' => $oborPage, 'demo' => obor_demo_tenant($oborKey), 'error' => $err ?? '']);
    exit;
}
