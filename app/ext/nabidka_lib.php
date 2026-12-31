<?php
declare(strict_types=1);

/*
 * Nabídka placené funkce u práce, kterou výbor zrovna dělá (rozhodnutí provozovatele 12/2026): dům ve Zdarma (nebo ve Standardu)
 * uvidí pod nadpisem stránky jednu funkci, co mu ubude práce, a zapne ji jedním klepnutím na PLAN_TRIAL_DAYS dní bez placení.
 * Zkouší se jen ta jedna funkce (plan_trial_start), ne celá edice. Po „Ne, děkuji“ se stejná funkce tomu správci už nenabídne
 * a na téže stránce je FEATURE_TIP_PAUSE dní klid; u jiné práce se web zeptat smí.
 * V aplikaci z obchodu se nenabízí nic (shop_shown()).
 */
const FEATURE_TIP_PAUSE = 30;

/**
 * Stránka => nabídky podle pořadí (ukáže se první, která jde vyzkoušet): [funkce, SQL počet záznamů, od kolika má smysl, otázka, co ubude, kam po zapnutí].
 * „{n}“ v otázce = počet z dotazu (cz_plural() s tvary na konci řádku). Texty smí slibovat jen to, co funkce opravdu dělá (PLAN_FEATURES).
 */
const FEATURE_TIPS = [
    '/admin/zavady' => [
        ['opravy', "SELECT COUNT(*) FROM tickets WHERE status <> 'done'", 1, 'Máte {n}. Chcete mít opravy pod kontrolou?',
            'Ze závady uděláte opravu jedním tlačítkem. Dodavatele, nabídky a cenu už nebudete hledat v e-mailech.', '/admin/zavady', ['otevřenou závadu', 'otevřené závady', 'otevřených závad']],
    ],
    '/admin/dodavatele' => [
        ['preplatky', 'SELECT COUNT(*) FROM suppliers', 1, 'Neplatí Váš dům dodavatelům zbytečně moc?',
            'Nahrajete faktury a web najde zdražení i službu účtovanou dvakrát. Prvních 10 dokladů přečte AI zdarma.', '/admin/preplatky', []],
        ['smlouvy', 'SELECT COUNT(*) FROM suppliers', 1, 'Kdy jde která smlouva vypovědět?',
            'Zapíšete smlouvu a web Vám dá včas vědět, než uplyne výpovědní lhůta nebo smlouva skončí.', '/admin/smlouvy', []],
    ],
    '/admin/jednotky' => [
        ['platby', 'SELECT COUNT(*) FROM units', 2, 'Chcete vědět, kdo ještě nezaplatil zálohy?',
            'Nedoplatky uvidíte u každé jednotky a upomínku pošlete přímo z webu.', '/admin/platby', []],
    ],
    '/admin/zpravy' => [
        ['skupiny', 'SELECT COUNT(*) FROM mailings', 1, 'Týká se zpráva jen jednoho vchodu?',
            'Pošlete ji jen vchodu, patru nebo garážím. Ostatní sousedé nedostanou e-mail, který se jich netýká.', '/admin/skupiny-prijemcu', []],
        ['planovani', 'SELECT COUNT(*) FROM mailings', 1, 'Má zpráva odejít až příští týden?',
            'Napíšete ji teď a web ji odešle v den a čas, který zvolíte. Do té doby ji můžete upravit nebo zrušit.', '/admin/zpravy', []],
    ],
    '/admin/aktuality' => [
        ['push', 'SELECT COUNT(*) FROM posts', 1, 'Dozvědí se sousedé o aktualitě včas?',
            'Kdo si upozornění zapne, tomu se nová aktualita ukáže hned na displeji telefonu.', '/admin/aktuality', []],
    ],
    '/admin/shromazdeni' => [
        ['schuze-vyboru', 'SELECT COUNT(*) FROM events', 1, 'Chystáte i schůzi výboru?',
            'Web pošle členům výboru pozvánku s programem a z účasti a usnesení připraví zápis k tisku.', '/admin/schuze-vyboru', []],
    ],
    '/admin/revize' => [
        ['plan-oprav', 'SELECT COUNT(*) FROM maintenance', 1, 'Vystačí fond oprav i za deset let?',
            'Zapíšete plánované opravy a web ukáže výhled fondu a navrhne, o kolik zvýšit příspěvky.', '/admin/plan-oprav', []],
    ],
    '/admin/vyuctovani' => [
        ['vyuctovani-vypocet', 'SELECT COUNT(*) FROM units', 2, 'Počítáte vyúčtování v tabulce?',
            'Web rozdělí náklady mezi jednotky, odečte zálohy, zkontroluje součty a každé jednotce vytvoří vyúčtování v PDF.', '/admin/vyuctovani', []],
    ],
    '/admin/dokumenty' => [
        ['uredni-posta', 'SELECT COUNT(*) FROM documents', 3, 'Chodí Vám dopisy od úřadů?',
            'Celý výbor je uvidí na jednom místě a web pohlídá lhůtu pro odpověď.', '/admin/uredni-posta', []],
    ],
];

