<?php
declare(strict_types=1);

// Web služby: vzory ke stažení (app/ext/vzory_word_lib.php) a průvodce pro výbory (app/ext/pruvodce_lib.php).

// Od 1. 1. 2027 zase veřejné (rozhodnutí provozovatele): soubor pro Word bez registrace. Vyplňování v prohlížeči zůstává v administraci domu.
if ($METHOD === 'GET' && $PATH === '/vzory') {
    render('ext/vzory/word_index', ['title' => 'Vzory pro SVJ ke stažení ve Wordu zdarma']);
    exit;
}
if ($METHOD === 'GET' && preg_match('~^/vzory/([a-z-]+)$~', $PATH, $m) && isset(VZORY_WORD[$m[1]])) {
    render('ext/vzory/word', ['title' => VZORY_WORD[$m[1]]['seo'], 'slug' => $m[1], 'v' => VZORY_WORD[$m[1]], 'demo' => demo_tenant()]);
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
