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

// Profil domu: co v domě je – podle toho se nabízí katalog revizí a hlídá úplnost (app/ext/profil_lib.php).
$profilPage = function () {
    $admin = require_admin();
    if ($GLOBALS['METHOD'] === 'POST' && post('do') === 'public') {
        revdom_save(post('revize_public') === '1');
        audit('Revize pro vlastníky', revdom_on() ? 'zapnuto' : 'vypnuto', (int) $admin['id']);
        flash(revdom_on() ? 'Přihlášení obyvatelé teď vidí přehled revizí (Pro obyvatele → Revize domu).' : 'Přehled revizí obyvatelé nevidí.');
        redirect('/admin/revize/profil-domu');
    }
    if ($GLOBALS['METHOD'] === 'POST') {
        profil_save((array) ($_POST['p'] ?? []));
        audit('Profil domu', implode(', ', array_map(fn($k, $v) => $k . '=' . ($v === '' ? '?' : $v), array_keys(profil_get()), profil_get())), (int) $admin['id']);
        $missing = count(profil_missing_revisions());
        flash('Profil domu je uložený.' . ($missing ? ' Podle něj v evidenci chybí revize: ' . $missing . '. Přidejte je z katalogu.' : ''));
        redirect($missing ? '/admin/revize/katalog' : '/admin/revize/profil-domu');
    }
    render('ext/revkatalog/profil', ['title' => 'Profil domu', 'profil' => profil_get(), 'missing' => profil_missing_revisions()]);
};
$route('GET', '/admin/revize/profil-domu', $profilPage);
$route('POST', '/admin/revize/profil-domu', $profilPage);

$pasportPage = function () {
    $admin = require_admin();
    if ($GLOBALS['METHOD'] === 'POST') {
        pasport_save((array) ($_POST['p'] ?? []));
        [$done, $total] = pasport_progress();
        audit('Pasport domu', 'vyplněno ' . $done . ' z ' . $total, (int) $admin['id']);
        flash('Pasport domu je uložený.');
        redirect('/admin/revize/pasport-domu');
    }
    render('ext/revkatalog/pasport', ['title' => 'Pasport domu', 'values' => pasport_get(), 'progress' => pasport_progress(),
        'units' => (int) val('SELECT COUNT(*) FROM units')]);
};
$route('GET', '/admin/revize/pasport-domu', $pasportPage);
$route('POST', '/admin/revize/pasport-domu', $pasportPage);
