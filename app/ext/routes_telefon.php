<?php
declare(strict_types=1);

// Dům v telefonu: QR kód s adresou webu tohoto domu. Načte ho aplikace (výběr domu ověří u služby, POST /aplikace/najit) i fotoaparát.
$route('GET', '/telefon', function () {
    render('telefon', ['title' => 'Dům v telefonu', 'qr' => qr_svg(absolute_url('/'), 'QR kód s adresou webu domu'),
        'web' => preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/')), 'links' => app_store_links()]);
});
