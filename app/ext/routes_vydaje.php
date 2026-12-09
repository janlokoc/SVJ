<?php
// Faktury a výdaje SVJ (app/ext/vydaje_lib.php). Edice Premium (PLAN_FEATURES 'vydaje' podle adresy /admin/vydaje).
// Kontrolní komise vidí vše včetně souborů faktur (require_admin pustí jen GET), změny dělají správci.

$route('GET', '/admin/vydaje', function () {
    $me = require_admin();
    $f = ['rok' => isset($_GET['rok']) ? (int) $_GET['rok'] : (int) date('Y'), 'kategorie' => isset(VYD_CATEGORIES[$_GET['kategorie'] ?? '']) ? (string) $_GET['kategorie'] : '',
        'stav' => in_array($_GET['stav'] ?? '', ['unpaid', 'paid', 'pending', 'late'], true) ? (string) $_GET['stav'] : ''];
    $year = $f['rok'] ?: (int) date('Y');
    $summary = vyd_summary($year);
    render('ext/vydaje/list', ['title' => 'Faktury a výdaje', 'rows' => vyd_list($f), 'f' => $f, 'years' => vyd_years(), 'year' => $year, 'summary' => $summary,
        'chart' => vyd_chart($summary), 'pending' => count(vyd_list(['stav' => 'pending'])), 'late' => count(vyd_list(['stav' => 'late'])), 'canApprove' => vyd_can_approve($me)]);
});
$route('GET', '/admin/vydaje/export', function () {
    require_admin();
    $year = (int) ($_GET['rok'] ?? date('Y'));
    $year = $year >= 1990 && $year <= 2100 ? $year : (int) date('Y');
    audit('Export faktur a výdajů', (string) $year);
    header_remove('Content-Security-Policy');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="faktury-a-vydaje-' . $year . '.csv"');
    echo vyd_csv(vyd_csv_rows($year));
    exit;
});

$vydForm = function (int $id = 0) {
    $me = require_admin();
    $v = $id ? (vyd_get($id) ?? not_found()) : vyd_blank();
    if (!$id && ($rid = (int) ($_GET['oprava'] ?? 0)) && isset(vyd_repairs()[$rid])) {
        // Faktura k opravě: kategorie Opravy a dodavatel z opravy.
        $r = opr_get($rid);
        $v = array_merge($v, ['repair_id' => $rid, 'category' => 'opravy', 'supplier_id' => (int) $r['supplier_id'], 'supplier_name' => (string) $r['supplier_name'], 'description' => (string) $r['title']]);
    }
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        [$d, $errors] = vyd_validate($_POST);
        $file = null;
        if (!$errors && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = store_upload($_FILES['file']);
            if (is_string($file)) {
                $errors[] = 'Soubor faktury: ' . $file;
                $file = null;
            }
        }
        if (!$errors) {
            if ($id && post('remove_file') === '1' && !$file) {
                vyd_file_remove($id);
            }
            [$newId, $err] = vyd_save($d, $id, $me, $file);
            if ($err === null) {
                if (function_exists('dph_check_invoice')) {
                    dph_check_invoice($newId);   // registr plátců DPH (app/ext/dph_lib.php); bez DIČ nic nedělá
                }
                $saved = vyd_get($newId);
                audit($id ? 'Úprava faktury' : 'Nová faktura', vyd_supplier_label($saved) . ' · ' . modf_money((float) $saved['amount'], 2) . ($saved['approval'] === 'pending' ? ' · ke schválení' : ''));
                flash('Uloženo.' . ($saved['approval'] === 'pending' ? ($v['approval'] === 'approved' ? ' Změnila se částka nebo dodavatel, faktura proto znovu čeká na schválení.' : ' Faktura čeká na schválení výborem; schvalovatelé dostali e-mail.') : ''));
                redirect('/admin/vydaje/' . $newId);
            }
            if ($file) {
                @unlink(UPLOAD_DIR . '/' . basename((string) $file[0]));
            }
            $errors[] = $err;
        }
        http_response_code(422);
        $v = array_merge($v, $d);
    }
    render('ext/vydaje/form', ['title' => $id ? 'Faktura' . ($v['number'] !== '' ? ' ' . $v['number'] : '') . ' – ' . vyd_supplier_label($v) : 'Nová faktura', 'v' => $v, 'id' => $id, 'errors' => $errors, 'suppliers' => modf_suppliers(),
        'repairs' => vyd_repairs(), 'contracts' => vyd_contracts(), 'canApprove' => vyd_can_approve($me), 'approvers' => vyd_approvers()]);
};
$route('GET', '/admin/vydaje/nova', $vydForm);
$route('POST', '/admin/vydaje/nova', $vydForm);
$route('GET', '/admin/vydaje/(\d+)', $vydForm);
$route('POST', '/admin/vydaje/(\d+)', $vydForm);

$route('POST', '/admin/vydaje/(\d+)/schvalit', function (int $id) {
    $me = require_admin();
    $v = vyd_get($id) ?? not_found();
    $err = vyd_approve($id, $me);
    if ($err) {
        flash($err, 'error');
    } else {
        audit('Schválení faktury', vyd_supplier_label($v) . ' · ' . modf_money((float) $v['amount'], 2));
        flash('Faktura je schválená.');
    }
    redirect(post('back') === 'list' ? '/admin/vydaje?stav=pending' : '/admin/vydaje/' . $id);
});
$route('POST', '/admin/vydaje/(\d+)/zaplaceno', function (int $id) {
    require_admin();
    $v = vyd_get($id) ?? not_found();
    $err = vyd_mark_paid($id, post('paid_on'));
    if ($err) {
        flash($err, 'error');
    } else {
        audit('Faktura zaplacena', vyd_supplier_label($v) . ' · ' . modf_money((float) $v['amount'], 2));
        flash('Faktura je označená jako zaplacená.');
    }
    redirect(post('back') === 'list' ? '/admin/vydaje' : '/admin/vydaje/' . $id);
});
$route('POST', '/admin/vydaje/(\d+)/smazat', function (int $id) {
    require_admin();
    $v = vyd_get($id) ?? not_found();
    vyd_delete($id);
    audit('Smazání faktury', vyd_supplier_label($v) . ' · ' . modf_money((float) $v['amount'], 2));
    flash('Faktura je smazaná.');
    redirect('/admin/vydaje');
});
$route('GET', '/admin/vydaje/(\d+)/soubor', function (int $id) {
    require_admin();
    $v = vyd_get($id) ?? not_found();
    opr_send_file((string) $v['filename'], (string) $v['original_name']);
});
