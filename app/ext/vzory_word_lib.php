<?php
declare(strict_types=1);

/*
 * Vzory dokumentů ke stažení ve Wordu na webu služby (/vzory, rozhodnutí provozovatele 1. 1. 2027), bez registrace.
 * Jeden zdroj textu: náhled na stránce (vzor_word_html) i soubor .docx (vzor_word_docx). Soubory v assets/vzory/ vyrábí
 * tools/vzory/generovat.php; že odpovídají textu tady, hlídá VzoryWordTest. Vzory vyplňované v prohlížeči jsou dál
 * v administraci domu (vzory_lib.php).
 */

/** Kdy jsme paragrafy uvedené u vzorů ověřili ve znění předpisu (zakonyprolidi.cz). */
const VZORY_WORD_VERIFIED = '2027-01-01';

/**
 * slug => název (H1), titulek pro vyhledávače (popis je v PLATFORM_SEO_PAGES), úvod, soubor, obsah, na co dát pozor, zdroje (klíče PRUVODCE_SRC), článek, co udělá web.
 * Obsah: ['title', text], ['h', text], ['p', text], ['ol', [..]], ['ul', [..]], ['table', [hlavička => šířka %], [řádky] nebo počet prázdných řádků],
 * ['sign', [popisky]], ['break']. **Tučně**. Co má výbor doplnit, je v [hranatých závorkách].
 */
