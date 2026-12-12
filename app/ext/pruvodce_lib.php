<?php
declare(strict_types=1);

/*
 * Průvodce pro výbory (/pruvodce, 12/2026): články o povinnostech a postupech výboru SVJ.
 * Každý článek: vlastní text, odkazy na znění zákona, datum ověření; co zákon nechává na stanovách, článek výslovně říká.
 * Tvrzení v článku smí vycházet jen z uvedených zdrojů. Při změně zákona se článek znovu ověří a datum se posune.
 * Obsah článku je v app/views/ext/pruvodce/{slug}.php.
 */

/** Znění občanského zákoníku od 1. 1. 2026, ze kterého články o shromáždění vycházejí. */
const PRUVODCE_LAW = [
    ['Občanský zákoník, § 1205–1210 (shromáždění)', 'https://businesscenter.podnikatel.cz/pravo/zakony/obcansky-zakonik/f4582773/'],
    ['Občanský zákoník, § 1211–1214 (rozhodování mimo zasedání)', 'https://businesscenter.podnikatel.cz/pravo/zakony/obcansky-zakonik/f6774552/'],
];

/** Další předpisy a stránky úřadů, ze kterých články vycházejí (znění otevřená při ověření 12. 12. 2026). */
const PRUVODCE_SRC = [
    'oz' => ['Občanský zákoník (zákon č. 89/2012 Sb.)', 'https://www.zakonyprolidi.cz/cs/2012-89'],
    'sluzby' => ['Zákon č. 67/2013 Sb., o službách spojených s užíváním bytů', 'https://www.zakonyprolidi.cz/cs/2013-67'],
    'sluzby2027' => ['Zákon č. 67/2013 Sb., znění účinné od 1. 1. 2027', 'https://www.zakonyprolidi.cz/cs/2013-67/zneni-20270101'],
    'energie' => ['Zákon č. 406/2000 Sb., o hospodaření energií', 'https://www.zakonyprolidi.cz/cs/2000-406'],
    'energie2027' => ['Zákon č. 406/2000 Sb., znění účinné od 1. 1. 2027', 'https://www.zakonyprolidi.cz/cs/2000-406/zneni-20270101'],
    'rozuctovani' => ['Vyhláška č. 269/2015 Sb., o rozúčtování nákladů na vytápění a teplou vodu', 'https://www.zakonyprolidi.cz/cs/2015-269'],
    'vytapeni' => ['Vyhláška č. 38/2022 Sb., o kontrole provozovaného systému vytápění', 'https://www.zakonyprolidi.cz/cs/2022-38'],
    'rejstriky' => ['Zákon č. 304/2013 Sb., o veřejných rejstřících právnických a fyzických osob', 'https://www.zakonyprolidi.cz/cs/2013-304'],
    'narizeni' => ['Nařízení vlády č. 366/2013 Sb., o úpravě některých záležitostí souvisejících s bytovým spoluvlastnictvím', 'https://www.zakonyprolidi.cz/cs/2013-366'],
    'jmhz' => ['Zákon č. 323/2025 Sb., o jednotném měsíčním hlášení zaměstnavatele', 'https://www.zakonyprolidi.cz/cs/2025-323'],
    'cssz' => ['Česká správa sociálního zabezpečení: Kdo podává JMH, způsob, lhůty a jeho obsah', 'https://www.cssz.gov.cz/kdo-podava-jmh-'],
    'dane' => ['Zákon č. 586/1992 Sb., o daních z příjmů (§ 6 a § 38c)', 'https://www.zakonyprolidi.cz/cs/1992-586'],
    'ucetnictvi' => ['Zákon č. 563/1991 Sb., o účetnictví (§ 21a)', 'https://www.zakonyprolidi.cz/cs/1991-563'],
];

/** slug => [nadpis, popis (úvod a pro vyhledávače), ověřeno dne, zdroje [[název, adresa]], související funkce [[text, adresa]],
 *  nepovinně věta, ze kterého předpisu jsou paragrafy bez označení (výchozí: občanský zákoník)] */
