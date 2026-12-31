<?php
declare(strict_types=1);

/*
 * Úvodní stránka webu služby (návrh 40): zákonné lhůty, které výbor hlídá, čísla z ukázkového domu a jeden případ
 * od nahlášené závady po zaplacenou fakturu. Texty jsou vlastní; každá lhůta má paragraf a datum, ke kterému jsme
 * znění předpisu ověřili. Čísla se čtou z ukázkového (smyšleného) domu – ze skutečných domů se nic nezobrazuje.
 */

/** Datum, ke kterému jsme lhůty na úvodní stránce porovnali se zněním předpisů. */
const LANDING_DUTIES_VERIFIED = '2026-12-12';

/** Lhůty: [co, lhůta, předpis, co s tím dělá web, článek průvodce]. */
const LANDING_DUTIES = [
    ['Vyúčtování služeb', 'do 4 měsíců od konce zúčtovacího období', '§ 7 odst. 1 zákona č. 67/2013 Sb.',
        'Vyúčtování nahrajete jednou, web ho doručí každé jednotce a eviduje potvrzení i námitky.', '/pruvodce/vyuctovani-sluzeb'],
    ['Informace o spotřebě tepla a teplé vody', 'každý měsíc, kde jsou dálkově odečitatelná měřidla', '§ 8a zákona č. 67/2013 Sb.',
        'Odečty načtete ze souboru od odečtové firmy a každý vlastník vidí svou spotřebu po přihlášení.', '/pruvodce/informace-o-spotrebe-tepla-a-vody'],
    ['Shromáždění vlastníků', 'nejméně jednou do roka', '§ 1207 odst. 1 občanského zákoníku',
        'Pozvánka, přihlášky, plné moci, prezence podle podílů, hlasování a zápis na jednom místě.', '/pruvodce/svolani-shromazdeni'],
    ['Hlášení o odměnách výboru (JMHZ)', 'od 1. do 20. dne následujícího měsíce', '§ 7 odst. 1 zákona č. 323/2025 Sb.',
        'Web termín každý měsíc připomene. Hlášení samotné podává společenství nebo jeho účetní.', '/pruvodce/odmeny-vyboru-a-jmhz'],
    ['Kontrola systému vytápění nad 70 kW', 'nejméně jednou za 5 let', '§ 4 odst. 3 vyhlášky č. 38/2022 Sb.',
        'Revize a kontroly mají termín, upozornění předem a místo pro protokol.', '/pruvodce/kontrola-systemu-vytapeni'],
    ['Změna výboru v rejstříku', 'bez zbytečného odkladu po změně', '§ 11 odst. 2 zákona č. 304/2013 Sb.',
        'Web porovnává výbor na webu se zápisem v rejstříku a na rozdíl upozorní.', '/pruvodce/zapis-zmen-do-rejstriku'],
];

/**
 * Sedmá povinnost (mimo LANDING_DUTIES, jehož počet hlídá UvodLhutyTest): znění ověřeno k 19. 12. 2026,
 * článek /pruvodce/namitky-ve-stavebnim-rizeni.
 */
const LANDING_DUTY_BUILDING = ['Námitky ve stavebním řízení', 've lhůtě z vyrozumění stavebního úřadu, obvykle 10 dnů od doručení', '§ 188 odst. 1 zákona č. 283/2021 Sb.',
    'Zapíšete vyrozumění od stavebního úřadu a web lhůtu pro námitky připomíná.', '/pruvodce/namitky-ve-stavebnim-rizeni'];

/**
 * Zákonné povinnosti výboru, které web pohlídá v edici Zdarma. Úvod je označuje v koláži funkcí,
 * podrobně jsou na /povinnosti-vyboru. Každá položka musí být v edici Zdarma – hlídá UvodZdarmaTest.
 */
function landing_free_duties(): array
{
    return array_merge(LANDING_DUTIES, [LANDING_DUTY_BUILDING]);
}

/**
 * Kde jsou povinnosti z landing_free_duties() v koláži na úvodu: funkce katalogu => povinnost. Úvod je označí znakem §
 * (rozhodnutí provozovatele 31. 12. 2026: místo samostatného oddílu). Povinnost bez vlastní funkce v katalogu má štítek
 * LANDING_DUTY_EXTRA. Že žádná nechybí, hlídá UvodZdarmaTest.
 */
const LANDING_DUTY_FEATURES = [
    'shromazdeni' => 'Shromáždění vlastníků',
    'odecty' => 'Informace o spotřebě tepla a teplé vody',
    'revize' => 'Kontrola systému vytápění nad 70 kW',
    'vyuctovani' => 'Vyúčtování služeb',
    'zapis-rejstrik' => 'Změna výboru v rejstříku',
    'stavebni-rizeni' => 'Námitky ve stavebním řízení',
];
const LANDING_DUTY_EXTRA = ['Hlášení o odměnách výboru (JMHZ)', '/pruvodce/odmeny-vyboru-a-jmhz'];

/** Případ od závady po fakturu: [krok, popis]. Poslední dva kroky jsou v edici Premium (faktury, párování plateb). */
const LANDING_CASE = [
    ['Soused nahlásí závadu', 'Z telefonu, s fotkou a místem v domě. Výbor dostane upozornění hned.'],
    ['Výbor ji přidělí a určí termín', 'Závada má řešitele, termín a historii. Soused vidí, v jakém je stavu.'],
    ['Dodavatel opraví, soused dostane zprávu', 'Výbor závadu uzavře a kdo ji nahlásil, dostane upozornění do telefonu nebo e-mailem.'],
    ['Faktura se nahraje a schválí', 'Údaje z faktury vyplní umělá inteligence, výbor je zkontroluje a fakturu schválí.'],
    ['Platba se spáruje s bankou', 'Zaplacená faktura se objeví ve výdajích i v ročním přehledu hospodaření pro shromáždění.'],
];

/**
 * Čísla z ukázkového domu pro úvodní stránku; null, když ukázka není nebo se nedá přečíst (oddíl se pak nezobrazí).
 * Čte jen základní tabulky a jen souhrnné počty.
 */
function landing_demo_facts(?array $demo, ?string $today = null): ?array
{
    if (!$demo) {
        return null;
    }
    $today ??= date('Y-m-d');
    try {
        $pdo = tenant_pdo((string) $demo['slug']);
        $n = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); })();
        $next = $pdo->prepare("SELECT title, next_date FROM maintenance WHERE next_date IS NOT NULL AND next_date >= ? ORDER BY next_date LIMIT 1");
        $next->execute([$today]);
        $facts = [
            'name' => (string) $demo['name'],
            'units' => (int) $n('SELECT COUNT(*) FROM units'),
            'documents' => (int) $n('SELECT COUNT(*) FROM documents'),
            'tickets' => (int) $n('SELECT COUNT(*) FROM tickets'),
            'ticketsDone' => (int) $n("SELECT COUNT(*) FROM tickets WHERE status = 'done'"),
            'revisions' => (int) $n('SELECT COUNT(*) FROM maintenance'),
            'next' => $next->fetch(PDO::FETCH_ASSOC) ?: null,
        ];
    } catch (Throwable $e) {
        return null;
    }
    return $facts['units'] > 0 ? $facts : null;
}
