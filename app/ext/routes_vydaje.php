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
        'pending' => count(vyd_list(['stav' => 'pending'])), 'late' => count(vyd_list(['stav' => 'late'])), 'canApprove' => vyd_can_approve($me)]);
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
    $v = $id ? (vyd_get($id) ?? not_found()) : ['needs_approval' => (int) is_accountant($me)] + vyd_blank();   // fakturu od účetní schvaluje výbor, pokud to účetní nezruší
    if (!$id && ($rid = (int) ($_GET['oprava'] ?? 0)) && isset(vyd_repairs()[$rid])) {
        // Faktura k opravě: kategorie Opravy a dodavatel z opravy.
        $r = opr_get($rid);
        $v = array_merge($v, ['repair_id' => $rid, 'category' => 'opravy', 'supplier_id' => (int) $r['supplier_id'], 'supplier_name' => (string) $r['supplier_name'], 'description' => (string) $r['title']]);
    }
    $errors = [];
    $aiNote = null;
    if ($GLOBALS['METHOD'] === 'POST' && !$id && post('do') === 'ai' && function_exists('aifak_on') && aifak_on()) {
        // AI vytěžování faktury (app/ext/aifaktura_lib.php): jen návrh do formuláře, nic se neukládá.
        $v = array_merge($v, array_intersect_key($_POST, array_flip(['supplier_id', 'supplier_name', 'supplier_dic', 'number', 'issued_on', 'due_on', 'amount', 'category', 'pay_account', 'pay_vs', 'description', 'vat', 'status', 'paid_on', 'needs_approval', 'repair_id', 'contract_id'])));
        $v['amount'] = (float) str_replace([' ', ','], ['', '.'], (string) ($v['amount'] ?? 0));
        $file = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? store_upload($_FILES['file']) : ($_SESSION['vyd_ai_file'] ?? null);
        if (is_string($file)) {
            $errors[] = 'Soubor faktury: ' . $file;
        } elseif (!$file) {
            $errors[] = 'Vyberte soubor faktury (PDF nebo fotku), ze kterého má AI údaje vyčíst.';
        } else {
            if (($old = $_SESSION['vyd_ai_file'] ?? null) && $old[0] !== $file[0]) {
                @unlink(UPLOAD_DIR . '/' . basename((string) $old[0]));
                aifak_untrack((string) $old[0]);
            }
            $_SESSION['vyd_ai_file'] = $file;
            aifak_track((string) $file[0]);   // smaže se, když z něj do 2 dnů nevznikne faktura
            $r = aifak_extract(UPLOAD_DIR . '/' . basename((string) $file[0]), pathinfo((string) $file[0], PATHINFO_EXTENSION));
            if (isset($r['error'])) {
                $errors[] = $r['error'];
            } else {
                [$v, $filled] = aifak_fill($v, $r['fields']);
                $aiNote = ($filled ? 'Vyplněno z faktury: ' . count($filled) . ' ' . (count($filled) === 1 ? 'údaj' : (count($filled) < 5 ? 'údaje' : 'údajů')) . '. Zkontrolujte je podle faktury a uložte.' : 'Na faktuře se nenašlo nic, co by ve formuláři chybělo.')
                    . (isset($r['note']) ? ' ' . $r['note'] : '') . (!empty($r['demo']) ? ' (Ukázka bez AI.)' : '');
                audit('AI vytěžení faktury', mb_substr((string) $file[1], 0, 120));
            }
        }
        if ($errors) {
            http_response_code(422);
        }
    } elseif ($GLOBALS['METHOD'] === 'POST') {
        [$d, $errors] = vyd_validate($_POST);
        $file = null;
        if (!$errors && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = store_upload($_FILES['file']);
            if (is_string($file)) {
                $errors[] = 'Soubor faktury: ' . $file;
                $file = null;
            }
        }
        if (!$id && !$file && post('ai_file') === '1' && is_array($_SESSION['vyd_ai_file'] ?? null)) {
            $file = $_SESSION['vyd_ai_file'];   // soubor nahraný pro vytěžení AI se přiloží k faktuře
        }
        if (!$errors) {
            if ($id && post('remove_file') === '1' && !$file) {
                vyd_file_remove($id);
            }
            [$newId, $err] = vyd_save($d, $id, $me, $file);
            if ($err === null) {
                if (is_array($_SESSION['vyd_ai_file'] ?? null) && function_exists('aifak_untrack')) {
                    aifak_untrack((string) $_SESSION['vyd_ai_file'][0]);
                    if (($file[0] ?? null) !== $_SESSION['vyd_ai_file'][0]) {
                        @unlink(UPLOAD_DIR . '/' . basename((string) $_SESSION['vyd_ai_file'][0]));   // nahrazen jiným souborem
                    }
                }
                unset($_SESSION['vyd_ai_file']);
                if (function_exists('dph_check_invoice')) {
                    dph_check_invoice($newId);   // registr plátců DPH (app/ext/dph_lib.php); bez DIČ nic nedělá
                }
                if (function_exists('supw_ico_from_dic') && ($ico = supw_ico_from_dic((string) ($d['supplier_dic'] ?? '')))) {
                    // Hlídání dodavatele v rejstříku (app/ext/supw_lib.php): ověřit hned, pokud nebyl ověřen v posledním týdnu.
                    $sw = supw_for_dic((string) $d['supplier_dic']);
                    if (!$sw || (string) $sw['checked_at'] < date('Y-m-d H:i:s', time() - SUPW_EVERY_DAYS * 86400)) {
                        supw_refresh($ico, (string) ($d['supplier_name'] ?? ''));
                    }
                }
                $saved = vyd_get($newId);
                audit($id ? 'Úprava faktury' : 'Nová faktura', vyd_supplier_label($saved) . ' · ' . modf_money((float) $saved['amount'], 2) . ($saved['approval'] === 'pending' ? ' · ke schválení' : ''));
                flash('Uloženo.' . ($saved['approval'] === 'pending' ? ($v['approval'] === 'approved' ? ' Změnila se částka, dodavatel nebo účet pro platbu, faktura proto znovu čeká na schválení.' : ' Faktura čeká na schválení výborem; schvalovatelé dostali e-mail.') : ''));
                redirect('/admin/vydaje/' . $newId);
            }
            if ($file && ($file[0] ?? '') !== ($_SESSION['vyd_ai_file'][0] ?? null)) {
                @unlink(UPLOAD_DIR . '/' . basename((string) $file[0]));
            }
            $errors[] = $err;
        }
        http_response_code(422);
        $v = array_merge($v, $d);
    }
    render('ext/vydaje/form', ['title' => $id ? 'Faktura' . ($v['number'] !== '' ? ' ' . $v['number'] : '') . ' – ' . vyd_supplier_label($v) : 'Nová faktura', 'v' => $v, 'id' => $id, 'errors' => $errors, 'aiNote' => $aiNote, 'aiFile' => !$id ? ($_SESSION['vyd_ai_file'] ?? null) : null, 'suppliers' => modf_suppliers(),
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
