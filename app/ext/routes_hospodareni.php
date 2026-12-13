<?php
// Hospodaření za rok (app/ext/hospodareni_lib.php). Edice Premium (PLAN_FEATURES 'platby', adresy /admin/hospodareni a /hospodareni).
// Kontrolní komise vidí vše (require_admin pustí jen GET), změny dělají správci. Vlastníci vidí jen zveřejněné roky a jen součty.

$hospYear = function (): int {
    $y = (int) ($_GET['rok'] ?? $_POST['rok'] ?? 0);
    return hosp_year_ok($y) ? $y : hosp_default_year();
};

$route('GET', '/admin/hospodareni', function () use ($hospYear) {
    $me = require_admin();
    $y = $hospYear();
    [$rec, $report] = hosp_view($y);
    $years = array_values(array_unique(array_merge([hosp_default_year(), (int) date('Y'), (int) date('Y') - 1],
        array_map('intval', array_column(all('SELECT year FROM hosp_years'), 'year')))));
    rsort($years);
    render('ext/hospodareni/admin', ['title' => 'Hospodaření za rok ' . $y, 'y' => $y, 'rec' => $rec, 'r' => $report, 'years' => $years,
        'open' => $rec['status'] === 'draft' ? hosp_open_checks($report['checks'], $rec['notes']) : [], 'assemblies' => hosp_upcoming_assemblies(),
        'readonly' => $me['role'] === 'kontrola']);
});

$route('POST', '/admin/hospodareni', function () use ($hospYear) {
    $me = require_admin();
    $y = $hospYear();
    $back = '/admin/hospodareni?rok=' . $y;
    $err = null;
    switch (post('do')) {
        case 'notes':
            $err = hosp_notes_save($y, post('comment'), (array) ($_POST['note'] ?? []));
            $ok = 'Poznámky jsou uložené.';
            break;
        case 'close':
            $err = hosp_notes_save($y, post('comment'), (array) ($_POST['note'] ?? [])) ?? hosp_close($y, $me);
            $ok = "Rok $y je uzavřený. Zpráva se už nezmění, i když se změní data webu.";
            break;
        case 'reopen':
            $err = hosp_reopen($y);
            $ok = "Rok $y je znovu otevřený.";
            break;
        case 'publish':
            $err = hosp_publish($y, true);
            $ok = 'Zpráva je zveřejněná pro přihlášené vlastníky (jen součty, bez stavu účtů jednotlivých bytů).';
            break;
        case 'unpublish':
            $err = hosp_publish($y, false);
            $ok = 'Zpráva už není zveřejněná.';
            break;
        case 'approve':
            $err = hosp_approve($y, post('date'), (int) post('event'));
            $ok = "Rok $y je schválený shromážděním a uzamčený.";
            break;
        case 'bank_public':
        case 'bank_private':
            q("DELETE FROM settings WHERE `key` = 'hosp_bank_public'");
            q("INSERT INTO settings (`key`, value) VALUES ('hosp_bank_public', ?)", [post('do') === 'bank_public' ? '1' : '0']);
            setting('__reset');
            $ok = post('do') === 'bank_public' ? 'Přihlášení vlastníci teď vidí pohyby na účtech domu – bez plátců, protiúčtů a zpráv z banky.' : 'Pohyby na účtech už vlastníci nevidí.';
            break;
        case 'assembly':
            $ev = (int) post('event');
            $n = $ev ? hosp_add_to_assembly($y, $ev, absolute_url('/hospodareni/' . $y)) : 0;
            if ($n) {
                audit('Hospodaření do programu shromáždění', $y . ' · ' . $n . ' bodů');
                flash('Do programu shromáždění ' . hosp_plural($n, 'přibyl', 'přibyly', 'přibylo') . " $n " . hosp_plural($n, 'bod', 'body', 'bodů') . ' s návrhem usnesení.');
                redirect('/admin/shromazdeni/' . $ev);
            }
            $err = $ev ? 'Body už v programu jsou.' : 'Vyberte shromáždění.';
            break;
        default:
            $err = 'Neznámá akce.';
    }
    if ($err === null) {
        audit('Hospodaření za rok', $y . ' · ' . post('do'));
        flash($ok);
    } else {
        flash($err, 'error');
    }
    redirect($back);
});

