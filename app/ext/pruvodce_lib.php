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

/** Další předpisy a stránky úřadů, ze kterých články vycházejí (znění otevřená při ověření 12. 12. 2026; zdroje článků s datem 2026-12-13 při ověření 13. 12. 2026;
 *  články o dálkových odečtech s datem 2026-12-20: znění zákonů č. 67/2013 Sb. a č. 406/2000 Sb. účinná od 1. 1. 2027, vyhláška č. 269/2015 Sb. ve znění od 1. 1. 2024
 *  a výklad MMR otevřené 20. 12. 2026). */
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
    'cssz2027' => ['Česká správa sociálního zabezpečení: Přehled nejdůležitějších údajů pro sociální zabezpečení v roce 2027 (9. 12. 2026)', 'https://www.cssz.gov.cz/web/cz/-/prehled-nejdulezitejsich-udaju-pro-socialni-zabezpeceni-v-roce-2027'],
    'dane' => ['Zákon č. 586/1992 Sb., o daních z příjmů (§ 6 a § 38c)', 'https://www.zakonyprolidi.cz/cs/1992-586'],
    'dane2027' => ['Zákon č. 586/1992 Sb., o daních z příjmů, znění od 1. 1. 2027 (§ 6 odst. 4)', 'https://www.zakonyprolidi.cz/cs/1992-586/zneni-20270101'],
    'sdeleni184' => ['Sdělení MPSV č. 184/2026 Sb. (částka rozhodná pro účast zaměstnanců na dohodu o provedení práce na nemocenském pojištění)', 'https://www.zakonyprolidi.cz/cs/2026-184'],
    'sdeleni186' => ['Sdělení MPSV č. 186/2026 Sb. (zvýšení částky rozhodné pro účast zaměstnanců na nemocenském pojištění)', 'https://www.zakonyprolidi.cz/cs/2026-186'],
    'jmhz2027' => ['MPSV: technické podklady k JMHZ – změny pro období 2027', 'https://developers.mpsv.cz/jmhz/2027/'],
    'ucetnictvi' => ['Zákon č. 563/1991 Sb., o účetnictví (§ 21a)', 'https://www.zakonyprolidi.cz/cs/1991-563'],
    'ucetnictvi2' => ['Zákon č. 563/1991 Sb., o účetnictví', 'https://www.zakonyprolidi.cz/cs/1991-563'],
    'vyhl504' => ['Vyhláška č. 504/2002 Sb., účetnictví jednotek, u kterých hlavním předmětem činnosti není podnikání', 'https://www.zakonyprolidi.cz/cs/2002-504'],
    'nvrejstriky' => ['Nařízení vlády č. 351/2013 Sb. (§ 18 – podoba listin zakládaných do sbírky listin)', 'https://www.zakonyprolidi.cz/cs/2013-351'],
    'nic' => ['CZ.NIC: vyhledávání v registru domén .cz (Whois)', 'https://www.nic.cz/whois/'],
    'orjustice' => ['Ministerstvo spravedlnosti: Technická specifikace pro předávání listin do sbírky listin', 'https://or.justice.cz/ias/ui/specifikaceSL'],
    'vtz' => ['Zákon č. 250/2021 Sb., o bezpečnosti práce v souvislosti s provozem vyhrazených technických zařízení', 'https://www.zakonyprolidi.cz/cs/2021-250'],
    'nvelektro' => ['Nařízení vlády č. 190/2022 Sb., o vyhrazených technických elektrických zařízeních', 'https://www.zakonyprolidi.cz/cs/2022-190'],
    'nvplyn' => ['Nařízení vlády č. 191/2022 Sb., o vyhrazených technických plynových zařízeních', 'https://www.zakonyprolidi.cz/cs/2022-191'],
    'nvzdvih' => ['Nařízení vlády č. 193/2022 Sb., o vyhrazených technických zdvihacích zařízeních', 'https://www.zakonyprolidi.cz/cs/2022-193'],
    'pozar' => ['Zákon č. 133/1985 Sb., o požární ochraně', 'https://www.zakonyprolidi.cz/cs/1985-133'],
    'pozarvyhl' => ['Vyhláška č. 246/2001 Sb., o požární prevenci', 'https://www.zakonyprolidi.cz/cs/2001-246'],
    'kominy' => ['Vyhláška č. 34/2016 Sb., o čištění, kontrole a revizi spalinové cesty', 'https://www.zakonyprolidi.cz/cs/2016-34'],
    'gdpr' => ['Nařízení (EU) 2016/679, obecné nařízení o ochraně osobních údajů (GDPR)', 'https://eur-lex.europa.eu/legal-content/CS/TXT/HTML/?uri=CELEX:32016R0679'],
    'uoousvj' => ['Úřad pro ochranu osobních údajů: kontrola zpřístupňování dokumentů společenstvím vlastníků', 'https://uoou.gov.cz/cinnost/ochrana-osobnich-udaju/ukoncene-kontroly/kontroly-za-rok-2019/kontrolni-cinnost-v-oblasti-ochrany-osobnich-udaju-2019/spolecenstvi-vlastniku-domu'],
    'uooudluhy' => ['Úřad pro ochranu osobních údajů: otázky a odpovědi – Pohledávky a dluhy', 'https://uoou.gov.cz/profesional/qa-otazky-a-odpovedi/pohledavky-a-dluhy'],
    'stavebni' => ['Zákon č. 283/2021 Sb., stavební zákon (znění od 1. 12. 2026)', 'https://www.zakonyprolidi.cz/cs/2021-283'],
    'mmr' => ['Ministerstvo pro místní rozvoj: Výklad a typické dotazy k povinnosti zpřístupnit měsíčně data o spotřebě tepla či teplé vody', 'https://mmr.gov.cz/getmedia/224540f8-975f-4c66-a2fc-3c980b37ad29/Vyklad-a-typicke-dotazy-k-problematice-povinneho-poskytovani-informaci-o-mereni-tepla-a-informaci-poskytovatelum-energetickych-sluzeb-v-bytovych-objektech_1.pdf.aspx?ext=.pdf'],
    'myslivost' => ['Zákon č. 449/2001 Sb., o myslivosti', 'https://www.zakonyprolidi.cz/cs/2001-449'],
    'osr' => ['Zákon č. 99/1963 Sb., občanský soudní řád', 'https://www.zakonyprolidi.cz/cs/1963-99'],
    'soudpoplatky' => ['Zákon č. 549/1991 Sb., o soudních poplatcích (sazebník)', 'https://www.zakonyprolidi.cz/cs/1991-549'],
    'uroky' => ['Nařízení vlády č. 351/2013 Sb. (§ 2 – výše úroků z prodlení)', 'https://www.zakonyprolidi.cz/cs/2013-351'],
    'insolvence' => ['Zákon č. 182/2006 Sb., insolvenční zákon', 'https://www.zakonyprolidi.cz/cs/2006-182'],
    'mistnipoplatky' => ['Zákon č. 565/1990 Sb., o místních poplatcích', 'https://www.zakonyprolidi.cz/cs/1990-565'],
    'ns854' => ['Nejvyšší soud: usnesení ze dne 15. 3. 2023, sp. zn. 26 Cdo 854/2022', 'https://sbirka.nsoud.cz/sbirka/22327/'],
    'ns2128' => ['Nejvyšší soud: rozsudek ze dne 26. 9. 2023, sp. zn. 26 Cdo 2128/2023', 'https://sbirka.nsoud.cz/sbirka/23057/'],
    'ns2959' => ['Nejvyšší soud: usnesení ze dne 8. 4. 2026, sp. zn. 26 Cdo 2959/2025', 'https://www.zakonyprolidi.cz/judikat/nscr/26-cdo-2959-2025'],
    'ns2139' => ['Nejvyšší soud: rozsudek ze dne 20. 10. 2026, sp. zn. 26 Cdo 2139/2026', 'https://www.zakonyprolidi.cz/judikat/nscr/26-cdo-2139-2026'],
    'novela163' => ['Zákon č. 163/2020 Sb. (přechodná ustanovení, čl. II)', 'https://www.zakonyprolidi.cz/cs/2020-163'],
    'eet' => ['Zákon č. 180/2026 Sb., o evidenci tržeb', 'https://www.zakonyprolidi.cz/cs/2026-180'],
    'eetpokyn' => ['Generální finanční ředitelství: Metodický pokyn k EET 2.0, verze 1.0', 'https://eet.gov.cz/assets/cs/cmsmedia/Metodicky_pokyn_EET_2-0_verze_1-0.pdf'],
    'eetweb' => ['Finanční správa: Kdo musí evidovat tržby', 'https://eet.gov.cz/cs/koho-se-eet-tyka/kdo-musi-evidovat-trzby'],
    'uooukamery' => ['Úřad pro ochranu osobních údajů: Metodika k návrhu a provozování kamerových systémů', 'https://uoou.gov.cz/media/clanky/dokumenty/metodika-kamerove-systemy-webpdf.pdf'],
];

