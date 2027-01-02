<?php
// Opravy a pojistné události (app/ext/opravy_lib.php). Edice Standard (PLAN_FEATURES 'opravy' podle adresy /admin/opravy).
// Kontrolní komise vidí vše (require_admin pustí jen GET), změny dělají správci.
// Výběr dodavatele (oslovené firmy, porovnání, záznam o výběru k tisku) je součást opravy – stejná edice i oprávnění.

$route('GET', '/admin/opravy', function () {
    require_admin();
    $years = opr_years();
    $f = ['rok' => isset($_GET['rok']) ? (int) $_GET['rok'] : (int) date('Y'), 'stav' => isset(OPR_STATUS[$_GET['stav'] ?? '']) ? (string) $_GET['stav'] : '',
        'pojistne' => ($_GET['pojistne'] ?? '') === '1', 'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100)];
    $rows = opr_list($f);
    render('ext/opravy/list', ['title' => 'Opravy a pojistné události', 'rows' => $rows, 'f' => $f, 'years' => $years, 'totals' => opr_totals($rows),
        'yearTotals' => $f['rok'] ? opr_totals(opr_list(['rok' => $f['rok']])) : null, 'none' => !$rows && !opr_list()]);
});

$oprForm = function (int $id = 0) {
    $me = require_admin();
    $r = $id ? (opr_get($id) ?? not_found()) : opr_blank();
    if (!$id && $GLOBALS['METHOD'] === 'GET' && ctype_digit($_GET['plan'] ?? '')) {
        $r = opr_from_plan((int) $_GET['plan']) + $r;   // „Založit opravu“ z Plánu oprav
    }
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        [$d, $errors] = opr_validate($_POST + ['ticket_id' => (int) $r['ticket_id']]);
        $d['ticket_id'] = (int) $r['ticket_id'];   // vazbu na závadu z formuláře měnit nejde
        if (!$errors) {
            $newId = opr_save($d, $id, $me);
            audit($id ? 'Úprava opravy' : 'Nová oprava', $d['title'] . ' · ' . OPR_STATUS[$d['status']] . ((int) $d['is_claim'] ? ' · pojistná událost' : ''));
            if ($d['plan_close'] && $d['plan_repair_id']) {
                audit('Položka plánu oprav ukončena opravou', $d['title']);
            }
            flash('Uloženo.' . ($d['plan_close'] && $d['plan_repair_id'] ? ' Položka v Plánu oprav je označená jako hotová.' : ''));
            redirect('/admin/opravy/' . $newId);
        }
        http_response_code(422);
        $r = array_merge($r, $d);
    }
    $vydaje = $id && function_exists('vyd_for_repair') && plan_has('vydaje') ? vyd_for_repair($id) : null;
    $ticket = (int) $r['ticket_id'] ? one('SELECT id, subject, status FROM tickets WHERE id = ?', [(int) $r['ticket_id']]) : null;
    $offers = $id ? opr_offers($id) : [];
    $choice = $id ? opr_choice($id) : [];
    render('ext/opravy/form', ['title' => $id ? $r['title'] : 'Nová oprava', 'r' => $r, 'id' => $id, 'errors' => $errors, 'suppliers' => modf_suppliers(), 'units' => all_units(),
        'contracts' => opr_insurance_contracts(), 'planItems' => opr_plan_items((int) $r['plan_repair_id']), 'files' => $id ? opr_files($id) : [], 'invoices' => $vydaje, 'ticket' => $ticket,
        'offers' => $offers, 'choice' => $choice, 'p' => $id ? opr_postup_data(opr_get($id), $offers, $choice) : null]);
};
$route('GET', '/admin/opravy/nova', $oprForm);
$route('POST', '/admin/opravy/nova', $oprForm);
$route('GET', '/admin/opravy/(\d+)', $oprForm);
$route('POST', '/admin/opravy/(\d+)', $oprForm);

