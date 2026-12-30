<?php
declare(strict_types=1);

// Kniha pohledávek (app/ext/kniha_lib.php): vlastník za svou jednotku, výbor za dům, nahrání z účetnictví tabulkou CSV.
// Přístup podle edice hlídá index.php (PLAN_FEATURES 'platby' – adresy /platby/… a /admin/platby/…).

// Vlastník (nebo správce) – jedna jednotka po letech.
$route('GET', '/platby/kniha/(\d+)', function (int $unitId) {
    $u = require_login();
    $unit = one('SELECT * FROM units WHERE id = ?', [$unitId]);
    if (!$unit || !($u['role'] === 'admin' || is_accountant($u) || (pay_state_visible($u) && in_array($unitId, array_map('intval', my_unit_ids()), true)))) {
        not_found();
    }
    $years = kniha_years($unitId);
    $year = (int) ($_GET['rok'] ?? 0);
    if (!in_array($year, $years, true)) {
        $year = $years[0] ?? (int) date('Y');
    }
    render('ext/ledger/kniha_unit', ['title' => 'Kniha pohledávek – ' . unit_name($unit), 'unit' => $unit, 'years' => $years, 'book' => kniha_unit($unitId, $year), 'admin' => $u['role'] === 'admin' || is_accountant($u)]);
});

// Výbor – celý dům; ?csv=1 stáhne tabulku.
$route('GET', '/admin/platby/kniha', function () {
    require_admin();
    $book = kniha_house();
    if (($_GET['csv'] ?? '') === '1') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kniha-pohledavek-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        echo kniha_house_csv($book);
        exit;
    }
    render('ext/ledger/kniha_house', ['title' => 'Kniha pohledávek', 'book' => $book]);
});

$route('GET', '/admin/platby/tabulka-vzor.csv', function () {
    require_admin();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="konto-bytu-vzor.csv"');
    echo kniha_csv_sample();
    exit;
});

// Nahrání tabulky z účetnictví: náhled → uložení (stejný postup jako u POHODY).
$route('POST', '/admin/platby/tabulka', function () {
    $me = require_admin();
    ledger_ready();
    if (post('do') === 'cancel') {
        unset($_SESSION['ledger_csv_preview']);
        redirect('/admin/ucetnictvi#tabulka');
    }
    if (post('do') === 'save') {
        $p = $_SESSION['ledger_csv_preview'] ?? null;
        unset($_SESSION['ledger_csv_preview']);
        $parsed = $p ? kniha_csv_parse((string) base64_decode((string) $p['data'], true)) : null;
        if (!is_array($parsed)) {
            flash('Náhled už neplatí (vypršelo přihlášení, nebo jste ho mezitím uložili v jiném okně) – tímto krokem se nic neuložilo. Vyberte tabulku znovu a klikněte na Zkontrolovat tabulku.', 'error');
            redirect('/admin/ucetnictvi#tabulka');
        }
        $r = ledger_import($parsed, 'csv', (string) $p['file'], (int) $me['id']);
        flash('Uloženo dokladů: ' . $r['saved'] . ' (pohledávek ' . count($parsed['receivables']) . ', plateb ' . count($parsed['payments']) . '), jednotek ' . $r['units'] . '.'
            . ($r['unmatched'] ? ' Bez jednotky zůstalo ' . $r['unmatched'] . ' dokladů – doplňte variabilní symboly u jednotek a tabulku nahrajte znovu.' : '')
            . ' Vlastníci je vidí v Platby a zálohy.', $r['unmatched'] ? 'info' : 'ok');
        flash_link('/admin/platby/kniha', 'Otevřít knihu pohledávek');
        redirect('/admin/ucetnictvi#tabulka');
    }
    $f = $_FILES['file'] ?? null;
    $problem = import_upload_problem($f, LEDGER_MAX_BYTES, '20 MB');
    $data = $problem === '' ? (string) file_get_contents($f['tmp_name']) : '';
    $parsed = $problem === '' ? kniha_csv_parse($data) : $problem . KNIHA_CSV_EXPECTED;
    if (is_string($parsed)) {
        flash($parsed, 'error');
        if (function_exists('help_visible') && help_visible('konto-z-tabulky')) {
            flash_link('/admin/napoveda/konto-z-tabulky', 'Jak tabulku připravit');
        }
        redirect('/admin/ucetnictvi#tabulka');
    }
    $_SESSION['ledger_csv_preview'] = ['data' => base64_encode($data), 'file' => basename((string) $f['name']), 'summary' => ledger_preview($parsed), 'errors' => array_slice($parsed['errors'], 0, 30), 'errorCount' => count($parsed['errors'])];
    redirect('/admin/ucetnictvi#tabulka');
});
