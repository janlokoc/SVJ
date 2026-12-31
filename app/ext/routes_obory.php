<?php
declare(strict_types=1);

// Weby oborů mimo SVJ a jejich ukázky (app/ext/obory_lib.php); změny na skutečném webu jsou v routes_oborweb.php. Na webech SVJ se nic z tohoto souboru neuplatní.
if (function_exists('obor') && ($oborKind = obor()) !== '') {
    if (!obor_page_ok($oborKind, $PATH)) {
        foreach (['/muj-ucet' => '/clenstvi', '/muj-byt' => '/clenstvi', '/admin/start' => '/admin', '/admin/terminy' => '/admin/schuze', '/admin/hlasovani' => '/admin/rozhodovani', '/admin/jednotky' => '/admin/clenove', '/admin/uzivatele' => '/admin/clenove',
            '/admin/predplatne' => '/admin/nastaveni', '/admin/data-domu' => '/admin/nastaveni', '/admin/zaloha' => '/admin/nastaveni'] as $oborFrom => $oborTo) {   // odkazy ze společných částí webu
            str_starts_with($PATH, $oborFrom) && redirect($oborTo);
        }
        obor_live() ? http_response_code(404) : flash('Tahle část v ukázce zatím není.', 'info');
        if (obor_live()) {
            render('error', ['title' => 'Stránka nenalezena', 'message' => 'Tuto část web nemá.']);
            exit;
        }
        redirect(str_starts_with($PATH, '/admin') && is_admin() ? '/admin' : '/');
    }
    // Kredit služeb (jen na AI) se v aplikacích z obchodu nenabízí, stejně jako na webech domů.
    if (obor_live() && shop_blocked($PATH)) {
        shop_page(action: can_view_admin() ? ['/admin', 'Zpět na přehled'] : null);
    }
    $oborView = $PATH === '/admin' ? 'prehled' : substr($PATH, 7);
    if ($METHOD === 'GET' && in_array($oborView, ['prehled', 'clenove', 'parcely', 'prispevky', 'schuze', 'rozhodovani'], true) && isset(obor_admin_nav($oborKind)[$PATH])) {
        require_admin();
        render('ext/obory/' . $oborView, ['title' => obor_admin_nav($oborKind)[$PATH], 'kind' => $oborKind, 'o' => OBORY[$oborKind], 'members' => obor_members(), 'meeting' => obor_meeting(), 'live' => obor_live()]);
        exit;
    }
    if ($METHOD === 'GET' && preg_match('~^/terminy/(\d+)$~', $PATH, $oborM) && ($oborEv = one('SELECT * FROM events WHERE id = ? AND rsvp = 1', [(int) $oborM[1]]))) {
        $me = require_login();
        $mine = user_unit_ids((int) $me['id']);
        $oborMeeting = obor_meeting((int) $oborEv['id']);
        render('ext/obory/pozvanka', ['title' => $oborEv['title'], 'kind' => $oborKind, 'o' => OBORY[$oborKind], 'ev' => $oborEv,
            'mine' => array_filter($oborMeeting['rows'], fn($m) => in_array($m['id'], $mine, true)),
            'docs' => all('SELECT d.* FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? AND ' . doc_scope_sql('d') . ' ORDER BY d.title', [$oborEv['id']]),
            'quorum' => 'Aby se schůze mohla usnášet, musí být přítomno alespoň ' . obor_quorum_votes($oborKind, $oborMeeting['total']) . ' z ' . $oborMeeting['total'] . ' hlasů.']);
        exit;
    }
    if ($METHOD === 'GET' && $PATH === '/clenstvi') {
        $me = require_login();
        $mine = user_unit_ids((int) $me['id']);
        render('ext/obory/clenstvi', ['title' => 'Moje členství', 'kind' => $oborKind, 'o' => OBORY[$oborKind], 'members' => array_filter(obor_members(), fn($m) => in_array($m['id'], $mine, true)),
            'total' => array_sum(array_column(obor_members(), 'votes')), 'live' => obor_live()]);
        exit;
    }
    unset($oborView, $oborM, $oborEv, $oborMeeting);
}
unset($oborKind);