// Ze závady jedním tlačítkem: oprava se založí s textem a dodavatelem závady a otevře se k doplnění.
$route('POST', '/admin/opravy/ze-zavady/(\d+)', function (int $ticketId) {
    $me = require_admin();
    $had = opr_for_ticket($ticketId);
    $id = opr_from_ticket($ticketId, $me) ?? not_found();
    if (!$had) {
        audit('Nová oprava ze závady', (string) (opr_get($id)['title'] ?? ''));
        flash('Oprava je založená ze závady. Doplňte dodavatele, cenu, dotčené jednotky a přílohy.');
    }
    redirect('/admin/opravy/' . $id);
});

$route('POST', '/admin/opravy/(\d+)/soubor', function (int $id) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    $files = uploaded_list('files');
    if (!$files) {
        flash('Vyberte soubor (nabídku, předávací protokol…).', 'error');
        redirect('/admin/opravy/' . $id . '#prilohy');
    }
    $ok = 0;
    $skipped = [];
    foreach ($files as $f) {
        $stored = store_upload($f);
        if (is_string($stored)) {
            $skipped[] = $f['name'] . ' (' . $stored . ')';
            continue;
        }
        opr_file_add($id, post('kind'), $stored);
        $ok++;
    }
    audit('Příloha k opravě', $r['title'] . ' · ' . $ok . ' soub.');
    flash(($ok ? 'Nahráno: ' . $ok . '.' : '') . ($skipped ? ' Nenahráno: ' . implode(', ', $skipped) . '.' : ''), $ok ? 'ok' : 'error');
    redirect('/admin/opravy/' . $id . '#prilohy');
});
$route('POST', '/admin/opravy/(\d+)/soubor/(\d+)/smazat', function (int $id, int $fileId) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    $f = one('SELECT * FROM opr_files WHERE id = ? AND repair_id = ?', [$fileId, $id]) ?? not_found();
    opr_file_delete((int) $f['id']);
    audit('Smazání přílohy opravy', $r['title'] . ' · ' . $f['original_name']);
    flash('Příloha je smazaná.');
    redirect('/admin/opravy/' . $id . '#prilohy');
});
$route('GET', '/admin/opravy/soubor/(\d+)', function (int $fileId) {
    require_admin();
    opr_ready();
    $f = one('SELECT * FROM opr_files WHERE id = ?', [$fileId]) ?? not_found();
    opr_send_file((string) $f['filename'], (string) $f['original_name']);
});
$route('POST', '/admin/opravy/(\d+)/smazat', function (int $id) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    opr_delete($id);
    audit('Smazání opravy', $r['title']);
    flash('Oprava je smazaná.');
    redirect('/admin/opravy');
});

// ---------- Výběr dodavatele ----------

