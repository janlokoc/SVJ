<?php
declare(strict_types=1);

// Aplikace do telefonu: tlačítka obchodů a QR kód tohoto domu, který aplikace naskenuje (dům ověří u služby, POST /aplikace/najit).
// Dokud aplikace v žádném obchodě není, stránka neexistuje a nikde se na ni neodkazuje (rozhodnutí provozovatele 26. 12. 2026).
$route('GET', '/telefon', function () {
    app_store_links() ?: not_found();
    render('telefon', ['title' => 'Aplikace do telefonu', 'qr' => qr_svg(absolute_url('/'), 'QR kód s adresou webu domu'),
        'web' => preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/')), 'links' => app_store_links()]);
});
