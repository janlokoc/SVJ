<?php
declare(strict_types=1);

// Rozbor stanov (app/ext/stanovy_lib.php). Kontrolní komise stránku vidí (require_admin pustí jen GET), rozbor spouští správce.

$route('GET', '/admin/stanovy-rozbor', function () {
    require_admin();
    $doc = statutes_doc();
    $res = statutes_result($doc);
    if ($doc && !$res) {
        $res = statutes_analyze_basic($doc);   // bez AI, zdarma – hned při první návštěvě
    }
    $pick = array_map('strval', (array) ($_GET['doplnit'] ?? []));
    render('ext/stanovy/page', ['title' => 'Rozbor stanov', 'doc' => $doc, 'res' => $res, 'resolution' => statutes_resolution($pick), 'pick' => $pick]);
});
$route('POST', '/admin/stanovy-rozbor', function () {
    require_admin();
    $doc = statutes_doc();
    if (!$doc) {
        flash('Nejdřív nahrajte stanovy mezi Základní dokumenty.', 'error');
        redirect('/admin/dokumenty/zakladni#stanovy');
    }
    if (post('do') === 'ai') {
        $r = statutes_analyze_ai($doc);
        if (isset($r['error'])) {
            flash($r['error'], 'error');
        } else {
            audit('AI: rozbor stanov', '');
            flash('Rozbor stanov pomocí AI je hotový.');
        }
    } else {
        statutes_analyze_basic($doc);
        flash('Rozbor stanov je obnovený.');
    }
    redirect('/admin/stanovy-rozbor');
});
