<?php
declare(strict_types=1);

/*
 * Přehled „Co čeká“ (12/2026, dříve kokpit výboru): horní část úvodu administrace. Nic nového nehlídá ani neukládá – ukáže
 * nejnaléhavější položky „Co je potřeba“ (app/ext/autopilot_lib.php) a odkaz na celý seznam. Výbor má jeden seznam úkolů:
 * přehled, zvonek v horní liště i Rok výboru berou položky odsud. Co web hlídá sám (kokpit_watch), je na stránce Co je potřeba.
 * Zásada autopilota platí dál: web sám nic neodesílá, neplatí ani nerozhoduje.
 */

/** Zdroj položky autopilota => oblast administrace. „Zákonná lhůta“ se dělí podle klíče položky (kokpit_area). */
const KOKPIT_SOURCE_AREA = [
    'Revize' => 'technika', 'Nález z revize' => 'technika', 'Havárie' => 'technika', 'Závada' => 'technika', 'Dodavatelé' => 'technika',
    'Smlouva' => 'technika', 'Spotřeba' => 'technika', 'Pasport domu' => 'technika', 'Měřidla' => 'technika',
    'Faktura' => 'finance', 'Přeplatky' => 'finance', 'Platby' => 'finance', 'Odměny výboru' => 'finance',
    'Úkol' => 'rozhodovani', 'Schůze výboru' => 'rozhodovani',
    'Žádosti obyvatel' => 'lide', 'Kontakty' => 'lide', 'Jednotky' => 'lide', 'Katastr' => 'lide', 'Rejstříky' => 'lide',
];
/** Kolik nejnaléhavějších položek „Co je potřeba“ ukáže přehled administrace (zbytek je na stránce Co je potřeba). */
const KOKPIT_TOP = 5;
const KOKPIT_LEVEL_LABEL = ['late' => 'Po termínu', 'week' => 'Tento týden', 'soon' => 'Brzy'];

/**
 * Co web hlídá: [co, funkce edice nebo '', sekce webu nebo '', co přesně].
 * Stav pro konkrétní dům počítá kokpit_watch().
 */
const KOKPIT_WATCH = [
    ['Revize a kontroly', 'revize', '', 'termíny do 30 dní a po termínu'],
    ['Nálezy z revizí', 'revize', '', 'neodstraněné nálezy s termínem'],
    ['Závady a možné havárie', '', 'zavady', 'hlášení, která nikdo nepřevzal, a závady po termínu'],
    ['Faktury', 'vydaje', '', 'čekající na schválení a blížící se splatnost'],
    ['Přeplatky', 'preplatky', '', 'zdražení proti loňsku, faktury vyšší než smlouva a dvojí účtování'],
    ['Úřední pošta', 'uredni-posta', '', 'termíny odpovědí úřadům do 30 dní a zprávy bez termínu'],
    ['Smlouvy', 'smlouvy', '', 'výpovědní lhůty a konce smluv do 60 dní'],
    ['Nedoplatky', 'platby', 'platby', 'jednotky s nedoplatkem a jejich součet'],
    ['Vyúčtování služeb', 'vyuctovani', '', 'zákonná lhůta doručení a námitky vlastníků'],
    ['Shromáždění a účetní závěrka', '', 'terminy', 'shromáždění aspoň jednou ročně a schválení závěrky'],
    ['Neobvyklá spotřeba vody', 'odecty', 'odecty', 'skok ve spotřebě jednotky proti jejímu běžnému stavu'],
    ['Úkoly výboru', 'ukoly', '', 'úkoly po termínu a s blížícím se termínem'],
    ['Schůze výboru', 'schuze-vyboru', '', 'neodeslané pozvánky a návrhy do programu'],
    ['Lidé a evidence', '', '', 'žádosti o přiřazení k jednotce, funkce ve výboru a údaje z katastru k ověření'],
    ['Platby z banky', 'platby', 'platby', 'platby bez jednotky, výpadek spojení a konec platnosti přístupu'],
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

/**
 * Data přehledu „Co čeká“; null, když dům autopilot nemá (pak zůstává dosavadní přehled). 'waiting' = nejvýš KOKPIT_TOP
 * nejnaléhavějších položek (po termínu, tento týden, pak brzy), 'waitingMore' = kolik dalších je na stránce Co je potřeba.
 */
function kokpit(?string $today = null): ?array
{
    if (!function_exists('ap_items')) {
        return null;
    }
    $today ??= date('Y-m-d');
    $items = ap_items($today);   // seřazené podle naléhavosti a termínu
    $GLOBALS['KOKPIT_ITEMS'] = [TENANT, $today, $items];   // tatáž stránka je hned potřebuje i pro zvonek (kokpit_bell)
    return ['today' => $today, 'counts' => ap_counts($items), 'waiting' => array_slice($items, 0, KOKPIT_TOP), 'waitingMore' => max(0, count($items) - KOKPIT_TOP)];
}

/**
 * Je v seznamu „Co čeká“ na přehledu položka některého z těchto zdrojů (např. 'Faktura')? Přehled pak tutéž věc neopakuje
 * v dalším bloku (ukazatel Neuhrazené faktury, Nedoplatky, Revize…).
 */
function kokpit_shows(?array $kokpit, string ...$sources): bool
{
    return $kokpit !== null && array_intersect(array_column($kokpit['waiting'], 'source'), $sources) !== [];
}

/** Jak dlouho (v sekundách) si relace pamatuje upozornění v horní liště, aby se nepočítala při každé stránce. */
const KOKPIT_BELL_TTL = 180;

/**
 * Upozornění v horní liště administrace (návrh 41): co čeká na výbor po termínu a tento týden. Stejná data jako kokpit,
 * jen zkrácená; null, když dům autopilot nemá. $fresh = přepočítat hned (úvod administrace a Co je potřeba).
 * Vrací ['count', 'late', 'menu' => [adresa => počet] (čísla v menu), 'items' => [['title', 'why', 'href', 'level', 'due']], 'more', 'all'].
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
    // Úvod administrace položky právě spočítal pro „Co čeká“ (kokpit); použijí se jednou, pak se počítá znovu.
    $have = $GLOBALS['KOKPIT_ITEMS'] ?? null;
    unset($GLOBALS['KOKPIT_ITEMS']);
    $day = $today ?? date('Y-m-d');
    $items = $have !== null && [$have[0], $have[1]] === [TENANT, $day] ? $have[2] : ap_items($day);
    $urgent = array_values(array_filter($items, fn($it) => $it['level'] !== 'soon'));
    $data = ['count' => count($urgent), 'late' => count(array_filter($urgent, fn($it) => $it['level'] === 'late')), 'more' => max(0, count($urgent) - 5), 'all' => count($items), 'menu' => ceka_by_path($urgent),
        'items' => array_map(fn($it) => ['title' => (string) $it['title'], 'why' => (string) $it['why'], 'href' => (string) $it['href'], 'level' => (string) $it['level'], 'due' => (string) $it['due']], array_slice($urgent, 0, 5))];
    if ($today === null) {
        $_SESSION['kokpit_bell'] = ['at' => time(), 't' => TENANT, 'data' => $data];
    }
    return $data;
}