// Oslovená firma a její nabídka: přidání a úprava na vlastní stránce (soubor nabídky se ukládá jako příloha opravy).
$oprOffer = function (int $id, int $offerId = 0) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    $o = $offerId ? (opr_offer_get($id, $offerId) ?? not_found()) : array_merge(opr_offer_blank(), ['asked_on' => date('Y-m-d')]);
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        if (!opr_offers_editable($r)) {
            flash('Oslovené firmy jdou měnit jen u opravy ve stavu Poptávka.', 'error');
            redirect('/admin/opravy/' . $id . '#vyber');
        }
        [$d, $errors] = opr_offer_validate($_POST);
        $file = $_FILES['file'] ?? null;
        $stored = null;
        if (!$errors && is_array($file) && !is_array($file['name'] ?? null) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $stored = store_upload($file);
            if (is_string($stored)) {
                $errors[] = 'Soubor s nabídkou: ' . $stored;
            }
        }
        if (!$errors) {
            if (is_array($stored)) {
                $d['file_id'] = opr_file_add($id, 'nabidka', $stored);
            }
            $newId = opr_offer_save($id, $d, $offerId);
            audit($offerId ? 'Úprava nabídky k opravě' : 'Oslovená firma k opravě', $r['title'] . ' · ' . opr_supplier_label($d));
            flash('Uloženo.');
            redirect('/admin/opravy/' . $id . '#vyber');
        }
        http_response_code(422);
        $o = array_merge($o, $d, ['file_id' => (int) ($o['file_id'] ?? 0)]);
    }
    $file = (int) ($o['file_id'] ?? 0) ? one('SELECT * FROM opr_files WHERE id = ? AND repair_id = ?', [(int) $o['file_id'], $id]) : null;
    render('ext/opravy/offer', ['title' => $offerId ? 'Nabídka firmy' : 'Oslovená firma', 'r' => $r, 'o' => $o, 'offerId' => $offerId, 'errors' => $errors, 'suppliers' => modf_suppliers(), 'file' => $file]);
};
$route('GET', '/admin/opravy/(\d+)/nabidka/nova', $oprOffer);
$route('POST', '/admin/opravy/(\d+)/nabidka/nova', $oprOffer);
$route('GET', '/admin/opravy/(\d+)/nabidka/(\d+)', $oprOffer);
$route('POST', '/admin/opravy/(\d+)/nabidka/(\d+)', $oprOffer);
$route('POST', '/admin/opravy/(\d+)/nabidka/(\d+)/smazat', function (int $id, int $offerId) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    $o = opr_offer_get($id, $offerId) ?? not_found();
    if (!opr_offers_editable($r)) {
        flash('Oslovené firmy jdou měnit jen u opravy ve stavu Poptávka.', 'error');
        redirect('/admin/opravy/' . $id . '#vyber');
    }
    $label = opr_supplier_label($o);
    opr_offer_delete($id, $offerId);
    audit('Smazání nabídky k opravě', $r['title'] . ' · ' . $label);
    flash('Firma je ze seznamu oslovených smazaná.');
    redirect('/admin/opravy/' . $id . '#vyber');
});
// Text poptávky pro firmy (výbor ho pošle e-mailem sám; web ho jen uchová u opravy a vytiskne v záznamu o výběru).
$route('POST', '/admin/opravy/(\d+)/poptavka', function (int $id) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    opr_inquiry_save($id, post('inquiry'));
    audit('Text poptávky k opravě', $r['title']);
    flash('Text poptávky je uložený.');
    redirect('/admin/opravy/' . $id . '#vyber');
});
// „Vybrat“: firma a cena z nabídky se převedou do opravy, stav opravy zůstává (objednání zapíše správce sám).
$route('POST', '/admin/opravy/(\d+)/vyber', function (int $id) {
    $me = require_admin();
    $r = opr_get($id) ?? not_found();
    if (!opr_offers_editable($r)) {
        flash('Dodavatele jde vybrat jen u opravy ve stavu Poptávka.', 'error');
        redirect('/admin/opravy/' . $id . '#vyber');
    }
    $o = opr_offer_get($id, (int) post('offer_id'));
    if (!$o) {
        flash('Vyberte firmu, které zakázku zadáte.', 'error');
        redirect('/admin/opravy/' . $id . '#vyber');
    }
    opr_offer_choose($id, (int) $o['id'], post('reason'), $me);
    $label = opr_supplier_label($o);
    audit('Výběr dodavatele opravy', $r['title'] . ' · ' . $label . ((float) $o['price'] > 0 ? ' · ' . modf_money((float) $o['price']) . ' bez DPH' : ''));
    flash('Vybraná firma: ' . $label . ' – do opravy je převzat dodavatel' . ((float) $o['price'] > 0 ? ' i odhad ceny (z nabídky, bez DPH)' : '') . '. Stav opravy se nemění; až firmu objednáte, přepněte ho na „Objednáno“.');
    redirect('/admin/opravy/' . $id . '#vyber');
});
// Záznam o výběru dodavatele k tisku (správci i kontrolní komise).
$route('GET', '/admin/opravy/(\d+)/vyber', function (int $id) {
    require_admin();
    $r = opr_get($id) ?? not_found();
    render('ext/opravy/vyber', ['title' => 'Záznam o výběru dodavatele – ' . $r['title'], 'r' => $r, 'offers' => opr_offers($id), 'choice' => opr_choice($id)]);
});