const VZORY_WORD = [
    'pozvanka-na-shromazdeni' => [
        'name' => 'Pozvánka na shromáždění vlastníků',
        'seo' => 'Pozvánka na shromáždění SVJ: vzor ve Wordu zdarma',
        'lead' => 'Pozvánka na schůzi SVJ s programem, podklady a zastoupením. Doplňte údaje v závorkách a můžete rozesílat.',
        'file' => 'pozvanka-na-shromazdeni-svj.docx',
        'blocks' => [
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['title', 'Pozvánka na shromáždění vlastníků jednotek'],
            ['p', 'Výbor společenství svolává shromáždění vlastníků jednotek, které se koná'],
            ['p', "**dne [datum] v [čas] hodin**\n**[místo konání]**"],
            ['h', 'Program'],
            ['ol', ['Zahájení a kontrola, zda se shromáždění může usnášet', 'Volba předsedajícího a zapisovatele', 'Schválení účetní závěrky za rok [rok]', '[další bod programu]', 'Různé a závěr']],
            ['h', 'Podklady'],
            ['p', 'Podklady k bodům programu najdete [v příloze této pozvánky / na webu domu / u člena výboru, kontakt].'],
            ['h', 'Nemůžete přijít?'],
            ['p', 'Můžete se nechat zastoupit na základě plné moci. Zástupce ji odevzdá při prezenci.'],
            ['p', 'V [místo] dne [datum]'],
            ['sign', ['za výbor společenství']],
        ],
        'tips' => [
            '**Kdy ji rozeslat.** Lhůtu a způsob svolání hledejte ve stanovách (§ 1200 odst. 2). Když lhůtu neurčují, použije se přiměřeně pravidlo pro spolky: nejméně 30 dnů předem (§ 249 odst. 1 a § 1221 odst. 1).',
            '**Co v ní musí být.** Místo, čas a program (§ 249 odst. 1).',
            '**Podklady.** Když je nepřiložíte, umožněte každému vlastníkovi se s nimi včas seznámit (§ 1207 odst. 2).',
            '**Body od vlastníků.** Když o to před rozesláním požádají vlastníci s více než čtvrtinou všech hlasů, nejméně dva, a připojí návrh usnesení nebo odůvodnění, musí výbor bod zařadit (§ 1207 odst. 3).',
        ],
        'src' => ['oz'], 'article' => 'svolani-shromazdeni',
        'web' => 'Doplní údaje domu, nabídne obvyklé body programu a pozvánku rozešle e-mailem. Uvidíte, kdo ji otevřel. Ve všech edicích.',
    ],
    'plna-moc-na-shromazdeni' => [
        'name' => 'Plná moc na shromáždění vlastníků',
        'seo' => 'Vzor plné moci na shromáždění SVJ ve Wordu',
        'lead' => 'Pro vlastníka, který nemůže přijít a pošle za sebe někoho jiného. Přiložte ji k pozvánce.',
        'file' => 'plna-moc-na-shromazdeni-svj.docx',
        'blocks' => [
            ['title', 'Plná moc'],
            ['p', "Já, **[jméno a příjmení vlastníka]**, datum narození [datum], bydliště [adresa],\nvlastník jednotky č. **[číslo]** ve společenství [název společenství],"],
            ['p', '**zmocňuji**'],
            ['p', '**[jméno a příjmení zástupce]**, datum narození [datum], bydliště [adresa],'],
            ['p', 'aby mě zastupoval(a) na shromáždění vlastníků jednotek dne **[datum]** a hlasoval(a) za mě o všech bodech programu.'],
            ['p', 'Plná moc platí i pro náhradní shromáždění se stejným programem: [ano / ne]'],
            ['p', 'Pokyny k hlasování (nepovinné): [například bod 3 pro, bod 5 proti]'],
            ['p', 'V [místo] dne [datum]'],
            ['sign', ['podpis vlastníka (zmocnitele)', 'plnou moc přijímám (zmocněnec)']],
        ],
        'tips' => [
            '**Stanovy mají přednost.** Podívejte se, zda neomezují, kdo smí zastupovat, a zda nechtějí ověřený podpis. Zákon ho pro běžné shromáždění nežádá.',
            '**Písemně.** Plnou moc na víc než jedno jednání musíte dát písemně (§ 441 odst. 2). Ústní se těžko prokazuje, proto doporučujeme papír vždy.',
            '**Spoluvlastníci a manželé** si určí společného zástupce (§ 1185 odst. 2).',
            '**Střet zájmů.** Zastupovat nemůže ten, jehož zájmy jsou v rozporu se zájmy vlastníka, ledaže o tom vlastník věděl nebo musel vědět (§ 437 odst. 1).',
        ],
        'src' => ['oz'], 'article' => 'plna-moc-na-shromazdeni',
        'web' => 'Vlastník si vytiskne předvyplněnou plnou moc a podepsanou ji nahraje. Ve všech edicích.',
    ],
    'prezencni-listina' => [
        'name' => 'Prezenční listina na shromáždění',
        'seo' => 'Prezenční listina na shromáždění SVJ: vzor ve Wordu',
        'lead' => 'Tabulka k podpisu s podíly a zastoupením. Dole sečtete, zda se shromáždění může usnášet.',
        'file' => 'prezencni-listina-svj.docx',
        'blocks' => [
            ['title', 'Prezenční listina'],
            ['p', "Shromáždění vlastníků jednotek [název společenství]\ndne [datum] v [čas] hodin, [místo konání]"],
            ['table', ['Jednotka' => 12, 'Vlastník' => 28, 'Podíl v %' => 12, 'Zastupuje (plná moc)' => 24, 'Podpis' => 24], 20],
            ['p', 'Přítomno a zastoupeno celkem: [součet podílů] % všech hlasů'],
            ['p', 'Shromáždění se může usnášet: [ano / ne]'],
            ['sign', ['prezenci zapsal(a)']],
        ],
        'tips' => [
            '**Počítají se podíly, ne lidé.** Vlastník má tolik hlasů, kolik odpovídá jeho podílu na společných částech (§ 1206 odst. 1). Podíly vyplňte předem podle prohlášení vlastníka.',
            '**Kdy se můžete usnášet.** Když mají přítomní a zastoupení většinu všech hlasů v domě (§ 1206 odst. 2).',
            '**Náhradní shromáždění**, pokud ho stanovy připouštějí, potřebuje alespoň 40 % všech hlasů (§ 1210).',
            '**Za byt s více vlastníky** hlasuje jejich společný zástupce (§ 1185 odst. 2).',
            '**Kam s ní.** Uložte ji k zápisu, uchovává se po celou dobu, kdy společenství existuje (§ 158a odst. 1).',
        ],
        'src' => ['oz'], 'article' => 'usnasenischopnost-a-nahradni-shromazdeni',
        'web' => 'Listinu vytisknete i se jmény a podíly a přítomné hlasy sečte web. Ve všech edicích.',
    ],
    'zapis-ze-shromazdeni' => [
        'name' => 'Zápis ze shromáždění vlastníků',
        'seo' => 'Vzor zápisu ze shromáždění SVJ ve Wordu',
        'lead' => 'Zápis ze schůze SVJ na jednu až dvě strany. Jsou v něm všechny údaje, které chce zákon.',
        'file' => 'zapis-ze-shromazdeni-svj.docx',
        'blocks' => [
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['title', 'Zápis ze shromáždění vlastníků jednotek'],
            ['p', '**Datum a místo:** [datum] v [čas] hodin, [místo konání]'],
            ['p', '**Svolal:** výbor společenství, pozvánkou [jak: e-mailem, do schránek] dne [datum]'],
            ['p', '**Zahájil(a):** [jméno a funkce]'],
            ['p', "**Zvoleni:** předsedající [jméno], zapisovatel [jméno], ověřovatel [jméno, chtějí-li ho stanovy]"],
            ['p', '**Přítomno a zastoupeno:** [součet] % všech hlasů, z toho [podíl] % na plnou moc. Shromáždění se může usnášet: [ano / ne]'],
            ['h', 'Program'],
            ['ol', ['[bod programu]', '[bod programu]', '[bod programu]']],
            ['h', 'Usnesení 1'],
            ['p', 'Shromáždění schvaluje [přesné znění usnesení].'],
            ['p', 'Pro [podíl] %, proti [podíl] %, zdrželi se [podíl] % všech hlasů. Usnesení [bylo / nebylo] přijato.'],
            ['h', 'Usnesení 2'],
            ['p', 'Shromáždění [přesné znění usnesení].'],
            ['p', 'Pro [podíl] %, proti [podíl] %, zdrželi se [podíl] % všech hlasů. Usnesení [bylo / nebylo] přijato.'],
            ['h', 'Námitky, o jejichž zapsání vlastník požádal'],
            ['p', '[žádné / znění námitky]'],
            ['p', 'Ukončeno v [čas] hodin. Zápis vyhotoven dne [datum].'],
            ['p', 'Přílohy: pozvánka, prezenční listina, plné moci, podklady k usnesením'],
            ['sign', ['předsedající', 'zapisovatel']],
        ],
        'tips' => [
            '**Do 30 dnů.** Zápis zajistí výbor nebo předseda do 30 dnů od ukončení shromáždění (§ 254 odst. 1 a § 1221 odst. 1).',
            '**Co musí být patrné:** kdo svolal a jak, kdy se konalo, kdo zahájil a předsedal, kdo byl zvolen, jaká usnesení byla přijata a kdy byl zápis vyhotoven (§ 254 odst. 2). Stanovy mohou chtít víc.',
            '**Hlasy pište v podílech,** ne v počtu rukou. K přijetí stačí většina hlasů přítomných, pokud zákon nebo stanovy nežádají víc (§ 1206 odst. 2).',
            '**Diskuzi nepřepisujte** a zápis nedávejte na veřejný web ani na nástěnku. Jsou v něm osobní údaje.',
        ],
        'src' => ['oz'], 'article' => 'zapis-ze-shromazdeni',
        'web' => 'Do zápisu převezme účast, program i výsledky hlasování. Průběh z Vašich poznámek navrhne AI, platí se z kreditu služeb. Ve všech edicích.',
    ],
    'hlasovaci-listek-per-rollam' => [
        'name' => 'Hlasování per rollam: návrh, lístek a výsledek',
        'seo' => 'Hlasování per rollam: vzor lístku ve Wordu',
        'lead' => 'Když vlastníci rozhodují písemně, bez schůze. První strana je návrh s lístkem, druhá oznámení výsledku.',
        'file' => 'hlasovani-per-rollam-svj.docx',
        'blocks' => [
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['title', 'Návrh rozhodnutí mimo zasedání (per rollam)'],
            ['p', '**Kdo rozhodnutí navrhuje:** výbor společenství'],
            ['p', '**Proč mimo zasedání:** [shromáždění svolané na den (datum) se nemohlo usnášet / připouští to článek (číslo) stanov]'],
            ['h', 'Návrh rozhodnutí'],
            ['p', '[celé přesné znění, o kterém se hlasuje]'],
            ['p', '**Podklady:** [v příloze / kde jsou uveřejněny]'],
            ['p', '**Vyjádřete se do:** [datum, nejméně 15 dnů]. Podepsaný lístek odevzdejte [kam].'],
            ['h', 'Hlasovací lístek'],
            ['p', 'Vlastník: [jméno a příjmení], jednotka č. [číslo]'],
            ['p', "☐ s návrhem souhlasím\n☐ s návrhem nesouhlasím"],
            ['p', 'Den, měsíc a rok podpisu: ………………………………'],
            ['sign', ['vlastnoruční podpis vlastníka']],
            ['break'],
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['title', 'Oznámení výsledku rozhodování mimo zasedání'],
            ['p', 'Vlastníci rozhodovali o návrhu ze dne [datum]. Vyjádřit se mohli do [datum].'],
            ['p', 'Pro návrh hlasovali vlastníci s [podíl] % všech hlasů, proti s [podíl] %. Nevyjádřili se vlastníci s [podíl] %.'],
            ['p', 'Rozhodnutí **[bylo / nebylo] přijato**.'],
            ['h', 'Znění přijatého rozhodnutí'],
            ['p', '[celé znění]'],
            ['p', 'V [místo] dne [datum]'],
            ['sign', ['za výbor společenství']],
        ],
        'tips' => [
            '**Kdy smíte.** Když se svolané shromáždění nemohlo usnášet, jinak jen připouštějí-li to stanovy (§ 1211 odst. 1).',
            '**Návrh a lístek nechte na jednom listu.** Hlas platí jen s datem a vlastnoručním podpisem na listině s plným zněním návrhu (§ 1212).',
            '**Lhůta** je 15 dnů, pokud stanovy neurčí delší (§ 1211 odst. 3).',
            '**Většina se počítá ze všech hlasů v domě.** Kdo lístek nevrátí, pro návrh nehlasoval (§ 1214).',
            '**Výsledek oznamte písemně všem** bez zbytečného odkladu, u přijatého rozhodnutí i s celým zněním (§ 1213).',
        ],
        'src' => ['oz'], 'article' => 'hlasovani-per-rollam',
        'web' => 'Vytiskne lístky pro všechny byty, pohlídá lhůtu a sečte hlasy podle podílů. Ve všech edicích.',
    ],
    'upominka-dluznikovi' => [
        'name' => 'Upomínka a výzva vlastníkovi, který dluží',
        'seo' => 'Upomínka dlužníkovi SVJ a předžalobní výzva: vzor',
        'lead' => 'První strana je zdvořilá upomínka, druhá výzva před podáním návrhu soudu.',
        'file' => 'upominka-dluznikovi-svj.docx',
        'blocks' => [
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['p', "[jméno a příjmení vlastníka]\n[adresa pro doručování]"],
            ['title', 'Upomínka: nedoplatek u jednotky č. [číslo]'],
            ['p', 'Dobrý den,'],
            ['p', 'u Vaší jednotky evidujeme nedoplatek na příspěvcích na správu domu a zálohách na služby **[částka] Kč** za období [od–do]. Nejstarší neuhrazená platba byla splatná [datum].'],
            ['p', 'Prosíme o úhradu do **[datum]** na účet [číslo účtu], variabilní symbol [symbol].'],
            ['p', 'Pokud jste už platili, pošlete nám prosím potvrzení o platbě. Nemůžete-li zaplatit celou částku najednou, ozvěte se, domluvíme se na splátkách: [kontakt].'],
            ['p', 'V [místo] dne [datum]'],
            ['sign', ['za výbor společenství']],
            ['break'],
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['p', "[jméno a příjmení vlastníka]\n[adresa pro doručování]"],
            ['p', 'Doporučeně'],
            ['title', 'Výzva k úhradě před podáním návrhu soudu'],
            ['p', 'Společenství eviduje u jednotky č. [číslo] dluh na příspěvcích na správu domu a zálohách na služby ve výši **[částka] Kč**. Přehled neuhrazených plateb se splatností je v příloze.'],
            ['p', 'Vyzýváme Vás k úhradě celé dlužné částky do **15 dnů** od doručení této výzvy na účet [číslo účtu], variabilní symbol [symbol].'],
            ['p', 'Pokud dluh v této lhůtě neuhradíte ani se s výborem nedohodnete na splátkách, podá společenství návrh na zahájení soudního řízení. Dluh se pak může zvýšit o úrok z prodlení a náklady řízení.'],
            ['p', 'Příloha: přehled neuhrazených plateb'],
            ['p', 'V [místo] dne [datum]'],
            ['sign', ['za výbor společenství']],
        ],
        'tips' => [
            '**Nejdřív ověřte platby.** Častou příčinou „dluhu“ je chybný variabilní symbol nebo stará výše trvalého příkazu.',
            '**Upomínku zákon nenařizuje,** výzvu před soudem ale nevynechte. Bez ní, odeslané nejméně 7 dnů před podáním návrhu, soud zpravidla nepřizná náhradu nákladů řízení (§ 142a občanského soudního řádu). Lhůta 15 dnů ve vzoru je naše doporučení.',
            '**Podací lístek si uschovejte.** Výzvu pošlete na adresu pro doručování, případně na poslední známou adresu.',
            '**Úrok z prodlení** je repo sazba České národní banky zvýšená o 8 procentních bodů (§ 1970 občanského zákoníku a § 2 nařízení vlády č. 351/2013 Sb.).',
            '**Dluh se promlčí za tři roky** od splatnosti každé platby (§ 629 odst. 1 občanského zákoníku). Upomínka to nezastaví.',
        ],
        'src' => ['oz', 'osr', 'uroky'], 'article' => 'vlastnik-neplati-prispevky',
        'web' => 'Upomínku pošle e-mailem a do výzvy doplní dluh, účet i lhůtu. V edici Premium.',
    ],
    'predavaci-protokol-vyboru' => [
        'name' => 'Předávací protokol mezi starým a novým výborem',
        'seo' => 'Předávací protokol výboru SVJ: vzor ve Wordu',
        'lead' => 'Seznam všeho, co má nový výbor dostat. U každé položky označíte, zda je předaná a kde leží.',
        'file' => 'predavaci-protokol-vyboru-svj.docx',
        'blocks' => [
            ['p', "[název společenství]\n[sídlo], IČO [IČO]"],
            ['title', 'Protokol o předání agendy výboru'],
            ['p', '**Předává:** [jméno a příjmení, dosavadní funkce]'],
            ['p', '**Přebírá:** [jméno a příjmení, nová funkce]'],
            ['p', '**Důvod a den změny:** [volba nového výboru na shromáždění dne (datum)]'],
            ['table', ['Co se předává' => 52, 'Předáno' => 14, 'Kde to je, poznámka' => 34], [
                ['Stanovy a prohlášení vlastníka', 'ano / ne', ''],
                ['Zápisy ze shromáždění s přílohami, hlasování per rollam', 'ano / ne', ''],
                ['Seznam vlastníků a kontakty', 'ano / ne', ''],
                ['Účetní doklady, závěrky a rozpočet', 'ano / ne', ''],
                ['Předpis příspěvků a záloh, vyúčtování služeb', 'ano / ne', ''],
                ['Přehled dlužníků a stav vymáhání', 'ano / ne', ''],
                ['Bankovní účty: kdo k nim má přístup', 'ano / ne', ''],
                ['Datová schránka: kdo k ní má přístup', 'ano / ne', ''],
                ['Smlouvy: správa, energie, služby, pojištění, úvěr, nájmy', 'ano / ne', ''],
                ['Technická dokumentace domu', 'ano / ne', ''],
                ['Zprávy z revizí a termíny příštích', 'ano / ne', ''],
                ['Klíče a razítka (počet)', 'ano / ne', ''],
                ['Přístupy k webu domu a dalším službám', 'ano / ne', ''],
                ['[další položka]', 'ano / ne', '']]],
            ['h', 'Rozdělaná práce'],
            ['p', '[běžící opravy, reklamace, pojistné události, soudní řízení, žádosti vlastníků a nejbližší termíny]'],
            ['h', 'Stav peněz ke dni předání'],
            ['p', 'Zůstatek na účtech: [částka] Kč ke dni [datum]. Hotovost v pokladně: [částka] Kč.'],
            ['p', 'V [místo] dne [datum]. Každá strana má jedno vyhotovení.'],
            ['sign', ['předávající', 'přebírající']],
        ],
        'tips' => [
            '**Protokol zákon nenařizuje,** je to naše doporučení. Oběma stranám doloží, co se předalo. Podívejte se, zda předání neupravují stanovy.',
            '**Co společenství mít musí:** zápisy s přílohami po celou dobu své existence (§ 158a občanského zákoníku), účetnictví, seznam členů a technickou dokumentaci (§ 8 nařízení vlády č. 366/2013 Sb.).',
            '**Hesla do protokolu nepište.** Předejte je zvlášť a nový výbor ať si je hned změní.',
            '**Změnu výboru zapište do rejstříku** bez zbytečného odkladu (§ 11 odst. 2 zákona č. 304/2013 Sb.).',
        ],
        'src' => ['oz', 'narizeni', 'rejstriky'], 'article' => 'predani-agendy-novemu-vyboru',
        'web' => 'Do protokolu doplní správce webu, vydané klíče, smlouvy a rozdělanou práci. Ve všech edicích.',
    ],
];

