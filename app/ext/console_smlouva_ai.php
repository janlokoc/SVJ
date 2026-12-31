<?php
declare(strict_types=1);

// Konzole provozovatele: oznámení změn smlouvy o zpracování (AI v účetním deníku, druhá kopie záloh) (app/ext/smlouva_ai_lib.php).
if ($PATH === '/nastaveni/smlouva-ai') {
    if ($METHOD === 'POST') {
        [$n, $left] = dpaz_announce();
        platform_log('Oznámena změna smlouvy o zpracování', 'domů ' . $n . ', zbývá ' . $left);
        flash('Oznámení odešlo domům: ' . $n . '.' . ($left ? ' Zbývá ' . $left . ', klikněte na „Poslat zbývajícím“.' : ''), $left ? 'info' : 'ok');
        redirect('/nastaveni/smlouva-ai');
    }
    render('ext/denik/console_smlouva', ['title' => 'Změna smlouvy', 'from' => dpaz_announced() ? dpaz_from('r2') : '', 'sent' => count(dpaz_sent('r2')), 'preview' => dpaz_preview(), 'lawyer' => pset('pdot_done_at') !== '', 'waiting' => array_keys(dpaz_waiting_all()), 'aiFrom' => dpaz_from(),
        'agreed' => array_values(array_filter(pq('SELECT slug FROM tenants WHERE demo = 0 ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN), fn($s) => dpaz_agreed((string) $s) !== ''))]);
    exit;
}
