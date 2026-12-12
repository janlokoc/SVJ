<?php
declare(strict_types=1);

/*
 * Pasport domu (12/2026, část návrhu 36): základní technické údaje o domě na jednom místě – stavba, střecha, fasáda,
 * rozvody, vytápění, energetický průkaz a pojištění. Vyplňuje výbor (Administrace → Revize a údržba → Pasport domu),
 * slouží při předání agendy novému výboru, pro projektanta, pojišťovnu a banku. Údaje jsou v nastavení domu (pas_*).
 * Dvě data z pasportu web hlídá v „Co je potřeba“: konec platnosti energetického průkazu a výročí pojistné smlouvy.
 * Stejný soubor hlídá i konec ověření (cejchu) měřidel, který výbor eviduje v Odečty → Připravenost.
 */

const PASPORT_PENB_DAYS = 180;      // průkaz: upozornit půl roku předem (nový se musí objednat a zpracovat)
const PASPORT_INSURANCE_DAYS = 60;  // pojištění: upozornit 60 dní před výročím (obvyklá výpovědní lhůta je 6 týdnů)
const PASPORT_METER_DAYS = 180;     // ověření měřidel: výměna se plánuje s předstihem

/** Oddíly pasportu: název => [klíč => [popisek, typ (text|year|date|num|area), nápověda]]. */
const PASPORT_FIELDS = [
    'Stavba' => [
        'rok_vystavby' => ['Rok výstavby', 'year', ''],
        'konstrukce' => ['Konstrukce', 'text', 'Například panelová, zděná, skeletová.'],
        'podlazi' => ['Počet nadzemních podlaží', 'num', ''],
        'podzemni' => ['Počet podzemních podlaží', 'num', ''],
        'vchody' => ['Počet vchodů', 'num', ''],
        'parcela' => ['Parcela a katastrální území', 'text', 'Například st. 1234, k. ú. Modřany.'],
    ],
    'Obálka domu' => [
        'strecha' => ['Střecha', 'text', 'Typ a krytina, například plochá, asfaltové pásy.'],
        'strecha_rok' => ['Poslední oprava střechy (rok)', 'year', ''],
        'fasada' => ['Fasáda a zateplení', 'text', 'Například kontaktní zateplení 14 cm.'],
        'fasada_rok' => ['Zateplení nebo oprava fasády (rok)', 'year', ''],
        'okna_rok' => ['Výměna oken ve společných částech (rok)', 'year', ''],
    ],
    'Technická zařízení' => [
        'vytapeni' => ['Vytápění a ohřev vody', 'text', 'Například dálkové teplo, vlastní plynová kotelna.'],
        'vytahy' => ['Výtahy', 'text', 'Počet, výrobce a rok instalace nebo modernizace.'],
        'voda_rok' => ['Výměna rozvodů vody (rok)', 'year', ''],
        'kanalizace_rok' => ['Výměna kanalizace (rok)', 'year', ''],
        'elektro_rok' => ['Výměna elektroinstalace společných částí (rok)', 'year', ''],
        'plyn_rok' => ['Výměna rozvodů plynu (rok)', 'year', ''],
    ],
    'Energetický průkaz a pojištění' => [
        'penb_trida' => ['Energetický průkaz: třída', 'text', 'Písmeno A až G.'],
        'penb_do' => ['Energetický průkaz platí do', 'date', 'Průkaz platí 10 let. Web připomene konec platnosti půl roku předem.'],
        'pojistovna' => ['Pojišťovna a číslo smlouvy', 'text', ''],
        'pojisteni_vyroci' => ['Výročí pojistné smlouvy', 'date', 'Stačí jedno datum výročí, web ho připomene každý rok 60 dní předem.'],
        'pojistna_castka' => ['Pojistná částka', 'text', ''],
    ],
    'Poznámky' => [
        'poznamka' => ['Další údaje', 'area', 'Co se jinam nevešlo: uzávěry vody a plynu, kde jsou klíče od technických místností, správce sítě.'],
    ],
];

