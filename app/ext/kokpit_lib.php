<?php
declare(strict_types=1);

/*
 * Kokpit výboru (12/2026): horní část úvodu administrace. Nic nového nehlídá ani neukládá – skládá to, co už web ví:
 * položky „Co je potřeba“ (app/ext/autopilot_lib.php) rozdělí podle oblastí administrace (ADMIN_AREAS), ke každé oblasti
 * dá stav (v pořádku / brzy / tento týden / po termínu) a jednu větu, a vypíše, co web pro tento dům hlídá sám a co ne
 * (funkce mimo edici, vypnutá sekce). Zásada autopilota platí dál: web sám nic neodesílá, neplatí ani nerozhoduje.
 */

/** Zdroj položky autopilota => oblast administrace. „Zákonná lhůta“ se dělí podle klíče položky (kokpit_area). */
const KOKPIT_SOURCE_AREA = [
    'Revize' => 'technika', 'Nález z revize' => 'technika', 'Havárie' => 'technika', 'Závada' => 'technika', 'Dodavatelé' => 'technika',
    'Smlouva' => 'technika', 'Spotřeba' => 'technika', 'Pasport domu' => 'technika', 'Měřidla' => 'technika',
    'Faktura' => 'finance', 'Platby' => 'finance', 'Odměny výboru' => 'finance',
    'Úkol' => 'rozhodovani', 'Schůze výboru' => 'rozhodovani',
    'Žádosti obyvatel' => 'lide',
];
/** Oblasti v kokpitu (pořadí) a kam vede „Otevřít“. */
const KOKPIT_AREAS = ['finance' => '/admin/platby', 'technika' => '/admin/zavady', 'rozhodovani' => '/admin/shromazdeni', 'lide' => '/admin/uzivatele'];
const KOKPIT_LEVEL_RANK = ['late' => 3, 'week' => 2, 'soon' => 1, 'ok' => 0];
const KOKPIT_LEVEL_LABEL = ['late' => 'Po termínu', 'week' => 'Tento týden', 'soon' => 'Brzy', 'ok' => 'V pořádku'];

/**
 * Co web hlídá: [co, funkce edice nebo '', sekce webu nebo '', co přesně].
 * Stav pro konkrétní dům počítá kokpit_watch().
 */
const KOKPIT_WATCH = [
    ['Revize a kontroly', 'revize', '', 'termíny do 30 dní a po termínu'],
    ['Nálezy z revizí', 'revize', '', 'neodstraněné nálezy s termínem'],
    ['Závady a možné havárie', '', 'zavady', 'hlášení, která nikdo nepřevzal, a závady po termínu'],
    ['Faktury', 'vydaje', '', 'čekající na schválení a blížící se splatnost'],
    ['Smlouvy', 'smlouvy', '', 'výpovědní lhůty a konce smluv do 60 dní'],
    ['Nedoplatky', 'platby', 'platby', 'jednotky s nedoplatkem a jejich součet'],
    ['Vyúčtování služeb', 'vyuctovani', '', 'zákonná lhůta doručení a námitky vlastníků'],
    ['Shromáždění a účetní závěrka', '', 'terminy', 'shromáždění aspoň jednou ročně a schválení závěrky'],
    ['Neobvyklá spotřeba vody', 'odecty', 'odecty', 'skok ve spotřebě jednotky proti jejímu běžnému stavu'],
    ['Úkoly výboru', 'ukoly', '', 'úkoly po termínu a s blížícím se termínem'],
    ['Schůze výboru', 'schuze-vyboru', '', 'neodeslané pozvánky a návrhy do programu'],
];

/** Oblast administrace, do které položka „Co je potřeba“ patří. */
function kokpit_area(array $item): string
{
    if (($item['source'] ?? '') === 'Zákonná lhůta') {
        return preg_match('/^(vyu|nam)/', (string) $item['key']) ? 'finance' : 'rozhodovani';
    }
    return KOKPIT_SOURCE_AREA[$item['source'] ?? ''] ?? 'rozhodovani';
}

