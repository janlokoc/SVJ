<?php
declare(strict_types=1);

// Ukázkový dům ve vyhledávání (návrh 43): mapa veřejných stránek ukázky. Ostatní weby domů mapu nemají.
if ($METHOD === 'GET' && $PATH === '/sitemap.xml' && !empty($GLOBALS['DEMO']) && function_exists('demo_sitemap_xml')) {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    echo demo_sitemap_xml();
    exit;
}
