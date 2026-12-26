<?php
declare(strict_types=1);

/*
 * Menu partnerského portálu (12/2026): stejný rám jako administrace domu a konzole (levé menu s oblastmi, horní lišta,
 * drobečky, spodní lišta na telefonu). Položka: [adresa, název, další předpony adres, klíč počtu, část pro JS] –
 * stejný tvar jako CONSOLE_AREAS, proto se pro rozpoznání stránky používá console_item_active().
 * Dlouhé (konkrétnější) adresy jsou před kratšími, aby /fakturace/svj nepatřilo pod /fakturace.
 */
const PARTNER_AREAS = [
    'prehled' => ['Přehled', 'home', [
        ['/prehled', 'Přehled správy', [], '', ''],
    ]],
    'domy' => ['Domy a agenda', 'user', [
        ['/', 'Domy ve správě', ['/domy'], '', ''],
        ['/hlaseni', 'Hlášení z domů', [], '', ''],
        ['/zadosti', 'Žádosti obyvatel', [], '', ''],
        ['/kalendar', 'Kalendář domů', [], '', ''],
    ]],
    'hromadne' => ['Hromadné akce', 'megaphone', [
        ['/hromadne', 'Oznámení a dokumenty', [], '', ''],
        ['/sablony', 'Šablony textů', [], '', ''],
    ]],
    'fakturace' => ['Fakturace', 'wallet', [
        ['/fakturace/svj', 'Faktury společenstvím', [], '', ''],
        ['/fakturace', 'Fakturace za službu', [], '', ''],
    ]],
    'firma' => ['Firma a tým', 'gear', [
        ['/firma', 'Firma', [], '', ''],
        ['/tym', 'Tým', [], '', ''],
        ['/ucet', 'Můj účet', [], '', ''],
    ]],
];
/** Oblasti ve spodní liště na telefonu (zbytek pod „Vše“); uprostřed je tlačítko +. */
const PARTNER_DOCK = ['prehled' => 'Přehled', 'domy' => 'Domy', 'fakturace' => 'Fakturace'];
/** Tlačítko + na telefonu: [adresa, název, popis, ikona]. */
const PARTNER_CREATE = [
    ['/hromadne', 'Oznámení nebo dokument', 'Do více domů najednou', 'megaphone'],
    ['/fakturace/svj', 'Faktura společenství', 'Vyúčtování Vaší práce', 'wallet'],
    ['/domy/novy', 'Založit web domu', 'Nový dům ve Vaší správě', 'home'],
    ['/domy/pripojit', 'Připojit existující web', 'Dům už web u nás má', 'home'],
];

/** Oblasti včetně položek z modulů (EXT_PARTNER_NAV, např. Účetnictví) – ty jdou do Fakturace. */
function partner_areas(): array
{
    $areas = PARTNER_AREAS;
    foreach ((array) ($GLOBALS['EXT_PARTNER_NAV'] ?? []) as $href => $label) {
        $areas['fakturace'][2][] = [(string) $href, (string) $label, [], '', ''];
    }
    foreach ($areas as $ak => $a) {   // aplikace pro iPhone: bez placení služby
        $areas[$ak][2] = array_values(array_filter($a[2], fn($i) => !shop_partner_blocked($i[0])));
    }
    return $areas;
}

/** [klíč oblasti, položka] pro stránku; neznámá stránka → Přehled. */
function partner_current(string $path): array
{
    foreach (partner_areas() as $ak => [, , $items]) {
        foreach ($items as $it) {
            if (console_item_active($it, $path)) {
                return [$ak, $it];
            }
        }
    }
    return ['prehled', PARTNER_AREAS['prehled'][2][0]];
}