const PRUVODCE = [
    'usnasenischopnost-a-nahradni-shromazdeni' => ['Usnášeníschopnost shromáždění a co dělat, když se nesejde dost vlastníků',
        'Kolik hlasů musí být přítomno, jak se počítají podíly, kdy lze svolat náhradní shromáždění a jak rozhodnout mimo zasedání, když shromáždění usnášeníschopné nebylo.',
        '2026-12-11', PRUVODCE_LAW,
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'hlasovani-per-rollam' => ['Hlasování per rollam krok za krokem',
        'Jak připravit rozhodnutí mimo zasedání shromáždění: co musí obsahovat návrh, jak dlouhá je lhůta, kdy je hlas platný, jak se počítá většina a jak oznámit výsledek.',
        '2026-12-11', PRUVODCE_LAW,
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'svolani-shromazdeni' => ['Svolání shromáždění vlastníků: kdo, kdy a s jakými podklady',
        'Kdo shromáždění svolává, kdy ho mohou vynutit sami vlastníci, jak doplnit bod programu a proč se lhůta pro pozvánku hledá ve stanovách.',
        '2026-12-11', PRUVODCE_LAW,
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'online-a-hybridni-shromazdeni' => ['Online a hybridní shromáždění: co říká zákon a co musí být ve stanovách',
        'Občanský zákoník účast vlastníků na shromáždění na dálku výslovně neupravuje. Co z něj plyne, proč rozhodují stanovy a čím se online zasedání liší od hlasování per rollam.',
        '2026-12-12', [PRUVODCE_SRC['oz']],
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'informace-o-spotrebe-tepla-a-vody' => ['Měsíční informace o spotřebě tepla a teplé vody od 1. 1. 2027',
        'Co musí společenství vlastníkům poskytovat, když má dům dálkově odečitatelná měřidla, jak často a v jaké lhůtě, jak informaci doručit a co se 1. ledna 2027 mění.',
        '2026-12-12', [PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['sluzby2027'], PRUVODCE_SRC['energie'], PRUVODCE_SRC['energie2027'], PRUVODCE_SRC['rozuctovani']],
        [['Měsíční informace o spotřebě na webu domu', '/mesicni-informace-o-spotrebe'], ['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 67/2013 Sb. (zákon o službách).'],
    'vyuctovani-sluzeb' => ['Vyúčtování služeb: lhůty, námitky a vypořádání přeplatků a nedoplatků',
        'Do kdy musí společenství doručit vyúčtování služeb, jak dlouho má vlastník na nahlédnutí do podkladů a na námitky, kdy se platí přeplatky a nedoplatky a jaká pokuta hrozí za prodlení.',
        '2026-12-12', [PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['rozuctovani'], PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 67/2013 Sb. (zákon o službách); § 1181 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'prispevky-na-spravu-domu' => ['Příspěvky na správu domu a pozemku: jak se určují a kdo o nich rozhoduje',
        'Kdy se příspěvky počítají podle podílu na společných částech, které náklady se rozvrhnou na každou jednotku stejně a o čem rozhoduje shromáždění.',
        '2026-12-12', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni']],
        [['Finance domu', '/funkce/finance']]],
    'dluhy-pri-prodeji-bytu' => ['Dluhy při prodeji bytu: potvrzení o dluzích a přechod dluhů na kupujícího',
        'Které dluhy vůči společenství přecházejí při převodu jednotky na nabyvatele, proč je důležité potvrzení o dluzích a co má výbor udělat, když o ně vlastník požádá.',
        '2026-12-12', [PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance'], ['Lidé a jednotky', '/funkce/lide-a-jednotky']]],
    'odmeny-vyboru-a-jmhz' => ['Odměny členů výboru a jednotné měsíční hlášení zaměstnavatele',
        'Kdo rozhoduje o odměnách výboru, proč je společenství vyplácející odměny zaměstnavatelem a co a do kdy každý měsíc hlásí České správě sociálního zabezpečení.',
        '2026-12-12', [PRUVODCE_SRC['jmhz'], PRUVODCE_SRC['cssz'], PRUVODCE_SRC['dane'], PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 323/2025 Sb., o jednotném měsíčním hlášení zaměstnavatele; § 1180 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'predani-agendy-novemu-vyboru' => ['Předání agendy novému výboru: co plyne ze zákona a co je dobré předat',
        'Jak končí funkce člena výboru, co zákon říká o jeho povinnostech a o zápisu změny do rejstříku a jaké podklady doporučujeme novému výboru předat.',
        '2026-12-12', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['rejstriky'], PRUVODCE_SRC['narizeni']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky'], ['Technická správa domu', '/funkce/technicka-sprava']]],
    'zapis-zmen-do-rejstriku' => ['Zápis změn do rejstříku společenství vlastníků a sbírka listin',
        'Co se o společenství zapisuje do veřejného rejstříku, do kdy a jak podat návrh při změně výboru, co patří do sbírky listin a jak je to se změnou stanov.',
        '2026-12-12', [PRUVODCE_SRC['rejstriky'], PRUVODCE_SRC['oz'], PRUVODCE_SRC['ucetnictvi']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 304/2013 Sb., o veřejných rejstřících; § 1200, § 1204 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'kontrola-systemu-vytapeni' => ['Kontrola systému vytápění nad 70 kW: koho se týká a jak často',
        'Kdy musí společenství zajistit kontrolu systému vytápění, jak se počítá výkon 70 kW, jak často se kontrola opakuje, kdo ji smí provést a kdy povinnost neplatí.',
        '2026-12-12', [PRUVODCE_SRC['energie'], PRUVODCE_SRC['energie2027'], PRUVODCE_SRC['vytapeni']],
        [['Technická správa domu', '/funkce/technicka-sprava']],
        'Paragrafy označené slovem „zákona“ jsou ze zákona č. 406/2000 Sb., o hospodaření energií, paragrafy označené slovem „vyhlášky“ z vyhlášky č. 38/2022 Sb.'],
];
