<?php
// Účetní deník – podklad pro účetní (app/ext/denik_lib.php). Edice Premium podle adresy /admin/vydaje (PLAN_FEATURES 'vydaje').
// Kontrolní komise vidí vše (require_admin pustí jen GET), změny dělají správci.

$ucdYear = function (): int {
    $y = (int) ($_GET['rok'] ?? $_POST['rok'] ?? 0);
    return hosp_year_ok($y) ? $y : hosp_default_year();
};

$route('GET', '/admin/vydaje/denik', function () use ($ucdYear) {
    require_admin();
    $y = $ucdYear();
    $txs = ucd_txs($y);
    $journal = ucd_journal($y, $txs);
    $months = array_values(array_unique(array_map(fn($r) => substr($r['date'], 5, 2), $journal)));
    $month = in_array($_GET['mesic'] ?? '', $months, true) ? (string) $_GET['mesic'] : (string) (end($months) ?: '');
    $years = array_values(array_unique([hosp_default_year(), (int) date('Y'), (int) date('Y') - 1, $y]));
    rsort($years);
    render('ext/denik/admin', ['title' => 'Účetní deník ' . $y, 'y' => $y, 'years' => $years, 'open' => ucd_open($y, UCD_PAGE, $txs), 'openCount' => count(array_filter($txs, fn($t) => $t['kind'] === '')),
        'txCount' => count($txs), 'journal' => $journal, 'ledger' => ucd_ledger($journal), 'checks' => ucd_checks($y, $txs, $journal), 'months' => $months, 'month' => $month,
        'accounts' => ucd_accounts(), 'readonly' => is_audit(), 'suppliers' => modf_suppliers()]);
});

$route('POST', '/admin/vydaje/denik', function () use ($ucdYear) {
    $me = require_admin();
    $y = $ucdYear();
    $back = '/admin/vydaje/denik?rok=' . $y;
    switch (post('do')) {
        case 'confirm':
            $n = 0;
            $err = null;
            foreach ((array) ($_POST['kind'] ?? []) as $id => $pick) {
                if (is_string($pick) && $pick !== '') {
                    $e = ucd_confirm((int) $id, $pick, $me);
                    $e === null ? $n++ : $err = $e;
                }
            }
            if ($n) {
                audit('Účetní deník: zařazení plateb', $y . ' · ' . $n);
            }
            $done = $n . ' ' . hosp_plural($n, 'platba je zařazená', 'platby jsou zařazené', 'plateb je zařazených') . '.';
            flash($err !== null ? ($n ? $done . ' ' : '') . 'Něco se uložit nepodařilo: ' . $err : ($n ? $done : 'Vyberte druh aspoň u jedné platby.'), $err !== null || !$n ? 'error' : 'ok');
            break;
        case 'reopen':
            if (ucd_reopen((int) post('tx'))) {
                audit('Účetní deník: platba vrácena k zařazení', 'B' . (int) post('tx'));
                flash('Platba znovu čeká na zařazení.');
            }
            break;
        case 'ai':
            if (!ucd_ai_on()) {
                not_found();
            }
            $r = ucd_ai($y);
            if (isset($r['error'])) {
                flash($r['error'], 'error');
            } else {
                audit('Účetní deník: návrh AI', $y . ' · ' . $r['count']);
                flash($r['count'] ? 'AI navrhla druh u ' . $r['count'] . ' z ' . $r['asked'] . ' plateb. Zkontrolujte ho a potvrďte.' : 'AI z textu plateb druh nepoznala. Vyberte ho prosím sami.');
            }
            break;
        case 'souhlas':
            $err = dpaz_agree($me, post('opravneni') === '1');
            flash($err ?? 'Hotovo, smlouva je doplněná. Potvrzení jsme poslali správcům webu e-mailem.', $err !== null ? 'error' : 'ok');
            break;
        case 'accounts':
            $err = ucd_accounts_save((array) ($_POST['acc'] ?? []));
            if ($err === null) {
                audit('Účetní deník: účty');
            }
            flash($err ?? 'Účty jsou uložené, deník se podle nich přepočítal.', $err !== null ? 'error' : 'ok');
            $back .= '#ucty';
            break;
    }
    redirect($back);
});

$route('GET', '/admin/vydaje/denik/export', function () use ($ucdYear) {
    require_admin();
    $y = $ucdYear();
    audit('Export účetního deníku', (string) $y);
    header_remove('Content-Security-Policy');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ucetni-denik-' . $y . '.csv"');
    echo vyd_csv(ucd_csv_rows(ucd_journal($y)));
    exit;
});
