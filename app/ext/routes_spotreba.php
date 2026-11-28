<?php
declare(strict_types=1);

// Blok C: upozornění na neobvyklou spotřebu vody (app/ext/spotreba_lib.php). Adresa je pod /admin/odecty – hlídá ji edice ('odecty').

$spotPage = function () {
    require_admin();
    if ($GLOBALS['METHOD'] === 'POST') {
        $err = spot_settings_save($_POST);
        if ($err === null) {
            $c = spot_settings();
            audit('meter_settings', 'neobvyklá spotřeba: ' . ($c['on'] ? 'zapnuto, ' . $c['factor'] . '× medián, aspoň ' . $c['min'] . ' m³/den' : 'vypnuto'));
        }
        flash($err ?? 'Nastavení upozornění je uložené.', $err ? 'error' : 'ok');
        redirect('/admin/odecty/upozorneni');
    }
    render('ext/spotreba/admin', ['title' => 'Neobvyklá spotřeba vody', 'cfg' => spot_settings(), 'recent' => spot_recent()]);
};
$route('GET', '/admin/odecty/upozorneni', $spotPage);
$route('POST', '/admin/odecty/upozorneni', $spotPage);
