<?php
declare(strict_types=1);

/*
 * Kompas – banka tréninkových úloh k přijímačkám (vlastní úlohy ve stylu jednotné přijímací zkoušky, ne zadání CERMAT).
 * Každá úloha: id (stálé – odpovědi se k němu ukládají), s = předmět (M / CJ), t = téma, q = zadání, a = čtyři možnosti,
 * c = index správné, h = nápověda, e = vysvětlení. Otevřená úloha (dítě výsledek napíše) má místo možností
 * o = ['accept' => [zápisy], 'numeric' => bool, 'unit' => jednotka u políčka], a = [], c = -1; nepovinně f = obrázek SVG. Úlohy s id „g-…“ vznikají výpočtem (kompas_generated()).
 * Test KompasUlohyTest hlídá tvar i to, že u počítaných úloh správná odpověď opravdu vychází.
 */

/** Ručně psané úlohy. */
function kompas_handmade(): array
{
    $Q = [];
    $add = function (string $id, string $s, string $t, string $q, array $a, int $c, string $h, string $e) use (&$Q): void {
        $Q[$id] = ['id' => $id, 's' => $s, 't' => $t, 'q' => $q, 'a' => $a, 'c' => $c, 'h' => $h, 'e' => $e];
    };
    // ---------- Matematika ----------
    $add('m-01', 'M', 'Čtení zadání', 'Mikina stojí 800 Kč. Zlevnila o 25 %. O kolik korun je levnější?', ['600 Kč', '200 Kč', '25 Kč', '100 Kč'], 1, 'Hledáš rozdíl, ne novou cenu.', '25 % je čtvrtina: 800 : 4 = 200 Kč.');
    $add('m-02', 'M', 'Čtení zadání', 'Petr má 36 kuliček. Jana má o třetinu méně. Kolik má Jana?', ['12', '24', '48', '33'], 1, 'Nejdřív vypočítej třetinu, potom ji odečti.', 'Třetina z 36 je 12, 36 − 12 = 24.');
    $add('m-03', 'M', 'Zlomky', 'Kolik je 3/4 z 60?', ['15', '45', '80', '40'], 1, 'Rozděl 60 na čtyři stejné části.', '60 : 4 = 15, 15 · 3 = 45.');
    $add('m-04', 'M', 'Rovnice', 'Vyřeš rovnici 3x + 7 = 25.', ['6', '8', '10', '18'], 0, 'Odečti 7 od obou stran.', '3x = 18, x = 6.');
    $add('m-05', 'M', 'Geometrie', 'Obdélník je 8 cm dlouhý a 5 cm široký. Jaký má obvod?', ['40 cm', '13 cm', '26 cm', '80 cm'], 2, 'Obvod je součet délek všech čtyř stran.', '2 · (8 + 5) = 26 cm.');
    $add('m-06', 'M', 'Jednotky', 'Kolik minut je 1,75 hodiny?', ['75', '105', '175', '90'], 1, 'Jedna hodina má 60 minut.', '1,75 · 60 = 105 minut.');
    $add('m-07', 'M', 'Procenta', 'Cena 500 Kč se zvýšila o 20 %. Jaká je nová cena?', ['100 Kč', '400 Kč', '520 Kč', '600 Kč'], 3, 'Tentokrát hledáš celou novou cenu.', '20 % z 500 je 100, 500 + 100 = 600 Kč.');
    $add('m-08', 'M', 'Poměr', 'Poměr červených a modrých míčků je 2 : 3. Celkem jich je 25. Kolik je modrých?', ['10', '15', '20', '5'], 1, 'Celkem je pět dílů.', '25 : 5 = 5, modrých je 3 · 5 = 15.');
    $add('m-09', 'M', 'Geometrie', 'Trojúhelník má dva vnitřní úhly 45° a 65°. Jak velký je třetí?', ['70°', '110°', '90°', '80°'], 0, 'Součet vnitřních úhlů trojúhelníku je 180°.', '180 − 45 − 65 = 70°.');
    $add('m-10', 'M', 'Zlomky', 'Vypočítej 2/3 + 1/6.', ['3/9', '1/2', '5/6', '3/6'], 2, 'Použij společného jmenovatele 6.', '4/6 + 1/6 = 5/6.');
    $add('m-11', 'M', 'Zlomky', 'Vypočítej 3/4 − 1/2.', ['1/4', '2/2', '1/2', '2/4'], 0, 'Převeď 1/2 na čtvrtiny.', '3/4 − 2/4 = 1/4.');
    $add('m-12', 'M', 'Zlomky', 'Který zlomek je největší?', ['1/2', '2/5', '3/8', '5/9'], 3, 'Porovnej každý zlomek s jednou polovinou.', '5/9 je víc než polovina, 1/2 je přesně polovina, zbylé dva jsou menší.');
    $add('m-13', 'M', 'Zlomky', 'Vypočítej 2/3 · 3/5.', ['5/8', '2/5', '6/8', '1/5'], 1, 'Násob čitatele čitatelem a jmenovatele jmenovatelem, pak zkrať.', '6/15 = 2/5.');
    $add('m-14', 'M', 'Rovnice', 'Vyřeš rovnici 5x − 4 = 2x + 11.', ['3', '5', '7', '15'], 1, 'Převeď neznámé na jednu stranu a čísla na druhou.', '3x = 15, x = 5.');
    $add('m-15', 'M', 'Rovnice', 'Vyřeš rovnici 2 · (x + 3) = 20.', ['7', '8,5', '10', '13'], 0, 'Nejdřív obě strany vyděl dvěma.', 'x + 3 = 10, x = 7.');
    $add('m-16', 'M', 'Výrazy', 'Zjednoduš výraz 3a + 5 − a + 2.', ['2a + 7', '4a + 7', '2a + 3', '9a'], 0, 'Sečti zvlášť členy s a a zvlášť čísla.', '3a − a = 2a, 5 + 2 = 7.');
    $add('m-17', 'M', 'Výrazy', 'Jakou hodnotu má výraz 2x² − 3 pro x = 4?', ['13', '29', '61', '5'], 1, 'Nejdřív umocni, potom násob.', '4² = 16, 2 · 16 = 32, 32 − 3 = 29.');
    $add('m-18', 'M', 'Geometrie', 'Čtverec má obvod 36 cm. Jaký má obsah?', ['81 cm²', '36 cm²', '144 cm²', '18 cm²'], 0, 'Z obvodu spočítej délku strany.', 'Strana je 36 : 4 = 9 cm, obsah 9 · 9 = 81 cm².');
    $add('m-19', 'M', 'Geometrie', 'Pravoúhlý trojúhelník má odvěsny 6 cm a 8 cm. Jak dlouhá je přepona?', ['14 cm', '10 cm', '48 cm', '100 cm'], 1, 'Použij Pythagorovu větu.', '6² + 8² = 36 + 64 = 100, odmocnina ze 100 je 10 cm.');
    $add('m-20', 'M', 'Geometrie', 'Krychle má hranu 3 cm. Jaký má objem?', ['9 cm³', '18 cm³', '27 cm³', '54 cm³'], 2, 'Objem krychle je hrana krát hrana krát hrana.', '3 · 3 · 3 = 27 cm³.');
    $add('m-21', 'M', 'Geometrie', 'Trojúhelník má stranu 10 cm a k ní příslušnou výšku 6 cm. Jaký má obsah?', ['60 cm²', '30 cm²', '16 cm²', '32 cm²'], 1, 'Obsah trojúhelníku je polovina součinu strany a výšky.', '10 · 6 : 2 = 30 cm².');
    $add('m-22', 'M', 'Jednotky', 'Kolik metrů je 3,2 km?', ['32 m', '320 m', '3 200 m', '32 000 m'], 2, 'Jeden kilometr má 1 000 metrů.', '3,2 · 1 000 = 3 200 m.');
    $add('m-23', 'M', 'Jednotky', 'Kolik litrů je 2 500 ml?', ['0,25 l', '2,5 l', '25 l', '250 l'], 1, 'Jeden litr má 1 000 mililitrů.', '2 500 : 1 000 = 2,5 l.');
    $add('m-24', 'M', 'Jednotky', 'Kolik cm² je 1 m²?', ['100 cm²', '1 000 cm²', '10 000 cm²', '1 000 000 cm²'], 2, 'Čtverec o straně 1 m má stranu 100 cm.', '100 · 100 = 10 000 cm².');
    $add('m-25', 'M', 'Poměr', 'Rozděl 120 Kč v poměru 1 : 3. Kolik korun je větší díl?', ['30 Kč', '40 Kč', '80 Kč', '90 Kč'], 3, 'Celkem jsou čtyři díly.', '120 : 4 = 30, větší díl je 3 · 30 = 90 Kč.');
    $add('m-26', 'M', 'Poměr', 'Na mapě s měřítkem 1 : 50 000 je vzdálenost 4 cm. Kolik je to ve skutečnosti?', ['200 m', '2 km', '20 km', '5 km'], 1, 'Jeden centimetr na mapě je 50 000 cm ve skutečnosti.', '4 · 50 000 = 200 000 cm = 2 km.');
    $add('m-27', 'M', 'Slovní úlohy', 'Auto jede stálou rychlostí 80 km/h. Jak daleko dojede za 2,5 hodiny?', ['160 km', '180 km', '200 km', '32 km'], 2, 'Dráha je rychlost krát čas.', '80 · 2,5 = 200 km.');
    $add('m-28', 'M', 'Slovní úlohy', 'Tři dělníci vykopou výkop za 12 hodin. Za jak dlouho by ho stejným tempem vykopalo šest dělníků?', ['24 hodin', '6 hodin', '4 hodiny', '9 hodin'], 1, 'Více dělníků znamená méně času – nepřímá úměrnost.', 'Dvakrát víc dělníků, poloviční čas: 6 hodin.');
    $add('m-29', 'M', 'Slovní úlohy', 'Lístek pro dospělého stojí 120 Kč, dětský je o čtvrtinu levnější. Kolik zaplatí dva dospělí a dvě děti?', ['420 Kč', '480 Kč', '360 Kč', '450 Kč'], 0, 'Nejdřív spočítej cenu dětského lístku.', 'Dětský stojí 90 Kč. 2 · 120 + 2 · 90 = 420 Kč.');
    $add('m-30', 'M', 'Čtení zadání', 'Ve třídě je 30 žáků, 40 % z nich jsou chlapci. Kolik je ve třídě dívek?', ['12', '18', '40', '60'], 1, 'Ptají se na dívky, ne na chlapce.', 'Chlapců je 12, dívek 30 − 12 = 18.');
    $add('m-31', 'M', 'Čísla', 'Vypočítej 12 − 3 · (2 + 1).', ['27', '3', '7', '9'], 1, 'Nejdřív závorka, potom násobení, nakonec odčítání.', '3 · 3 = 9, 12 − 9 = 3.');
    $add('m-32', 'M', 'Čísla', 'Vypočítej −7 + 12 − 9.', ['−4', '14', '4', '−28'], 0, 'Počítej zleva doprava.', '−7 + 12 = 5, 5 − 9 = −4.');
    $add('m-33', 'M', 'Čísla', 'Které z čísel je dělitelné třemi i čtyřmi?', ['18', '20', '36', '42'], 2, 'Číslo dělitelné třemi i čtyřmi je dělitelné dvanácti.', '36 = 12 · 3; ostatní čísla dvanácti dělitelná nejsou.');
    $add('m-34', 'M', 'Čísla', 'Zaokrouhli číslo 3,746 na desetiny.', ['3,7', '3,8', '3,75', '4'], 0, 'Rozhoduje číslice na místě setin.', 'Na místě setin je 4, proto se zaokrouhluje dolů: 3,7.');
    $add('m-35', 'M', 'Data a grafy', 'Honza dostal z pěti písemek známky 1, 2, 2, 3, 2. Jaký má průměr?', ['2', '2,5', '10', '1,8'], 0, 'Sečti známky a vyděl jejich počtem.', '1 + 2 + 2 + 3 + 2 = 10, 10 : 5 = 2.');
    $add('m-36', 'M', 'Data a grafy', 'V tabulce je: pondělí 12 návštěvníků, úterý 18, středa 15. O kolik procent bylo v úterý víc návštěvníků než v pondělí?', ['6 %', '33 %', '50 %', '150 %'], 2, 'Rozdíl porovnej s pondělkem.', 'Rozdíl je 6, 6 z 12 je polovina, tedy 50 %.');

    // ---------- Český jazyk ----------
    $add('c-01', 'CJ', 'Čtení zadání', 'Pokyn zní: Vyber tvrzení, které NEVYPLÝVÁ z textu. Co máš hledat?', ['Tvrzení potvrzené textem', 'Tvrzení, které text nepotvrzuje', 'Nejdelší větu', 'Hlavní postavu'], 1, 'Všimni si záporu NE.', 'Hledáš tvrzení, které v textu nemá oporu.');
    $add('c-02', 'CJ', 'Porozumění textu', 'Text: Eva chtěla jet na kole, ale kvůli dešti šla pěšky. Proč nejela na kole?', ['Kolo bylo rozbité', 'Pršelo', 'Neměla čas', 'Šla s kamarádkou'], 1, 'Hledej v textu spojení „kvůli“.', 'Text přímo uvádí déšť.');
    $add('c-03', 'CJ', 'Pravopis', 'Která věta je napsána správně?', ['Děti běželi domů.', 'Děti běžely domů.', 'Děti běžely domu.', 'Děti běžily domů.'], 1, 'Slovo děti se v množném čísle chová jako rod ženský.', 'Děti běžely – tvrdé y. Domů se píše s ů.');
    $add('c-04', 'CJ', 'Skladba', 'Ve větě „Malý pes hlasitě štěkal.“ urči podmět.', ['malý', 'hlasitě', 'pes', 'štěkal'], 2, 'Ptej se: kdo, co štěkal?', 'Podmět je pes.');
    $add('c-05', 'CJ', 'Slovní zásoba', 'Které slovo je synonymem slova odvážný?', ['opatrný', 'statečný', 'unavený', 'nejistý'], 1, 'Synonymum má stejný nebo podobný význam.', 'Odvážný = statečný.');
    $add('c-06', 'CJ', 'Porozumění textu', 'Text: Přestože byl vlak opožděný, Tomáš dorazil včas. Co z textu vyplývá?', ['Vlak jel přesně', 'Tomáš přišel pozdě', 'Tomáš dorazil včas', 'Tomáš nejel vlakem'], 2, 'Spojka „přestože“ vyjadřuje rozpor s očekáváním.', 'Text výslovně říká, že dorazil včas.');
    $add('c-07', 'CJ', 'Pravopis', 'Doplň: Chlapci se vrátil_ z výletu.', ['y', 'i', 'a', 'í'], 1, 'Chlapci jsou rodu mužského životného.', 'Chlapci se vrátili – měkké i.');
    $add('c-08', 'CJ', 'Skladba', 'Které souvětí obsahuje větu vedlejší?', ['Petr čte knihu.', 'Petr čte a Jana píše.', 'Petr ví, že přijdu.', 'Petr a Jana čtou.'], 2, 'Hledej větu, která závisí na jiné a je uvozena spojkou.', '„Že přijdu“ je věta vedlejší.');
    $add('c-09', 'CJ', 'Slovní zásoba', 'Které slovo je antonymem slova vzácný ve významu „neobvyklý“?', ['drahý', 'běžný', 'cenný', 'ojedinělý'], 1, 'Antonymum má opačný význam.', 'Opakem neobvyklého je běžný.');
    $add('c-10', 'CJ', 'Čtení zadání', 'Pokyn zní: Vypište z textu právě dvě přídavná jména. Co máš udělat?', ['Napsat všechna přídavná jména', 'Napsat dvě podstatná jména', 'Opsat přesně dvě přídavná jména z textu', 'Vymyslet dvě vlastní slova'], 2, '„Právě dvě“ znamená přesně dvě.', 'Vypsat znamená opsat slova z textu – a přesně dvě.');
    $add('c-11', 'CJ', 'Pravopis', 'Ve kterém slově se píše y/ý?', ['b_dlet', 'b_t (tlouct)', 'nab_dka', 'b_č'], 0, 'Vybav si vyjmenovaná slova po B.', 'Bydlet je slovo příbuzné s vyjmenovaným bydlit. Bít (tlouct), nabídka a bič se píšou s i.');
    $add('c-12', 'CJ', 'Pravopis', 'Která věta je napsána správně?', ['Sešli jsme se v pondělí s přáteli.', 'Sešly jsme se v pondělí s přátely.', 'Sešli jsme se v pondělý s přáteli.', 'Zešli jsme se v pondělí s přáteli.'], 0, 'Zkontroluj předponu, koncovku slovesa i podstatných jmen.', 'Sejít se (dohromady) – předpona s-, pondělí i přáteli s měkkým i.');
    $add('c-13', 'CJ', 'Pravopis', 'Doplň správně: Maminka koupila m_dlo a ml_nek na kávu.', ['mýdlo, mlýnek', 'mídlo, mlýnek', 'mýdlo, mlínek', 'mídlo, mlínek'], 0, 'Hledej vyjmenovaná slova po M a po L a slova s nimi příbuzná.', 'Mýdlo (mýt) je vyjmenované slovo a mlýnek je příbuzný s vyjmenovaným slovem mlýn.');
    $add('c-14', 'CJ', 'Pravopis', 'Ve které větě je správně napsána čárka?', ['Řekl že, přijde zítra.', 'Řekl, že přijde zítra.', 'Řekl že přijde, zítra.', 'Řekl, že přijde, zítra.'], 1, 'Čárka se píše před spojkou, která uvozuje větu vedlejší.', 'Vedlejší věta „že přijde zítra“ se odděluje čárkou před že.');
    $add('c-15', 'CJ', 'Pravopis', 'Které spojení je napsáno správně?', ['Mně se to líbí.', 'Mě se to líbí.', 'Mne se to líbí.', 'Mňe se to líbí.'], 0, 'Zkus si dosadit tvar zájmena ty: tobě (mně), nebo tebe (mě)?', '„Tobě se to líbí“ – 3. pád, tedy mně.');
    $add('c-16', 'CJ', 'Pravopis', 'Které slovo je napsáno správně?', ['vyjímka', 'výjimka', 'vyjimka', 'výjímka'], 1, 'Je příbuzné se slovem vyjmout – výjimečný.', 'Správně je výjimka.');
    $add('c-17', 'CJ', 'Tvarosloví', 'Jakým slovním druhem je slovo „rychle“ ve větě „Běžel rychle.“?', ['přídavné jméno', 'příslovce', 'sloveso', 'podstatné jméno'], 1, 'Ptej se: jak běžel?', 'Na otázku „jak?“ odpovídá příslovce.');
    $add('c-18', 'CJ', 'Tvarosloví', 'Ve kterém pádě je podstatné jméno ve spojení „bez kamaráda“?', ['1. pád', '2. pád', '4. pád', '7. pád'], 1, 'Předložka bez se pojí s jediným pádem: bez koho, čeho?', 'Bez koho, čeho – 2. pád.');
    $add('c-19', 'CJ', 'Tvarosloví', 'Která možnost obsahuje sloveso v podmiňovacím způsobu?', ['Přijdu zítra.', 'Přijď zítra!', 'Přišel bych zítra.', 'Přišel včera.'], 2, 'Podmiňovací způsob poznáš podle tvarů bych, bys, by…', '„Přišel bych“ je způsob podmiňovací.');
    $add('c-20', 'CJ', 'Tvarosloví', 'Kolik přídavných jmen je ve větě „Starý dům stál u široké řeky v tichém údolí.“?', ['jedno', 'dvě', 'tři', 'čtyři'], 2, 'Přídavná jména odpovídají na otázky jaký, který, čí.', 'Starý, široké, tichém – tři.');
    $add('c-21', 'CJ', 'Skladba', 'Ve větě „Babička upekla dětem koláč.“ je slovo „koláč“:', ['podmět', 'přísudek', 'předmět', 'příslovečné určení'], 2, 'Ptej se: koho, co upekla?', 'Koláč je předmět ve 4. pádě.');
    $add('c-22', 'CJ', 'Skladba', 'Kolik vět obsahuje souvětí „Když přišel domů, zjistil, že zapomněl klíče, a tak zazvonil.“?', ['dvě', 'tři', 'čtyři', 'pět'], 2, 'Spočítej slovesa v určitém tvaru.', 'Přišel, zjistil, zapomněl, zazvonil – čtyři věty.');
    $add('c-23', 'CJ', 'Skladba', 'Která věta je jednočlenná?', ['Venku prší.', 'Pes štěká.', 'Děti si hrají.', 'Slunce svítí.'], 0, 'Jednočlenná věta nemá podmět a ani ho mít nemůže.', 'U „prší“ se nelze zeptat, kdo nebo co prší.');
    $add('c-24', 'CJ', 'Skladba', 'Ve větě „Na louce kvetly modré zvonky.“ je základní skladební dvojicí:', ['na louce kvetly', 'modré zvonky', 'zvonky kvetly', 'kvetly modré'], 2, 'Základní skladební dvojici tvoří podmět a přísudek.', 'Kdo, co kvetlo? Zvonky kvetly.');
    $add('c-25', 'CJ', 'Slovní zásoba', 'Co znamená rčení „mít máslo na hlavě“?', ['mít štěstí', 'mít špatné svědomí', 'být zapomnětlivý', 'být bohatý'], 1, 'Jde o přenesený význam – týká se viny.', 'Kdo má máslo na hlavě, sám není bez viny.');
    $add('c-26', 'CJ', 'Slovní zásoba', 'Které slovo je nadřazené slovům jabloň, smrk, dub?', ['les', 'strom', 'rostlina', 'list'], 1, 'Hledej nejbližší společné pojmenování.', 'Jabloň, smrk i dub jsou stromy; rostlina je příliš obecné, les je něco jiného.');
    $add('c-27', 'CJ', 'Slovní zásoba', 'Ve kterém spojení je slovo „hlava“ použito v přeneseném významu?', ['bolí mě hlava', 'hlava rodiny', 'umýt si hlavu', 'kývat hlavou'], 1, 'V přeneseném významu nejde o část těla.', 'Hlava rodiny je člověk, který rodinu vede.');
    $add('c-28', 'CJ', 'Slovní zásoba', 'Která dvojice slov je tvořena slovy stejného kořene?', ['les – lesník', 'voda – řeka', 'pes – kočka', 'běh – chůze'], 0, 'Slova příbuzná mají společný kořen.', 'Les a lesník mají kořen -les-.');
    $add('c-29', 'CJ', 'Porozumění textu', 'Text: Knihovna bude v červenci otevřena jen v úterý a ve čtvrtek, v srpnu bude zavřená. Kdy si lze v létě půjčit knihu?', ['kdykoli v srpnu', 'v červenci v úterý nebo ve čtvrtek', 'v červenci každý den', 'v létě vůbec'], 1, 'Rozliš, co platí pro červenec a co pro srpen.', 'Otevřeno je jen v červenci, a to v úterý a ve čtvrtek.');
    $add('c-30', 'CJ', 'Porozumění textu', 'Text: Ačkoli Jana trénovala méně než ostatní, závod vyhrála. Které tvrzení z textu vyplývá?', ['Jana trénovala nejvíc.', 'Ostatní trénovali víc než Jana.', 'Jana závod nedokončila.', 'Ostatní netrénovali.'], 1, 'Spojka „ačkoli“ spojuje dvě skutečnosti, které jsou obě pravdivé.', 'Jana trénovala méně než ostatní – tedy ostatní trénovali víc.');
    $add('c-31', 'CJ', 'Porozumění textu', 'Text: Zvon odbil poledne a náměstí se rychle vyprázdnilo. Co je hlavní sdělení textu?', ['V poledne lidé z náměstí odešli.', 'Zvon byl rozbitý.', 'Na náměstí se konal trh.', 'Bylo ráno.'], 0, 'Drž se jen toho, co text říká.', 'Text říká, že po poledním zvonění se náměstí vyprázdnilo.');
    $add('c-32', 'CJ', 'Literatura a sloh', 'Který útvar je typický pro odborný styl?', ['pohádka', 'referát', 'osobní dopis', 'vtip'], 1, 'Odborný styl předává poznatky věcně a přesně.', 'Referát patří k útvarům odborného stylu.');
    $add('c-33', 'CJ', 'Literatura a sloh', 'Ve verších „Slunce se směje na louky“ je použita:', ['personifikace', 'přirovnání', 'rým', 'nadsázka'], 0, 'Neživé věci je přisouzena lidská vlastnost.', 'Smát se umí jen člověk – jde o personifikaci (zosobnění).');
    $add('c-34', 'CJ', 'Literatura a sloh', 'Které spojení je přirovnání?', ['zlaté ruce', 'chytrý jako liška', 'moře lidí', 'čas běží'], 1, 'Přirovnání obsahuje slovo jako.', '„Chytrý jako liška“ přirovnává pomocí slova jako.');
    $add('c-35', 'CJ', 'Čtení zadání', 'Úloha se ptá: Která z následujících možností NENÍ příslovcem? Kolik možností máš označit?', ['všechny, které příslovci jsou', 'právě jednu', 'dvě', 'žádnou'], 1, 'Slovo „která“ je v jednotném čísle.', 'Hledá se jedna možnost – ta, která příslovcem není.');
    $add('c-36', 'CJ', 'Tvarosloví', 'Který tvar je správný?', ['se dvěma kamarády', 'se dvěmi kamarády', 'se dvouma kamarády', 'se dvěma kamarádama'], 0, 'Číslovka dva má v 7. pádě jediný spisovný tvar.', 'Spisovně: se dvěma kamarády.');
    // Matematika jako u přijímaček: výsledek dítě napíše samo (otevřená úloha). Výběr zůstává jen tam, kde se z možností vybírá.
    foreach ($Q as $id => $q) {
        if ($q['s'] !== 'M' || in_array($id, ['m-12', 'm-33'], true)) {
            continue;
        }
        $right = $q['a'][$q['c']];
        if ($id === 'm-16') {
            $o = ['accept' => ['2a + 7', '7 + 2a'], 'numeric' => false, 'unit' => ''];
        } elseif (preg_match('~^(\d+/\d+|−?\d{1,3}(?: \d{3})*(?:,\d+)?)\s*(.*)$~u', $right, $m)) {
            $o = ['accept' => [$m[1]], 'numeric' => !str_contains($m[1], '/'), 'unit' => $m[2]];
        } else {
            continue;
        }
        $Q[$id] = ['a' => [], 'c' => -1, 'o' => $o] + $q;
    }
    return $Q;
}

