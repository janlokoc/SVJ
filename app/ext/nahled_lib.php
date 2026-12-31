<?php
declare(strict_types=1);

/*
 * Úvodní stránka služby (12/2026): náhled „web Vašeho domu“ podle IČO a cena přepočtená na byt.
 * Náhled nic nezakládá ani neukládá: z veřejného rejstříku (ARES) vezme název, sídlo a současné členy orgánů
 * (jen jméno a funkci – stejné údaje, které ukazuje druhý krok registrace) a navrhne adresu webu.
 */

/** Dům, na který se cena přepočítává (bytů) – běžné menší SVJ; jen pro srovnání, cena edice na počtu bytů nezávisí. */
const LANDING_SAMPLE_UNITS = 24;
/** Nejvýš tolik členů orgánů v náhledu. */
const LANDING_PREVIEW_OFFICERS = 8;

/** Cena edice na jeden byt a měsíc u domu se $units byty, bez DPH („3,44 Kč“); '' u edice zdarma. */
function landing_price_per_unit(string $edition, int $units = LANDING_SAMPLE_UNITS): string
{
    $price = edition_price($edition);
    if ($price <= 0 || $units <= 0) {
        return '';
    }
    return number_format($price / 12 / $units, 2, ',', "\u{a0}") . "\u{a0}Kč";
}

/**
 * Náhled webu domu podle IČO. Vrací ['ok' => false, 'error' => text], nebo ['ok' => true, 'name', 'full', 'address',
 * 'ico', 'web' (navržená adresa), 'officers' => [['name', 'function']], 'go' (odkaz do registrace s předvyplněným domem)].
 * Když web pro IČO už existuje, vrací ['ok' => true, 'exists' => true, 'name'] – adresu webu neprozrazuje.
 */
function landing_preview(string $raw, bool $withOfficers = true): array
{
    $ico = ares_ico((string) preg_replace('/\s+/', '', $raw));
    if ($ico === null) {
        return ['ok' => false, 'error' => 'IČO má 8 číslic a tohle není platné IČO. Zkontrolujte ho, nebo hledejte podle ulice z názvu.'];
    }
    $r = ares_by_ico($ico);
    if (empty($r['ok'])) {
        return ['ok' => false, 'error' => (string) ($r['error'] ?? 'ARES teď neodpovídá. Zkuste to za chvíli.')];
    }
    $s = $r['subject'];
    $kind = (string) ($s['obor'] ?? '');
    if (!empty($s['closed']) || (empty($s['svj']) && $kind === '')) {
        return ['ok' => false, 'error' => !empty($s['closed']) ? ($kind === '' ? 'Podle ARES toto společenství zaniklo.' : 'Podle ARES tento spolek nebo společenství zaniklo.') : 'Podle ARES to není společenství vlastníků, honební společenstvo ani spolek. Zkontrolujte IČO.'];
    }
    if (tenant_with_ico($ico) !== '') {
        return ['ok' => true, 'exists' => true, 'name' => (string) $s['site_name']];
    }
    $officers = [];
    $o = $withOfficers ? ares_officers($ico) : [];
    foreach (!empty($o['ok']) ? $o['members'] : [] as $m) {
        if (count($officers) >= LANDING_PREVIEW_OFFICERS) {
            break;
        }
        $officers[] = ['name' => (string) $m['name'], 'function' => (string) ($m['function'] !== '' ? $m['function'] : $m['body'])];
    }
    return ['ok' => true, 'name' => (string) $s['site_name'], 'full' => (string) $s['name'], 'address' => (string) $s['address'], 'ico' => $ico,
        'web' => tenant_address(prep_free_slug((string) $s['site_name'])), 'officers' => $officers, 'go' => url('/registrace') . '?ico=' . $ico]
        + ($kind !== '' ? ['obor' => $kind, 'druh' => OBORY[$kind]['one'], 'nav' => ['Aktuality', 'Dokumenty', 'Termíny', $kind === 'zahradky' ? 'Parcely' : 'Členové', 'Kontakty']] : []);
}

/**
 * Registrace z náhledu (/registrace?ico=…): údaje domu pro první krok, nebo null (neplatné IČO, není SVJ, web už existuje,
 * ARES neodpovídá) – pak registrace začne běžným prvním krokem.
 */
function landing_preview_signup(string $raw): ?array
{
    $p = landing_preview($raw, false);
    if (empty($p['ok']) || !empty($p['exists'])) {
        return null;
    }
    return ['name' => mb_substr($p['name'], 0, 120), 'slug' => prep_free_slug($p['name']), 'address' => mb_substr($p['address'], 0, 200), 'ico' => $p['ico'],
        'full' => mb_substr($p['full'], 0, 200), 'look' => 'les', 'style' => 'klasik', 'obor' => $p['obor'] ?? '', 'obor_ares' => $p['obor'] ?? ''];
}

/*
 * Ukázka s názvem domu návštěvníka (12/2026): po nalezení SVJ na úvodní stránce nese ukázkový web jeho název a sídlo.
 * Platí jen pro relaci návštěvníka, nic se neukládá a obsah ukázky zůstává smyšlený. Do ukázky se předává jen IČO –
 * název si web načte z ARES sám, takže pod značkou služby nejde zobrazit libovolný text.
 */

/** Zvolí dům pro ukázku podle IČO ('0' nebo neplatné IČO volbu zruší). Vrací, zda je dům nastaven. */
function demo_house_pick(string $raw): bool
{
    unset($_SESSION['demo_house']);
    $p = ares_ico((string) preg_replace('/\s+/', '', $raw)) !== null ? landing_preview($raw, false) : ['ok' => false];
    if (empty($p['ok']) || !empty($p['exists']) || !empty($p['obor'])) {   // ukázkový dům je SVJ, jiné obory mají vlastní ukázky
        return false;
    }
    $_SESSION['demo_house'] = ['ico' => $p['ico'], 'name' => mb_substr($p['name'], 0, 120), 'title' => mb_substr(ares_short_name($p['full']), 0, 120),
        'full' => mb_substr($p['full'], 0, 200), 'address' => mb_substr($p['address'], 0, 200)];
    return true;
}

/** Nastavení webu, která ukázka návštěvníkovi přepíše údaji jeho domu ([] bez zvoleného domu nebo mimo ukázku). */
function demo_house_settings(): array
{
    $h = $_SESSION['demo_house'] ?? null;
    if (empty($GLOBALS['DEMO']) || !is_array($h) || ($h['name'] ?? '') === '') {
        return [];
    }
    return ['site_name' => (string) $h['name'], 'site_title' => (string) $h['title'], 'site_accent' => '', 'site_full' => (string) $h['full'],
        'site_tagline' => 'Společenství vlastníků jednotek', 'address' => (string) $h['address']];
}

/** Co z relace ukázky přežije přepnutí pohledu (návštěvník / obyvatel / správce): zvolená edice, dům návštěvníka a celé menu výboru. */
function demo_session_keep(): array
{
    return array_intersect_key($_SESSION, ['demo_edition' => 1, 'demo_house' => 1, 'demo_full' => 1, 'demo_counts' => 1]);
}
