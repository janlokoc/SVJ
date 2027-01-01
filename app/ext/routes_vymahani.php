<?php
declare(strict_types=1);

// Vymáhání dluhů (app/ext/vymahani_lib.php). Přístup podle edice hlídá index.php (PLAN_FEATURES 'platby' – /admin/platby/…).

$vymCase = function (int $unitId): array {
    $c = vym_case($unitId);
    if (!$c) {
        not_found();
    }
    return $c;
};
$route('GET', '/admin/platby/vymahani/(\d+)', function (int $unitId) use ($vymCase) {
    require_admin();
    render('ext/vymahani/case', ['title' => 'Vymáhání dluhu – ' . unit_name($vymCase($unitId)['unit']), 'c' => $vymCase($unitId), 'error' => '', 'today' => date('Y-m-d')]);
});
$route('POST', '/admin/platby/vymahani/(\d+)', function (int $unitId) use ($vymCase) {
    $u = require_admin();
    $c = $vymCase($unitId);
    if (($_POST['action'] ?? '') === 'delete') {
        vym_delete_event($unitId, (int) ($_POST['id'] ?? 0));
        audit('Vymáhání dluhu: krok smazán', unit_name($c['unit']));
        flash('Smazáno.');
        redirect('/admin/platby/vymahani/' . $unitId);
    }
    $r = vym_add_event($unitId, (string) ($_POST['kind'] ?? ''), (string) ($_POST['at'] ?? ''), (string) ($_POST['note'] ?? ''), (string) ($u['name'] ?? ''));
    if (is_string($r)) {
        render('ext/vymahani/case', ['title' => 'Vymáhání dluhu – ' . unit_name($c['unit']), 'c' => $c, 'error' => $r, 'today' => date('Y-m-d')]);
        return;
    }
    audit('Vymáhání dluhu: ' . VYM_KINDS[(string) $_POST['kind']], unit_name($c['unit']));
    flash('Zapsáno.');
    redirect('/admin/platby/vymahani/' . $unitId);
});
// Výzva před podáním návrhu: GET formulář s textem k úpravě, POST náhled k tisku (text se neukládá).
$route('GET', '/admin/platby/vymahani/(\d+)/vyzva', function (int $unitId) use ($vymCase) {
    require_admin();
    $c = $vymCase($unitId);
    render('ext/vymahani/notice_form', ['title' => 'Výzva před podáním návrhu – ' . unit_name($c['unit']), 'c' => $c,
        'text' => vym_notice_text($c, VYM_NOTICE_DEFAULT_DAYS), 'owners' => vym_owners($unitId)]);
});
$route('POST', '/admin/platby/vymahani/(\d+)/vyzva', function (int $unitId) use ($vymCase) {
    require_admin();
    $c = $vymCase($unitId);
    $text = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string) ($_POST['text'] ?? ''))), 0, 8000);   // prohlížeč posílá konce řádků CRLF
    if (isset($_POST['word'])) {
        vzor_docx_send('vyzva-k-uhrade.docx', 'Výzva k úhradě dluhu', vzor_vyzva_blocks($text !== '' ? $text : vym_notice_text($c, VYM_NOTICE_DEFAULT_DAYS), (string) ($_POST['addressee'] ?? '')));
    }
    render('ext/vymahani/notice_print', ['title' => 'Výzva k úhradě dluhu', 'c' => $c, 'text' => $text !== '' ? $text : vym_notice_text($c, VYM_NOTICE_DEFAULT_DAYS),
        'addressee' => mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string) ($_POST['addressee'] ?? ''))), 0, 500)]);
});
// Podklady pro návrh na vydání platebního rozkazu (krok 2) – jen čtení, k tisku.
$route('GET', '/admin/platby/vymahani/(\d+)/podklady', function (int $unitId) use ($vymCase) {
    require_admin();
    $c = $vymCase($unitId);
    render('ext/vymahani/package', ['title' => 'Podklady pro platební rozkaz – ' . unit_name($c['unit']), 'c' => $c, 'p' => vym_package($unitId)]);
});
