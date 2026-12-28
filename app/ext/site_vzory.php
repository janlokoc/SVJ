<?php
declare(strict_types=1);

// Web služby: průvodce pro výbory (app/ext/pruvodce_lib.php).

// Vzory dokumentů nejsou na webu služby (rozhodnutí provozovatele 12/2026): jsou v administraci webu domu ve všech edicích,
// i v edici Zdarma (app/ext/routes_vzory_dum.php). Staré veřejné adresy vedou na založení webu.
if ($METHOD === 'GET' && ($PATH === '/vzory' || preg_match('~^/vzory/[a-z-]+$~', $PATH))) {
    header('Location: ' . url('/registrace'), true, 301);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/pruvodce') {
    render('ext/pruvodce/index', ['title' => 'Průvodce pro výbory SVJ']);
    exit;
}
if ($METHOD === 'GET' && preg_match('~^/pruvodce/([a-z-]+)$~', $PATH, $m) && isset(PRUVODCE[$m[1]])) {
    render('ext/pruvodce/article', ['title' => pruvodce_titulek($m[1]), 'slug' => $m[1], 'a' => PRUVODCE[$m[1]]]);
    exit;
}
