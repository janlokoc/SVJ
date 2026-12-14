<?php
declare(strict_types=1);

// Konzole provozovatele: návštěvnost veřejného webu služby po dnech, stránkách a zdrojích (app/ext/navstevnost_lib.php).

if ($PATH === '/navstevnost/odkazy' && $METHOD === 'POST') {
    // Označené odkazy pro letáky, e-maily a partnery (?utm_source=KÓD).
    if (post('akce') === 'smazat') {
        campaign_delete((string) post('code'));
        flash('Odkaz je smazaný. Návštěvy, které přes něj přišly, ve statistikách zůstávají pod jeho kódem.', 'ok');
    } else {
        [$err, $code] = campaign_save((string) post('label'), (string) post('target'));
        flash($err ?? 'Odkaz je připravený. Zkopírujte ho nebo si stáhněte QR kód pro leták.', $err ? 'error' : 'ok');
        if (!$err) {
            platform_log('Označený odkaz', $code);
        }
    }
    redirect('/navstevnost#odkazy');
}
if ($PATH === '/navstevnost') {
    $days = isset(STATS_PERIODS[(int) ($_GET['dni'] ?? 30)]) ? (int) ($_GET['dni'] ?? 30) : 30;
    render('ext/navstevnost/console', ['title' => 'Statistiky: návštěvnost webu', 'days' => $days, 'v' => visits_summary($days), 'f' => visits_funnel($days), 'h' => house_visits_summary($days),
        'p' => visitors_summary($days), 'links' => campaign_list($days)]);
    exit;
}
