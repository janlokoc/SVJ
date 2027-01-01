<?php
declare(strict_types=1);

// Vzory dokumentů v administraci domu (návrh 38): stejné vzory jako na webu služby, předvyplněné údaji domu.
// Nic se neukládá – formulář se vyplňuje v prohlížeči a tiskne (app/ext/vzory_lib.php, assets/app.js [data-vzor]); pro Word se odešle,
// web z něj složí soubor a hned ho zahodí (vzor_docx_send()).

$route('GET', '/admin/vzory', function () {
    require_admin();
    render('ext/vzory/admin', ['title' => 'Vzory dokumentů', 'slug' => '', 'v' => null, 'prefill' => []]);
});
$route('GET', '/admin/vzory/([a-z-]+)', function (string $slug) {
    require_admin();
    if (!isset(VZORY[$slug])) {
        not_found();
    }
    render('ext/vzory/admin', ['title' => VZORY[$slug][0], 'slug' => $slug, 'v' => VZORY[$slug], 'prefill' => vzory_house_prefill()]);
});
$route('POST', '/admin/vzory/([a-z-]+)/word', function (string $slug) {
    require_admin();
    if (!isset(VZORY[$slug])) {
        not_found();
    }
    vzor_docx_send($slug . '.docx', VZORY[$slug][0], vzor_dum_blocks($slug, $_POST));
});
