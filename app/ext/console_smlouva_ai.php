<?php
declare(strict_types=1);

// Konzole provozovatele: oznámení změn smlouvy o zpracování (AI v účetním deníku, druhá kopie záloh) (app/ext/smlouva_ai_lib.php).
if ($PATH === '/nastaveni/smlouva-ai') {
    if ($METHOD === 'POST' && post('co') === 'souhlas') {
        $new = post('pisemne') === '1' ? dpaz_r2_record((array) ($_POST['domy'] ?? [])) : [];
        flash($new ? 'Souhlas zapsaný, domů: ' . count($new) . '. Kopie jejich záloh vznikne nejbližší noc.' : 'Vyberte domy a potvrďte, že máte jejich písemný souhlas.', $new ? 'ok' : 'error');
        redirect('/nastaveni/smlouva-ai#souhlas');
    }
    if ($METHOD === 'POST' && post('co') === 'zrusit') {
        dpaz_r2_forget(post('dum'));
        flash('Souhlas je zrušený. Dřívější kopie se smažou nejpozději za ' . KOPIE_KEEP_DAYS . ' dní.', 'ok');
        redirect('/nastaveni/smlouva-ai#souhlas');
    }
    if ($METHOD === 'POST') {
        [$n, $left] = dpaz_announce();
        platform_log('Oznámena změna smlouvy o zpracování', 'domů ' . $n . ', zbývá ' . $left);
        flash('Oznámení odešlo domům: ' . $n . '.' . ($left ? ' Zbývá ' . $left . ', klikněte na „Poslat zbývajícím“.' : ''), $left ? 'info' : 'ok');
        redirect('/nastaveni/smlouva-ai');
    }
    render('ext/denik/console_smlouva', ['title' => 'Změna smlouvy', 'from' => dpaz_announced() ? max(array_map(dpaz_from(...), dpaz_changes())) : '', 'sent' => max(array_map(fn($c) => count(dpaz_sent($c)), dpaz_changes())),
        'r2Missing' => dpaz_r2_missing(), 'r2Agreed' => dpaz_r2_agreed(), 'preview' => dpaz_preview(), 'lawyer' => udot_done_at('pravnik') !== '', 'waiting' => array_keys(dpaz_waiting_all()), 'aiFrom' => dpaz_from(),
        'agreed' => array_values(array_filter(pq('SELECT slug FROM tenants WHERE demo = 0 ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN), fn($s) => dpaz_agreed((string) $s) !== ''))]);
    exit;
}
