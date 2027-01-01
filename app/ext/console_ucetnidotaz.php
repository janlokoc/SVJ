<?php
declare(strict_types=1);

// Konzole provozovatele: odkaz pro účetní nebo právníka a odpovědi (app/ext/ucetnidotaz_lib.php).
$udotKind = array_search($PATH, array_map(fn($c) => $c['console'], UDOT_KINDS), true);
if ($udotKind !== false) {
    $c = UDOT_KINDS[$udotKind];
    if ($METHOD === 'POST') {
        if (post('do') === 'odkaz') {
            udot_code_new($udotKind);
            platform_log($c['title'] . ': nový odkaz', '');
            flash('Odkaz je vytvořený. Zkopírujte ho a pošlete ' . $c['send'] . '.');
        } elseif (post('do') === 'zrusit') {
            pset_save($c['set'] . '_code', '');
            platform_log($c['title'] . ': odkaz zrušen', '');
            flash('Odkaz přestal platit. Odpovědi zůstaly.');
        }
        redirect($c['console']);
    }
    render('ext/podklad/console', ['title' => $c['title'], 'c' => $c, 'link' => udot_link($udotKind), 'sections' => udot_sections($udotKind), 'answers' => udot_answers($udotKind),
        'p' => udot_progress(null, $udotKind), 'doneAt' => udot_done_at($udotKind), 'general' => udot_general($udotKind), 'archive' => udot_archive($udotKind, udot_answers($udotKind))]);
    exit;
}
