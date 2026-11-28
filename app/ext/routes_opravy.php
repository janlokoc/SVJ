<?php
// Opravy a pojistné události (app/ext/opravy_lib.php). Edice Standard (PLAN_FEATURES 'opravy' podle adresy /admin/opravy).
// Kontrolní komise vidí vše (require_admin pustí jen GET), změny dělají správci.

$route('GET', '/admin/opravy', function () {
    require_admin();
    $years = opr_years();
    $f = ['rok' => isset($_GET['rok']) ? (int) $_GET['rok'] : (int) date('Y'), 'stav' => isset(OPR_STATUS[$_GET['stav'] ?? '']) ? (string) $_GET['stav'] : '',
        'pojistne' => ($_GET['pojistne'] ?? '') === '1', 'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100)];
    $rows = opr_list($f);
    render('ext/opravy/list', ['title' => 'Opravy a pojistné události', 'rows' => $rows, 'f' => $f, 'years' => $years, 'totals' => opr_totals($rows),
        'yearTotals' => $f['rok'] ? opr_totals(opr_list(['rok' => $f['rok']])) : null]);
});

$oprForm = function (int $id = 0) {
    $me = require_admin();
    $r = $id ? (opr_get($id) ?? not_found()) : opr_blank();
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
    render('ext/opravy/form', ['title' => $id ? $r['title'] : 'Nová oprava', 'r' => $r, 'id' => $id, 'errors' => $errors, 'suppliers' => modf_suppliers(), 'units' => all_units(),
        'contracts' => opr_insurance_contracts(), 'planItems' => opr_plan_items((int) $r['plan_repair_id']), 'files' => $id ? opr_files($id) : [], 'invoices' => $vydaje, 'ticket' => $ticket]);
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
