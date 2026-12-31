<?php
declare(strict_types=1);

// AI blok F: čtení nahraného dokumentu (app/ext/aidoc_lib.php). Adresy hlídá edice ('ai-dokumenty' v PLAN_FEATURES).
// Kontrolní komise stránky vidí (require_admin pustí jen GET), návrhy potvrzují a AI spouštějí jen správci.

$aidocGuard = function (): array {
    $me = require_admin();
    if (!aidoc_on()) {
        flash('Čtení dokumentů pomocí AI není na tomto webu zapnuté.', 'error');
        redirect('/admin/dokumenty');
    }
    return $me;
};

// Hromadná analýza dříve nahraných dokumentů – jedna dávka na klepnutí.
$route('POST', '/admin/dokumenty/analyzovat', function () use ($aidocGuard) {
    $aidocGuard();
    $r = aidoc_batch();
    $left = aidoc_pending_count();
    $msg = 'Zpracováno dokumentů: ' . $r['done'] . ($r['notext'] ? ', bez textu (sken): ' . $r['notext'] : '') . ($r['errors'] ? ', s chybou: ' . $r['errors'] . ' (např. ' . $r['last_error'] . ' – dokumenty s chybou jsou níže, znovu je zkusíte jednotlivě)' : '') . '.';
    $msg .= $left ? ' Zbývá ' . $left . ' – pokračujte dalším klepnutím.' : ' Všechny dokumenty jsou zpracované.';
    if ($r['stopped']) {
        $msg = $r['stopped'] . ' ' . $msg;
    }
    audit('AI: analýza dokumentů', $msg);
    flash($msg, $r['stopped'] ? 'error' : 'ok');
    redirect('/admin/dokumenty#ai-navrhy');
});

// Dokument, u kterého analýza skončila chybou: zkusit znovu (jednotlivě – automaticky se chybné neopakují).
$route('POST', '/admin/dokumenty/analyzovat-znovu', function () use ($aidocGuard) {
    $aidocGuard();
    $doc = one('SELECT * FROM documents WHERE id = ?', [(int) post('document_id')]) ?? not_found();
    $r = aidoc_analyze($doc, true);
    flash(isset($r['status']) ? ($r['status'] === 'notext' ? '„' . $doc['title'] . '“ neobsahuje text (sken). Přečtete ho v Dokumentech v části Hledání ve skenech.' : 'Návrh k „' . $doc['title'] . '“ je připravený.') : 'Ani napodruhé to nevyšlo: ' . ($r['error'] ?? 'chyba') . ' Údaje můžete doplnit ručně v úpravě dokumentu.', isset($r['status']) ? 'ok' : 'error');
    redirect('/admin/dokumenty#ai-navrhy');
});

// Použít všechny čekající návrhy najednou.
$route('POST', '/admin/dokumenty/navrhy-vse', function () use ($aidocGuard) {
    $aidocGuard();
    [$n, $core, $taken] = aidoc_apply_all();
    audit('AI: návrhy k dokumentům použity hromadně', (string) $n);
    flash('Použito návrhů: ' . $n . '.' . ($core ? ' Mezi Základní dokumenty zařazeno: ' . $core . '.' : '') . ($taken ? ' U ' . $taken . ' návrhů bylo místo Základního dokumentu obsazené – nahradit ho můžete v podrobnostech.' : '')
        . ' Revize, smlouvy a faktury z návrhů se zakládají jen v podrobnostech.');
    redirect('/admin/dokumenty#ai-navrhy');
});

// Návrh z přehledu: Použít (název, kategorie, datum) / Zahodit.
$route('POST', '/admin/dokumenty/navrhy', function () use ($aidocGuard) {
    $aidocGuard();
    $doc = one('SELECT * FROM documents WHERE id = ?', [(int) post('document_id')]) ?? not_found();
    $res = aidoc_result($doc);
    if (!$res || $res['status'] !== 'ok') {
        not_found();
    }
    if (post('do') === 'dismiss') {
        aidoc_decide((int) $doc['id'], 'dismissed');
        flash('Návrh k dokumentu „' . $doc['title'] . '“ je zahozený.');
    } else {
        $s = aidoc_clean($res['data']);
        $err = aidoc_apply((int) $doc['id'], ['title' => $s['title'] ?: $doc['title'], 'category' => $s['category'] ?: $doc['category'], 'doc_date' => $s['doc_date'] ?: (string) $doc['doc_date']]);
        $msg = 'Údaje dokumentu „' . ($s['title'] ?: $doc['title']) . '“ jsou podle návrhu upravené.';
        if (!$err && $s['core'] !== '') {
            // Obsazené místo Základního dokumentu se bez potvrzení nepřepíše – potvrzení je v podrobnostech návrhu.
            $msg .= aidoc_set_core((int) $doc['id'], $s['core']) === 'ok' ? ' Je zařazený mezi Základní dokumenty jako „' . CORE_DOCS[$s['core']][0] . '“.'
                : ' Na místě Základního dokumentu „' . CORE_DOCS[$s['core']][0] . '“ už je jiný dokument – nahradit ho můžete v podrobnostech návrhu.';
        }
        flash($err ? implode(' ', $err) : $msg, $err ? 'error' : 'ok');
    }
    redirect('/admin/dokumenty#ai-navrhy');
});

