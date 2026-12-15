<?php
declare(strict_types=1);

// Připravenost na dálkové odečty 2027 (app/ext/pripravenost_lib.php).

$route('GET', '/admin/odecty/pripravenost', function () {
    require_admin();
    render('ext/pripravenost/page', ['title' => 'Připravenost na dálkové odečty', 'r' => meter_readiness()]);
});
$route('POST', '/admin/odecty/pripravenost', function () {
    require_admin();
    if (isset($_POST['def2027'])) {   // potvrzení definice měřidla platné od 1. 1. 2027 (návrh #47)
        meter_definition_confirm((string) $_POST['def2027'] === '1');
        flash((string) $_POST['def2027'] === '1' ? 'Potvrzení uloženo.' : 'Potvrzení zrušeno.');
        redirect('/admin/odecty/pripravenost');
    }
    foreach ((array) ($_POST['vu'] ?? []) as $meterNo => $until) {
        meter_verified_save((string) $meterNo, (string) $until);
    }
    flash('Uloženo.');
    redirect('/admin/odecty/pripravenost');
});
