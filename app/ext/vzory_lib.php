<?php
declare(strict_types=1);

/*
 * Vzory dokumentů v administraci webu domu, ve všech edicích i v edici Zdarma (/admin/vzory; na webu služby nejsou –
 * rozhodnutí provozovatele 12/2026): vyplní se v prohlížeči a vytisknou nebo uloží jako PDF.
 * Nic se neodesílá ani neukládá na server – vyplněné údaje zůstávají jen v prohlížeči (assets/app.js, [data-vzor]).
 * Texty jsou vlastní a tvrdí jen to, co plyne ze zákona (zdroj a datum ověření u každého vzoru) – co zákon nechává
 * na stanovách, vzor výslovně říká. Neslouží jako právní rada.
 */

/** Datum, ke kterému jsme znění zákona (občanský zákoník, znění od 1. 1. 2026) u vzorů a článků ověřili. */
const VZORY_VERIFIED = '2026-12-11';

/**
 * slug => [název, úvod, pole formuláře, poznámka pod vzorem (s paragrafy), funkce aplikace, která totéž udělá sama]
 * pole: [name, popisek, typ (text|date|time|textarea|number), výchozí hodnota, nápověda]
 */
const VZORY = [
    'pozvanka-na-shromazdeni' => ['Pozvánka na shromáždění',
        'Pozvánka na shromáždění vlastníků jednotek s programem, místem a časem. Vyplňte údaje vlevo, vpravo se rovnou skládá dokument k tisku.',
        [['svj', 'Název společenství', 'text', '', ''], ['sidlo', 'Sídlo (adresa domu)', 'text', '', ''], ['ico', 'IČO', 'text', '', ''],
            ['datum', 'Datum shromáždění', 'date', '', ''], ['cas', 'Začátek', 'time', '18:00', ''], ['misto', 'Místo konání', 'text', '', 'například společenská místnost v přízemí'],
            ['program', 'Program (každý bod na nový řádek)', 'textarea', "Zahájení a kontrola usnášeníschopnosti\nVolba předsedajícího a zapisovatele\nSchválení účetní závěrky za uplynulý rok\nRůzné a závěr", ''],
            ['podklady', 'Kde jsou podklady k programu', 'text', 'v příloze této pozvánky a na webu domu', ''],
            ['svolava', 'Kdo shromáždění svolává', 'text', 'výbor společenství', ''], ['odeslano', 'Datum pozvánky', 'date', '', '']],
        'Způsob svolávání shromáždění (lhůtu i formu pozvánky) určují stanovy společenství – zákon ukládá stanovám tuto otázku upravit (§ 1200 občanského zákoníku). Podklady k bodům programu musí mít vlastníci k dispozici včas (§ 1207 odst. 2). Shromáždění je způsobilé se usnášet za přítomnosti vlastníků, kteří mají většinu všech hlasů (§ 1206 odst. 2).',
        'Na webu domu pozvánku rozešlete e-mailem všem vlastníkům, uvidíte, kdo ji otevřel, a vlastníci potvrdí účast předem.'],
    'plna-moc-na-shromazdeni' => ['Plná moc k zastoupení na shromáždění',
        'Plná moc pro vlastníka, který se shromáždění nemůže zúčastnit a chce se nechat zastoupit.',
        [['svj', 'Název společenství', 'text', '', ''], ['zmocnitel', 'Vlastník (zmocnitel)', 'text', '', 'jméno a příjmení'], ['jednotka', 'Číslo jednotky', 'text', '', ''],
            ['zmocnenec', 'Zástupce (zmocněnec)', 'text', '', 'jméno a příjmení'], ['datum', 'Datum shromáždění', 'date', '', 'nechte prázdné, má-li plná moc platit pro všechna shromáždění'],
            ['misto_podpisu', 'Místo podpisu', 'text', '', '']],
        'Zákon pro plnou moc k zastoupení na shromáždění zvláštní formu nepředepisuje; podmínky (například úředně ověřený podpis nebo omezení, kdo může zastupovat) mohou určit stanovy – zkontrolujte je. Spoluvlastníci jedné jednotky vykonávají svá práva vůči osobě odpovědné za správu domu prostřednictvím společného zástupce (§ 1185 odst. 2 občanského zákoníku).',
        'Na webu domu si vlastník plnou moc vyplní u pozvánky na shromáždění a výbor ji vidí v prezenci.'],
    'prezencni-listina' => ['Prezenční listina',
        'Prezenční listina k podpisu přítomných vlastníků nebo jejich zástupců, s podíly pro kontrolu usnášeníschopnosti.',
        [['svj', 'Název společenství', 'text', '', ''], ['datum', 'Datum shromáždění', 'date', '', ''], ['radku', 'Počet řádků (jednotek)', 'number', '20', '']],
        'Každý vlastník má počet hlasů odpovídající velikosti jeho podílu na společných částech (§ 1206 odst. 1 občanského zákoníku). Shromáždění je způsobilé se usnášet za přítomnosti vlastníků s většinou všech hlasů (§ 1206 odst. 2); náhradní shromáždění, pokud ho stanovy připouštějí, za přítomnosti vlastníků s alespoň 40 % všech hlasů (§ 1210).',
        'Na webu domu se prezence počítá sama: součet podílů přítomných i plných mocí uvidíte v každé chvíli.'],
    'hlasovaci-listek-per-rollam' => ['Hlasovací lístek per rollam',
        'Návrh rozhodnutí mimo zasedání (per rollam) s lístkem pro vlastníka. Obsahuje náležitosti, které vyžaduje občanský zákoník.',
        [['svj', 'Název společenství', 'text', '', ''], ['navrhovatel', 'Kdo rozhodnutí navrhuje', 'text', 'výbor společenství', ''],
            ['navrh', 'Návrh rozhodnutí (celé znění)', 'textarea', '', 'přesné znění, o kterém vlastníci hlasují'],
            ['podklady', 'Podklady nebo kde jsou uveřejněny', 'text', '', ''], ['lhuta', 'Lhůta pro vyjádření do', 'date', '', 'nejméně 15 dnů, pokud stanovy neurčí delší'],
            ['adresa', 'Kam lístek odevzdat', 'text', '', 'například schránka výboru ve vchodu A']],
        'Návrh musí obsahovat alespoň návrh rozhodnutí, podklady k němu nebo údaj, kde jsou uveřejněny, a lhůtu pro vyjádření; neurčí-li stanovy delší lhůtu, je to 15 dnů (§ 1211 odst. 3 občanského zákoníku). Hlas platí, jen když vlastník připojí den, měsíc a rok a vlastní rukou ho podepíše na listině s plným zněním návrhu (§ 1212). Většina se počítá z hlasů všech vlastníků (§ 1214) a výsledek oznámí výbor písemně bez zbytečného odkladu (§ 1213). Mimo zasedání lze rozhodovat, když svolané shromáždění nebylo usnášeníschopné, jinak jen připouštějí-li to stanovy (§ 1211 odst. 1).',
        'Na webu domu hlasování per rollam připravíte jedním formulářem, web hlídá lhůtu, počítá hlasy podle podílů a vystaví protokol.'],
    'zapis-ze-shromazdeni' => ['Zápis ze shromáždění',
        'Osnova zápisu ze shromáždění vlastníků: účast, program, usnesení a výsledky hlasování.',
        [['svj', 'Název společenství', 'text', '', ''], ['datum', 'Datum shromáždění', 'date', '', ''], ['misto', 'Místo konání', 'text', '', ''],
            ['pritomno', 'Přítomno hlasů (%)', 'text', '', 'podle prezenční listiny'], ['predsedajici', 'Předsedající', 'text', '', ''], ['zapisovatel', 'Zapisovatel', 'text', '', ''],
            ['usneseni', 'Usnesení (každé na nový řádek, s výsledkem hlasování)', 'textarea', "Shromáždění schvaluje účetní závěrku za rok … (pro … %, proti … %, zdrželo se … %)", '']],
        'Co musí zápis obsahovat, kdo ho podepisuje a jak se zveřejní, určují stanovy společenství. Usnesení se přijímá většinou hlasů přítomných vlastníků, nevyžadují-li stanovy nebo zákon vyšší počet (§ 1206 odst. 2 občanského zákoníku).',
        'Na webu domu se zápis sestaví sám z prezence a výsledků hlasování a rovnou se zveřejní vlastníkům.'],
];

/** Odkaz na znění zákona, ze kterého vzory a články vycházejí (veřejně dostupné znění občanského zákoníku od 1. 1. 2026). */
const VZORY_SOURCES = [
    ['Občanský zákoník, § 1205–1210 (shromáždění)', 'https://businesscenter.podnikatel.cz/pravo/zakony/obcansky-zakonik/f4582773/'],
    ['Občanský zákoník, § 1211–1214 (rozhodování mimo zasedání)', 'https://businesscenter.podnikatel.cz/pravo/zakony/obcansky-zakonik/f6774552/'],
];

// Administrace domu: stejné vzory předvyplněné údaji domu (app/ext/routes_vzory_dum.php).
$GLOBALS['EXT_ADMIN_NAV']['/admin/vzory'] = ['Vzory dokumentů', 'Obsah webu'];

/** Údaje domu, které se do vzoru v administraci vyplní samy (název, sídlo, IČO, dnešní datum pozvánky). */
function vzory_house_prefill(): array
{
    return array_filter(['svj' => site('full'), 'sidlo' => setting('address'), 'ico' => setting('ico'), 'odeslano' => date('Y-m-d')], fn($v) => $v !== '');
}
