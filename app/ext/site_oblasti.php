<?php
declare(strict_types=1);

// Web služby: stránky oblastí a O nás (app/ext/oblasti_lib.php).

if ($METHOD === 'GET' && preg_match('~^/funkce/([a-z-]+)$~', $PATH, $m) && isset(SERVICE_AREAS[$m[1]])) {
    $a = SERVICE_AREAS[$m[1]];
    render('ext/oblasti/area', ['title' => SERVICE_AREA_TITULEK[$m[1]] ?? $a[1], 'slug' => $m[1], 'area' => $a, 'items' => service_area_items($m[1]), 'demo' => demo_tenant()]);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/o-nas') {
    render('ext/oblasti/about', ['title' => 'O nás', 's' => moda_security_facts()]);
    exit;
}
// Stránka „Jak začít“ zrušena (12/2026): opakovala kroky z úvodu. Stará adresa trvale vede na kroky na úvodní stránce.
if ($PATH === '/jak-zacit') {
    header('Location: ' . url('/') . '#zacatek', true, 301);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/proc-my') {
    render('ext/oblasti/why', ['title' => 'Proč my', 'reasons' => service_why_reasons(), 'open' => pset('signup_open') === '1', 'demo' => demo_tenant()]);
    exit;
}
// Povinnosti a lhůty výboru (12/2026): oddíly, které byly na úvodní stránce, mají vlastní stránku – úvod je kratší.
if ($METHOD === 'GET' && $PATH === '/povinnosti-vyboru') {
    render('ext/oblasti/duties', ['title' => 'Povinnosti a lhůty výboru SVJ', 'open' => pset('signup_open') === '1', 'demo' => demo_tenant()]);
    exit;
}
