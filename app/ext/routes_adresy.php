<?php
declare(strict_types=1);

// Korespondenční adresy vlastníků (app/ext/adresy_lib.php): přehled pro výbor a vlastní adresa v Můj účet.

$route('GET', '/admin/adresy', function () {
    require_admin();
    render('ext/adresy/list', ['title' => 'Korespondenční adresy', 'o' => adr_overview(), 'ask' => count(adr_to_ask()), 'errors' => [], 'open' => '', 'in' => []]);
});
$route('POST', '/admin/adresy', function () {
    $me = require_admin();
    if (post('do') === 'ask') {
        $n = adr_ask();
        audit('Dotaz na korespondenční adresu', (string) $n);
        flash($n ? 'Dotaz jsme odeslali. Příjemců: ' . $n . '.' : 'Všech vlastníků s e-mailem jsme se už zeptali.');
        redirect('/admin/adresy');
    }
    if (post('do') === 'drop') {
        q("DELETE FROM owner_addresses WHERE id = ? AND source IN ('vlastnik','vybor')", [(int) post('id')]);
        audit('Korespondenční adresa smazána', '#' . (int) post('id'));
        flash('Adresa je smazaná.');
        redirect('/admin/adresy');
    }
    $o = adr_overview();
    $key = post('key');
    $row = $o['rows'][$key] ?? null;
    // Jméno hlídá, že se seznam mezitím nezměnil a adresa se nezapíše jinému vlastníkovi.
    if (!$row || $row['name'] !== post('name')) {
        flash('Seznam vlastníků se mezitím změnil. Zkuste to prosím znovu.', 'error');
        redirect('/admin/adresy');
    }
    $unitId = (int) $row['unit']['id'];
    if (post('do') === 'delete') {
        adr_forget($unitId, $row['name']);
        audit('Korespondenční adresa smazána', unit_name($row['unit']));
        flash('Korespondenční adresa je smazaná. Dopisy půjdou na adresu z katastru.');
        redirect('/admin/adresy');
    }
    [$a, $err] = adr_input($_POST, $row['name']);
    if ($err !== '') {
        http_response_code(422);
        render('ext/adresy/list', ['title' => 'Korespondenční adresy', 'o' => $o, 'ask' => count(adr_to_ask()), 'errors' => [unit_name($row['unit']) . ', ' . $row['name'] . ': ' . $err . '.'], 'open' => $key, 'in' => $_POST]);
        return;
    }
    adr_save($unitId, 'vybor', $a, (int) $me['id']);
    audit('Korespondenční adresa zapsána', unit_name($row['unit']));
    flash('Korespondenční adresa je uložená.');
    redirect('/admin/adresy');
});

// Vlastník si zadá svou adresu sám. Platí pro všechny jeho jednotky.
$route('POST', '/muj-ucet/adresa', function () {
    $u = require_login();
    adr_can($u) || not_found();
    if (post('do') === 'delete') {
        adr_ready();
        q("DELETE FROM owner_addresses WHERE user_id = ? AND source = 'vlastnik'", [$u['id']]);
        audit('Korespondenční adresa smazána', 'vlastní');
        flash('Korespondenční adresa je smazaná.');
        redirect('/muj-ucet#korespondencni-adresa');
    }
    [$a, $err] = adr_input($_POST, (string) $u['name']);
    if ($err !== '') {
        $_SESSION['adr_in'] = ['street' => mb_substr(post('street'), 0, 120), 'city' => mb_substr(post('city'), 0, 120)];
        flash('Adresu jsme neuložili: ' . $err . '.', 'error');
        redirect('/muj-ucet#korespondencni-adresa');
    }
    adr_save_mine($u, $a);
    audit('Korespondenční adresa zapsána', 'vlastní');
    flash('Korespondenční adresa je uložená. Vidí ji jen výbor.');
    redirect('/muj-ucet#korespondencni-adresa');
});
