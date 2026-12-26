<?php
declare(strict_types=1);

// Stránka aplikace pro telefon na webu služby. Bez odkazu do obchodu neexistuje (404 v platform_site.php).
// Dotaz aplikace POST /aplikace/najit obsluhuje index.php (app_find_send), protože běží bez relace a formulářového tokenu.

if ($METHOD === 'GET' && $PATH === '/aplikace' && ($appLinks = app_store_links())) {
    render('platform/aplikace', ['title' => 'Aplikace do telefonu', 'links' => $appLinks]);
    exit;
}