/** Všechna pole pasportu naplocho: klíč => [popisek, typ, nápověda]. */
function pasport_fields(): array
{
    return array_merge(...array_values(PASPORT_FIELDS));
}
/** Hodnoty pasportu: klíč => text ('' = nevyplněno). */
function pasport_get(): array
{
    $out = [];
    foreach (pasport_fields() as $k => $_) {
        $out[$k] = (string) setting('pas_' . $k);
    }
    return $out;
}
/** Kolik polí je vyplněno a kolik jich je. */
function pasport_progress(): array
{
    $v = pasport_get();
    return [count(array_filter($v, fn($x) => $x !== '')), count($v)];
}
/** Očistí a uloží hodnoty z formuláře. Neplatný rok, číslo nebo datum se uloží jako prázdné. */
function pasport_save(array $in): void
{
    foreach (pasport_fields() as $k => [$_label, $type]) {
        $v = trim((string) (is_string($in[$k] ?? '') ? ($in[$k] ?? '') : ''));
        $v = match ($type) {
            'year' => preg_match('/^(1[5-9]|20)\d{2}$/', $v) ? $v : '',
            'num' => preg_match('/^\d{1,3}$/', $v) ? (string) (int) $v : '',
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '',
            'area' => mb_substr($v, 0, 4000),
            default => mb_substr(preg_replace('/\s+/u', ' ', $v) ?? '', 0, 200),
        };
        q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", ['pas_' . $k, $v]);
    }
    setting('__reset');
}
/** Nejbližší výročí (stejný den a měsíc) ode dneška včetně. */
function pasport_next_anniversary(string $date, string $today): string
{
    $md = substr($date, 5, 5) === '02-29' ? '02-28' : substr($date, 5, 5);
    $y = (int) substr($today, 0, 4);
    return ($y . '-' . $md) >= $today ? $y . '-' . $md : ($y + 1) . '-' . $md;
}
/** Zdroj „Co je potřeba“: konec platnosti energetického průkazu a výročí pojistné smlouvy. */
function ap_src_pasport(string $today): array
{
    $p = pasport_get();
    $out = [];
    if ($p['penb_do'] !== '' && $p['penb_do'] <= ap_add_days($today, PASPORT_PENB_DAYS)) {
        $out[] = ap_item('pas:penb', 'Pasport domu', 'Energetický průkaz domu', $p['penb_do'] < $today
            ? 'Platnost průkazu energetické náročnosti skončila. Objednejte nový u energetického specialisty a v pasportu upravte datum.'
            : 'Blíží se konec platnosti průkazu energetické náročnosti. Nový zpracuje energetický specialista; počítejte s několika týdny.',
            $p['penb_do'], '/admin/revize/pasport-domu', $p['penb_do'], $today);
    }
    if ($p['pojisteni_vyroci'] !== '') {
        $next = pasport_next_anniversary($p['pojisteni_vyroci'], $today);
        if ($next <= ap_add_days($today, PASPORT_INSURANCE_DAYS)) {
            $out[] = ap_item('pas:poj:' . $next, 'Pasport domu', 'Výročí pojištění domu', 'Blíží se výročí pojistné smlouvy' . ($p['pojistovna'] !== '' ? ' (' . $p['pojistovna'] . ')' : '')
                . '. Zkontrolujte pojistnou částku a rozsah; smlouvu lze obvykle vypovědět nejpozději 6 týdnů před výročím.', $next, '/admin/revize/pasport-domu', $next, $today);
        }
    }
    return $out;
}
/** Měřidla, kterým končí ověření: ['late' => počet po termínu, 'soon' => počet do půl roku, 'first' => nejbližší datum]. */
function pasport_meter_expiry(string $today): array
{
    if (!function_exists('meter_info_ready')) {
        return ['late' => 0, 'soon' => 0, 'first' => ''];
    }
    meter_info_ready();
    $limit = ap_add_days($today, PASPORT_METER_DAYS);
    // Jen měřidla, která dům opravdu má (je k nim aspoň jeden odečet).
    $rows = all("SELECT i.verified_until FROM meter_info i WHERE i.verified_until <> '' AND i.verified_until <= ? AND EXISTS (SELECT 1 FROM readings r WHERE r.meter_no = i.meter_no) ORDER BY i.verified_until", [$limit]);
    $late = count(array_filter($rows, fn($r) => $r['verified_until'] < $today));
    return ['late' => $late, 'soon' => count($rows) - $late, 'first' => (string) ($rows[0]['verified_until'] ?? '')];
}
/** Zdroj „Co je potřeba“: končící ověření (cejch) měřidel – jedna souhrnná položka. */
function ap_src_cejch(string $today): array
{
    if (!ap_has('odecty') || !feature_on('odecty')) {
        return [];
    }
    $e = pasport_meter_expiry($today);
    if ($e['late'] + $e['soon'] === 0) {
        return [];
    }
    $parts = array_filter([$e['late'] ? 'po termínu: ' . $e['late'] : '', $e['soon'] ? 'do půl roku: ' . $e['soon'] : '']);
    return [ap_item('cejch', 'Měřidla', 'Končí ověření měřidel (' . ($e['late'] + $e['soon']) . ')',
        'Měřidlům končí metrologické ověření (' . implode(', ', $parts) . '). Měřidlo bez platného ověření se nesmí použít k rozúčtování; výměnu domluvte s odečtovou firmou.',
        $e['first'], '/admin/odecty/pripravenost', $e['late'] . '|' . $e['soon'] . '|' . $e['first'], $today)];
}