/** Co web pro tento dům hlídá: [co, 'on'|'plan'|'off'|'na', co přesně]. 'plan' = není v edici, 'off' = vypnuto, 'na' = netýká se domu. */
function kokpit_watch(): array
{
    $out = [];
    foreach (KOKPIT_WATCH as [$label, $plan, $feature, $what]) {
        $state = $plan !== '' && !ap_has($plan) ? 'plan' : ($feature !== '' && !feature_on($feature) ? 'off' : 'on');
        $out[] = [$label, $state, $what];
    }
    $prof = function_exists('profil_get') ? profil_get() : [];
    $out[] = ['Hlášení o odměnách výboru (JMHZ)', setting('ap_jmhz', '0') === '1' ? 'on' : (($prof['odmeny'] ?? '') === 'ne' ? 'na' : 'off'), 'připomenutí do 20. dne v měsíci; zapíná se v profilu domu'];
    if (function_exists('profil_filled')) {
        $out[] = ['Úplnost revizí podle profilu domu', !ap_has('revize') ? 'plan' : (profil_filled() ? 'on' : 'off'), 'upozorní, když zařízení v domě máte, ale jeho revize se nehlídá'];
    }
    if (function_exists('pasport_get')) {
        $pas = pasport_get();
        $out[] = ['Ověření (cejch) měřidel', !ap_has('odecty') ? 'plan' : (!feature_on('odecty') ? 'off' : 'on'), 'měřidla, kterým do půl roku končí ověření; data zapisujete v Odečty → Připravenost'];
        $out[] = ['Energetický průkaz a pojištění domu', $pas['penb_do'] !== '' || $pas['pojisteni_vyroci'] !== '' ? 'on' : 'off', 'konec platnosti průkazu a výročí pojistné smlouvy; data jsou v pasportu domu'];
    }
    return $out;
}

/** Data kokpitu; null, když dům autopilot nemá (pak se kokpit nezobrazí a zůstává dosavadní přehled). */
function kokpit(?string $today = null): ?array
{
    if (!function_exists('ap_items')) {
        return null;
    }
    $today ??= date('Y-m-d');
    $items = ap_items($today);
    $areas = [];
    foreach (KOKPIT_AREAS as $key => $href) {
        $areas[$key] = ['label' => ADMIN_AREAS[$key][0], 'icon' => ADMIN_AREAS[$key][1], 'href' => $href, 'level' => 'ok', 'count' => 0, 'top' => null];
    }
    foreach ($items as $it) {   // položky jsou seřazené podle naléhavosti – první v oblasti je ta nejdůležitější
        $a = &$areas[kokpit_area($it)];
        $a['count']++;
        $a['top'] ??= $it;
        if (KOKPIT_LEVEL_RANK[$it['level']] > KOKPIT_LEVEL_RANK[$a['level']]) {
            $a['level'] = $it['level'];
        }
        unset($a);
    }
    $urgent = array_values(array_filter($items, fn($it) => $it['level'] !== 'soon'));
    return ['today' => $today, 'counts' => ap_counts($items), 'waiting' => array_slice($urgent, 0, 6), 'waitingMore' => max(0, count($urgent) - 6),
        'areas' => $areas, 'watch' => kokpit_watch(), 'weekly' => setting_on('ap_weekly', true), 'weeklyWeek' => setting('ap_weekly_week')];
}

/** Jak dlouho (v sekundách) si relace pamatuje upozornění v horní liště, aby se nepočítala při každé stránce. */
const KOKPIT_BELL_TTL = 180;

/**
 * Upozornění v horní liště administrace (návrh 41): co čeká na výbor po termínu a tento týden. Stejná data jako kokpit,
 * jen zkrácená; null, když dům autopilot nemá. $fresh = přepočítat hned (úvod administrace a Co je potřeba).
 * Vrací ['count', 'late', 'items' => [['title', 'why', 'href', 'level', 'due']], 'more', 'all'].
 */
function kokpit_bell(bool $fresh = false, ?string $today = null): ?array
{
    if (!function_exists('ap_items')) {
        return null;
    }
    $c = $_SESSION['kokpit_bell'] ?? null;
    if (!$fresh && $today === null && is_array($c) && time() - (int) ($c['at'] ?? 0) < KOKPIT_BELL_TTL && ($c['t'] ?? '') === TENANT && is_array($c['data'] ?? null)) {
        return $c['data'];
    }
    $items = ap_items($today ?? date('Y-m-d'));
    $urgent = array_values(array_filter($items, fn($it) => $it['level'] !== 'soon'));
    $data = ['count' => count($urgent), 'late' => count(array_filter($urgent, fn($it) => $it['level'] === 'late')), 'more' => max(0, count($urgent) - 5), 'all' => count($items),
        'items' => array_map(fn($it) => ['title' => (string) $it['title'], 'why' => (string) $it['why'], 'href' => (string) $it['href'], 'level' => (string) $it['level'], 'due' => (string) $it['due']], array_slice($urgent, 0, 5))];
    if ($today === null) {
        $_SESSION['kokpit_bell'] = ['at' => time(), 't' => TENANT, 'data' => $data];
    }
    return $data;
}
