<?php
declare(strict_types=1);

// Ukázky oborů mimo SVJ (app/ext/obory_lib.php). Na webech SVJ se nic z tohoto souboru neuplatní.
if (function_exists('obor') && ($oborKind = obor()) !== '') {
    if (!obor_page_ok($oborKind, $PATH)) {
        foreach (['/muj-ucet' => '/clenstvi', '/admin/terminy' => '/admin/schuze', '/admin/hlasovani' => '/admin/rozhodovani', '/admin/jednotky' => '/admin/clenove'] as $oborFrom => $oborTo) {   // odkazy ze společných částí webu
            str_starts_with($PATH, $oborFrom) && redirect($oborTo);
        }
        flash('Tahle část v ukázce zatím není.', 'info');
        redirect(str_starts_with($PATH, '/admin') && is_admin() ? '/admin' : '/');
    }
    if ($METHOD === 'GET' && isset(obor_admin_nav($oborKind)[$PATH])) {
        require_admin();
        $oborView = $PATH === '/admin' ? 'prehled' : substr($PATH, 7);
        render('ext/obory/' . $oborView, ['title' => obor_admin_nav($oborKind)[$PATH], 'kind' => $oborKind, 'o' => OBORY[$oborKind], 'members' => obor_members(), 'meeting' => obor_meeting()]);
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
            'total' => array_sum(array_column(obor_members(), 'votes'))]);
        exit;
    }
    unset($oborView, $oborM, $oborEv, $oborMeeting);
}
unset($oborKind);
