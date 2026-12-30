<?php
declare(strict_types=1);

/*
 * Obsah stránky pro účetní (app/ext/ucetnidotaz_lib.php). Čte ho účetní, ne programátor. Vše je na smyšleném domě.
 *
 * Část: ['id', 'title', 'text' => odstavce, 'items' => [klíč bodu => bod]]. Bod: 'title', 'text' => odstavce, 'entries' => [[příklad, MD, D, Kč]],
 * 'table' => [hlavička, řádky…], 'disputed' => jiná možnost (jen u bodů, kde se zdroje liší), 'law' => předpis, 'question' => otázka, když nestačí „Souhlasí?“.
 * Klíč bodu se nesmí měnit, jsou pod ním uložené odpovědi. Součty příkladu za rok hlídá UcetniDotazTest.
 *
 * Předpisy čtené 30. 12. 2026: zákon č. 563/1991 Sb. a 89/2012 Sb. a 67/2013 Sb. ve znění od 1. 1. 2026, č. 586/1992 Sb. od 1. 8. 2026, vyhláška č. 504/2002 Sb. od 1. 1. 2024,
 * nařízení vlády č. 366/2013 Sb. Účtování, které předpisy neurčují, vychází z článků o účetnictví SVJ (dauc.cz č. 3997, 4046, 4287, 4383, 9663; roky 2017 až 2021).
 */