$route('GET', '/admin/hospodareni/rozpocet', function () use ($hospYear) {
    $me = require_admin();
    $y = (int) ($_GET['rok'] ?? 0);
    $y = hosp_year_ok($y) ? $y : (int) date('Y') + ((int) date('n') >= 10 ? 1 : 0);
    $plan = hosp_budget($y);
    if (isset($_GET['z'])) {
        $plan = hosp_budget_from_actual(hosp_report($y - 1));
        flash('Předvyplněno podle skutečnosti roku ' . ($y - 1) . ' (zaokrouhleno na stovky). Zkontrolujte a uložte.', 'info');
    }
    render('ext/hospodareni/budget', ['title' => 'Rozpočet na rok ' . $y, 'y' => $y, 'plan' => $plan, 'cmp' => hosp_budget_compare($y, hosp_report($y)),
        'errors' => [], 'readonly' => $me['role'] === 'kontrola']);
});
$route('POST', '/admin/hospodareni/rozpocet', function () {
    require_admin();
    $y = (int) post('rok');
    if (!hosp_year_ok($y)) {
        not_found();
    }
    $errors = hosp_budget_save($y, $_POST);
    if (!$errors) {
        audit('Rozpočet', (string) $y);
        flash('Rozpočet je uložený.');
        redirect('/admin/hospodareni/rozpocet?rok=' . $y);
    }
    render('ext/hospodareni/budget', ['title' => 'Rozpočet na rok ' . $y, 'y' => $y, 'plan' => ['income' => (array) ($_POST['income'] ?? []), 'expense' => (array) ($_POST['expense'] ?? [])],
        'cmp' => hosp_budget_compare($y, hosp_report($y)), 'errors' => $errors, 'readonly' => false]);
});

// Vlastníci: zveřejněné zprávy (jen přihlášení, jen součty).
$route('GET', '/hospodareni', function () {
    require_login();
    $years = hosp_published_years();
    if (!$years && hosp_bank_public()) {
        redirect('/hospodareni/ucty');
    }
    if (!$years) {
        render('error', ['title' => 'Hospodaření', 'message' => 'Výbor zatím žádnou zprávu o hospodaření nezveřejnil.']);
        return;
    }
    redirect('/hospodareni/' . $years[0]);
});
$route('GET', '/hospodareni/(\d{4})', function ($year) {
    require_login();
    $y = (int) $year;
    $years = hosp_published_years();
    if (!in_array($y, $years, true)) {
        not_found();
    }
    [$rec, $report] = hosp_view($y);
    render('ext/hospodareni/public', ['title' => 'Hospodaření za rok ' . $y, 'y' => $y, 'rec' => $rec, 'r' => hosp_public($report), 'years' => $years,
        'compare' => hosp_compare($y, $years), 'bankPublic' => hosp_bank_public()]);
});
// Pohyby na účtech domu pro vlastníky (návrh 37): jen když je výbor zapnul; bez plátců a údajů z banky.
$route('GET', '/hospodareni/ucty', function () {
    require_login();
    if (!hosp_bank_public()) {
        not_found();
    }
    $months = hosp_bank_months();
    $month = (string) ($_GET['mesic'] ?? '');
    if (!in_array($month, $months, true)) {
        $month = $months[0] ?? date('Y-m');
    }
    render('ext/hospodareni/ucty', ['title' => 'Účty domu', 'months' => $months, 'month' => $month, 'accounts' => hosp_bank_statement($month), 'years' => hosp_published_years()]);
});
