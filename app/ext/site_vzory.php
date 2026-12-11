<?php
declare(strict_types=1);

// Web služby: vzory dokumentů zdarma (app/ext/vzory_lib.php) a průvodce pro výbory (app/ext/pruvodce_lib.php).

if ($METHOD === 'GET' && $PATH === '/vzory') {
    render('ext/vzory/index', ['title' => 'Vzory dokumentů pro SVJ']);
    exit;
}
if ($METHOD === 'GET' && preg_match('~^/vzory/([a-z-]+)$~', $PATH, $m) && isset(VZORY[$m[1]])) {
    render('ext/vzory/form', ['title' => VZORY[$m[1]][0] . ' – vzor', 'slug' => $m[1], 'v' => VZORY[$m[1]], 'open' => pset('signup_open') === '1']);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/pruvodce') {
    render('ext/pruvodce/index', ['title' => 'Průvodce pro výbory SVJ']);
    exit;
}
if ($METHOD === 'GET' && preg_match('~^/pruvodce/([a-z-]+)$~', $PATH, $m) && isset(PRUVODCE[$m[1]])) {
    render('ext/pruvodce/article', ['title' => PRUVODCE[$m[1]][0], 'slug' => $m[1], 'a' => PRUVODCE[$m[1]]]);
    exit;
}