/** Osmý vzor nemá vlastní stránku: je v článku průvodce, aby tentýž text nebyl na webu dvakrát. */
const VZORY_WORD_SPOTREBA = ['name' => 'Oznámení o měsíční informaci o spotřebě', 'lead' => 'Kde vlastníci najdou svou spotřebu tepla a teplé vody. Ve stejném souboru je souhlas s e-mailem a žádost o papírovou podobu.',
    'file' => 'oznameni-o-informaci-o-spotrebe-svj.docx', 'path' => '/pruvodce/vzor-oznameni-o-informaci-o-spotrebe'];

/** Texty oznámení o spotřebě: id => [název, řádků v náhledu, text]. Bere je článek i soubor pro Word. */
function vzory_spotreba_texty(): array
{
    return require __DIR__ . '/vzory_spotreba_data.php';
}
/** Všechny soubory pro Word: název souboru => [název dokumentu, obsah]. */
function vzory_word_files(): array
{
    $out = [];
    foreach (VZORY_WORD as $v) {
        $out[$v['file']] = [$v['name'], $v['blocks']];
    }
    $blocks = [];
    foreach (array_values(vzory_spotreba_texty()) as $i => [, , $text]) {
        $parts = explode("\n\n", $text);
        $blocks = [...$blocks, ...($i > 0 ? [['break']] : []), ['title', array_shift($parts)]];
        foreach ($parts as $p) {
            $blocks[] = str_starts_with($p, 'podpis:') ? ['sign', ['podpis vlastníka']] : ['p', $p];
        }
    }
    $out[VZORY_WORD_SPOTREBA['file']] = [VZORY_WORD_SPOTREBA['name'], $blocks];
    return $out;
}
/** Odkazy na vzor u článku průvodce: [cesta, popisek], nebo null. */
function vzor_word_for_article(string $article): ?array
{
    foreach (VZORY_WORD as $slug => $v) {
        if ($v['article'] === $article) {
            return ['/vzory/' . $slug, $v['name']];
        }
    }
    return null;
}
/** Text s **tučným** písmem jako HTML (obsah je escapovaný). */
function vzor_word_inline(string $t): string
{
    // Paragraf, odstavec a číslo zákona se nesmí rozdělit na dva řádky.
    $t = (string) preg_replace('~(§|odst\.|č\.) (?=\d)~u', "$1\u{a0}", e($t));
    return nl2br((string) preg_replace('~\*\*(.+?)\*\*~u', '<strong>$1</strong>', $t), false);
}
/** Náhled vzoru na stránce. Nadpisy dokumentu jsou pod nadpisem stránky, proto h3 a h4. */
function vzor_word_html(array $blocks): string
{
    $h = '';
    foreach ($blocks as $b) {
        $h .= match ($b[0]) {
            'title' => '<h3>' . vzor_word_inline($b[1]) . '</h3>',
            'h' => '<h4>' . vzor_word_inline($b[1]) . '</h4>',
            'p' => '<p>' . vzor_word_inline($b[1]) . '</p>',
            'ol', 'ul' => '<' . $b[0] . '><li>' . implode('</li><li>', array_map('vzor_word_inline', $b[1])) . '</li></' . $b[0] . '>',
            'sign' => '<div class="sign-row"><div>' . implode('</div><div>', array_map('e', $b[1])) . '</div></div>',
            'break' => '<hr>',
            'table' => vzor_word_table_html($b),
        } . "\n";
    }
    return $h;
}
function vzor_word_table_html(array $b): string
{
    $heads = array_keys($b[1]);
    $empty = is_int($b[2]);
    $rows = $empty ? array_fill(0, 4, array_fill(0, count($heads), '')) : $b[2];
    $h = '<div class="table-wrap" tabindex="0" role="region" aria-label="Tabulka ve vzoru"><table class="vzor-table"><thead><tr>';
    foreach ($heads as $hd) {
        $h .= '<th scope="col">' . e($hd) . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td>' . implode('</td><td>', array_map(fn($c) => $c === '' ? '&nbsp;' : e($c), $r)) . '</td></tr>';
    }
    return $h . '</tbody></table></div>' . ($empty ? '<p class="muted">Ve Wordu je ' . $b[2] . ' řádků, další přidáte klávesou Tab.</p>' : '');
}

