<?php
declare(strict_types=1);

// Konzole provozovatele: odkaz pro účetní a její odpovědi (app/ext/ucetnidotaz_lib.php).
if ($PATH === '/podklad-ucetni') {
    if ($METHOD === 'POST') {
        if (post('do') === 'odkaz') {
            udot_code_new();
            platform_log('Podklad pro účetní: nový odkaz', '');
            flash('Odkaz je vytvořený. Zkopírujte ho a pošlete účetní.');
        } elseif (post('do') === 'zrusit') {
            pset_save('udot_code', '');
            platform_log('Podklad pro účetní: odkaz zrušen', '');
            flash('Odkaz přestal platit. Odpovědi zůstaly.');
        }
        redirect('/podklad-ucetni');
    }
    render('ext/podklad/console', ['title' => 'Podklad pro účetní', 'link' => udot_link(), 'sections' => udot_sections(), 'answers' => udot_answers(), 'p' => udot_progress(), 'doneAt' => pset('udot_done_at')]);
    exit;
}