/** Nabídka pro stránku: [funkce, otázka, co ubude, kam po zapnutí], nebo null. $state = plan_state(), jen testy podají vlastní. */
function feature_tip(string $path, ?callable $state = null): ?array
{
    if (!isset(FEATURE_TIPS[$path]) || !is_admin() || !empty($_SESSION['partner']) || !shop_shown() || !start_launched()) {
        return null;
    }
    $t = plan_tenant();
    if (($t && billing_by_partner($t)) || setting(feature_tip_pause_key($path)) > date('Y-m-d')) {
        return null;
    }
    $state ??= plan_state(...);
    foreach (FEATURE_TIPS[$path] as [$feature, $sql, $min, $ask, $gain, $to, $forms]) {
        if ($state($feature) !== 'available' || dash_hidden('tip-' . $feature)) {
            continue;
        }
        $n = (int) val($sql);
        if ($n >= $min) {
            return [$feature, str_replace('{n}', $forms ? cz_plural($n, ...$forms) : (string) $n, $ask), $gain, $to];
        }
    }
    return null;
}
function feature_tip_pause_key(string $path): string
{
    return 'tip_pause_' . basename($path) . '_' . (int) (user()['id'] ?? 0);
}
/** „Ne, děkuji“: tuto funkci tomuto správci už nenabízet a na téže stránce se chvíli neptat na další. */
function feature_tip_refuse(string $path, string $feature): bool
{
    if (!in_array($feature, array_column(FEATURE_TIPS[$path] ?? [], 0), true)) {
        return false;
    }
    dash_hide('tip-' . $feature);
    start_setting(feature_tip_pause_key($path), date('Y-m-d', strtotime('+' . FEATURE_TIP_PAUSE . ' day')));
    return true;
}
function feature_tip_html(string $path, ?callable $state = null): string
{
    if (!$tip = feature_tip($path, $state)) {
        return '';
    }
    [$feature, $ask, $gain, $to] = $tip;
    return '<section class="feature-tip" aria-label="Nabídka funkce na zkoušku" translate="no"><h2>' . e($ask) . '</h2><p>' . e($gain) . '</p>'
        . '<div class="feature-tip-do"><form method="post" action="' . url('/admin/predplatne/zkusit') . '">' . csrf_field()
        . '<input type="hidden" name="feature" value="' . e($feature) . '"><input type="hidden" name="back" value="' . e($to) . '">'
        . '<button class="btn" type="submit">Vyzkoušet ' . PLAN_TRIAL_DAYS . ' dní zdarma</button></form>'
        . '<form method="post" action="' . url('/admin/nabidka/ne') . '">' . csrf_field()
        . '<input type="hidden" name="feature" value="' . e($feature) . '"><input type="hidden" name="page" value="' . e($path) . '">'
        . '<button class="link" type="submit">Ne, děkuji</button></form></div>'
        . '<p class="hint">Nic neplatíte a nic se samo neobjedná. Co zapíšete, zůstane i po zkoušce k nahlédnutí.</p></section>';
}
/** Vloží nabídku hned pod nadpis stránky; bez nadpisu stránky se nenabízí nic. */
function feature_tip_attach(string $content, string $path): string
{
    $at = str_contains($content, 'page-head') ? strpos($content, '</header>', (int) strpos($content, 'page-head')) : false;
    if ($at === false || ($html = feature_tip_html($path)) === '') {
        return $content;
    }
    return substr_replace($content, $html, $at + strlen('</header>'), 0);
}
