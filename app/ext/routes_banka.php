<?php
// Bankovní účty ve Fio (app/ext/fio_lib.php): připojení účtů tokenem, zůstatky, pohyby, platební příkazy z Výdajů.
// Edice: jako Platby na jednotku (plan_has('platby')); příkazy k fakturám jen s modulem Výdaje.

// Výpis k účtu u jiné banky: načte soubor z formuláře a řekne, jak to dopadlo.
$stmtUpload = function (int $id, string $name): void {
    $file = $_FILES['statement'] ?? null;
    $problem = import_upload_problem($file, BANK_STMT_MAX_BYTES, '5 MB');
    $data = $problem === '' ? (string) file_get_contents((string) $file['tmp_name']) : '';
    if ($problem === '' && ($kind = import_file_kind($data)) !== '') {
        $problem = "Soubor je $kind, ne výpis z banky.";
    }
    [$ok, $text] = $problem === '' ? bank_stmt_import($id, $data) : [false, $problem];
    if ($ok) {
        audit('Bankovní účty: výpis nahrán', $name);
    }
    flash($ok ? 'Načteno – ' . $text . '.' : $text . ' Podporované formáty: CAMT.053 (XML), MT940, GPC/ABO a CSV.', $ok ? 'ok' : 'error');
};
$fioPage = function () use ($stmtUpload) {
    $me = require_admin();
    if (function_exists('plan_has') && !plan_has('platby')) {
        redirect('/admin/platby');
    }
    $errors = [];
    $form = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        $action = post('action');
        $id = (int) post('id');
        if ($action === 'save') {
            [$newId, $errors] = fio_account_save($_POST, $id && fio_account($id) ? $id : 0);
            if (!$errors) {
                audit('Bankovní účty: ' . ($id ? 'úprava účtu' : 'připojení účtu'), (string) post('name'));
                $acc = fio_account($newId);
                if (fio_token($newId) !== '') {
                    [$ok, $text] = fio_sync($newId);
                    flash($ok ? 'Účet ' . $acc['name'] . ' je propojený: ' . $text . '. Dál se pohyby stahují samy jednou denně.' : 'Účet je uložený, ale stažení se nepovedlo: ' . $text, $ok ? 'ok' : 'error');
                }
                redirect('/admin/banka');
            }
            $form = $_POST + ['id' => $id];
        }
        if ($action === 'sync' && fio_account($id)) {
            [$ok, $text] = fio_sync($id);
            flash($ok ? 'Staženo: ' . $text . '.' : $text, $ok ? 'ok' : 'error');
            redirect('/admin/banka');
        }
        // Účet u jiné banky: pohyby a zůstatek z nahraného výpisu (app/ext/bankstmt_lib.php).
        if ($action === 'stmt_add') {
            [$newId, $errors] = bank_stmt_account_save($_POST);
            if (!$errors) {
                audit('Bankovní účty: účet z výpisu', (string) post('name'));
                if (($_FILES['statement']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $stmtUpload($newId, (string) (fio_account($newId)['name'] ?? ''));
                } else {
                    flash('Účet je založený. Teď k němu nahrajte výpis z bankovnictví.', 'ok');
                }
                redirect('/admin/banka#vypis-' . $newId);
            }
        }
        if (in_array($action, ['api_connect', 'api_sync', 'api_disconnect'], true) && ($acc = fio_account($id)) && ($acc['provider'] ?? '') === 'vypis'
            && function_exists('bankapi_config') && bankapi_config((string) $acc['bank_code'])) {
            // Přímé API banky (app/ext/bankapi_lib.php) – jen u bank, které provozovatel zapnul v config.php.
            if ($action === 'api_connect' && ($to = bankapi_authorize_url($id))) {
                audit('Bankovní účty: souhlas v bance', $acc['name']);
                redirect_external($to, 'Pokračovat do banky');   // ne hlavičkou Location: CSP form-action 'self'
            }
            if ($action === 'api_sync') {
                [$ok, $text] = bankapi_sync($id);
                flash($ok ? 'Staženo ' . $text . '.' : $text, $ok ? 'ok' : 'error');
            }
            if ($action === 'api_disconnect') {
                bankapi_disconnect($id);
                audit('Bankovní účty: odpojení od banky', $acc['name']);
                flash('Účet je odpojený od banky; dál můžete nahrávat výpisy. Souhlas v bance případně odvolejte i v internetovém bankovnictví.');
            }
            redirect('/admin/banka');
        }
        if ($action === 'stmt_upload' && ($acc = fio_account($id)) && ($acc['provider'] ?? '') === 'vypis') {
            $stmtUpload($id, (string) $acc['name']);
            redirect('/admin/banka#vypis-' . $id);
        }
        // Starší historie než 90 dní: Fio ji vydá jen krátce po povolení v internetovém bankovnictví.
        if ($action === 'history' && ($acc = fio_account($id)) && (int) $acc['active']) {
            $from = fio_history_from((string) post('from'));
            if ($from === null) {
                flash('Zadejte den, od kterého chcete pohyby stáhnout (nejpozději včera).', 'error');
            } else {
                [$ok, $text] = fio_sync($id, null, $from);
                if ($ok) {
                    audit('Bankovní účty: starší historie', $acc['name'] . ' od ' . $from);
                }
                flash($ok ? 'Starší historie od ' . cz_date($from) . ' stažena: ' . $text . '.' : $text, $ok ? 'ok' : 'error');
            }
            redirect('/admin/banka#historie');
        }
        if ($action === 'disconnect' && ($acc = fio_account($id))) {
            fio_account_disconnect($id);
            audit('Bankovní účty: odpojení účtu', (string) $acc['name']);
            flash('Účet ' . $acc['name'] . ' je odpojený a token smazaný. Stažené pohyby zůstaly. Token zrušte i v internetovém bankovnictví Fio.', 'info');
            redirect('/admin/banka');
        }
    }
    bank_ready();
    vyd_ready();   // pohyby se spojují s fakturami (LEFT JOIN vyd_invoices)
    $edit = isset($_GET['upravit']) ? fio_account((int) $_GET['upravit']) : null;
    $tx = all('SELECT t.*, a.name AS account_name, un.entrance, un.number, v.supplier_name, v.number AS invoice_number FROM bank_tx t LEFT JOIN bank_accounts a ON a.id = t.account_id
        LEFT JOIN units un ON un.id = t.unit_id LEFT JOIN vyd_invoices v ON v.id = t.invoice_id ORDER BY t.tx_date DESC, t.id DESC LIMIT 50');
    render('ext/bank/fio', ['title' => 'Bankovní účty', 'accounts' => fio_accounts(), 'tx' => $tx, 'errors' => $errors, 'form' => $form, 'edit' => $edit, 'me' => $me]);
};
$route('GET', '/admin/banka', $fioPage);
$route('GET', '/admin/banka/api-navrat', function () {
    require_admin();
    if (!function_exists('bankapi_callback')) {
        not_found();
    }
    [$id, $err] = bankapi_callback((string) ($_GET['code'] ?? ''), (string) ($_GET['state'] ?? ''));
    if ($err === null) {
        $acc = fio_account($id);
        audit('Bankovní účty: propojeno s bankou', (string) ($acc['name'] ?? ''));
        [$ok, $text] = bankapi_sync($id);
        flash('Účet je propojený s bankou' . ($ok ? ': ' . $text . '. Dál se pohyby stahují samy jednou denně.' : ', ale první stažení se nepovedlo: ' . $text), $ok ? 'ok' : 'error');
    } else {
        flash($err, 'error');
    }
    redirect('/admin/banka');
});
$route('POST', '/admin/banka', $fioPage);

/** Faktury → platební příkazy do Fio (do=send) nebo soubor Fio XML ke stažení (do=file). */
$route('POST', '/admin/vydaje/do-banky', function () {
    $me = require_admin();
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $back = (int) post('back') ? '/admin/vydaje/' . (int) post('back') . '#banka' : '/admin/vydaje?stav=unpaid';
    $accId = (int) post('account_id');
    if (!$ids) {
        flash('Zaškrtněte faktury, které chcete zaplatit.', 'error');
        redirect($back);
    }
    if (post('do') === 'file') {
        $acc = fio_account($accId);
        [$ok, $skipped] = fio_pick_invoices($ids);
        if (!$acc || $acc['number'] === '' || !$ok) {
            flash(!$ok ? 'Žádnou z vybraných faktur nejde zaplatit' . ($skipped ? ': ' . implode(' ', $skipped) : '.') : 'Číslo účtu zatím neznáme – nejdřív v Bankovních účtech stáhněte pohyby.', 'error');
            redirect($back);
        }
        foreach ($ok as $v) {
            fio_order_log($v, $accId, 'file', '', 'soubor ke stažení', $me);
        }
        audit('Faktury: soubor platebních příkazů', count($ok) . ' faktur, účet ' . $acc['name']);
        header_remove('Content-Security-Policy');
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="prikazy-fio-' . date('Y-m-d') . '.xml"');
        echo fio_order_xml($acc, $ok);
        exit;
    }
    [$ok, $text] = fio_send_orders($accId, $ids, $me);
    audit('Faktury: příkazy do Fio', ($ok ? 'odesláno' : 'neodesláno') . ' · ' . mb_substr($text, 0, 150));
    flash($text, $ok ? 'ok' : 'error');
    redirect($back);
});
