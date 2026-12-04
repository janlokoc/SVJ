<?php
declare(strict_types=1);

// Hledání na webu (/hledat?q=…).
$route('GET', '/hledat', function () {
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120);
    $terms = search_terms($q);
    $mark = $terms;   // slova ke zvýraznění (při hledání podle kmene i kmeny)
    $groups = $q !== '' ? site_search($q, $mark) : [];
    render('search', ['title' => $q !== '' ? 'Hledání: ' . $q : 'Hledání', 'q' => $q, 'groups' => $groups, 'terms' => $terms, 'mark' => $mark,
        'goto' => $q !== '' ? search_section_matches($q) : [], 'sections' => $q !== '' && !$groups ? search_sections() : []]);
});
