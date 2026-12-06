<?php
declare(strict_types=1);

// Konzole provozovatele: Kompas – vedlejší projekt (app/ext/kompas_lib.php). Odkaz s pozvánkou, zapnutí a vypnutí, počty.
// Konzole neukazuje e-maily, jména dětí ani výsledky – jen počty.

if ($PATH === '/kompas-sprava') {
    if ($METHOD === 'POST') {
        if (post('akce') === 'novy') {
            kompas_code_new();
            platform_log('Kompas: nový odkaz s pozvánkou');
            flash('Nový odkaz je vytvořený. Starý odkaz přestal platit; založené účty fungují dál.');
        } elseif (post('akce') === 'vypnout') {
            pset_save('kompas_code', '');
            platform_log('Kompas vypnut');
            flash('Kompas je vypnutý – jeho adresy teď odpovídají „stránka nenalezena“. Data zůstala.', 'info');
        }
        redirect('/kompas-sprava');
    }
    render('ext/kompas/console', ['title' => 'Kompas', 'code' => kompas_code(), 'counts' => is_file(kompas_file()) ? kompas_counts() : null]);
    exit;
}
