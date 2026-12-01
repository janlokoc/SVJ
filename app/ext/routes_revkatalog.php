<?php
declare(strict_types=1);

// Revize → Z katalogu: výbor zaškrtne, co v domě má, a revize se založí s lhůtou podle přehledu MMR (app/revize_catalog_data.php).

$route('GET', '/admin/revize/katalog', function () {
    require_admin();
    $have = array_map('mb_strtolower', array_column(all('SELECT title FROM maintenance'), 'title'));
    render('ext/revkatalog/form', ['title' => 'Revize z katalogu', 'catalog' => revize_catalog(), 'have' => $have]);
});
$route('POST', '/admin/revize/katalog', function () {
    require_admin();
    $n = revize_catalog_add((array) ($_POST['k'] ?? []), (array) ($_POST['last'] ?? []));
    audit('revize_katalog', (string) $n);
    flash($n ? "Přidáno revizí: $n. U těch bez data posledního provedení doplňte termín." : 'Nic nového nepřibylo – zaškrtnuté revize už v evidenci jsou.');
    redirect('/admin/revize');
});