/** slug => [nadpis, popis (úvod a pro vyhledávače), ověřeno dne, zdroje [[název, adresa]], související funkce [[text, adresa]],
 *  nepovinně věta, ze kterého předpisu jsou paragrafy bez označení (výchozí: občanský zákoník)] */
const PRUVODCE = [
    'zmena-webu-svj' => ['Jak změnit web SVJ a nepřijít o dokumenty',
        'Přechod ze starého webu společenství na nový krok za krokem: co zjistit předem, co převést, jak to říct sousedům a kdy starý web bezpečně vypnout.',
        '2026-12-25', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['gdpr'], PRUVODCE_SRC['nic']],
        [['Založení webu', '/registrace'], ['AI a napojení na jiné systémy', '/funkce/ai-a-napojeni'], ['Ceník', '/cenik']]],
    'vyber-dodavatele-na-opravu' => ['Jak vybrat dodavatele na opravu domu a výběr obhájit',
        'Kdy o opravě rozhoduje výbor a kdy shromáždění, kolik nabídek chtít, jak je porovnat, co si zapsat a na co si dát pozor ve smlouvě a při převzetí.',
        '2026-12-25', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni']],
        [['Technická správa domu', '/funkce/technicka-sprava'], ['Shromáždění a rozhodování', '/funkce/rozhodovani']]],
    'plan-oprav-a-fond-oprav' => ['Plán oprav a fond oprav: kolik má dům šetřit',
        'Jak sestavit plán oprav na deset let, spočítat potřebný příspěvek i s růstem cen a vysvětlit ho vlastníkům. S příkladem pro dům s 24 jednotkami.',
        '2026-12-25', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni']],
        [['Finance domu', '/funkce/finance'], ['Technická správa domu', '/funkce/technicka-sprava']]],
    'havarie-v-dome' => ['Havárie v domě: co udělat hned a kdo co platí',
        'Prasklá stoupačka, únik plynu nebo uvízlý výtah: první kroky, důležitá čísla, kde končí společné části domu a kdo platí opravu a škodu u sousedů.',
        '2026-12-25', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni']],
        [['Technická správa domu', '/funkce/technicka-sprava'], ['Komunikace s vlastníky', '/funkce/komunikace']],
        'Paragrafy v tabulce s hranicí mezi domem a bytem jsou z nařízení vlády č. 366/2013 Sb., není-li uvedeno jinak; ostatní paragrafy bez označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'zmena-spravcovske-firmy' => ['Změna správcovské firmy krok za krokem',
        'Kdo o změně správce rozhoduje, jak ukončit smlouvu, kdy změnu načasovat, co si od staré firmy převzít a na co se při předání zapomíná.',
        '2026-12-25', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni'], PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['gdpr']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky'], ['Technická správa domu', '/funkce/technicka-sprava']]],
    'rekonstrukce-bytu' => ['Rekonstrukce bytu: co musí vlastník oznámit a co smí výbor chtít',
        'Kdy stačí úpravu bytu společenství oznámit, kdy zasahuje do společných částí domu, kdy je potřeba stavební úřad a co dělat, když vlastník nic neřekl.',
        '2026-12-25', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni'], PRUVODCE_SRC['stavebni'], PRUVODCE_SRC['ns2139']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky'], ['Komunikace s vlastníky', '/funkce/komunikace']],
        'Paragrafy bez dalšího označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.), „nařízení“ je nařízení vlády č. 366/2013 Sb.'],
    'nikdo-nechce-do-vyboru' => ['Nikdo nechce do výboru: co dělat, když chybí kandidáti',
        'Co hrozí společenství bez výboru, proč lidé kandidovat nechtějí, co je přesvědčí a jaké jsou další možnosti: předseda místo výboru, někdo zvenku, soud.',
        '2026-12-25', [PRUVODCE_SRC['oz']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky'], ['Shromáždění a rozhodování', '/funkce/rozhodovani']]],
    'evidence-trzeb-eet-svj' => ['EET 2.0 a SVJ: musí společenství od roku 2027 evidovat tržby?',
        'Příspěvky vlastníků ani zálohy na služby společenství do EET nezadává, ani když je vybere v hotovosti. Kdy zpozornět u nájmu společných částí a co udělat do ledna 2027.',
        '2026-12-28', [PRUVODCE_SRC['eet'], PRUVODCE_SRC['eetpokyn'], PRUVODCE_SRC['eetweb'], PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni']],
        [['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 180/2026 Sb., o evidenci tržeb.'],
    'rok-vyboru' => ['Rok výboru SVJ: co udělat ve kterém měsíci',
        'Roční přehled povinností výboru od ledna do prosince: co má termín ze zákona, co je doporučení a kde najdete podrobný postup.',
        '2026-12-23', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['sluzby2027'], PRUVODCE_SRC['jmhz']],
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani'], ['Finance domu', '/funkce/finance'], ['Technická správa domu', '/funkce/technicka-sprava']]],
    'vlastnik-neplati-prispevky' => ['Vlastník neplatí příspěvky: postup od upomínky po soud',
        'Co má výbor udělat, když vlastník neplatí příspěvky nebo zálohy: upomínka, splátky, výzva před žalobou, platební rozkaz, exekuce a kdy se dluh promlčí.',
        '2026-12-23', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['osr'], PRUVODCE_SRC['soudpoplatky'], PRUVODCE_SRC['uroky'], PRUVODCE_SRC['insolvence'], PRUVODCE_SRC['ns2139']],
        [['Finance domu', '/funkce/finance'], ['Lidé a jednotky', '/funkce/lide-a-jednotky']],
        'Paragrafy bez dalšího označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.); § 84, § 85, § 142a, § 172 až § 174 a § 337c jsou z občanského soudního řádu (zákon č. 99/1963 Sb.), § 109, § 136, § 173 o přihláškách a § 298 z insolvenčního zákona (zákon č. 182/2006 Sb.).'],
    'reklamace-vyuctovani-sluzeb' => ['Reklamace vyúčtování služeb: lhůty a jak má výbor odpovědět',
        'Do kdy může vlastník podat námitky k vyúčtování služeb, do kdy musí výbor odpovědět, zda se mezitím platí nedoplatek a co ve vyúčtování zkontrolovat.',
        '2026-12-23', [PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['rozuctovani'], PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance'], ['Komunikace s vlastníky', '/funkce/komunikace']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 67/2013 Sb., o službách.'],
    'kratkodobe-pronajmy-v-dome' => ['Krátkodobé pronájmy v domě (Airbnb): co SVJ může a nemůže',
        'Může společenství zakázat Airbnb? Co říká Nejvyšší soud, jaká pravidla si dům určit smí, co musí vlastník oznámit a jak postupovat při rušení.',
        '2026-12-23', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['ns854'], PRUVODCE_SRC['ns2128'], PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['stavebni'], PRUVODCE_SRC['mistnipoplatky']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky'], ['Komunikace s vlastníky', '/funkce/komunikace']]],
    'usnasenischopnost-a-nahradni-shromazdeni' => ['Usnášeníschopnost shromáždění SVJ: kolik hlasů je potřeba a co když se nesejdou',
        'Kolik hlasů musí být přítomno, jak se počítají podíly, kdy lze svolat náhradní shromáždění a jak rozhodnout mimo zasedání, když shromáždění usnášeníschopné nebylo.',
        '2026-12-11', PRUVODCE_LAW,
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'hlasovani-per-rollam' => ['Hlasování per rollam krok za krokem',
        'Jak připravit rozhodnutí mimo zasedání shromáždění: co musí obsahovat návrh, jak dlouhá je lhůta, kdy je hlas platný, jak se počítá většina a jak oznámit výsledek.',
        '2026-12-11', PRUVODCE_LAW,
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']]],
    'svolani-shromazdeni' => ['Schůze SVJ: jak svolat shromáždění vlastníků, kdo, kdy a s jakými podklady',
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
    'odectova-firma-neposila-data' => ['Odečtová firma neposílá data o spotřebě: jak si je vyžádat a co dělat dál',
        'Za měsíční informaci o spotřebě tepla a teplé vody odpovídá vlastníkům společenství, ne odečtová firma. Co si od firmy vyžádat, v jaké podobě a do kdy, a jak postupovat, když data nepřicházejí.',
        '2026-12-20', [PRUVODCE_SRC['sluzby2027'], PRUVODCE_SRC['rozuctovani'], PRUVODCE_SRC['energie2027'], PRUVODCE_SRC['mmr']],
        [['Měsíční informace o spotřebě na webu domu', '/mesicni-informace-o-spotrebe']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 67/2013 Sb. (zákon o službách); u vyhlášky č. 269/2015 Sb. a zákona č. 406/2000 Sb. je předpis uveden výslovně.'],
    'vzor-oznameni-o-informaci-o-spotrebe' => ['Vzor oznámení vlastníkům: kde najdou měsíční informaci o spotřebě tepla a teplé vody',
        'Text ke zkopírování, kterým společenství vlastníkům oznámí, kde a kdy najdou měsíční informaci o spotřebě, a vzory pro souhlas s e-mailem a žádost o listinnou podobu. S vysvětlením, co musí oznámení splnit.',
        '2026-12-20', [PRUVODCE_SRC['sluzby2027'], PRUVODCE_SRC['mmr']],
        [['Měsíční informace o spotřebě na webu domu', '/mesicni-informace-o-spotrebe'], ['Komunikace s vlastníky', '/funkce/komunikace']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 67/2013 Sb. (zákon o službách).'],
    'dalkove-odecty-kontrola-a-pokuty' => ['Dálkové odečty a měsíční informace o spotřebě: kdo kontroluje a co hrozí',
        'Za chybějící dálkově odečitatelná měřidla po 1. 1. 2027 může Státní energetická inspekce uložit pokutu až 200 000 Kč. Za nedoručenou měsíční informaci hrozí jiná sankce – pokuta, kterou společenství platí vlastníkovi. Přehled podle znění zákonů od 1. 1. 2027.',
        '2026-12-20', [PRUVODCE_SRC['energie2027'], PRUVODCE_SRC['sluzby2027'], PRUVODCE_SRC['mmr']],
        [['Měsíční informace o spotřebě na webu domu', '/mesicni-informace-o-spotrebe'], ['Technická správa domu', '/funkce/technicka-sprava']],
        'Paragrafy označené „zákona o hospodaření energií“ jsou ze zákona č. 406/2000 Sb., paragrafy označené „zákona o službách“ ze zákona č. 67/2013 Sb.'],
    'vyuctovani-sluzeb' => ['Vyúčtování služeb: lhůty, námitky, přeplatky a konec nájmu',
        'Do kdy musí společenství doručit vyúčtování služeb, jak dlouho má vlastník na nahlédnutí do podkladů a na námitky, kdy se platí přeplatky a nedoplatky a jaká pokuta hrozí za prodlení.',
        '2026-12-12', [PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['rozuctovani'], PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 67/2013 Sb. (zákon o službách); § 1181 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'prispevky-na-spravu-domu' => ['Příspěvky na správu domu a pozemku: jak se určují a kdo o nich rozhoduje',
        'Kdy se příspěvky počítají podle podílu na společných částech, které náklady se rozvrhnou na každou jednotku stejně a o čem rozhoduje shromáždění.',
        '2026-12-12', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni'], PRUVODCE_SRC['ns2959'], PRUVODCE_SRC['novela163']],
        [['Finance domu', '/funkce/finance']]],
    'dluhy-pri-prodeji-bytu' => ['Dluhy při prodeji bytu: potvrzení o dluzích a přechod dluhů na kupujícího',
        'Které dluhy vůči společenství přecházejí při převodu jednotky na nabyvatele, proč je důležité potvrzení o dluzích a co má výbor udělat, když o ně vlastník požádá.',
        '2026-12-12', [PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance'], ['Lidé a jednotky', '/funkce/lide-a-jednotky']]],
    'odmeny-vyboru-a-jmhz' => ['Odměny členů výboru a jednotné měsíční hlášení zaměstnavatele',
        'Kdo rozhoduje o odměnách výboru, proč je společenství vyplácející odměny zaměstnavatelem a co a do kdy každý měsíc hlásí České správě sociálního zabezpečení.',
        '2026-12-22', [PRUVODCE_SRC['jmhz'], PRUVODCE_SRC['cssz'], PRUVODCE_SRC['sdeleni186'], PRUVODCE_SRC['sdeleni184'], PRUVODCE_SRC['dane2027'], PRUVODCE_SRC['jmhz2027'], PRUVODCE_SRC['dane'], PRUVODCE_SRC['oz']],
        [['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 323/2025 Sb., o jednotném měsíčním hlášení zaměstnavatele; § 1180 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'predani-agendy-novemu-vyboru' => ['Předání agendy novému výboru: co plyne ze zákona a co je dobré předat',
        'Jak končí funkce člena výboru, co zákon říká o jeho povinnostech a o zápisu změny do rejstříku a jaké podklady doporučujeme novému výboru předat.',
        '2026-12-12', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['rejstriky'], PRUVODCE_SRC['narizeni']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky'], ['Technická správa domu', '/funkce/technicka-sprava']]],
    'zapis-zmen-do-rejstriku' => ['Zápis změn SVJ do rejstříku: jak podat návrh a co patří do sbírky listin',
        'Co se o společenství zapisuje do veřejného rejstříku, do kdy a jak podat návrh při změně výboru, co patří do sbírky listin a jak je to se změnou stanov.',
        '2026-12-12', [PRUVODCE_SRC['rejstriky'], PRUVODCE_SRC['oz'], PRUVODCE_SRC['ucetnictvi']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 304/2013 Sb., o veřejných rejstřících; § 1200, § 1204 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'kontrola-systemu-vytapeni' => ['Kontrola systému vytápění nad 70 kW: koho se týká a jak často',
        'Kdy musí společenství zajistit kontrolu systému vytápění, jak se počítá výkon 70 kW, jak často se kontrola opakuje, kdo ji smí provést a kdy povinnost neplatí.',
        '2026-12-12', [PRUVODCE_SRC['energie'], PRUVODCE_SRC['energie2027'], PRUVODCE_SRC['vytapeni']],
        [['Technická správa domu', '/funkce/technicka-sprava']],
        'Paragrafy označené slovem „zákona“ jsou ze zákona č. 406/2000 Sb., o hospodaření energií, paragrafy označené slovem „vyhlášky“ z vyhlášky č. 38/2022 Sb.'],
    'povinne-revize-a-kontroly' => ['Povinné revize a kontroly v bytovém domě: co, jak často a kdo je smí provést',
        'Přehled pravidelných revizí a kontrol společných zařízení domu – výtah, plyn, elektroinstalace a hromosvod, komíny, požární ochrana a vytápění – s lhůtami, které jsou přímo v předpisech.',
        '2026-12-13', [PRUVODCE_SRC['narizeni'], PRUVODCE_SRC['oz'], PRUVODCE_SRC['vtz'], PRUVODCE_SRC['nvzdvih'], PRUVODCE_SRC['nvplyn'], PRUVODCE_SRC['nvelektro'],
            PRUVODCE_SRC['pozar'], PRUVODCE_SRC['kominy'], PRUVODCE_SRC['pozarvyhl'], PRUVODCE_SRC['energie'], PRUVODCE_SRC['vytapeni']],
        [['Technická správa domu', '/funkce/technicka-sprava']],
        'U každého paragrafu je uvedeno, ze kterého předpisu je; u výčtů platí předpis jmenovaný v prvním bodě nebo v úvodu oddílu.'],
    'pojisteni-bytoveho-domu' => ['Pojištění bytového domu a bytu: co pojišťuje SVJ a co vlastník',
        'Co o pojištění domu říkají předpisy, co společenství obvykle pojišťuje, kdo o smlouvě rozhoduje, proč hlídat pojistnou částku a lhůtu pro výpověď a jak postupovat při škodě.',
        '2026-12-13', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni']],
        [['Technická správa domu', '/funkce/technicka-sprava']]],
    'ucetni-zaverka-a-sbirka-listin' => ['Účetní závěrka společenství vlastníků a její uložení do sbírky listin',
        'Kdo účetní závěrku společenství schvaluje, proč a do kdy se ukládá do sbírky listin veřejného rejstříku, jak ji rejstříkovému soudu podat a co hrozí, když tam chybí.',
        '2026-12-13', [PRUVODCE_SRC['ucetnictvi2'], PRUVODCE_SRC['vyhl504'], PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni'], PRUVODCE_SRC['rejstriky'], PRUVODCE_SRC['nvrejstriky'], PRUVODCE_SRC['orjustice']],
        [['Finance domu', '/funkce/finance']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 563/1991 Sb., o účetnictví; § 1179, § 1207 a § 1208 jsou z občanského zákoníku (zákon č. 89/2012 Sb.).'],
    'osobni-udaje-v-svj' => ['Osobní údaje ve společenství vlastníků: seznam členů, nástěnka a kamery',
        'Které údaje o vlastnících společenství zpracovává a proč, co je v seznamu vlastníků, co smí sdělit ostatním vlastníkům, co nepatří na nástěnku a stručně o kamerách.',
        '2026-12-13', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['narizeni'], PRUVODCE_SRC['gdpr'], PRUVODCE_SRC['uoousvj'], PRUVODCE_SRC['uooudluhy'], PRUVODCE_SRC['uooukamery'], PRUVODCE_SRC['ucetnictvi2']],
        [['Lidé a jednotky', '/funkce/lide-a-jednotky']],
        'Paragrafy bez dalšího označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.), články z nařízení (EU) 2016/679 (GDPR).'],
    'namitky-ve-stavebnim-rizeni' => ['Námitky ve stavebním řízení: kdy společenství zastupuje vlastníky a do kdy podat námitky',
        'Kdy je společenství vlastníků účastníkem stavebního řízení za vlastníky jednotek, kdy dává souhlas se stavbou na domě, jak dlouhá je lhůta pro námitky a co v námitce musí být.',
        '2026-12-19', [PRUVODCE_SRC['stavebni']],
        [['Rozhodování a shromáždění', '/funkce/rozhodovani']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 283/2021 Sb., stavební zákon.'],
    'zmena-stanov-svj' => ['Změna stanov společenství vlastníků: kdo rozhoduje, jaká většina, forma a sbírka listin',
        'O změně stanov rozhoduje shromáždění, notářský zápis zákon nevyžaduje a úplné znění stanov se po každé změně zakládá do sbírky listin. Přehled většin, formy a toho, kdy je potřeba také návrh na zápis do rejstříku.',
        '2026-12-19', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['rejstriky'], ['Zákon č. 358/1992 Sb., notářský řád (§ 80a)', 'https://www.zakonyprolidi.cz/cs/1992-358'], PRUVODCE_SRC['ns2959']],
        [['Shromáždění a rozhodování na webu domu', '/funkce/rozhodovani']],
        'Paragrafy bez označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.); u zákona o veřejných rejstřících a notářského řádu je předpis uveden výslovně.'],
    'oznamovaci-povinnosti-vlastnika' => ['Co musí vlastník oznámit společenství: nový vlastník, nájemce, počet osob a adresa',
        'Jaké údaje musí vlastník jednotky společenství nahlásit a v jaké lhůtě, proč na počtu osob záleží při vyúčtování služeb, co hrozí, když změnu neohlásí, a jak vést seznam vlastníků a uživatelů bytů.',
        '2026-12-19', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['sluzby'], PRUVODCE_SRC['narizeni']],
        [['Lidé a jednotky na webu domu', '/funkce/lide-a-jednotky']],
        'Paragrafy bez dalšího označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.); paragrafy označené „zákona o službách“ jsou ze zákona č. 67/2013 Sb., § 8 je z nařízení vlády č. 366/2013 Sb.'],
    'vybor-a-kontrolni-komise' => ['Výbor, předseda a kontrolní komise společenství vlastníků: kdo je volí, na jak dlouho a za co odpovídají',
        'Kdo volí výbor nebo předsedu společenství, kdo může být zvolen, kde hledat délku funkčního období, jak členové výboru odpovídají za péči řádného hospodáře a kdy musí mít společenství kontrolní komisi.',
        '2026-12-19', [PRUVODCE_SRC['oz'], PRUVODCE_SRC['rejstriky']],
        [['Lidé a jednotky na webu domu', '/funkce/lide-a-jednotky']],
        'Paragrafy bez dalšího označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.); § 11 a § 25 jsou ze zákona č. 304/2013 Sb., o veřejných rejstřících.'],
    // Honební společenstva (PRUVODCE_OBOR)
    'svolani-valne-hromady' => ['Jak svolat valnou hromadu honebního společenstva',
        'Kdo valnou hromadu svolává, co musí být v pozvánce, co mít 15 dní předem k nahlédnutí, kdy se může usnášet a co patří do zápisu.',
        '2026-12-27', [PRUVODCE_SRC['myslivost']], [['Web pro honební společenstvo', '/honebni-spolecenstva']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 449/2001 Sb., o myslivosti.'],
    'hlasy-podle-hektaru' => ['Hlasy podle hektarů: kolik jich má člen honebního společenstva a kolik stačí',
        'Jak z výměry spočítat hlasy člena, kdy stačí většina přítomných hlasů a kdy jsou potřeba tři čtvrtiny. S příkladem a přehledem rozhodnutí.',
        '2026-12-27', [PRUVODCE_SRC['myslivost']], [['Web pro honební společenstvo', '/honebni-spolecenstva']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 449/2001 Sb., o myslivosti.'],
    'rozhodnuti-mimo-valnou-hromadu' => ['Rozhodnutí honebního společenstva mimo valnou hromadu: mlčení je souhlas',
        'Jak rozhodnout písemně bez setkání členů, co jim poslat, jak započítat ty, kdo neodpověděli, a jak oznámit výsledek.',
        '2026-12-27', [PRUVODCE_SRC['myslivost']], [['Web pro honební společenstvo', '/honebni-spolecenstva']],
        'Paragrafy bez dalšího označení jsou ze zákona č. 449/2001 Sb., o myslivosti.'],
];

/** Fotky k článkům průvodce (assets/pruvodce/{slug}.jpg) s popisem pro čtečky obrazovky. */
const PRUVODCE_FOTO = [
    'evidence-trzeb-eet-svj' => 'Sloupky mincí a pera na vytištěném výkazu',
    'zmena-webu-svj' => 'Otevřený notebook na dřevěném pracovním stole',
    'vyber-dodavatele-na-opravu' => 'Lešení podél fasády opravovaného domu',
    'plan-oprav-a-fond-oprav' => 'Staré střešní tašky porostlé lišejníkem',
    'havarie-v-dome' => 'Voda stříká z prasklého spoje potrubí',
    'zmena-spravcovske-firmy' => 'Ruka předává svazek klíčů do druhé ruky',
    'rekonstrukce-bytu' => 'Dřevěné štafle a zakrytá podlaha v malovaném pokoji',
    'nikdo-nechce-do-vyboru' => 'Prázdné dřevěné židle v jednacím sále',
    'usnasenischopnost-a-nahradni-shromazdeni' => 'Dokumenty s tabulkou na kulatém stolku',
    'hlasovani-per-rollam' => 'Ruka vhazuje hlasovací lístek do urny',
    'svolani-shromazdeni' => 'Ruka vkládá papír do obálky, jako při rozesílání pozvánky',
    'online-a-hybridni-shromazdeni' => 'Žena sleduje videohovor na notebooku u stolu',
    'informace-o-spotrebe-tepla-a-vody' => 'Měřidla na potrubí v technické místnosti',
    'odectova-firma-neposila-data' => 'Vodoměr s odečtem stavu v metrech krychlových',
    'vzor-oznameni-o-informaci-o-spotrebe' => 'Dopisy, obálky a razítko na psacím stole',
    'dalkove-odecty-kontrola-a-pokuty' => 'Řady serverových racků v datovém centru',
    'vyuctovani-sluzeb' => 'Kalkulačka a pero na tabulce s čísly',
    'prispevky-na-spravu-domu' => 'Mince ve skleněné nádobě',
    'rok-vyboru' => 'Otevřený měsíční plánovací kalendář na stole',
    'vlastnik-neplati-prispevky' => 'Neuhrazené účty s razítkem po splatnosti na dřevěném stole',
    'reklamace-vyuctovani-sluzeb' => 'Kalkulačka a lupa na formulářích na dřevěném stole',
    'kratkodobe-pronajmy-v-dome' => 'Bílý cestovní kufr stojí u dveří',
    'dluhy-pri-prodeji-bytu' => 'Dřevěný model domu, klíče a smlouva na stole',
    'odmeny-vyboru-a-jmhz' => 'Bankovka vyčnívající z červené obálky',
    'predani-agendy-novemu-vyboru' => 'Ruce předávají dokumenty přes stůl',
    'zapis-zmen-do-rejstriku' => 'Razítko a vosk na papíře',
    'kontrola-systemu-vytapeni' => 'Technik kontroluje kotel v dílně',
    'povinne-revize-a-kontroly' => 'Elektrikář kontroluje rozvaděč ve zdi domu',
    'pojisteni-bytoveho-domu' => 'Žena drží složku s pojistnou smlouvou a klíče',
    'ucetni-zaverka-a-sbirka-listin' => 'Kalkulačka a graf na finanční zprávě',
    'osobni-udaje-v-svj' => 'Černobílý záběr bezpečnostní kamery na budově',
    'namitky-ve-stavebnim-rizeni' => 'Zedník staví zeď na stavbě',
    'zmena-stanov-svj' => 'Ruka podepisuje dokument perem',
    'oznamovaci-povinnosti-vlastnika' => 'Pár sedí mezi krabicemi při stěhování',
    'svolani-valne-hromady' => 'Daněk skvrnitý na kraji lesa',
    'hlasy-podle-hektaru' => 'Louka na okraji lesa v ranním slunci',
    'rozhodnuti-mimo-valnou-hromadu' => 'Žlutá poštovní schránka s nápisem Pošta',
    'vybor-a-kontrolni-komise' => 'Zápisník, pera a hrnek na psacím stole',
];

/** Fotka článku průvodce, nebo null, když ji článek nemá. */
function pruvodce_foto(string $slug): ?array
{
    if (!isset(PRUVODCE_FOTO[$slug])) return null;
    return ['src' => 'pruvodce/' . $slug . '.jpg', 'alt' => PRUVODCE_FOTO[$slug]];
}

/** Hlavní články: v seznamu průvodce přes celou šířku stránky, proložené mezi ostatními (rozhodnutí provozovatele 25. 12. 2026). */
const PRUVODCE_HLAVNI = ['zmena-webu-svj', 'informace-o-spotrebe-tepla-a-vody', 'evidence-trzeb-eet-svj', 'vyuctovani-sluzeb', 'usnasenischopnost-a-nahradni-shromazdeni'];

/**
 * Články pro jiný obor než SVJ: slug => klíč z OBORY. Co tu není, je pro výbory SVJ. Seznam /pruvodce ukazuje jen články pro SVJ,
 * články oboru jsou na stránce oboru; adresa článku je vždy /pruvodce/{slug} (rozhodnutí provozovatele 27. 12. 2026: obory nemíchat).
 */
const PRUVODCE_OBOR = ['svolani-valne-hromady' => 'honebni', 'hlasy-podle-hektaru' => 'honebni', 'rozhodnuti-mimo-valnou-hromadu' => 'honebni'];

/** Obor článku: klíč z OBORY, nebo '' (SVJ). */
function pruvodce_obor(string $slug): string
{
    return PRUVODCE_OBOR[$slug] ?? '';
}

/** Rozcestník, na který článek patří: [adresa, název]. */
function pruvodce_seznam(string $obor): array
{
    return $obor === '' ? ['/pruvodce', 'Průvodce pro výbory SVJ'] : [OBORY[$obor]['path'], OBORY[$obor]['nav']];
}

/** Články jednoho oboru ('' = SVJ) v pořadí pro seznam: hlavní článek a za ním šest ostatních (dvě celé řady po třech, na tabletu tři po dvou); zbytek na konec. */
function pruvodce_poradi(string $obor = '', array $mapa = PRUVODCE_OBOR): array
{
    $clanky = array_values(array_filter(array_keys(PRUVODCE), fn($s) => ($mapa[$s] ?? '') === $obor));
    if ($obor !== '') return $clanky;
    $ostatni = array_values(array_diff($clanky, PRUVODCE_HLAVNI));
    $out = [];
    foreach (PRUVODCE_HLAVNI as $hlavni) {
        array_push($out, $hlavni, ...array_splice($ostatni, 0, 6));
    }
    return array_merge($out, $ostatni);
}