// ---------- Soubor .docx ----------

function vzor_docx_runs(string $t): string
{
    $x = '';
    foreach (preg_split('~(\*\*.+?\*\*)~u', $t, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
        $bold = str_starts_with($part, '**');
        foreach (explode("\n", $bold ? substr($part, 2, -2) : $part) as $i => $line) {
            $x .= '<w:r>' . ($bold ? '<w:rPr><w:b/></w:rPr>' : '') . ($i > 0 ? '<w:br/>' : '') . '<w:t xml:space="preserve">' . htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>';
        }
    }
    return $x;
}
function vzor_docx_p(string $t, string $ppr = ''): string
{
    return '<w:p>' . ($ppr !== '' ? '<w:pPr>' . $ppr . '</w:pPr>' : '') . vzor_docx_runs($t) . '</w:p>';
}
/** word/document.xml: A4, okraje 2,2 cm, styly a skutečné číslování (výbor může body přidávat a mazat). */
function vzor_docx_document(array $blocks): string
{
    $width = 9412; // šířka textu v twipech (A4 bez okrajů)
    $x = '';
    $break = false;
    $olId = 1;
    foreach ($blocks as $i => $b) {
        $pb = (($blocks[$i + 1][0] ?? '') === 'sign' ? '<w:keepNext/>' : '') . ($break ? '<w:pageBreakBefore/>' : '');
        $break = $b[0] === 'break';
        switch ($b[0]) {
            case 'title': $x .= vzor_docx_p($b[1], '<w:pStyle w:val="Title"/>' . $pb); break;
            case 'h': $x .= vzor_docx_p($b[1], '<w:pStyle w:val="Heading1"/>' . $pb); break;
            case 'p': $x .= vzor_docx_p($b[1], $pb); break;
            case 'ol':
            case 'ul':
                foreach ($b[1] as $li) {
                    $x .= vzor_docx_p($li, '<w:pStyle w:val="ListParagraph"/><w:numPr><w:ilvl w:val="0"/><w:numId w:val="' . ($b[0] === 'ol' ? $olId : 2) . '"/></w:numPr>');
                }
                break;
            case 'table':
                $w = array_map(fn($pc) => (int) round($width * $pc / 100), array_values($b[1]));
                $heads = array_keys($b[1]);
                $rows = is_int($b[2]) ? array_fill(0, $b[2], array_fill(0, count($heads), '')) : $b[2];
                $row = function (array $cells, bool $head) use ($w, $b): string {
                    $r = '<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val="' . ($head || !is_int($b[2]) ? 380 : 480) . '" w:hRule="atLeast"/>' . ($head ? '<w:tblHeader/>' : '') . '</w:trPr>';
                    foreach ($cells as $i => $c) {
                        $r .= '<w:tc><w:tcPr><w:tcW w:w="' . $w[$i] . '" w:type="dxa"/>' . ($head ? '<w:shd w:val="clear" w:color="auto" w:fill="F0F0F0"/>' : '') . '<w:vAlign w:val="center"/></w:tcPr>'
                            . vzor_docx_p($head ? '**' . $c . '**' : $c, '<w:spacing w:before="20" w:after="20" w:line="240" w:lineRule="auto"/>') . '</w:tc>';
                    }
                    return $r . '</w:tr>';
                };
                $x .= '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="' . array_sum($w) . '" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid>' . implode('', array_map(fn($v) => '<w:gridCol w:w="' . $v . '"/>', $w)) . '</w:tblGrid>'
                    . $row($heads, true) . implode('', array_map(fn($r) => $row($r, false), $rows)) . '</w:tbl>' . vzor_docx_p('', '<w:spacing w:after="60"/>');
                break;
            case 'sign':
                // Čára na podpis je horní okraj buňky, mezera mezi podpisy prázdný sloupec.
                $cells = count($b[1]) > 1 ? [$b[1][0], null, $b[1][1]] : [null, null, $b[1][0]];
                $w = [4200, 1012, 4200];
                $x .= vzor_docx_p('', '<w:keepNext/><w:spacing w:before="480" w:after="0"/>')
                    . '<w:tbl><w:tblPr><w:tblW w:w="' . $width . '" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid>' . implode('', array_map(fn($v) => '<w:gridCol w:w="' . $v . '"/>', $w)) . '</w:tblGrid><w:tr><w:trPr><w:cantSplit/></w:trPr>';
                foreach ($cells as $ci => $c) {
                    $x .= '<w:tc><w:tcPr><w:tcW w:w="' . $w[$ci] . '" w:type="dxa"/>' . ($c !== null ? '<w:tcBorders><w:top w:val="single" w:sz="4" w:space="0" w:color="444444"/></w:tcBorders>' : '') . '</w:tcPr>' . vzor_docx_p((string) $c, '<w:spacing w:before="60" w:after="0"/><w:jc w:val="center"/>') . '</w:tc>';
                }
                $x .= '</w:tr></w:tbl>' . vzor_docx_p('', '<w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/>');   // povinný odstavec za tabulkou; nízký, aby nezaložil prázdnou stránku
                break;
        }
    }
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $x
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1247" w:right="1247" w:bottom="1134" w:left="1247" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr></w:body></w:document>';
}
/** Obsah souboru .docx: cesta v archivu => text. */
function vzor_docx_parts(string $name, array $blocks): array
{
    $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $level = fn(string $fmt, string $text) => '<w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="' . $fmt . '"/><w:lvlText w:val="' . $text . '"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="454" w:hanging="454"/></w:pPr></w:lvl>';
    $border = implode('', array_map(fn($s) => '<w:' . $s . ' w:val="single" w:sz="4" w:space="0" w:color="888888"/>', ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']));
    return [
        '[Content_Types].xml' => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
        '_rels/.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
        'docProps/core.xml' => $head . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>' . htmlspecialchars($name, ENT_XML1) . '</dc:title><dc:creator>spolecnyweb.cz</dc:creator><dc:language>cs-CZ</dc:language></cp:coreProperties>',
        'word/_rels/document.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/></Relationships>',
        'word/styles.xml' => $head . '<w:styles ' . $ns . '><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="cs-CZ"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="271" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="240" w:line="240" w:lineRule="auto"/></w:pPr><w:rPr><w:b/><w:sz w:val="34"/><w:szCs w:val="34"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="260" w:after="80"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="25"/><w:szCs w:val="25"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="ListParagraph"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="60"/></w:pPr></w:style>'
            . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            . '<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:basedOn w:val="TableNormal"/><w:tblPr><w:tblBorders>' . $border . '</w:tblBorders></w:tblPr></w:style></w:styles>',
        'word/numbering.xml' => $head . '<w:numbering ' . $ns . '><w:abstractNum w:abstractNumId="0">' . $level('decimal', '%1.') . '</w:abstractNum><w:abstractNum w:abstractNumId="1">' . $level('bullet', '•') . '</w:abstractNum>'
            . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num></w:numbering>',
        'word/document.xml' => vzor_docx_document($blocks),
    ];
}
/** Zapíše soubor .docx. Čas v archivu je pevný, aby nové vygenerování bez změny textu nedalo jiný soubor. */
function vzor_docx_write(string $file, string $name, array $blocks): void
{
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Soubor nejde zapsat: ' . $file);
    }
    foreach (vzor_docx_parts($name, $blocks) as $path => $xml) {
        $zip->addFromString($path, $xml);
        $zip->setMtimeName($path, 1798761600);
    }
    $zip->close();
}

// ---------- Word v administraci domu: dokumenty předvyplněné údaji domu ----------

/** Formuláře, které nic neukládají, jen vyrobí dokument: v ukázkovém domě se provedou (index.php). */
const DEMO_READONLY_POST = '~^/admin/(vzory/[a-z-]+/word|platby/vymahani/\d+/vyzva)$~';

/** Pošle .docx ke stažení. Soubor vzniká jen pro tuto odpověď, na serveru po něm nic nezůstane. */
function vzor_docx_send(string $filename, string $name, array $blocks): never
{
    $tmp = (string) tempnam(sys_get_temp_dir(), 'vzor');
    try {
        vzor_docx_write($tmp, $name, $blocks);
        $body = (string) file_get_contents($tmp);
    } finally {
        @unlink($tmp);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: no-store');
    echo $body;
    exit;
}
/** Údaj z formuláře nebo domu do textu vzoru: bez ** (tučné písmo), zkrácený; prázdný = [co doplnit]. */
function vzor_dum_value(array $in, string $key, string $empty, int $max = 300): string
{
    $v = is_string($in[$key] ?? null) ? trim(str_replace(["\r\n", "\r", '**'], ["\n", "\n", ''], $in[$key])) : '';
    // Znaky, které XML nedovoluje (například z kopírování z jiného programu), by soubor poškodily.
    $v = (string) preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($v, 'UTF-8'));
    $v = mb_substr($v, 0, $max);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        $v = cz_date($v);
    }
    return $v === '' ? '[' . $empty . ']' : $v;
}
/** Vzor z administrace (VZORY) pro Word: stejný obsah jako náhled doc_*.php, nevyplněné údaje v [závorkách]. */
function vzor_dum_blocks(string $slug, array $in): array
{
    $v = fn(string $k, string $empty, int $max = 300): string => vzor_dum_value($in, $k, $empty, $max);
    $lines = fn(string $k, string $empty): array => array_slice(array_values(array_filter(array_map('trim', explode("\n", $v($k, $empty, 8000))), fn($l) => $l !== '')), 0, 100);
    $svj = $v('svj', 'název společenství');
    return match ($slug) {
        'pozvanka-na-shromazdeni' => [
            ['p', $svj . "\n" . $v('sidlo', 'sídlo') . ', IČO ' . $v('ico', 'IČO')],
            ['title', 'Pozvánka na shromáždění vlastníků jednotek'],
            ['p', 'Shromáždění vlastníků jednotek svolává ' . $v('svolava', 'kdo svolává') . '. Koná se'],
            ['p', '**dne ' . $v('datum', 'datum') . ' v ' . $v('cas', 'čas') . " hodin**\n**" . $v('misto', 'místo konání') . '**'],
            ['h', 'Program'], ['ol', $lines('program', 'body programu')],
            ['p', 'Podklady k bodům programu: ' . $v('podklady', 'kde jsou') . '.'],
            ['p', 'Nemůžete-li se zúčastnit, můžete se nechat zastoupit na základě plné moci.'],
            ['p', 'V [místo] dne ' . $v('odeslano', 'datum')], ['sign', [$v('svolava', 'kdo svolává')]]],
        'plna-moc-na-shromazdeni' => [
            ['title', 'Plná moc'],
            ['p', 'Já, **' . $v('zmocnitel', 'jméno a příjmení vlastníka') . '**, vlastník jednotky č. **' . $v('jednotka', 'číslo') . '** ve společenství ' . $svj . ','],
            ['p', '**zmocňuji**'],
            ['p', '**' . $v('zmocnenec', 'jméno a příjmení zástupce') . '**, datum narození [datum], bydliště [adresa],'],
            ['p', 'aby mě zastupoval(a) na shromáždění vlastníků jednotek ' . ($v('datum', '') === '[]' ? 'a to na všech shromážděních až do odvolání' : 'konaném dne **' . $v('datum', '') . '**') . ' a hlasoval(a) za mě o všech bodech programu.'],
            ['p', 'V ' . $v('misto_podpisu', 'místo') . ' dne [datum]'], ['sign', ['podpis vlastníka (zmocnitele)', 'plnou moc přijímám (zmocněnec)']]],
        'prezencni-listina' => [
            ['title', 'Prezenční listina'],
            ['p', 'Shromáždění vlastníků jednotek ' . $svj . ' dne ' . $v('datum', 'datum')],
            ['table', ['Jednotka' => 12, 'Vlastník' => 28, 'Podíl' => 12, 'Zastoupen(a) kým' => 24, 'Podpis' => 24], max(1, min(200, (int) $v('radku', '20') ?: 20))],
            ['p', 'Přítomno celkem: [součet podílů] % všech hlasů. Shromáždění se může usnášet: [ano / ne]'], ['sign', ['zapsal(a)']]],
        'hlasovaci-listek-per-rollam' => [
            ['p', $svj], ['title', 'Návrh rozhodnutí mimo zasedání (per rollam)'],
            ['p', '**Navrhovatel:** ' . $v('navrhovatel', 'kdo rozhodnutí navrhuje')],
            ['h', 'Návrh rozhodnutí'], ['p', $v('navrh', 'celé přesné znění, o kterém se hlasuje', 8000)],
            ['p', '**Podklady:** ' . $v('podklady', 'v příloze / kde jsou uveřejněny')],
            ['p', '**Lhůta pro vyjádření:** do ' . $v('lhuta', 'datum, nejméně 15 dnů') . '. Vyplněný a podepsaný lístek odevzdejte: ' . $v('adresa', 'kam') . '.'],
            ['h', 'Hlasovací lístek'], ['p', 'Vlastník: [jméno a příjmení], jednotka č. [číslo]'], ['p', "☐ s návrhem souhlasím\n☐ s návrhem nesouhlasím"],
            ['p', 'Den, měsíc a rok podpisu: ………………………………'], ['sign', ['vlastnoruční podpis vlastníka']]],
        'zapis-ze-shromazdeni' => [
            ['p', $svj], ['title', 'Zápis ze shromáždění vlastníků jednotek'],
            ['p', '**Datum a místo:** ' . $v('datum', 'datum') . ', ' . $v('misto', 'místo konání')],
            ['p', '**Svolal a jak:** [výbor společenství, pozvánkou ze dne …]'], ['p', '**Zahájil(a):** [jméno a funkce]'],
            ['p', '**Přítomno:** ' . $v('pritomno', 'součet') . ' % všech hlasů (podle prezenční listiny, která je přílohou zápisu)'],
            ['p', '**Předsedající:** ' . $v('predsedajici', 'jméno') . ', **zapisovatel:** ' . $v('zapisovatel', 'jméno')],
            ['h', 'Usnesení'], ['ol', $lines('usneseni', 'přesné znění usnesení a výsledek hlasování')],
            ['p', 'Zápis vyhotoven dne [datum].'], ['sign', ['předsedající', 'zapisovatel']]],
    };
}
/** Předávací protokol ve Wordu: to, co web ví (správci, klíče, smlouvy), a co doplní výbor. $f = handover_facts(), $done = handover_done(). */
function vzor_predani_blocks(array $f, array $done): array
{
    $t = fn(mixed $s): string => vzor_dum_value(['x' => (string) $s], 'x', '…');
    $list = fn(array $rows, callable $line, string $none): array => $rows ? ['ul', array_map($line, $rows)] : ['p', $none];
    return [
        ['p', $t(site('full')) . "\n" . vzor_dum_value(['x' => setting('address')], 'x', 'sídlo') . ', IČO ' . vzor_dum_value(['x' => setting('ico')], 'x', 'IČO')],
        ['title', 'Protokol o předání agendy výboru'],
        ['p', "**Předává:** [jméno a příjmení, dosavadní funkce]\n**Přebírá:** [jméno a příjmení, nová funkce]\n**Den předání:** [datum]"],
        ['h', 'Správci webu domu'],
        $list($f['admins'], fn($a) => $t($a['name']) . (($a['position'] ?? '') !== '' ? ', ' . $t(POSITIONS[$a['position']] ?? $a['position']) : '') . ' (' . $t($a['email']) . ')', '[doplňte]'),
        ['h', 'Vydané klíče a čipy'],
        $list($f['keys'], fn($k) => $t($k['label'] ?? '') . ': ' . $t($k['holder'] ?? $k['person'] ?? ''), 'Na webu nejsou zapsané žádné nevrácené klíče.'),
        ['h', 'Smlouvy'],
        $list($f['contracts'], fn($c) => $t($c['subject']) . ((string) $c['party'] !== '' ? ', ' . $t($c['party']) : '') . ((string) $c['end_date'] !== '' ? ' (do ' . $t($c['end_date']) . ')' : ''), 'Na webu nejsou zapsané smlouvy.'),
        ['h', 'Rozpracované'], ['p', 'Otevřené úkoly: ' . (int) $f['tasks'] . ', nevyřešené závady: ' . (int) $f['tickets'] . '. Podrobnosti jsou na webu domu.'],
        ['h', 'Kroky předání'],
        ['table', ['Krok' => 60, 'Stav' => 40], array_map(fn($k, $s) => [$s[0], in_array($k, $done, true) ? 'hotovo' : ''], array_keys(HANDOVER_STEPS), HANDOVER_STEPS)],
        ['p', 'V [místo] dne [datum]'], ['sign', ['předávající', 'přebírající']],
    ];
}
/** Výzva dlužníkovi ve Wordu: text, který výbor upravil ve formuláři. První odstavec je nadpis. */
function vzor_vyzva_blocks(string $text, string $addressee): array
{
    $clean = fn(string $s, string $empty, int $max): string => vzor_dum_value(['x' => $s], 'x', $empty, $max);
    $paras = preg_split('/\n{2,}/', $clean($text, 'text výzvy', 8000)) ?: [];
    return [
        ['p', $clean(site('full'), 'název společenství', 300) . (setting('ico') !== '' ? "\nIČO " . $clean(setting('ico'), '', 40) : '') . (setting('address') !== '' ? "\n" . $clean(setting('address'), '', 300) : '')],
        ['p', $clean($addressee, 'jméno a adresa pro doručování', 500)],
        ['p', 'V [místo] dne [datum]'], ['title', (string) array_shift($paras)],
        ...array_map(fn($p) => ['p', $p], $paras), ['sign', ['za společenství, člen výboru']],
    ];
}
