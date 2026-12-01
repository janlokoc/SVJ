<?php
declare(strict_types=1);

// Připravenost na dálkové odečty 2027 (app/ext/pripravenost_lib.php).

$route('GET', '/admin/odecty/pripravenost', function () {
    require_admin();
    render('ext/pripravenost/page', ['title' => 'Připravenost na dálkové odečty', 'r' => meter_readiness()]);
});
$route('POST', '/admin/odecty/pripravenost', function () {
    require_admin();
    foreach ((array) ($_POST['vu'] ?? []) as $meterNo => $until) {
        meter_verified_save((string) $meterNo, (string) $until);
    }
    flash('Uloženo.');
    redirect('/admin/odecty/pripravenost');
});
