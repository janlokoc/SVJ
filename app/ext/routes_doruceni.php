<?php
declare(strict_types=1);

// Doklad o doručení měsíčních informací o spotřebě (app/ext/doruceni_lib.php) – k tisku pro výbor.

$route('GET', '/admin/odecty/protokol/(\d{4}-\d{2})', function (string $ym) {
    require_admin();
    render('ext/doruceni/protocol', ['title' => 'Doklad o doručení – ' . month_label($ym), 'ym' => $ym, 'rows' => mnotice_protocol($ym)]);
});
