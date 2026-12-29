<?php
declare(strict_types=1);

// Konzole provozovatele: Ceny pošty (app/ext/dopisy_ceny_lib.php). Změnu ceny pro domy vždy potvrzuje provozovatel.
if ($PATH === '/ceny-posty') {
    if ($METHOD === 'POST') {
        $prices = [];
        foreach (array_keys(DOPIS_TYPES) as $t) {
            $v = str_replace([' ', "\u{a0}", ','], ['', '', '.'], post('price_' . $t));
            $prices[$t] = is_numeric($v) && (float) $v > 0 && (float) $v < 100000 ? (int) round((float) $v * 100) : 0;
        }
        [$err, $from, $n] = dopis_price_change($prices);
        if ($err === '') {
            platform_log('Ceny dopisů', $from === '' ? 'cena pro domy zůstává' : 'nové ceny od ' . $from);
        }
        flash($err !== '' ? $err : match (true) {
            $from === '' => 'Cena pro domy zůstává.',
            $from <= date('Y-m-d') => 'Nová cena platí od teď.',
            default => 'Nová cena začne platit ' . cz_date($from) . '. ' . ($n ? 'Oznámení odešlo do ' . cz_plural($n, 'domu', 'domů', 'domů') . '.' : 'Dopisy zatím žádný dům neposílal, e-mail nikomu neodešel.'),
        }, $err !== '' ? 'error' : 'ok');
        redirect('/ceny-posty');
    }
    render('ext/dopisy/console_ceny', ['title' => 'Ceny pošty', 'changes' => dopis_cost_changes(), 'next' => dopis_price_next()]);
    exit;
}
