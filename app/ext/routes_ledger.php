<?php
declare(strict_types=1);

// Konto bytu z účetnictví: import XML exportu POHODY (app/ext/ledger_lib.php). Náhled → uložení.

$route('POST', '/admin/platby/pohoda', function () {
    $me = require_admin();
    ledger_ready();
    // K chybě souboru odkaz na návod (jen když je článek pro dům viditelný).
    $helpLink = function (): void {
        if (function_exists('help_visible') && help_visible('pohoda-konto')) {
            flash_link('/admin/napoveda/pohoda-konto', 'Jak udělat export v POHODĚ');
        }
    };
    if (post('do') === 'save') {
        $p = $_SESSION['ledger_preview'] ?? null;
        unset($_SESSION['ledger_preview']);
        if (!$p) {
            flash('Náhled už neplatí (vypršelo přihlášení, nebo jste ho mezitím uložili v jiném okně) – tímto krokem se nic neuložilo. Vyberte XML soubor z POHODY znovu a klikněte na Zkontrolovat soubor.', 'error');
            redirect('/admin/platby#pohoda');
        }
        $parsed = ledger_pohoda_parse((string) base64_decode($p['data'], true));
        if (is_string($parsed)) {
            flash($parsed, 'error');
            $helpLink();
            redirect('/admin/platby#pohoda');
        }
        $r = ledger_import($parsed, 'pohoda', $p['file'], (int) $me['id']);
        flash(ledger_import_message($parsed, $r), $r['unmatched'] ? 'info' : 'ok');
        redirect('/admin/platby#pohoda');
    }
    $f = $_FILES['file'] ?? null;
    $problem = import_upload_problem($f, LEDGER_MAX_BYTES, '20 MB');
    $data = $problem === '' ? (string) file_get_contents($f['tmp_name']) : '';
    $parsed = $problem === '' ? ledger_pohoda_parse($data) : $problem . LEDGER_EXPECTED;
    if (is_string($parsed)) {
        flash($parsed, 'error');
        $helpLink();
        redirect('/admin/platby#pohoda');
    }
    $_SESSION['ledger_preview'] = ['data' => base64_encode($data), 'file' => basename((string) $f['name']), 'summary' => ledger_preview($parsed)];
    redirect('/admin/platby#pohoda');
});