$aidocPage = function (int $id) use ($aidocGuard) {
    $me = $aidocGuard();
    $doc = one('SELECT * FROM documents WHERE id = ?', [$id]) ?? not_found();
    $errors = [];
    $back = '/admin/dokumenty/' . $id . '/z-dokumentu';
    if ($GLOBALS['METHOD'] === 'POST') {
        $do = post('do');
        if ($do === 'analyze') {
            $r = aidoc_analyze($doc);
            if (!isset($r['status'])) {   // chyba (uložený výsledek má sloupec error vždy)
                flash($r['error'], 'error');
            } else {
                audit('AI: čtení dokumentu', $doc['title']);
            }
            redirect($back);
        }
        $res = aidoc_result($doc);
        if (!$res || $res['status'] !== 'ok') {
            redirect($back);
        }
        if ($do === 'dismiss') {
            aidoc_decide($id, 'dismissed');
            flash('Návrh je zahozený. Údaje dokumentu zůstaly beze změny.');
            redirect('/admin/dokumenty');
        } elseif ($do === 'apply') {
            $errors = aidoc_apply($id, $_POST);
            if (!$errors) {
                flash('Údaje dokumentu jsou uložené.');
                redirect($back);
            }
        } elseif ($do === 'core' && ($res['data']['core'] ?? '') !== '') {
            $r = aidoc_set_core($id, (string) $res['data']['core'], post('replace') === '1');
            if ($r === 'ok') {
                aidoc_decide($id, 'applied');
                audit('AI: základní dokument', $doc['title'] . ' → ' . CORE_DOCS[$res['data']['core']][0]);
                flash('Dokument je zařazený mezi Základní dokumenty jako „' . CORE_DOCS[$res['data']['core']][0] . '“.');
                redirect($back);
            }
            $errors[] = $r === 'taken' ? 'Na místě už je jiný dokument. Pokud ho chcete nahradit, potvrďte to zaškrtnutím.' : 'Neznámý druh základního dokumentu.';
        } elseif ($do === 'revize' && plan_has('revize')) {
            [$mid, $errors] = aidoc_create_revision($doc, $_POST);
            if (!$errors) {
                audit('AI: revize z dokumentu', $doc['title']);
                flash('Revize je zapsaná a dokument je u ní jako protokol. Zkontrolujte termíny a nálezy.');
                redirect('/admin/revize/' . $mid . '/nalezy');
            }
        } elseif ($do === 'smlouva' && plan_has('smlouvy')) {
            [$cid, $errors] = aidoc_create_contract($doc, $_POST);
            if (!$errors) {
                audit('AI: smlouva z dokumentu', $doc['title']);
                flash('Smlouva je založená podle dokumentu. Zkontrolujte údaje a uložte případné opravy.');
                redirect('/admin/smlouvy/' . $cid);
            }
        } elseif ($do === 'faktura' && plan_has('vydaje')) {
            [$vid, $errors] = aidoc_create_invoice($doc, $_POST, $me);
            if (!$errors) {
                audit('AI: faktura z dokumentu', $doc['title']);
                flash('Faktura je zapsaná podle dokumentu. Zkontrolujte údaje.');
                redirect('/admin/vydaje/' . $vid);
            }
        } else {
            not_found();
        }
        http_response_code(422);
    }
    $res = aidoc_result($doc);
    $kind = $res['data']['kind'] ?? '';
    if (isset(AIDOC_KINDS[$_GET['druh'] ?? ''])) {
        $kind = (string) $_GET['druh'];
    } elseif ($GLOBALS['METHOD'] === 'POST' && isset(AIDOC_KINDS[post('do')])) {
        $kind = post('do');   // chyba ve formuláři: zůstane otevřený ten, který správce odeslal
    }
    scan_csp();
    render('ext/aidoc/page', ['title' => 'Údaje z dokumentu', 'doc' => $doc, 'res' => $res, 'kind' => $kind, 'errors' => $errors, 'in' => $GLOBALS['METHOD'] === 'POST' ? $_POST : null,
        'maintenance' => plan_has('revize') ? array_column(all('SELECT id, title FROM maintenance ORDER BY title'), 'title', 'id') : []]);
};
$route('GET', '/admin/dokumenty/(\d+)/z-dokumentu', $aidocPage);
$route('POST', '/admin/dokumenty/(\d+)/z-dokumentu', $aidocPage);
