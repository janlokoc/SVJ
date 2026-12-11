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

/** slug => [nadpis, popis (úvod a pro vyhledávače), ověřeno dne, zdroje [[název, adresa]], související funkce [[text, adresa]]] */
const PRUVODCE = [
    'usnasenischopnost-a-nahradni-shromazdeni' => ['Usnášeníschopnost shromáždění a co dělat, když se nesejde dost vlastníků',
        'Kolik hlasů musí být přítomno, jak se počítají podíly, kdy lze svolat náhradní shromáždění a jak rozhodnout mimo zasedání, když shromáždění usnášeníschopné nebylo.',
        '2026-12-11', PRUVODCE_LAW,
        [['Prezenční listina – vzor', '/vzory/prezencni-listina'], ['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'hlasovani-per-rollam' => ['Hlasování per rollam krok za krokem',
        'Jak připravit rozhodnutí mimo zasedání shromáždění: co musí obsahovat návrh, jak dlouhá je lhůta, kdy je hlas platný, jak se počítá většina a jak oznámit výsledek.',
        '2026-12-11', PRUVODCE_LAW,
        [['Hlasovací lístek per rollam – vzor', '/vzory/hlasovaci-listek-per-rollam'], ['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'svolani-shromazdeni' => ['Svolání shromáždění vlastníků: kdo, kdy a s jakými podklady',
        'Kdo shromáždění svolává, kdy ho mohou vynutit sami vlastníci, jak doplnit bod programu a proč se lhůta pro pozvánku hledá ve stanovách.',
        '2026-12-11', PRUVODCE_LAW,
        [['Pozvánka na shromáždění – vzor', '/vzory/pozvanka-na-shromazdeni'], ['Plná moc – vzor', '/vzory/plna-moc-na-shromazdeni']]],
];