/** Počítané úlohy – stejný tvar jako ručně psané, id „g-<druh>-<pořadí>“. */
function kompas_generated(): array
{
    $Q = [];
    $num = fn(float|int $v): string => str_replace('.', ',', rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));
    // Otevřená úloha: dítě výsledek napíše (stačí číselná rovnost, jednotka je u políčka).
    $make = function (string $id, string $t, string $q, float|int $right, string $unit, string $h, string $e) use (&$Q, $num): void {
        $Q[$id] = ['id' => $id, 's' => 'M', 't' => $t, 'q' => $q, 'a' => [], 'c' => -1, 'o' => ['accept' => [$num($right)], 'numeric' => true, 'unit' => $unit], 'h' => $h, 'e' => $e];
    };
    // Procenta: kolik je p % z n
    for ($i = 0; $i < 16; $i++) {
        $n = 120 + 20 * $i;
        $p = [10, 20, 25, 50][$i % 4];
        $v = $n * $p / 100;
        $make("g-proc-$i", 'Procenta', "Kolik je $p % z $n?", $v, '', 'Procenta převeď na zlomek nebo desetinné číslo.', "$n · $p : 100 = " . $num($v) . '.');
    }
    // Procenta: sleva – nová cena
    for ($i = 0; $i < 8; $i++) {
        $n = 400 + 200 * $i;
        $p = [10, 20, 25, 30][$i % 4];
        $s = $n * $p / 100;
        $make("g-sleva-$i", 'Procenta', "Zboží za $n Kč zlevnilo o $p %. Kolik stojí po slevě?", $n - $s, 'Kč', 'Nejdřív spočítej slevu v korunách, potom ji odečti.', "Sleva je " . $num($s) . " Kč, $n − " . $num($s) . ' = ' . $num($n - $s) . ' Kč.');
    }
    // Rovnice ax + b = c
    for ($i = 0; $i < 12; $i++) {
        $a = 2 + $i % 4;
        $x = 3 + $i;
        $b = 5 + 2 * ($i % 5);
        $c = $a * $x + $b;
        $make("g-rov-$i", 'Rovnice', "Vyřeš rovnici {$a}x + $b = $c.", $x, '', "Nejdřív odečti $b od obou stran, potom vyděl číslem u x.", "{$a}x = " . ($c - $b) . ", x = $x.");
    }
    // Zlomek z čísla
    foreach ([[2, 3], [3, 4], [2, 5], [3, 5], [5, 6], [3, 8], [5, 8], [4, 7], [2, 9], [7, 10]] as $i => [$u, $d]) {
        $n = $d * (4 + $i);
        $v = $n / $d * $u;
        $make("g-zlom-$i", 'Zlomky', "Kolik je $u/$d z $n?", $v, '', "Rozděl $n na $d stejných dílů a vezmi jich $u.", "$n : $d = " . ($n / $d) . ', ' . ($n / $d) . " · $u = $v.");
    }
    // Jednotky času
    foreach ([1.5, 2.25, 0.75, 2.5, 1.25, 3.5, 0.5, 2.75] as $i => $hrs) {
        $v = $hrs * 60;
        $make("g-cas-$i", 'Jednotky', 'Kolik minut je ' . $num($hrs) . ' hodiny?', $v, 'minut', 'Jedna hodina má 60 minut.', $num($hrs) . ' · 60 = ' . $num($v) . ' minut.');
    }
    // Poměr: rozdělení celku
    foreach ([[2, 3, 40], [1, 4, 60], [3, 5, 96], [2, 7, 108], [3, 4, 84], [1, 2, 45], [4, 5, 72], [2, 5, 63]] as $i => [$u, $w, $total]) {
        $part = $total / ($u + $w);
        $v = $part * $w;
        $make("g-pomer-$i", 'Poměr', "Rozděl $total v poměru $u : $w. Jak velká je druhá (větší) část?", $v, '', 'Sečti díly poměru a zjisti, kolik připadá na jeden díl.', "Celkem " . ($u + $w) . " dílů, jeden díl je $part, druhá část $w · $part = $v.");
    }
    // Obvod a obsah obdélníku
    for ($i = 0; $i < 10; $i++) {
        $a = 4 + $i;
        $b = 3 + ($i * 2) % 7;
        $b === $a and $b = $a - 2;   // ne čtverec
        $b > $a and [$a, $b] = [$b, $a];   // délka je delší strana
        if ($i % 2 === 0) {
            $make("g-obd-$i", 'Geometrie', "Obdélník je $a cm dlouhý a $b cm široký. Jaký má obvod?", 2 * ($a + $b), 'cm', 'Obvod je součet délek všech čtyř stran.', "2 · ($a + $b) = " . 2 * ($a + $b) . ' cm.');
        } else {
            $make("g-obd-$i", 'Geometrie', "Obdélník je $a cm dlouhý a $b cm široký. Jaký má obsah?", $a * $b, 'cm²', 'Obsah obdélníku je součin délek jeho stran.', "$a · $b = " . $a * $b . ' cm².');
        }
    }
    return $Q;
}

/** Celá banka: id → úloha. */
function kompas_questions(): array
{
    static $all = null;
    if ($all === null) {
        is_file(__DIR__ . '/kompas_ulohy_prij.php') and require_once __DIR__ . '/kompas_ulohy_prij.php';
        $all = kompas_handmade();
        foreach (function_exists('kompas_prijimacky') ? kompas_prijimacky() : [] as $q) {
            $all[$q['id']] = $q;
        }
        $all += kompas_generated();
    }
    return $all;
}