return [
    ['id' => 'dum', 'title' => 'Dům, na kterém to ukazujeme', 'text' => [
        'Smyšlené SVJ Zahradní 12 má 10 stejných bytů a účtuje v kalendářním roce 2026. Každý byt platí 3 000 Kč měsíčně: 1 800 Kč zálohy na služby (teplo, voda, úklid, elektřina společných prostor), 1 000 Kč na opravy domu a 200 Kč na vlastní správu (účetní, banka, pojištění).',
        'Čísla účtů jsou náš návrh. Vyhláška určuje jen dvoumístné účtové skupiny, každý dům si čísla v programu může změnit.'], 'items' => [
        'rozsah' => ['title' => 'Rozsah účetnictví', 'text' => ['Běžné SVJ účtuje podvojně, ve zjednodušeném rozsahu. Deník a hlavní kniha mohou být spojené a účtový rozvrh může mít jen skupiny. Jednoduché účetnictví SVJ vést nesmí.'],
            'law' => 'Zákon o účetnictví č. 563/1991 Sb.: § 1f, § 9 odst. 4 písm. i), § 13a. Vyhláška č. 504/2002 Sb.: § 2 odst. 1 písm. g).', 'question' => 'Vedete SVJ takto?'],
        'ucty' => ['title' => 'Čísla účtů', 'text' => ['Tyto účty používáme v celém podkladu.'], 'table' => [['Účet', 'K čemu ho používáme'],
            ['221', 'Bankovní účet'], ['261', 'Peníze na cestě mezi účty domu'], ['311', 'Pohledávky za vlastníky'], ['314', 'Zálohy zaplacené dodavatelům'], ['315', 'Náklady na služby, které se rozúčtují vlastníkům'],
            ['321', 'Dluhy dodavatelům'], ['324.1', 'Zálohy vlastníků na služby'], ['324.2', 'Zálohy vlastníků na vlastní správu'], ['331, 336, 341', 'Odměny, pojistné z nich, daně'], ['379', 'Peníze, které dům jen vybírá pro vlastníky'],
            ['389', 'Dohadné účty pasivní'], ['502, 511, 518, 521, 549', 'Energie, opravy, služby, odměny, ostatní náklady'], ['644, 649', 'Úroky, ostatní výnosy'], ['951', 'Dlouhodobý úvěr'], ['955', 'Dlouhodobé zálohy vlastníků na opravy'],
            ['931, 932', 'Výsledek hospodaření, nerozdělený výsledek z minulých let'], ['961, 962, 963', 'Počáteční a konečný účet rozvažný, účet výsledku hospodaření']],
            'law' => 'Vyhláška č. 504/2002 Sb., příloha č. 3 (účtové skupiny).', 'question' => 'Hodí se tato čísla jako výchozí?'],
    ]],
    ['id' => 'dnes', 'title' => 'Jak účtuje deník už dnes', 'text' => [
        'Dnešní deník bere platby z banky a přijaté faktury. Druh platby navrhne web, potvrdí ho výbor. Předpisy záloh, počáteční stavy, odměny ani opravné zápisy v něm zatím nejsou.'], 'items' => [
        'faktura' => ['title' => 'Přijatá faktura a její úhrada', 'text' => ['Faktura se zaúčtuje do nákladů podle druhu, úhrada z banky ji vyrovná. Úklid, revize a správa jdou na 518, opravy na 511, energie na 502, pojištění a ostatní na 549.'],
            'entries' => [['Faktura za úklid', '518', '321', 3000], ['Úhrada z banky', '321', '221', 3000]], 'law' => 'Vyhláška č. 504/2002 Sb., § 26 odst. 1.'],
        'datum' => ['title' => 'Den, ke kterému se faktura účtuje', 'text' => ['Web dnes použije datum vystavení faktury, protože datum plnění nemá vždy. Faktura za prosinec vystavená v lednu tak padne do nového roku, dokud ji nezachytí dohad na konci roku.'],
            'law' => 'Zákon č. 563/1991 Sb., § 3 odst. 1 (náklad patří do období, se kterým souvisí).', 'question' => 'Stačí datum vystavení, když se konec roku ošetří dohadem?'],
        'bez-faktury' => ['title' => 'Výdaj bez faktury', 'text' => ['Platbu, ke které faktura není, zaúčtuje web rovnou do nákladů. Typicky bankovní poplatek.'], 'entries' => [['Poplatek za vedení účtu', '549', '221', 150]]],
        'vlastnik' => ['title' => 'Platba od vlastníka', 'text' => ['Celá platba snižuje pohledávku za vlastníkem. Na služby, opravy a správu ji nedělíme, rozdělení je už v předpisu.'], 'entries' => [['Měsíční platba za byt', '221', '311', 3000]]],
        'urok' => ['title' => 'Úrok od banky', 'text' => ['Banka připíše úrok už po zdanění. Web dnes účtuje jen připsanou částku. Druhá možnost je zaúčtovat hrubý úrok a daň zvlášť.'], 'entries' => [['Připsaný úrok', '221', '644', 1000]],
            'disputed' => 'hrubý úrok 221 a 591 proti 644, daň tedy bude vidět v nákladech.', 'law' => 'Zákon č. 586/1992 Sb., § 36 odst. 5 (zvláštní sazba 21 % z úroků SVJ).', 'question' => 'Stačí účtovat čistý úrok?'],
        'najem' => ['title' => 'Nájem za společné části', 'text' => ['Nájem za reklamu na fasádě nebo za anténu patří vlastníkům, ne společenství. Web ho proto neúčtuje do výnosů, ale jako peníze vybrané pro vlastníky.'], 'entries' => [['Přijatý nájem za anténu', '221', '379', 5000]],
            'law' => 'Nařízení vlády č. 366/2013 Sb., § 16 odst. 2 písm. a).'],
        'odmeny' => ['title' => 'Odměny výboru a mzdy', 'text' => ['Web mzdy nepočítá. Z banky zachytí jen výplatu a odvody, předpis mzdy musí doplnit mzdová účetní. Navrhujeme, aby ho šlo jednou měsíčně zapsat jako jeden souhrnný zápis.'],
            'entries' => [['Předpis odměny (doplní účetní)', '521', '331', 2000], ['Daň sražená z odměny', '331', '341', 300], ['Výplata z banky', '331', '221', 1700], ['Odvod daně z banky', '341', '221', 300]], 'question' => 'Stačí souhrnný zápis za měsíc? Které řádky v něm mají být?'],
        'uver' => ['title' => 'Úvěr na opravu domu', 'text' => ['Přijatý úvěr i jeho splátky jdou na 951. Web z platby sám nepozná, kolik ve splátce dělá úrok, proto ho dnes neodděluje. Úrok by měl jít do nákladů podle splátkového kalendáře.'],
            'entries' => [['Splátka jistiny', '951', '221', 9000], ['Úrok ve splátce', '544', '221', 1000]], 'question' => 'Souhlasí rozdělení splátky na 951 a 544?'],
    ]],
    ['id' => 'predpisy', 'title' => 'Předpisy záloh a příspěvků', 'text' => ['Tohle v deníku zatím chybí a chceme to doplnit jako první. Bez předpisů web neví, kolik má dům od vlastníků dostat.'], 'items' => [
        'predpis-kdy' => ['title' => 'Kdy předpis účtovat', 'text' => ['Jednou měsíčně k prvnímu dni, jedním zápisem za celý dům pro každou složku. Rozpis po bytech bude v příloze zápisu.'], 'question' => 'Stačí souhrnný měsíční zápis s rozpisem po bytech?'],
        'predpis-sluzby' => ['title' => 'Zálohy na služby', 'text' => ['Peníze nejsou výnosem domu. Do vyúčtování je dům vlastníkům dluží.'], 'entries' => [['Předpis za měsíc, 10 bytů po 1 800 Kč', '311', '324.1', 18000]],
            'law' => 'Zákon č. 89/2012 Sb., § 1181. Vyhláška č. 504/2002 Sb., § 21 odst. 3 (krátkodobé přijaté zálohy).'],
        'predpis-opravy' => ['title' => 'Příspěvek na opravy, lidově fond oprav', 'text' => ['Bereme ho jako dlouhodobou zálohu: šetří se na roky dopředu a nevyčerpaný zbytek zůstává domu. Fondem ve smyslu vyhlášky není, protože se netvoří ze zisku.'],
            'entries' => [['Předpis za měsíc, 10 bytů po 1 000 Kč', '311', '955', 10000]], 'disputed' => 'účet 951, krátkodobá záloha 324, nebo rovnou fond 911, když to tak určují stanovy.',
            'law' => 'Zákon č. 89/2012 Sb., § 1180 odst. 1. Vyhláška č. 504/2002 Sb., § 20 odst. 4 (dlouhodobé zálohy) a § 18 odst. 2 (fondy).'],
        'predpis-sprava' => ['title' => 'Příspěvek na vlastní správu', 'text' => ['Platí ho všechny byty stejně. Bereme ho jako krátkodobou zálohu, která se během roku spotřebuje.'], 'entries' => [['Předpis za měsíc, 10 bytů po 200 Kč', '311', '324.2', 2000]],
            'disputed' => 'nejde o zálohu, předpis je rovnou výnos: 311 / 649, nebo 311 / 602.', 'law' => 'Zákon č. 89/2012 Sb., § 1180 odst. 2. Nařízení vlády č. 366/2013 Sb., § 17.'],
        'mimoradny' => ['title' => 'Mimořádný příspěvek', 'text' => ['Shromáždění schválí jednorázovou platbu na opravu střechy. Účtujeme ji stejně jako příspěvek na opravy.'], 'entries' => [['Mimořádný příspěvek, 10 bytů po 5 000 Kč', '311', '955', 50000]],
            'disputed' => 'pohledávka 378 a protiúčet podle účelu: výnos, nebo fond 911.'],
    ]],
    ['id' => 'sluzby', 'title' => 'Náklady na služby', 'text' => ['Služby dům jen nakupuje pro vlastníky a na konci roku je rozúčtuje. Tady navrhujeme změnu proti dnešnímu deníku.'], 'items' => [
        'sluzby-315' => ['title' => 'Služby mimo náklady domu', 'text' => ['Dnes jdou faktury za energie a úklid do nákladů, na 502 a 518. Navrhujeme je účtovat jako pohledávku za vlastníky na 315. Ve výkazu zisku a ztráty pak nebudou a výsledek hospodaření nezkreslí.'],
            'entries' => [['Faktura za úklid', '315', '321', 3000], ['Faktura za elektřinu společných prostor', '315', '321', 1500]], 'disputed' => 'služby zůstanou v nákladech (502, 518) a při vyúčtování se proti nim zaúčtuje výnos 324 / 649.', 'question' => 'Máme služby přesunout na 315?'],
        'sluzby-zalohy' => ['title' => 'Zálohy zaplacené dodavatelům', 'text' => ['Zálohovou fakturu na teplo neúčtujeme, zachytíme až platbu. Celoroční faktura přijde po konci roku.'], 'entries' => [['Zaplacená záloha teplárně', '314', '221', 12000]]],
        'sluzby-hranice' => ['title' => 'Co do služeb patří a co ne', 'text' => ['Za služby bereme teplo, teplou a studenou vodu, odpad, úklid, výtah a elektřinu společných prostor. Pojištění, účetní, revize a opravy bereme jako správu domu, ty se nevyúčtují.',
            'Náklady na samotné vyhotovení vyúčtování do služeb nepatří.'], 'law' => 'Zákon č. 67/2013 Sb., § 7 odst. 4. Nařízení vlády č. 366/2013 Sb., § 17.', 'question' => 'Souhlasí rozdělení? Kam dáváte provoz výtahu a jeho servis?'],
    ]],
    ['id' => 'opravy', 'title' => 'Opravy a vlastní správa', 'text' => ['U správy domu jsou náklady skutečně náklady společenství. Zároveň se spotřebují zálohy, které na ně vlastníci platí, takže se výsledek hospodaření nezmění.'], 'items' => [
        'oprava' => ['title' => 'Oprava z peněz našetřených na opravy', 'text' => ['Faktura jde do nákladů a ve stejné výši se zúčtují dlouhodobé zálohy do výnosů.'], 'entries' => [['Faktura za opravu střechy', '511', '321', 90000], ['Zúčtování našetřených záloh', '955', '649', 90000]],
            'disputed' => 'bez nákladů a výnosů, jen v rozvaze: faktura 315 / 321 a zúčtování 955 / 315.', 'law' => 'Vyhláška č. 504/2002 Sb., § 26 odst. 1 písm. c) a § 27 odst. 3 písm. f).'],
        'cerpani-kdy' => ['title' => 'Kdy zálohy na opravy zúčtovat', 'text' => ['Hned s fakturou, aby výkazy seděly i během roku. Druhá možnost je jednou za rok k 31. 12.'], 'question' => 'Souhlasíte se zúčtováním hned s fakturou?'],
        'sprava' => ['title' => 'Vlastní správa', 'text' => ['Účetní, banka a pojištění jdou do nákladů. K 31. 12. se ve stejné výši zúčtují zálohy na správu. Co zbylo, zůstane jako záloha do dalšího roku, pokud shromáždění nerozhodne jinak.'],
            'entries' => [['Faktura za účetní', '518', '321', 14000], ['Pojištění domu', '549', '321', 6000], ['Poplatky banky za rok', '549', '221', 2000], ['Zúčtování záloh na správu', '324.2', '649', 22000]],
            'law' => 'Zákon č. 89/2012 Sb., § 1208 písm. c) (shromáždění rozhoduje o nevyčerpaných příspěvcích).'],
        'zhodnoceni' => ['title' => 'Technické zhodnocení domu', 'text' => ['Nový výtah nebo zateplení. Společné části patří vlastníkům, ne společenství, proto je nedáváme do majetku ani neodepisujeme. Účtujeme je přes pohledávku za vlastníky a zálohy na opravy.'],
            'entries' => [['Faktura za nový výtah', '315', '321', 1200000], ['Zúčtování našetřených záloh', '955', '315', 1200000]], 'disputed' => 'stejně jako opravu, tedy 511 / 321 a 955 / 649.', 'question' => 'Souhlasí? Podle čeho poznáte opravu od zhodnocení?'],
        'uver-zdroj' => ['title' => 'Oprava zaplacená z úvěru', 'text' => ['Když peníze z příspěvků nestačí a dům si půjčí, bude na účtu 955 po zúčtování opravy minus. Vlastníci ho splácejí z budoucích příspěvků. Navrhujeme zúčtovat jen to, co na 955 je, a zbytek vést na 315 jako dluh vlastníků.'],
            'entries' => [['Faktura za zateplení', '315', '321', 2000000], ['Zúčtování všeho, co je našetřeno', '955', '315', 500000]], 'question' => 'Souhlasí, že zbylých 1 500 000 Kč zůstane na 315 a ubývá s dalšími příspěvky?'],
    ]],
    ['id' => 'vyuctovani', 'title' => 'Roční vyúčtování služeb', 'text' => ['Vyúčtování web umí spočítat už dnes, do deníku ho ale nepřenáší. Za rok 2026 ho dům doručí nejpozději do konce dubna 2027 a přeplatky a nedoplatky se vyrovnají do 4 měsíců od doručení.'], 'items' => [
        'vyuct-faktura' => ['title' => 'Celoroční faktura za teplo', 'text' => ['Přijde v únoru 2027 na 150 000 Kč. Náklad už je v roce 2026 jako dohad, teď se jen vyrovná se zaplacenými zálohami.'],
            'entries' => [['Faktura vyrovná dohad', '389', '321', 150000], ['Započtení zaplacených záloh', '321', '314', 140000], ['Doplatek teplárně', '321', '221', 10000]]],
        'vyuct-preplatek' => ['title' => 'Byt s přeplatkem', 'text' => ['Na zálohách má předepsáno 21 600 Kč, jeho podíl na nákladech je 20 400 Kč. Vrátíme mu 1 200 Kč.'],
            'entries' => [['Zúčtování záloh s náklady', '324.1', '315', 20400], ['Přeplatek', '324.1', '311', 1200], ['Vrácení z banky', '311', '221', 1200]], 'disputed' => 'přeplatek na samostatný účet, například 325 nebo 379, aby se nemíchal s měsíčními platbami.',
            'law' => 'Zákon č. 67/2013 Sb., § 7 odst. 1 a 3.'],
        'vyuct-nedoplatek' => ['title' => 'Byt s nedoplatkem', 'text' => ['Na zálohách má předepsáno 21 600 Kč, jeho podíl je 22 400 Kč. Doplatí 800 Kč.'], 'entries' => [['Zúčtování záloh s náklady', '324.1', '315', 21600], ['Nedoplatek', '311', '315', 800], ['Vlastník doplatí', '221', '311', 800]]],
        'vyuct-dluznik' => ['title' => 'Vlastník, který zálohy nezaplatil', 'text' => ['Vyúčtování počítáme se zálohami předepsanými, dluh na zálohách zůstává zvlášť na 311. Některé domy počítají jen se zálohami skutečně zaplacenými.'], 'question' => 'Máme v účetnictví vycházet z předepsaných záloh?'],
        'vyuct-rok' => ['title' => 'Do kterého roku vyúčtování patří', 'text' => ['Zúčtování zapíšeme ke dni, kdy je vyúčtování hotové, tedy do roku 2027. V závěrce za rok 2026 zůstanou zálohy na 324.1 a náklady na 315 vedle sebe.'], 'question' => 'Souhlasí, nebo má být zúčtování ještě v roce 2026?'],
    ]],
    ['id' => 'pocatek', 'title' => 'Počáteční stavy', 'text' => ['Dům začne web používat uprostřed svého života. Účetnictví proto musí na něco navázat.'], 'items' => [
        'pocatecni' => ['title' => 'Odkud vezmeme stavy', 'text' => ['Účetní nebo výbor jednou opíše konečné zůstatky účtů z poslední závěrky. Web hlídá, že se strany rovnají a že bankovní účet sedí s výpisem k 31. 12. Další roky už stavy převede sám.'],
            'entries' => [['Peníze v bance', '221', '961', 500000], ['Našetřené zálohy na opravy', '961', '955', 480000], ['Nezaplacená faktura z prosince', '961', '321', 20000]], 'law' => 'Zákon č. 563/1991 Sb., § 17 odst. 1.'],
        'pocatecni-byty' => ['title' => 'Dluhy jednotlivých bytů', 'text' => ['K účtu 311 potřebujeme i rozpis po bytech, aby web poznal, kdo dluží z minula. Součet musí dát zůstatek účtu.'], 'question' => 'Umíte takový rozpis z Vašeho programu vyvézt?'],
        'zacatek-roku' => ['title' => 'Kdy začít', 'text' => ['Doporučíme domům začít vždy k 1. lednu. Uprostřed roku to nepovolíme, protože by se část zápisů dělala dvakrát.'], 'question' => 'Souhlasíte se začátkem jen k 1. lednu?'],
    ]],
    ['id' => 'konec-roku', 'title' => 'Uzávěrka roku', 'text' => ['Web výbor povede krok za krokem. Dokud něco nesedí, rok neuzavře.'], 'items' => [
        'dohady' => ['title' => 'Nevyfakturované služby', 'text' => ['Za rok 2026 ještě nepřišla faktura za teplo. Web navrhne dohad podle loňské spotřeby nebo zaplacených záloh a účetní částku upraví.'], 'entries' => [['Dohad na teplo a vodu', '315', '389', 150000]],
            'law' => 'Zákon č. 563/1991 Sb., § 3 odst. 1. Vyhláška č. 504/2002 Sb., § 24 odst. 9.'],
        'rozliseni' => ['title' => 'Pojištění a jiné platby přes konec roku', 'text' => ['Stejné platby, které se každý rok opakují, časově nerozlišujeme, když jejich výše není významná. Větší jednorázové platby ano, přes 381.'], 'question' => 'Souhlasí? Od jaké částky rozlišujete Vy?'],
        'inventarizace' => ['title' => 'Inventarizace', 'text' => ['Web připraví soupis: stav účtů podle výpisů, neuhrazené faktury, dluhy bytů, zálohy a úvěr. Rozdíl proti účetnictví ukáže. Soupis podepíše výbor.'],
            'law' => 'Zákon č. 563/1991 Sb., § 6 odst. 3, § 29 a § 30.', 'question' => 'Stačí takový soupis? Co v něm chybí?'],
        'uzavreni' => ['title' => 'Uzavření účtů', 'text' => ['Náklady a výnosy převedeme na účet výsledku hospodaření, zůstatky ostatních účtů na konečný účet rozvažný. Od 1. ledna se stavy otevřou znovu.'],
            'entries' => [['Náklady roku', '963', '5xx', 112000], ['Výnosy roku', '6xx', '963', 113000], ['Zisk', '963', '962', 1000]], 'law' => 'Zákon č. 563/1991 Sb., § 17 odst. 2.'],
        'vysledek' => ['title' => 'Výsledek hospodaření', 'text' => ['Náklady na správu a opravy se vyrovnají zúčtovanými zálohami. Zisk nebo ztráta tak vznikne jen z věcí, na které se nevybírá, obvykle z úroků. V našem příkladu vyjde zisk 1 000 Kč.',
            'Po schválení na shromáždění ho převedeme tam, kam shromáždění určí. Bez rozhodnutí zůstane na 932.'], 'entries' => [['Převod zisku po schválení', '931', '932', 1000]], 'disputed' => 'převod do fondu 911 místo 932.', 'law' => 'Zákon č. 89/2012 Sb., § 1208 písm. c).'],
    ]],
    ['id' => 'zaverka', 'title' => 'Závěrka na příkladu', 'text' => ['Celý rok 2026 smyšleného domu v souhrnných zápisech a výkazy, které z něj vyjdou. Web závěrku jen navrhne, zkontroluje a podepíše ji člověk.'], 'items' => [
        'cely-rok' => ['title' => 'Všechny zápisy roku', 'text' => ['Jeden byt nezaplatil poslední měsíc, proto vlastníci zaplatili o 3 000 Kč méně, než měli.'], 'entries' => [
            ['Počáteční stav banky', '221', '961', 500000], ['Počáteční stav záloh na opravy', '961', '955', 480000], ['Počáteční dluh dodavateli', '961', '321', 20000],
            ['Předpis záloh na služby', '311', '324.1', 216000], ['Předpis příspěvků na opravy', '311', '955', 120000], ['Předpis příspěvků na správu', '311', '324.2', 24000],
            ['Platby vlastníků', '221', '311', 357000], ['Zálohy teplárně', '314', '221', 140000], ['Faktury za úklid a elektřinu', '315', '321', 54000], ['Faktura za opravu střechy', '511', '321', 90000],
            ['Zúčtování záloh na opravy', '955', '649', 90000], ['Faktury za účetní', '518', '321', 14000], ['Pojištění domu', '549', '321', 6000], ['Úhrady dodavatelům', '321', '221', 184000],
            ['Poplatky banky', '549', '221', 2000], ['Zúčtování záloh na správu', '324.2', '649', 22000], ['Úrok z banky', '221', '644', 1000], ['Dohad na teplo a vodu', '315', '389', 150000]]],
        'rozvaha' => ['title' => 'Rozvaha k 31. 12. 2026', 'text' => ['Ve skutečném výkazu ve zkráceném rozsahu budou jen souhrnné řádky. Tady je ukázaná po účtech, aby šla zkontrolovat.'], 'table' => [['Účet', 'Aktiva (Kč)', 'Pasiva (Kč)'],
            ['221 Bankovní účet', 532000, ''], ['311 Dluhy vlastníků', 3000, ''], ['314 Zálohy dodavatelům', 140000, ''], ['315 Služby k rozúčtování', 204000, ''],
            ['324.1 Zálohy na služby', '', 216000], ['324.2 Zálohy na správu', '', 2000], ['389 Dohad na teplo a vodu', '', 150000], ['955 Zálohy na opravy', '', 510000], ['Výsledek hospodaření', '', 1000], ['Celkem', 879000, 879000]],
            'law' => 'Zákon č. 563/1991 Sb., § 18 odst. 1. Vyhláška č. 504/2002 Sb., § 3a odst. 1 a příloha č. 1.'],
        'vysledovka' => ['title' => 'Výkaz zisku a ztráty za rok 2026', 'text' => ['Vše je v hlavní činnosti. Hospodářskou činnost běžné SVJ nemá.'], 'table' => [['Účet', 'Náklady (Kč)', 'Výnosy (Kč)'],
            ['511 Opravy', 90000, ''], ['518 Služby', 14000, ''], ['549 Ostatní náklady', 8000, ''], ['644 Úroky', '', 1000], ['649 Zúčtované zálohy', '', 112000], ['Celkem', 112000, 113000]], 'law' => 'Vyhláška č. 504/2002 Sb., § 3a odst. 2 a příloha č. 2.'],
        'priloha' => ['title' => 'Příloha', 'text' => ['Web předvyplní údaje o domě, použité účetní metody, stav záloh na opravy a na co se použily, úvěry a zástavy, počet zaměstnanců a odměny výboru, dotace a návrh, jak naložit s výsledkem.',
            'Jména dlužníků v příloze nebudou, protože závěrka je veřejná.'], 'law' => 'Vyhláška č. 504/2002 Sb., § 29 a § 30 (zkrácený rozsah pro mikro účetní jednotku § 3a odst. 3 a § 30 odst. 7).', 'question' => 'Je to dost? Co v příloze u SVJ nesmí chybět?'],
        'schvaleni' => ['title' => 'Podpis, schválení a sbírka listin', 'text' => ['Závěrku podepíše předseda, schválí ji shromáždění a výbor ji uloží do sbírky listin. Web připraví PDF a připomene lhůtu, sám nic neodešle.'],
            'law' => 'Zákon č. 563/1991 Sb., § 18 a § 21a. Zákon č. 89/2012 Sb., § 1208 písm. c).'],
        'dan' => ['title' => 'Daň z příjmů', 'text' => ['Příspěvky vlastníků, úhrady za služby, dotace a pojistné plnění domu nejsou předmětem daně a úrok z účtu zdaní banka. SVJ, které jiné příjmy nemá, přiznání nepodává. Web upozorní, když najde jiný příjem.'],
            'law' => 'Zákon č. 586/1992 Sb., § 18 odst. 2 písm. f), § 36 odst. 5, § 38mb.'],
    ]],
    ['id' => 'predani', 'title' => 'Předání Vám', 'text' => ['Web nemá účetní nahradit, má jí ušetřit přepisování.'], 'items' => [
        'format' => ['title' => 'Tvar dat', 'text' => ['Dnes jde deník stáhnout jako tabulka CSV: číslo zápisu, datum, doklad, text, Má dáti, Dal, částka, bankovní účet, druh a kdo platbu zařadil.'], 'question' => 'Umí to Váš program načíst? Napište prosím, který používáte.'],
        'analytika' => ['title' => 'Podrobnější účty', 'text' => ['Zálohy i náklady na služby můžeme dělit podle druhu, například 324.11 teplo a 324.12 voda, a pohledávky podle bytů.'], 'question' => 'Chcete podrobnější účty?'],
        'kontrola' => ['title' => 'Zámek a opravy', 'text' => ['Potvrzený měsíc se zamkne. Oprava pak nepřepíše starý zápis, ale přidá nový opravný s datem a jménem toho, kdo ho udělal.'], 'law' => 'Zákon č. 563/1991 Sb., § 17 odst. 7.', 'question' => 'Vyhovuje Vám měsíční zámek?'],
    ]],
];
