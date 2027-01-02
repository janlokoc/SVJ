<?php
declare(strict_types=1);

/*
 * Novinky (change log) – zapisuje se s nasazením do produkce, které přináší novou funkci nebo opravu (pravidlo v CLAUDE.md). Nejnovější první.
 * Verze: RRRR.MM.DD.N (datum nasazení do produkce a pořadí v tom dni). Texty pro výbor, ne technicky: co je nového
 * a co tím dům získá. Jen nové funkce (new) a opravy chyb (fix) – ne rozhodnutí o cenách, edicích a způsobu provozu služby
 * (ta patří do ceníku a obchodních podmínek). Nasazení bez nové funkce a bez opravy zápis nemá a verze se nemění. 'pending' => true = zatím jen na stagingu
 * (na produkci se neukazuje; při nasazení se doplní verze a datum a 'pending' se smaže).
 * Snímek (od 24. 12. 2026 povinně u zápisu s novinkou): 'image' => ['help/soubor.jpg' nebo 'novinky/soubor.jpg', 'popis pro čtečky'] – cesta v assets/;
 * snímek obrazovky, kterou novinka přináší (nejlépe ten z nápovědy, obnovuje ho tools/napoveda/overit.js). Novinka bez viditelné
 * obrazovky (logika, e-mail, výpočet) má 'image' => false. Hlídá NovinkyTest.
 */
return [
    ['version' => '2027.01.02.4', 'date' => '2027-01-02', 'pending' => true, 'title' => 'Prázdná stránka poradí, čím začít', 'image' => ['novinky/prazdna-stranka.jpg', 'Revize a údržba v novém domě: k čemu stránka je, tlačítko Vybrat revize pro Váš dům a příklad seznamu.'], 'items' => [
        ['new', 'Stránky, na kterých zatím nic nemáte, řeknou, k čemu jsou, ukážou příklad a nabídnou první krok. Platí to v administraci i na stránkách pro obyvatele, na počítači i na telefonu.'],
        ['new', 'Byty v novém domě načtete z katastru a revize vyberete z katalogu rovnou z prázdné stránky.'],
        ['fix', 'Políčka k vyplnění mají na celém webu tmavší okraj, takže je snáz najdou i lidé, kteří hůř vidí.'],
    ]],
    ['version' => '2027.01.02.3', 'date' => '2027-01-02', 'pending' => true, 'title' => 'Dopisy poštou pro vlastníky bez e-mailu', 'image' => ['help/dopisy-2-souhrn.jpg', 'Souhrn před odesláním: adresy na obálkách, druh dopisu a celková cena.'], 'items' => [
        ['new', 'Pozvánku na shromáždění nebo vyúčtování pošlete jako papírový dopis přímo z webu. Web vybere vlastníky bez e-mailu a jejich korespondenční adresy, dopisy vytiskne a doručí Česká pošta.'],
        ['new', 'Do obálky přidáte vlastní PDF, třeba pozvánku od družstva nebo správce, plnou moc k vyplnění a vyúčtování dané jednotky. Všechno odejde v jednom dopise.'],
        ['new', 'Pro odečty, revize a odstávky jsou připravené předlohy.'],
        ['new', 'U doporučeného dopisu uvidíte, jestli došel. Když se vrátí, web Vás upozorní e-mailem.'],
        ['new', 'U doporučeného dopisu zůstane na webu datum podání, podací číslo a podací lístek. Platí se z kreditu služeb.'],
    ]],
    ['version' => '2027.01.02.2', 'date' => '2027-01-02', 'title' => 'Změnu smlouvy odsouhlasíte na webu', 'image' => ['novinky/souhlas-hned.jpg', 'Souhlas se změnou smlouvy: co se mění, kdo údaje dostane a tlačítko Souhlasím, chci hned.'], 'items' => [
        ['new', 'Když nová funkce potřebuje doplnit smlouvu o zpracování údajů, nemusíte čekat 30 dní. Výbor ji odsouhlasí tlačítkem a funkce začne fungovat hned.'],
        ['new', 'Web předem ukáže, co se mění a kdo údaje dostane. Vidí to i kontrolní komise, potvrdit to může jen předseda nebo člen výboru.'],
        ['new', 'Musí za dům podle stanov jednat dva? Web počká na souhlas druhého člena výboru a požádá ho e-mailem.'],
    ]],
    ['version' => '2027.01.02.1', 'date' => '2027-01-02', 'title' => 'Hlasování přes web podle stanov', 'image' => ['novinky/hlasovani-stanovy.jpg', 'Formulář hlasování: potvrzení, že ho stanovy přes web dovolují, a číslo článku.'], 'items' => [
        ['new', 'Když vyhlásíte hlasování mimo zasedání přes web, potvrdíte, že ho stanovy dovolují, a napíšete článek. Objeví se i v protokolu.'],
        ['new', 'Stanovy to neumožňují? Web vytiskne hlasovací lístky k podpisu a hlasy z nich zapíšete.'],
        ['new', 'Než smažeme web zdarma, na který se dlouho nikdo nepřihlásil, dáme vědět všem jeho správcům. Poprvé 60 dní předem.'],
        ['fix', 'U inzerátu na byt je jasně napsané, kdo odpovídá za energetickou třídu a jak si průkaz vyžádat.'],
    ]],
    ['version' => '2027.01.01.7', 'date' => '2027-01-01', 'title' => 'Vzory vedou v ukázce na správné místo', 'items' => [
        ['fix', 'Tlačítko „Vyzkoušet v ukázce“ u vzoru dokumentu otevře rovnou místo, kde s ním web pracuje. Dosud vždy začínalo svoláním shromáždění.'],
        ['fix', 'Plná moc k tisku se na telefonu vejde na šířku obrazovky.'],
    ]],
    ['version' => '2027.01.01.6', 'date' => '2027-01-01', 'title' => 'AI pro honební společenstva, zahrádkáře a spolky', 'image' => ['novinky/ai-spolky.jpg', 'Pachtovní smlouva: shrnutí od AI a termín placení, který web pohlídá.'], 'items' => [
        ['new', 'Seznam členů přepíše AI z fotky, PDF nebo tabulky. Vy ho zkontrolujete a uložíte.'],
        ['new', 'Z poznámek ze schůze připraví zápis v PDF k podpisu.'],
        ['new', 'Smlouvu nebo dopis od úřadu shrne a najde v nich termíny, které web pohlídá.'],
        ['new', 'Zahrádkářům přečte stavy vodoměrů a elektroměrů z fotek.'],
        ['new', 'Web zůstává zdarma. AI je dobrovolná a platí se z kreditu, jen když ji použijete.'],
    ]],
    ['version' => '2027.01.01.5', 'date' => '2027-01-01', 'title' => 'Sdílení elektřiny ze střechy', 'image' => ['help/sdileni-2-byty.jpg', 'Přehled za měsíc: kolik elektřiny ze střechy dostal který byt.'], 'items' => [
        ['new', 'Sdílíte elektřinu ze solárních panelů? Nahrajte soubor z portálu EDC a každý byt uvidí, kolik jí dostal a kolik asi ušetřil.'],
        ['new', 'Web zkontroluje, že součty sedí. Dokud nesedí, obyvatelé čísla nevidí.'],
        ['new', 'Čtení souboru jsme zatím nezkoušeli na skutečných datech. Kdyby Váš soubor nešel nahrát, napište nám a doplníme ho.'],
    ]],
    ['version' => '2027.01.01.2', 'date' => '2027-01-01', 'title' => 'Vzory dokumentů ke stažení ve Wordu', 'image' => ['novinky/vzory-word.jpg', 'Vzor zápisu ze shromáždění s tlačítkem Stáhnout ve Wordu.'], 'items' => [
        ['new', 'Osm vzorů ke stažení ve Wordu, zdarma a bez registrace: pozvánka, plná moc, prezenční listina, zápis, hlasování per rollam, upomínka s výzvou, předávací protokol a oznámení o spotřebě.'],
        ['new', 'U každého vzoru je napsáno, na co si dát podle zákona pozor.'],
        ['new', 'Ve Wordu si stáhnete i dokumenty, které Vám web v administraci předvyplní: vzory pro shromáždění, předávací protokol výboru a výzvu dlužníkovi.'],
        ['fix', 'Článek o svolání shromáždění teď správně říká, že bod do programu si mohou vynutit vlastníci s více než čtvrtinou hlasů, ne kterýkoli vlastník.'],
    ]],
    ['version' => '2027.01.01.1', 'date' => '2027-01-01', 'title' => 'Přesnější hledání při založení webu', 'items' => [
        ['fix', 'Když názvu v rejstříku odpovídají tisíce záznamů, web to teď řekne a poradí připsat obec. Dosud tvrdil, že rejstřík neodpovídá.'],
        ['fix', 'Hledání „zahrádkáři“ s názvem obce najde i základní organizace zahrádkářského svazu.'],
    ]],
    ['version' => '2026.12.31.10', 'date' => '2026-12-31', 'title' => 'Web i pro honební společenstva, zahrádkáře a spolky', 'image' => ['novinky/weby-spolku.jpg', 'Valná hromada honebního společenstva: přislíbené hlasy a kolik jich je potřeba.'], 'items' => [
        ['new', 'Web si zdarma založí i honební společenstvo, zahrádkářská osada nebo spolek. Stačí IČO nebo název, druh pozná web z rejstříku.'],
        ['new', 'Honební společenstvo má seznam členů s hlasy podle hektarů, valnou hromadu a rozhodování mimo ni. Zahrádkáři mají parcely, odečty a roční platby, spolek členské příspěvky a členskou schůzi.'],
        ['fix', 'Připomínka hlasování na úvodní stránce zmizela už ráno posledního dne lhůty. Teď zůstává až do konce.'],
    ]],
    ['version' => '2026.12.31.9', 'date' => '2026-12-31', 'title' => 'Hledání v naskenovaných dokumentech', 'image' => ['help/skeny-2-hledani.jpg', 'Hledání: slovo nalezené uvnitř naskenované smlouvy.'], 'items' => [
        ['new', 'Hledání najde slovo i uvnitř naskenované smlouvy nebo vyfocené vyhlášky a AI pomocník z nich umí odpovídat. Funguje ve všech edicích zdarma, i pro skeny, které na webu už máte.'],
        ['new', 'Text se čte přímo ve Vašem počítači nebo telefonu, dokument se kvůli tomu nikam dál neposílá. Na počítači začne čtení samo, jakmile otevřete Dokumenty.'],
        ['fix', 'Když dokument vyměnil připojený program nebo AI asistent, hledání dál nacházelo starý text. Teď si přečte nový.'],
    ]],
    ['version' => '2026.12.31.8', 'date' => '2026-12-31', 'title' => 'Kopírování adresy pro AI asistenta v návodu', 'items' => [
        ['fix', 'V návodu k připojení AI asistenta je teď skutečná adresa Vašeho domu s tlačítkem, které ji zkopíruje. Dosud byla jen na obrázku a klepnutí na ni nic neudělalo.'],
        ['fix', 'U každého obrázku v návodech je napsáno, že jde o ukázku obrazovky.'],
        ['fix', 'Noční úlohy, které zpracovávají víc webů najednou, mohly u některého z nich skončit chybou. Opraveno.'],
    ]],
    ['version' => '2026.12.31.6', 'date' => '2026-12-31', 'title' => 'Neveřejné soubory po odhlášení', 'items' => [
        ['fix', 'Dokumenty, přílohy a fotky jen pro obyvatele se už neukládají v prohlížeči. Na společném počítači je po odhlášení nikdo neotevře z paměti prohlížeče.'],
    ]],
    ['version' => '2026.12.31.5', 'date' => '2026-12-31', 'title' => 'Srovnání spotřeby poslední den v měsíci', 'items' => [
        ['fix', 'Srovnání spotřeby s loňskem už 31. den v měsíci nezmizí.'],
    ]],
    ['version' => '2026.12.31.4', 'date' => '2026-12-31', 'title' => 'Denní sken zranitelností', 'image' => ['novinky/sken.jpg', 'Stránka Bezpečnost a ochrana dat: datum a výsledek posledního skenu.'], 'items' => [
        ['new', 'Každý den se program webu, jeho knihovny a nastavení automaticky zkontrolují na známé zranitelnosti. Datum a výsledek posledního skenu najdete na stránce Bezpečnost a ochrana dat.'],
    ]],
    ['version' => '2026.12.31.3', 'date' => '2026-12-31', 'title' => 'Účet pro účetní domu', 'image' => ['novinky/ucet-ucetni.jpg', 'Přehled účetní domu: platby k zařazení, faktury po splatnosti a jednotky s nedoplatkem.'], 'items' => [
        ['new', 'Vaše účetní dostane vlastní přihlášení. Pracuje s platbami, fakturami, bankou, účetním deníkem a vyúčtováním. Zprávy, hlasování ani účty obyvatel nevidí. Založíte ho v Uživatelích volbou Účetní domu.'],
        ['new', 'Příkazy do banky účetní připraví a podepíše je výbor v bankovnictví. Faktury dál schvaluje výbor.'],
        ['fix', 'Když někdo u schválené faktury změní účet, na který se platí, musí ji výbor schválit znovu.'],
    ]],
    ['version' => '2026.12.31.2', 'date' => '2026-12-31', 'title' => 'Snazší začátek pro nový výbor', 'image' => ['novinky/papiry-zdarma.jpg', 'Papíry domu: prvních 20 stránek přečte AI zdarma.'], 'items' => [
        ['new', 'Prvních 20 stránek starých papírů přečte AI Vašemu domu zdarma. Vyfotíte smlouvy a revize a web z nich navrhne, co má hlídat.'],
        ['new', 'Tísňová čísla vložíte do Kontaktů jedním klepnutím.'],
        ['new', 'Účet u jiné banky než Fio založíte rovnou nahráním výpisu. Účetní deník najdete v menu u Faktur a výdajů.'],
        ['fix', 'Průvodce spuštěním na telefonu pokračuje dál, i když jednotky založíte až na počítači.'],
        ['fix', 'Lišta průvodce už nezůstává na stránkách, které s daným krokem nesouvisí.'],
    ]],
    ['version' => '2026.12.31.1', 'date' => '2026-12-31', 'title' => 'Kolik stojí servis výtahu', 'image' => ['novinky/cena-vytahu.jpg', 'Kalkulačka: cena servisu výtahu porovnaná s 30 cenami z veřejných smluv.'], 'items' => [
        ['new', 'Na webu služby si bez registrace porovnáte cenu servisu výtahu se smlouvami obcí, úřadů a škol. U každé ceny je odkaz na smlouvu.'],
    ]],
    ['version' => '2026.12.30.13', 'date' => '2026-12-30', 'title' => 'Čtyři nové články v Průvodci', 'image' => ['novinky/clanky-funkce.jpg', 'Průvodce: nové články o zdražení dodavatele, papírech domu a účetnictví.'], 'items' => [
        ['new', 'Do datové schránky přišla zpráva: kdy začíná lhůta, kolik máte času a co dělat, když ji zmeškáte.'],
        ['new', 'Dodavatel zdražil nebo účtuje víc než ve smlouvě: kdy smí, co s přeplatkem a vzor dopisu.'],
        ['new', 'Krabice papírů po minulém výboru: co si vypsat, jak dlouho který papír uchovat a co vyhodit.'],
        ['new', 'Jaké účetnictví musí dům vést, co předávat účetní a na co se jí zeptat.'],
    ]],
    ['version' => '2026.12.30.12', 'date' => '2026-12-30', 'title' => 'AI v účetním deníku', 'image' => ['novinky/denik-ai.jpg', 'Účetní deník: souhlas s tím, že AI smí číst text plateb.'], 'items' => [
        ['new', 'Platby, které web v účetním deníku nepozná, umí navrhnout AI. Výbor nejdřív odsouhlasí doplnění smlouvy o zpracování údajů, jinak se AI zapne 30 dní po našem oznámení.'],
    ]],
    ['version' => '2026.12.30.11', 'date' => '2026-12-30', 'title' => 'Papíry domu: termín revize daný jen měsícem', 'items' => [
        ['fix', 'Když je v revizní zprávě u příští revize jen měsíc a rok, web hlídá tento termín. Dřív ho přehlédl a počítal s obvyklou lhůtou.'],
    ]],
    ['version' => '2026.12.30.10', 'date' => '2026-12-30', 'title' => 'Hlídač přeplatků', 'image' => ['novinky/preplatky.jpg', 'Hlídač přeplatků: nalezené zdražení úklidu a výtahu s částkou, kterou dům může ušetřit.'], 'items' => [
        ['new', 'Web projde faktury a smlouvy domu a řekne, kde možná platíte víc: zdražení proti loňsku, faktura vyšší než smlouva, dvakrát účtovaná služba.'],
        ['new', 'Servis výtahu porovná s cenami, které platí obce, úřady, školy a další veřejné instituce.'],
        ['new', 'Fakturu nebo smlouvu stačí nahrát nebo vyfotit. AI opíše údaje, Vy je zkontrolujete a web k nálezu připraví dopis dodavateli. Prvních 10 dokladů přečteme zdarma.'],
        ['new', 'Máte vlastního AI asistenta, třeba Claude nebo ChatGPT? Připojte ho a doklady opíše on, bez kreditu.'],
    ]],
    ['version' => '2026.12.30.9', 'date' => '2026-12-30', 'title' => 'Účetní deník pro Vaši účetní', 'image' => ['help/denik-1-zarazeni.jpg', 'Účetní deník: platby z banky s návrhem druhu.'], 'items' => [
        ['new', 'Web zařadí platby z banky a faktury do účetního deníku. Vy návrhy potvrdíte a účetní dostane hotovou tabulku.'],
        ['new', 'K platbě web najde fakturu se stejnou částkou a po potvrzení ji označí jako zaplacenou.'],
        ['new', 'Upozorní na náklad, který by byl v účetnictví dvakrát, a na platbu v jiné výši, než je faktura.'],
    ]],
    ['version' => '2026.12.30.8', 'date' => '2026-12-30', 'title' => 'Dům z krabice papírů', 'image' => ['help/papiry-2-navrh.jpg', 'Papíry domu: návrh smlouvy přečtené z fotky, připravený k potvrzení.'], 'items' => [
        ['new', 'Vyfoťte nebo nahrajte staré papíry domu. AI v nich najde smlouvy, pojištění, revize a termíny, Vy je potvrdíte a web je začne hlídat.'],
        ['new', 'Co nikam nepatří, třeba staré smlouvy a faktury, zůstane uložené jen pro výbor.'],
        ['new', 'U smlouvy zapíšete, zda je cena s DPH, a u servisu výtahů i jejich počet.'],
    ]],
    ['version' => '2026.12.30.7', 'date' => '2026-12-30', 'title' => 'Úřední pošta: zprávy z datové schránky s lhůtou', 'image' => ['help/posta-2-zprava.jpg', 'Úřední zpráva se shrnutím od AI a lhůtou k potvrzení.'], 'items' => [
        ['new', 'Zprávu z datové schránky nebo vyfocený dopis od úřadu nahrajete na web a uvidí ji celý výbor. Odesílatele, den doručení a přílohy web ze zprávy přečte sám.'],
        ['new', 'AI zprávu shrne, napíše, co udělat, a najde lhůtu. Platí se z kreditu služeb.'],
        ['new', 'Potvrzenou lhůtu web hlídá a připomene ji e-mailem tři dny a den předem.'],
    ]],
    ['version' => '2026.12.30.6', 'date' => '2026-12-30', 'title' => 'Je vidět, že web pracuje', 'image' => ['novinky/cekani.jpg', 'Dům s rozsvícenými okny a nápisem Odesílám, dokud web neodpoví.'], 'items' => [
        ['new', 'Když web na něco čeká, ukáže dům, ve kterém se rozsvěcují a zhasínají byty. Stejně to vypadá na počítači, v telefonu i v aplikaci.'],
        ['fix', 'U pomalého odeslání zůstává vidět, že se pracuje, dokud web neodpoví. Dřív to po 12 sekundách zmizelo.'],
    ]],
    ['version' => '2026.12.30.5', 'date' => '2026-12-30', 'title' => 'Spolehlivější čtení dokladů pomocí AI', 'items' => [
        ['fix', 'Podklady k vyúčtování a nabídky k opravě čte AI po jednom a stránka pokračuje sama. Dřív mohlo nahrání víc souborů naráz skončit chybou.'],
        ['fix', 'Stočné z faktury se přiřadí ke studené vodě. Když web službu nepozná, řekne to přímo u částky.'],
    ]],
    ['version' => '2026.12.30.4', 'date' => '2026-12-30', 'title' => 'Rychlejší založení bytů', 'image' => ['help/katastr-0-pocet.jpg', 'Založení bytů: pro začátek stačí zadat jejich počet.'], 'items' => [
        ['new', 'Při spuštění webu stačí na počítači zadat, kolik je v domě bytů. Podíly a vlastníky doplníte z katastru později.'],
        ['fix', 'Na telefonu web u jednotek rovnou řekne, že tento krok patří na počítač, a nechá Vás pokračovat dalšími kroky.'],
        ['fix', 'Pozdější import z katastru založené byty doplní, i když se vchody jmenují jinak. Dřív by je založil podruhé.'],
        ['fix', 'Návod na import říká, že jména vlastníků ukáže katastr jen po přihlášení.'],
    ]],
    ['version' => '2026.12.30.2', 'date' => '2026-12-30', 'title' => 'Snazší začátek na novém webu', 'items' => [
        ['fix', 'Kdo web založil a nastaví si heslo, pokračuje rovnou ve Spuštění webu. Připomene ho i úvodní stránka.'],
        ['fix', 'Když e-mail s odkazem na heslo nedorazí, jde poslat znovu, a dokud nemáte heslo, opravíte i překlep v adrese.'],
        ['fix', 'Prázdné číslo účtu se na stránce Kontakty neukazuje.'],
    ]],
    ['version' => '2026.12.30.1', 'date' => '2026-12-30', 'title' => 'Šest nových článků v Průvodci', 'image' => ['novinky/clanky-shromazdeni.jpg', 'Průvodce: nové články o plné moci, domovním řádu, kamerách, úvěru a vodoměrech.'], 'items' => [
        ['new', 'V Průvodci najdete vzor zápisu ze shromáždění i plné moci a co v nich musí být.'],
        ['new', 'Nové články vysvětlují domovní řád a hluk, kamery ve společných prostorách a úvěr na opravu domu včetně výpočtu na byt.'],
        ['new', 'Zjistíte také, zda musí Váš dům vyměnit vodoměry za dálkově odečitatelné.'],
    ]],
    ['version' => '2026.12.29.5', 'date' => '2026-12-29', 'title' => 'Rychlejší stránky ve větších domech', 'items' => [
        ['fix', 'V domech s desítkami bytů se dlouho načítaly Odečty, Závady, Přehled a nová zpráva sousedům. Teď se otevřou rychleji.'],
        ['fix', 'Stránka Odeslané e-maily a SMS po otevření neukázala skoro nic, dokud jste nezvolili období. Teď rovnou ukáže posledních 90 dní.'],
    ]],
    ['version' => '2026.12.29.4', 'date' => '2026-12-29', 'title' => 'Zmocněnec hlasuje ze svého účtu', 'image' => ['help/zastoupeni-4-shromazdeni.jpg', 'Zmocněnec na shromáždění online: vlastní hlas a zvlášť hlas za zastoupenou jednotku.'], 'items' => [
        ['new', 'Koho vlastník zmocní, ten za něj hlasuje na webu ze svého účtu: mobilem v sále, na shromáždění online i mimo zasedání. Nejdřív výbor plnou moc zkontroluje a potvrdí. Za každou zastoupenou jednotku se hlasuje zvlášť.'],
        ['new', 'U hlasování mimo zasedání web vlastníkovi plnou moc vyplní a podepsanou ji uloží k hlasování. Zapsat jde i papírový lístek, který podepsal zmocněnec.'],
        ['fix', 'Protokol hlasování uvádí jméno zmocněnce. Zápis upozorní, když u zastoupené jednotky plná moc chybí.'],
    ]],
    ['version' => '2026.12.29.3', 'date' => '2026-12-29', 'title' => 'Snazší web pro sousedy na telefonu', 'items' => [
        ['fix', 'Kdo má v domě víc bytů a hlasoval jen za jeden, toho web na druhý neupozornil. Teď výzva zmizí, až odpoví za všechny. Platí to i pro účast na shromáždění.'],
        ['fix', 'Po zapsání zmocněnce a potvrzení na klávesnici telefonu se mohlo uložit „Přijdu osobně“. Teď se uloží zastoupení.'],
        ['fix', 'Kdo znovu otevře pozvánku z e-mailu, dostane tlačítko pro přihlášení a pro nový odkaz. Dřív ho web poslal za výborem.'],
        ['fix', 'Nájemníkům web nepřipomíná účast na shromáždění, kterou potvrdit nemohou.'],
        ['fix', 'Hlasovací lístek má na telefonu větší volby a z pozvánky v Aktualitách vede tlačítko rovnou na potvrzení účasti.'],
    ]],
    ['version' => '2026.12.29.2', 'date' => '2026-12-29', 'title' => 'Snazší začátek a placení', 'items' => [
        ['fix', 'Po objednání edice přijdou údaje k platbě a odkaz na zálohovou fakturu i e-mailem. Dřív byly jen na obrazovce.'],
        ['fix', 'Kdo si edici zkouší a zaplatí dřív, o zbývající dny zdarma nepřijde. Zaplacený rok začne až po konci zkoušky.'],
        ['fix', 'Na telefonu si QR kód pro platbu za web uložíte jedním tlačítkem a načtete ho v aplikaci banky.'],
        ['fix', 'Krok Základní dokumenty při spuštění webu vedl na stránku, která stanovy odmítla. Teď vede tam, kde mají stanovy, domovní řád i zápis své místo.'],
        ['fix', 'Když soused odpoví na e-mail z webu, odpověď dostane správce webu domu. Dřív skončila ve schránce služby.'],
        ['fix', 'Správce webu, který v domě také bydlí, najde u hlasování tlačítko, kterým si k účtu přiřadí svůj byt a může hlasovat.'],
    ]],
    ['version' => '2026.12.29.1', 'date' => '2026-12-29', 'title' => 'Stažení údajů na žádost člověka', 'items' => [
        ['fix', 'Soubor s údaji člověka, který výbor stahuje na jeho žádost, má jen to, co výbor k vyřízení potřebuje. Úplný soubor si každý stáhne sám ve svém účtu.'],
        ['fix', 'Kontrolní komise údaje jednotlivých lidí nestahuje, vyřizuje je jen správce webu.'],
    ]],
    ['version' => '2026.12.28.10', 'date' => '2026-12-28', 'title' => 'Odstávky hostingu vedle servisního okna', 'items' => [
        ['fix', 'Některé noční odstávky serveru web neukázal, protože je hosting ohlásil hromadně pro víc serverů. Teď je pozná a předem na ně upozorní pruhem na všech stránkách.'],
        ['fix', 'Stránka Stav služby uvádí ohlášenou odstávku hostingu hned v části Servisní okno, i s tím, kdy bude.'],
    ]],
    ['version' => '2026.12.28.9', 'date' => '2026-12-28', 'title' => 'Přesnější čísla na stránce Stav služby', 'items' => [
        ['fix', 'Dostupnost měříme od 4. 12. 2026, ale stránka Stav služby počítala i dny předtím, a proto ukazovala o něco lepší čísla. Teď počítá jen dobu, kdy měření opravdu běželo. Údaj za 90 dní se objeví, až bude měření 90 dní běžet.'],
    ]],
    ['version' => '2026.12.28.8', 'date' => '2026-12-28', 'title' => 'Korespondenční adresy vlastníků', 'image' => ['novinky/korespondencni-adresy.jpg', 'Přehled vlastníků: kolik jich nemá korespondenční adresu a kam komu psát.'], 'items' => [
        ['new', 'V katastru bývá trvalá adresa, na které vlastník nemusí bydlet. Vlastník teď na webu zadá, kam mu má výbor psát, a import z katastru ji nepřepíše.'],
        ['new', 'Výbor vidí, kolika vlastníkům korespondenční adresa chybí. Zeptá se jich e-mailem jedním tlačítkem, nebo adresu zapíše sám.'],
    ]],
    ['version' => '2026.12.28.7', 'date' => '2026-12-28', 'title' => 'Ceny bez zbytečných dovětků o DPH', 'items' => [
        ['fix', 'U cen služby zůstávalo „bez DPH“, i když provozovatel není plátce DPH a cena je konečná. Teď je u ceny jen částka, kterou dům opravdu zaplatí: v ceníku, v Předplatném, u kreditu služeb i v nápovědě.'],
    ]],
    ['version' => '2026.12.28.6', 'date' => '2026-12-28', 'title' => 'Nastavení na telefonu ukazuje všechny části', 'items' => [
        ['fix', 'Na telefonu byla v Nastavení webu vidět jen první část a k ostatním se nedalo dostat. Teď část vyberete v řádku nahoře, například E-maily nebo Vzhled.'],
    ]],
    ['version' => '2026.12.28.5', 'date' => '2026-12-28', 'title' => 'Průvodce propojuje související články', 'image' => ['novinky/souvisejici-clanky.jpg', 'Konec článku o havárii v domě: odkazy na články o pojištění, rekonstrukci bytu a výběru dodavatele.'], 'items' => [
        ['new', 'Pod každým článkem v Průvodci najdete další, které s ním souvisejí. Od havárie se tak hned dostanete k pojištění domu.'],
        ['fix', 'Když sousedům pošlete odkaz na článek, ukáže se u něj fotka článku. Dřív byl odkaz bez obrázku.'],
    ]],
    ['version' => '2026.12.28.4', 'date' => '2026-12-28', 'title' => 'Články pro zahrádkáře a spolky', 'image' => ['novinky/clanky-zahradkari.jpg', 'Stránka pro zahrádkářské osady: seznam tří článků s fotkami.'], 'items' => [
        ['new', 'Zahrádkářské osady mají tři vlastní články: rozdělení vody a elektřiny, pacht pozemku od obce a členská schůze.'],
        ['new', 'Spolky mají také tři: svolání členské schůze, zápis se vzorem a seznam členů.'],
    ]],
    ['version' => '2026.12.28.3', 'date' => '2026-12-28', 'title' => 'Nahlášení nevhodného obsahu a zablokování člověka', 'image' => ['novinky/nahlaseni-obsahu.jpg', 'Nahlášený obsah v administraci: důvod hlášení, text příspěvku a tlačítka Smazat příspěvek a Ponechat.'], 'items' => [
        ['new', 'Lidé z domu mohou nahlásit nevhodný příspěvek v diskuzi nebo soukromé zprávy. Výbor dostane e-mail a hlášení vyřídí na jedné stránce.'],
        ['new', 'Souseda, který obtěžuje, si každý může zablokovat. Zprávy od něj nepřijdou a jeho příspěvky uvidí sbalené.'],
        ['new', 'Před prvním příspěvkem nebo zprávou každý potvrdí, že bude psát slušně. Hrubá slova web nepustí.'],
    ]],
    ['version' => '2026.12.28.2', 'date' => '2026-12-28', 'title' => 'Velká oprava od odhadu po záruku', 'image' => ['help/oprava-1-postup.jpg', 'Postup opravy: hotové kroky, krok na řadě a kdo o opravě rozhoduje.'], 'items' => [
        ['new', 'U každé opravy vidíte, co je hotové a co je na řadě. Web z ceny a počtu jednotek spočítá, jestli smí rozhodnout výbor, nebo musí shromáždění.'],
        ['new', 'Nahrajte nabídky firem najednou. AI z nich opíše cenu, termín, záruku a co v ceně není, Vy údaje zkontrolujete a uložíte. Platí se z kreditu služeb.'],
        ['new', 'AI srovná, jestli nabídky obsahují totéž, a navrhne, na co se firem zeptat. Firmu nedoporučuje.'],
        ['new', 'Opravu přidáte jedním tlačítkem do programu shromáždění, nebo o ní necháte hlasovat mimo zasedání. Návrh usnesení web připraví a výsledek převezme.'],
        ['new', 'Sousedů se na opravu zeptáte anketou. Když chcete, uvidí na stránce Opravy v domě, v jakém kroku oprava je, bez cen a nabídek.'],
        ['new', 'Při převzetí zapíšete vady a záruku, předávací protokol si vytisknete. Termíny vad i konec záruky připomene Co čeká.'],
    ]],
    ['version' => '2026.12.28.1', 'date' => '2026-12-28', 'title' => 'Pojistná částka, klíč příspěvků a evidence tržeb', 'image' => ['novinky/pojistna-castka.jpg', 'Pasport domu: pojistná částka, přepočet podle růstu cen staveb a dotaz pojišťovně.'], 'items' => [
        ['new', 'Pasport domu spočítá, o kolik pojistná částka zaostala za cenami staveb, a připraví dotaz pojišťovně. Připomene to i před výročím smlouvy (edice Standard).'],
        ['new', 'Plán oprav a Rozbor stanov upozorní, když příspěvky dělí jiný klíč než podíly. Určit ho může jen prohlášení vlastníka.'],
        ['new', 'Nový článek v Průvodci: evidence tržeb od 1. 1. 2027. Příspěvky a zálohy vlastníků se neevidují.'],
        ['new', 'U vymáhání dluhů a písemné výstrahy najdete, kdy je k žalobě potřeba rozhodnutí shromáždění.'],
    ]],
    ['version' => '2026.12.27.5', 'date' => '2026-12-27', 'title' => 'Průvodce rozdělený podle toho, pro koho je', 'image' => ['novinky/clanky-honebni.jpg', 'Stránka pro honební společenstva: seznam tří článků s fotkami.'], 'items' => [
        ['fix', 'Články v Průvodci jsou označené jako články pro výbory SVJ. Stránky pro honební společenstva, zahrádkáře a spolky je už nenabízejí.'],
        ['new', 'Honební společenstva mají první tři vlastní články: svolání valné hromady, hlasy podle hektarů a rozhodnutí mimo valnou hromadu.'],
    ]],
    ['version' => '2026.12.27.4', 'date' => '2026-12-27', 'title' => 'Ukázky webu i pro jiné než SVJ', 'image' => ['novinky/ukazky-oboru.jpg', 'Ukázkový web honebního společenstva: seznam členů s výměrou a počtem hlasů.'], 'items' => [
        ['new', 'Znáte honební společenstvo, zahrádkáře nebo spolek? V nabídce „Pro koho“ si mohou prohlédnout ukázku webu a nechat nám kontakt. Založit takový web zatím nejde.'],
        ['new', 'Kdo při založení webu zadá IČO honebního společenstva nebo spolku, dostane odkaz na jeho ukázku.'],
    ]],
    ['version' => '2026.12.27.3', 'date' => '2026-12-27', 'title' => 'Založení webu začíná náhledem', 'image' => ['novinky/zalozeni-nahled.jpg', 'První krok založení webu na telefonu: nalezený dům a náhled jeho webu.'], 'items' => [
        ['new', 'Před založením účtu uvidíte, jak by web Vašeho domu vypadal. Název, adresu a výbor převezme z veřejného rejstříku.'],
        ['fix', 'Dům najdete i podle ulice s číslem domu. Když přesné číslo v rejstříku není, web nabídne domy ve stejné ulici.'],
        ['fix', 'Formulář dole na úvodní stránce hledá i podle adresy, dosud přijal jen IČO.'],
    ]],
    ['version' => '2026.12.27.2', 'date' => '2026-12-27', 'title' => 'Vyúčtování: přesnější čtení dokladů', 'items' => [
        ['fix', 'Částka nebytového prostoru nebo garáže z dokladu se už nepřičte bytu se stejným číslem. Web ji vypíše jako jednotku, kterou nezná.'],
        ['fix', 'Faktura, která zasahuje i mimo zúčtovací období, má upozornění a do nákladů se sama nezapočte.'],
    ]],
    ['version' => '2026.12.27.1', 'date' => '2026-12-27', 'title' => 'Roční vyúčtování služeb spočítá web', 'image' => ['help/vypocet-3-vysledek.jpg', 'Výsledek výpočtu: náklady, zálohy a přeplatek nebo nedoplatek každé jednotky.'], 'items' => [
        ['new', 'Zadáte náklady domu, zálohy a odečty a web je rozdělí mezi jednotky. Upozorní, co chybí, a každé jednotce vytvoří vyúčtování v PDF (edice Premium).'],
        ['new', 'Nahrajte faktury, rozúčtování tepla nebo přehled záloh. AI z nich opíše čísla, web je přiřadí ke službám a jednotkám a Vy je jen potvrdíte. Platí se z kreditu služeb.'],
        ['new', 'Podklady jde vyplnit i ručně nebo v tabulce pro Excel. Vodu web převezme z odečtů, které už má.'],
        ['new', 'U každé jednotky vidíte návrh měsíční zálohy na další rok.'],
        ['fix', 'Obrázky v nápovědě jsou zase čitelné. Část jich byla od 23. prosince vybledlá nebo prázdná.'],
    ]],
    ['version' => '2026.12.26.1', 'date' => '2026-12-26', 'title' => 'Telefon: tabulky s popisky', 'items' => [
        ['fix', 'V knize pohledávek, zprávě o hospodaření a protokolech o hlasování je na telefonu u každého údaje napsáno, co znamená.'],
    ]],
    ['version' => '2026.12.24.8', 'date' => '2026-12-24', 'title' => 'Telefon: vyřízení posunem prstu a čtení bez signálu', 'image' => ['novinky/posun-prstem.jpg', 'Seznam Co čeká na telefonu: položka odsunutá doleva ukazuje tlačítka Odložit a Vyřízeno.'], 'items' => [
        ['new', 'V seznamech Co čeká, Závady, Žádosti obyvatel a Faktury odsuňte položku doleva a rovnou ji vyřiďte. Tlačítka zůstala.'],
        ['new', 'Žádost obyvatele jde schválit přímo v seznamu. Hned v řádku vidíte, o co žádá.'],
        ['new', 'Hlášení závady začíná fotkou a přiložené fotky vidíte v náhledu. Rozepsaný text zůstane v telefonu, i když aplikaci zavřete.'],
        ['new', 'Web otevřený z plochy telefonu si uloží úvod, Můj byt, kontakty, termíny a aktuality ke čtení bez signálu. Odhlášením se z telefonu smažou.'],
    ]],
    ['version' => '2026.12.24.7', 'date' => '2026-12-24', 'title' => 'Web na ploše se chová víc jako aplikace', 'image' => false, 'items' => [
        ['new', 'Ikona webu na ploše telefonu ukazuje číslo: výboru, kolik věcí čeká na vyřízení, obyvateli, co čeká na něj. Na iPhonu je potřeba mít povolená upozornění.'],
        ['new', 'Stažením stránky dolů se v aplikaci z plochy iPhonu načte čerstvý obsah. Po delší době se obnoví sám, rozepsaný formulář zůstane.'],
        ['new', 'Na klepnutí web zareaguje hned. Když je připojení pomalé, ukáže obrys další stránky.'],
    ]],
    ['version' => '2026.12.24.6', 'date' => '2026-12-24', 'title' => 'Telefon: obrázky a přílohy jdou zavřít', 'items' => [
        ['fix', 'Obrázek nebo příloha se ve webu přidaném na plochu telefonu otevře v okně s tlačítky Zavřít a Sdílet. Dosud z ní nevedla cesta zpět.'],
        ['fix', 'Mezi fotkami jedné galerie nebo jedné závady přejdete na telefonu posunem prstu do strany.'],
    ]],
    ['version' => '2026.12.24.5', 'date' => '2026-12-24', 'title' => 'Čísla v menu ukážou, kde něco čeká', 'image' => ['novinky/cisla-v-menu.jpg', 'Nabídka Vše na telefonu: u položky Kontakty je číslo 1.'], 'items' => [
        ['new', 'U každé stránky, kde je něco k vyřízení, je v menu číslo, na telefonu i na počítači. Zmizí, jakmile věc vyřídíte.'],
        ['new', 'Do seznamu Co čeká přibyla nová hlášení závad, žádosti o přiřazení k jednotce, ověření funkce ve výboru, nespárované platby, odečty ke schválení, změny v katastru a další.'],
        ['new', 'Obyvatelé vidí v menu číslo u hlasování, ankety, termínu s potvrzením účasti, nedoplatku, vyúčtování k potvrzení a zpráv.'],
    ]],
    ['version' => '2026.12.24.4', 'date' => '2026-12-24', 'title' => 'Čitelná nápověda a odkazy v záhlaví', 'items' => [
        ['fix', 'V nápovědě zmizel nečitelný zelený text z barevného záhlaví. Co je na návodu ověřené, najdete pod ním.'],
        ['fix', 'Odkazy v barevném záhlaví jsou zase vidět, třeba „Jak na to?“ ve Vyúčtování a odkazy na stránce Můj účet.'],
    ]],
    ['version' => '2026.12.24.3', 'date' => '2026-12-24', 'title' => 'Brigáda na jeden formulář', 'image' => ['novinky/brigada.jpg', 'Formulář Nová brigáda na telefonu: název, datum, místo a úkoly.'], 'items' => [
        ['new', 'Brigádu založíte jedním formulářem: kdy, kde a co se bude dělat. Termín v kalendáři domu vznikne sám a obyvatelé se přihlásí na úkol.'],
        ['fix', 'Stránka Brigády ukazuje jen brigády. Dosud se do ní pletly všechny termíny domu.'],
        ['fix', 'Prázdné seznamy (Aktuality, Kontakty, Dodavatelé…) nemají na telefonu druhé tlačítko pro přidání, stačí +.'],
        ['fix', 'Šipka zpět z podrobnosti vrátí na seznam i tehdy, když ji otevřete podruhé.'],
    ]],
    ['version' => '2026.12.24.2', 'date' => '2026-12-24', 'title' => 'Telefon: šipka zpět a nový záznam vždy pod tlačítkem +', 'items' => [
        ['fix', 'Na telefonu je v hlavičce šipka zpět, která Vás vrátí na stránku, ze které jste přišli. Dosud byla jen na některých stránkách.'],
        ['fix', 'V Plánu oprav, Schůzích výboru, Vyúčtování, Fotogalerii, Skupinách příjemců a na dalších stránkách se na telefonu nový záznam přidává tlačítkem + ve spodní liště jako jinde.'],
        ['fix', 'Výbor založí anketu, aktualitu, termín, fakturu a další záznamy tlačítkem + i ze stránek, které vidí obyvatelé.'],
    ]],
    ['version' => '2026.12.24.1', 'date' => '2026-12-24', 'title' => 'Telefon: hlavička pod hodinami a zavírání nabídek stažením', 'items' => [
        ['fix', 'Nabídky, které na telefonu vyjíždějí odspodu, jdou zavřít stažením prstem dolů. Dosud reagovaly jen na klepnutí mimo.'],
        ['fix', 'Web připnutý na ploše iPhonu: hlavička s hledáním a nastavením už není schovaná pod hodinami a baterií.'],
    ]],
    ['version' => '2026.12.23.10', 'date' => '2026-12-23', 'title' => 'Telefon: menu nemizí a asistent má tlačítko na očích', 'items' => [
        ['fix', 'Na iPhonu se stránka po klepnutí do pole už sama nepřiblíží, takže spodní menu zůstane na místě.'],
        ['fix', 'V AI asistentovi na telefonu už spodní menu nezakrývá pole pro otázku a tlačítko Odeslat.'],
    ]],
    ['version' => '2026.12.23.9', 'date' => '2026-12-23', 'title' => 'Klidnější přechody mezi stránkami', 'items' => [
        ['fix', 'Uvítání po přihlášení a přechody mezi stránkami jsou pomalejší a na větší obrazovce už jen neprobliknou.'],
        ['fix', 'Vánoční světýlka na telefonu už při posunu stránky netáhnou přes obsah barevný pruh.'],
        ['fix', 'Obsah všech stránek administrace začíná vlevo na stejném místě, při přepínání záložek už neskáče do středu.'],
        ['fix', 'Odkaz zpět mají jen podrobnosti a formuláře. Stránky, které otevíráte z menu nebo záložkou, ho už nemají.'],
    ]],
    ['version' => '2026.12.23.8', 'date' => '2026-12-23', 'title' => 'Uvítání po přihlášení a plynulé přechody', 'image' => false, 'items' => [
        ['new', 'Po přihlášení Vás web pozdraví jménem a barva domu plynule přejde v záhlaví úvodní stránky.'],
        ['new', 'Stránky na telefonu i počítači na sebe plynule navazují: název, na který klepnete, se promění v nadpis stránky a vybraná položka menu přejede na nové místo. Kdo má v zařízení omezený pohyb, uvidí stránky přepnout jako dřív.'],
    ]],
    ['version' => '2026.12.23.7', 'date' => '2026-12-23', 'title' => 'Jedno hledání a méně tlačítek na telefonu', 'items' => [
        ['fix', 'Tlačítko + ve spodní liště administrace nabídne na telefonu jako první to, co se přidává na otevřené stránce, třeba Nová jednotka nebo Nový kontakt. Stejné tlačítko v záhlaví stránky se už neopakuje.'],
        ['fix', 'Na telefonu je hledání na jednom místě: lupa nahoře na každé stránce prohledá celý web i text v dokumentech. Pole pro hledání na jednotlivých stránkách a u tabulek proto na telefonu zmizela, filtry podle sloupců zůstaly.'],
        ['fix', 'Vánoční světýlka zůstávají na telefonu pod hlavičkou i při posunu stránky dolů.'],
        ['fix', 'Kategorie dokumentů a další filtry s mnoha volbami zabírají na telefonu jediný řádek. Klepnutím se otevře výběr.'],
    ]],
    ['version' => '2026.12.23.6', 'date' => '2026-12-23', 'title' => 'Úhlednější Můj byt a vánoční výzdoba na telefonu', 'items' => [
        ['fix', 'Texty jako „Zatím žádné“ na stránce Můj byt už nemají těsný šedý podklad, který vypadal, že se do něj nevejdou.'],
        ['fix', 'Vánoční světýlka na telefonu visí na barvě domu, už nedělají bílý pruh pod hlavičkou.'],
    ]],
    ['version' => '2026.12.23.5', 'date' => '2026-12-23', 'title' => 'Přehled na telefonu bez dvojích tlačítek', 'items' => [
        ['fix', 'Na telefonu už Přehled administrace neopakuje tlačítka, která nabízí + ve spodní liště. Pod + je nově i Přidat obyvatele.'],
        ['fix', 'Upozornění nad nadpisem, třeba na konec předplatného, už na telefonu neroztrhne barevné záhlaví stránky.'],
    ]],
    ['version' => '2026.12.23.4', 'date' => '2026-12-23', 'title' => 'Web v telefonu jako aplikace', 'image' => ['novinky/telefon.jpg', 'Web domu na telefonu: úvod se spodní lištou a otevřená nabídka Vše s dlaždicemi'], 'items' => [
        ['new', 'Na telefonu a tabletu má web i administrace jedinou lištu dole. Obyvatel v ní má Domů, Můj byt, Dům a Vše, výbor Přehled, Lidé, Finance a Vše. Menu už není nahoře, dole a uvnitř stránky zároveň.'],
        ['new', 'Tlačítko + uprostřed lišty otevře to, co se dělá nejčastěji: nahlásit závadu, zapsat odečet nebo napsat zprávu, ve výboru přidat aktualitu, nahrát fakturu nebo svolat shromáždění.'],
        ['new', 'Pod ozubeným kolem nahoře je Nastavení: účet, jazyk, upozornění do telefonu, vzhled webu a odhlášení. Další stránky téže oblasti otevře v administraci šipka u nadpisu, záložky už neujíždějí mimo obrazovku.'],
    ]],
    ['version' => '2026.12.23.3', 'date' => '2026-12-23', 'title' => 'Vzhled webu s přepínači', 'image' => ['novinky/vzhled-webu.jpg', 'Panel Vzhled webu na telefonu s přepínači Tmavý režim a Podle zařízení a s výběrem barvy'], 'items' => [
        ['new', 'Vzhled webu v patičce (na telefonu v Nastavení) je nově přehledné nastavení s přepínači: Tmavý režim, Podle zařízení a v prosinci i Vánoční výzdoba. Na telefonu vyjede odspodu. Každý si ho nastaví sám pro sebe a přihlášenému se volba uloží k účtu, takže platí na telefonu i počítači.'],
        ['new', 'Od edice Standard si v něm každý může zvolit i vlastní barvu webu z deseti. Změní se jen jemu, ostatní dál vidí barvu, kterou vybral výbor.'],
    ]],
    ['version' => '2026.12.23.2', 'date' => '2026-12-23', 'title' => 'Nové přihlášení', 'image' => ['novinky/prihlaseni.jpg', 'Přihlašovací obrazovka webu domu: vlevo barva domu s nápisem Vítejte doma, vpravo pole E-mail a Heslo'], 'items' => [
        ['new', 'Přihlášení má nový vzhled v barvě Vašeho domu, na počítači i v telefonu. Při první návštěvě se krátce rozevře, příště je formulář hned. Kdo má v zařízení omezený pohyb, uvidí ho rovnou.'],
        ['new', 'Stejně vypadá i zapomenuté heslo, přihlášení odkazem z e-mailu, pozvánka a zadání kódu dvoufázového ověření. Způsob přihlášení ani hesla se nemění.'],
    ]],
    ['version' => '2026.12.23.1', 'date' => '2026-12-23', 'title' => 'E-mail o vyřešené závadě', 'image' => false, 'items' => [
        ['new', 'Když výbor označí závadu jako vyřešenou, obyvatel, který ji nahlásil, dostane e-mail. Dosud se to dozvěděl jen z upozornění do telefonu, pokud ho měl zapnuté, nebo až na webu. Pokud závada trvá, stačí na e-mail odpovědět a hlášení se znovu otevře.'],
    ]],
    ['version' => '2026.12.22.3', 'date' => '2026-12-22', 'title' => 'Výběr dodavatele u opravy', 'items' => [
        ['new', 'U opravy ve stavu Poptávka si výbor zapíše oslovené firmy a jejich nabídky: cenu bez DPH, termín, záruku, soubor s nabídkou a poznámku. Web nabídky porovná a slovem vyznačí nejnižší cenu a nejkratší termín.'],
        ['new', 'Tlačítko Vybrat dodavatele převezme firmu a cenu do opravy a zapíše důvod výběru. K tomu je Záznam o výběru dodavatele k tisku – podklad pro shromáždění nebo kontrolní komisi, že výbor vybíral z více nabídek.'],
        ['new', 'Text poptávky pro firmy umí z popisu opravy navrhnout AI pomocník (platí se z kreditu služeb).'],
    ]],
    ['version' => '2026.12.22.2', 'date' => '2026-12-22', 'title' => 'Výpis z banky ve formátu XML camt.053', 'image' => ['help/jina-banka-1-ucet.jpg', 'Bankovní účty: založení účtu u jiné banky a nahrání výpisu, mezi formáty je CAMT.053 (XML)'], 'items' => [
        ['new', 'Párování plateb z výpisu (Bankovní účty → Nahrát výpis z banky) nově čte i výpis ve formátu XML camt.053, který banky nabízejí jako export pro účetnictví. Web z něj vezme příchozí platby, podle variabilního symbolu je přiřadí k jednotkám a už načtené platby při opakovaném nahrání přeskočí.'],
    ]],
    ['version' => '2026.12.22.1', 'date' => '2026-12-22', 'title' => 'Odměny výboru od ledna 2027', 'items' => [
        ['new', 'Průvodce Odměny výboru a JMHZ a lednová připomínka hlášení nově říkají, co se od ledna 2027 mění: z malých odměn se místo zvláštní sazby sráží záloha na daň, nové částky pro nemocenské pojištění podle Sbírky zákonů a nová struktura hlášení za rok 2027. Vše s odkazem na předpisy, aby to výbor mohl předat účetní.'],
    ]],
    ['version' => '2026.12.21.2', 'date' => '2026-12-21', 'title' => 'Nový vzhled webu domu i administrace', 'items' => [
        ['new', 'Web domu má nový, čitelnější vzhled: větší nadpisy, jedno dobře čitelné písmo, klidné plochy a přehledné dlaždice na úvodu a na stránce Můj byt. Stejně vypadá na počítači i v telefonu, ve světlém i tmavém režimu.'],
        ['new', 'Administrace, partnerský portál i web služby jsou ve stejném vzhledu – stejná tlačítka, formuláře a tabulky všude, takže se výbor nemusí učit nic nového.'],
        ['new', 'Web domu má jeden vzhled a deset barev. Barvu Les má každý dům, dalších devět barev je od edice Standard (Nastavení → Vzhled webu). Dřívější šablony vzhledu a styl Glassy skončily; obsah webu ani nastavení domu se tím nemění.'],
    ]],
    ['version' => '2026.12.21.1', 'date' => '2026-12-21', 'title' => 'Porušení pravidel domu a písemná výstraha', 'items' => [
        ['new', 'Hlášení porušení domovního řádu teď výbor přiřadí k jednotce, které se týká. U jednotky má přehled hlášení a tlačítko Písemná výstraha: web připraví výstrahu podle občanského zákoníku k tisku (důvod, lhůta nejméně 30 dnů), zapíše den doručení a po uplynutí lhůty připomene v Co je potřeba, co dál.'],
    ]],
    ['version' => '2026.12.20.8', 'date' => '2026-12-20', 'title' => 'Spolehlivější provoz webů domů', 'items' => [
        ['fix', 'Opravené chyby, kvůli kterým na webu domu mohly selhat AI asistent, překlady, přehled domu, stránky Předání a Ochrana údajů nebo obnova ze zálohy. Úplná záloha nově obsahuje všechna data domu.'],
        ['fix', 'Delší označení vchodu nebo podlaží jednotky (až 20 znaků) se už uloží.'],
    ]],
    ['version' => '2026.12.20.7', 'date' => '2026-12-20', 'title' => 'Svolání shromáždění ve čtyřech krocích', 'image' => ['help/svolat-2-program.jpg', 'Průvodce svoláním shromáždění, krok Program: obvyklé body s návrhem usnesení'], 'items' => [
        ['new', 'Průvodce „Svolat shromáždění“: termín a forma, program s obvyklými body, podklady a pozvánka. Pozvánku složí z předchozích kroků, rozešle vlastníkům e-mailem a může ji zveřejnit i jako aktualitu. Hlídá lhůtu podle stanov a povinný obsah pozvánky.'],
        ['new', 'Nastavení webu je rozdělené do záložek (Dům, Vzhled, Obyvatelé a menu, E-maily, Shromáždění, AI, Ochrana údajů). Každá záložka ukládá jen svá pole.'],
        ['fix', 'Stránka přihlášek na shromáždění už na počítači nepřetéká do strany.'],
    ]],
    ['version' => '2026.12.20.6', 'date' => '2026-12-20', 'title' => 'Hlasování a platby na pár klepnutí', 'items' => [
        ['new', 'Hlasování per rollam se spouští a oznamuje vlastníkům e-mailem jedním tlačítkem. Lhůta 15 dní a většina všech hlasů jsou předvyplněné podle zákona, náhled ukáže hlasování tak, jak ho uvidí vlastník.'],
        ['new', 'Vlastník hlasuje z úvodní stránky na dvě klepnutí, bez dalšího potvrzovacího okna.'],
        ['new', 'Platba z telefonu: QR kód jde uložit do telefonu a v aplikaci banky načíst z galerie, údaje k platbě se zkopírují jedním tlačítkem.'],
        ['new', 'Faktura začíná souborem a vyplněním pomocí AI, dodavatel je jedno pole s nabídkou z evidence. Seznam výdajů má jeden filtr.'],
        ['new', 'Na telefonu má administrace dole lištu Přehled, Napsat, Lidé, Finance a Vše. Při nahrání dokumentu se předvyplní název a navrhne kategorie, Smazat je v nabídce „…“.'],
    ]],
    ['version' => '2026.12.20.5', 'date' => '2026-12-20', 'title' => 'Stav plateb bytu vidí jen vlastník', 'items' => [
        ['fix', 'Nájemník už na webu nevidí nedoplatek ani přeplatek bytu, platby z účetnictví ani knihu pohledávek. Je to informace pro vlastníka, který si ji s nájemníkem vyřídí sám. Měsíční zálohu a QR kód k její platbě nájemník vidí dál.'],
    ]],
    ['version' => '2026.12.20.4', 'date' => '2026-12-20', 'title' => 'Jedna stránka pro závady a jednodušší správa lidí', 'image' => ['help/pozvani-6-kdo-to-je.jpg', 'Formulář uživatele s jedním výběrem „Kdo to je“: vlastník, nájemník, člen výboru, předseda, kontrolní komise, správcovská firma'], 'items' => [
        ['new', 'Obyvatel hlásí závadu na jedné stránce. Nejdřív vybere, zda je ve společných prostorách (řeší výbor), nebo v jeho bytě (dostane ji vlastník, nebo nájemník). Všechna svoje hlášení vidí v jednom seznamu se stavem. Zprávu mezi vlastníkem a nájemníkem jde dál napsat zvlášť.'],
        ['new', 'U uživatele se místo role, vztahu k domu a funkce vybírá jen „Kdo to je“ (vlastník, nájemník, člen výboru, předseda, kontrolní komise, správce webu). Vlastníka jde založit a pozvat rovnou z formuláře jednotky.'],
        ['new', 'Výbor v Kontaktech se skládá z účtů s funkcí. U každého člena výbor jen zaškrtne, zda zveřejnit telefon a e-mail. Dřívější ruční kontakty výboru se převedly a nic se neztratilo.'],
        ['new', 'Pracovník správcovské firmy přepne mezi spravovanými domy přímo v horní liště administrace a zůstane na stejné stránce.'],
    ]],
    ['version' => '2026.12.20.3', 'date' => '2026-12-20', 'title' => 'Přehlednější menu a přehled', 'image' => ['help/kokpit-1-prehled.jpg', 'Přehled administrace: rychlé akce nahoře, pod nimi Co čeká a Stav domu v číslech'], 'items' => [
        ['new', 'Přehled administrace začíná rychlými akcemi a ukazuje pět nejnaléhavějších věcí z Co je potřeba. Stejná věc se na něm už neopakuje několikrát.'],
        ['new', 'Rok výboru a průvodce nastavením webu jsou na stránce Co je potřeba. Předplatné je v Nastavení vedle Kreditu služeb a Plán oprav v Technické správě vedle Revizí.'],
        ['new', 'Na stránce Platby je jedno tlačítko Aktualizovat stav plateb: z účetnictví, nahraným výpisem, nebo automaticky z banky. Nastavení banky je jen v Bankovních účtech a stránka Plateb je o polovinu kratší.'],
        ['new', 'Menu obyvatele je ve čtyřech skupinách: Můj byt, Dům, Hlášení a žádosti a Hlasování. U závad je vysvětleno, co patří do společných prostor a co do bytu.'],
    ]],
    ['version' => '2026.12.20.2', 'date' => '2026-12-20', 'title' => 'Méně klikání pro výbor i obyvatele', 'items' => [
        ['new', 'U nevyřešené závady je tlačítko Vyřešeno: jedním klepnutím ji výbor uzavře, zapíše se do historie a autor dostane upozornění.'],
        ['new', 'U nové aktuality stačí zaškrtnout Rozeslat e-mailem obyvatelům. Aktualita jen pro vlastníky odejde jen vlastníkům, naplánovaná aktualita se rozešle až při zveřejnění.'],
        ['new', 'Nápověda ke stránce je malé tlačítko „?“ vedle nadpisu a otevře se přes stránku, takže už neodsouvá obsah.'],
        ['new', 'Na stránce Můj byt je karta Vyúčtování s dokumenty vyúčtování služeb.'],
        ['new', 'Kontakty na výbor jsou na webu domu pohromadě v jednom seznamu Výbor SVJ, bez opakování.'],
        ['fix', 'Po nastavení nového hesla je obyvatel rovnou přihlášený (nebo pokračuje k ověření druhým krokem) a nemusí se přihlašovat znovu.'],
        ['fix', 'Nájemník už nevidí výzvu k doplacení nedoplatku bytu ani platební údaje k němu; ty jsou pro vlastníka.'],
    ]],
    ['version' => '2026.12.20.1', 'date' => '2026-12-20', 'title' => 'Krátkodobé pronájmy bytů', 'image' => ['help/zadosti-6-kratkodobe.jpg', 'Přehled krátkodobě pronajímaných bytů s kontaktem pro výbor a tím, co říká občanský zákoník'], 'items' => [
        ['new', 'Vlastník v žádosti „Nahlášení pronájmu nebo podnájmu“ nově vybere, zda byt pronajímá dlouhodobě, nebo krátkodobě turistům, a uvede kontakt pro výbor. Výbor má krátkodobě pronajímané byty s kontakty pohromadě na stránce Žádosti obyvatel – ví, komu volat, když hosté ruší.'],
    ]],
    ['version' => '2026.12.19.2', 'date' => '2026-12-19', 'title' => 'Stavební řízení: přesnější pravidlo pro pozdní námitky', 'items' => [
        ['fix', 'Stránka Stavební řízení a připomínka v Co je potřeba nově přesně říkají, kdy stavební úřad přihlédne k námitkám podaným po lhůtě: jen tehdy, týkají-li se podkladů doplněných do řízení později (§ 190 odst. 1 stavebního zákona). Dosud uváděly, že „jen výjimečně“.'],
        ['new', 'V Průvodci pro výbory je nový článek Námitky ve stavebním řízení: kdy společenství zastupuje vlastníky jednotek, kdy dává souhlas se stavbou na domě, jak dlouhá je lhůta a co musí námitka obsahovat.'],
    ]],
    ['version' => '2026.12.19.1', 'date' => '2026-12-19', 'title' => 'Podklady pro platební rozkaz', 'items' => [
        ['new', 'Na stránce Vymáhání dluhu jsou nově Podklady pro platební rozkaz: na jednom místě k tisku věřitel a dlužník, jistina po splatnosti, usnesení shromáždění o zálohách, neuhrazené pohledávky, přijaté platby a odeslané upomínky a výzvy. Usnadní práci advokátovi i podání návrhu soudu.'],
    ]],
    ['version' => '2026.12.18.1', 'date' => '2026-12-18', 'title' => 'Vymáhání dluhů krok za krokem', 'items' => [
        ['new', 'U dlužníka v Knize pohledávek je nově tlačítko Vymáhání: přehled dluhu, doporučený další krok a průběh případu (výzva, dohoda o splátkách, návrh soudu, exekuce, insolvence). Web připraví výzvu před podáním návrhu k tisku – text jde upravit a uhladit pomocí AI.'],
        ['new', 'Co je potřeba hlídá promlčení: půl roku předem upozorní, že se nejstarší neuhrazená záloha dlužníka promlčí, dokud výbor nezapíše podání návrhu soudu.'],
    ]],
    ['version' => '2026.12.17.3', 'date' => '2026-12-17', 'title' => 'Stažení dokumentu v telefonu a rozbalené menu administrace', 'items' => [
        ['fix', 'Šipka u dokumentu už v telefonu neotevře PDF tak, že se z něj nedá vrátit. Na Androidu se soubor rovnou stáhne a stránka zůstane, kde byla. Na iPhonu se otevře náhled ve webu s tlačítkem Zpět a tlačítko Stáhnout nabídne uložení do Souborů.'],
        ['fix', 'Menu administrace má všechny oblasti zase rozbalené, takže stránku najdete, i když si nepamatujete, kam patří. Klepnutí na název oblasti ji sbalí; klepnutí na sbalenou oblast ji rozbalí a otevře její první stránku.'],
    ]],
    ['version' => '2026.12.17.2', 'date' => '2026-12-17', 'title' => 'Stažení dokumentu na iPhonu', 'items' => [
        ['fix', 'Šipka u dokumentu (a tlačítko Stáhnout v náhledu) soubor v telefonu stáhne. Dřív se PDF na iPhonu jen otevřelo v nové kartě. Klepnutí na název dokumentu ho dál otevře k prohlížení.'],
    ]],
    ['version' => '2026.12.17.1', 'date' => '2026-12-17', 'title' => 'Odměny výboru a JMHZ v roce 2027', 'items' => [
        ['new', 'Průvodce Odměny výboru a JMHZ nově shrnuje, co se mění od ledna 2027: vyšší rozhodný příjem podle České správy sociálního zabezpečení a termín prvního hlášení roku. Připomínka hlášení v Co je potřeba na změny v lednu a únoru upozorní.'],
    ]],
    ['version' => '2026.12.16.1', 'date' => '2026-12-16', 'title' => 'Stavební řízení: lhůta pro námitky', 'items' => [
        ['new', 'Nová stránka Stavební řízení (Rozhodování): když stavební úřad pošle společenství vyrozumění o zahájení řízení, výbor si ho zapíše a web lhůtu pro námitky připomene v Co je potřeba. Společenství ve stavebním řízení zastupuje vlastníky jednotek a na námitky je obvykle jen 10 dnů; stránka stručně vysvětluje, co platí.'],
    ]],
    ['version' => '2026.12.15.5', 'date' => '2026-12-15', 'title' => 'Menu administrace na jedno klepnutí', 'items' => [
        ['fix', 'Klepnutí na oblast v menu administrace (Přehled, Finance…) rovnou otevře její první stránku. Dřív se oblast jen rozbalila a bylo potřeba klepnout znovu.'],
    ]],
    ['version' => '2026.12.15.4', 'date' => '2026-12-15', 'title' => 'Opravy přehledu a úvodu pro nájemníky', 'items' => [
        ['fix', 'Velké částky v přehledu administrace (například fond oprav v milionech) se vejdou do dlaždice a nepřetékají.'],
        ['fix', 'Nájemníkům se na úvodní stránce už neukazuje „Hlasování čeká na Váš hlas“ – hlasují vlastníci za své jednotky.'],
    ]],
    ['version' => '2026.12.15.3', 'date' => '2026-12-15', 'title' => 'Aktuality a dokumenty jen pro vlastníky', 'items' => [
        ['new', 'U aktuality i dokumentu můžete zvolit „Jen vlastníci“. Nájemníci je na webu neuvidí a nepřijde jim k nim upozornění do telefonu ani zmínka v týdenním souhrnu.'],
    ]],
    ['version' => '2026.12.15.2', 'date' => '2026-12-15', 'title' => 'Překlad oznámení do ukrajinštiny, angličtiny a vietnamštiny', 'items' => [
        ['new', 'U aktuality a hromadného e-mailu přidá AI pomocník pod český text překlad do ukrajinštiny, angličtiny nebo vietnamštiny. Funguje ve všech edicích a platí se z kreditu služeb; český text zůstane, jak jste ho napsali.'],
    ]],
    ['version' => '2026.12.15.1', 'date' => '2026-12-15', 'title' => 'Dálkové odečty: definice měřidla od 1. 1. 2027', 'items' => [
        ['new', 'Kontrola připravenosti na dálkové odečty nově vysvětluje, jaké měřidlo se od 1. 1. 2027 počítá jako dálkově odečitatelné, a nabízí hotový text dotazu pro odečtovou firmu. Až firma shodu potvrdí, odškrtnete si to v kontrolním seznamu.'],
    ]],
    ['version' => '2026.12.13.4', 'date' => '2026-12-13', 'title' => 'Nápověda k novým obrazovkám, AI u dalších textů a překlady', 'items' => [
        ['new', 'Nové návody se snímky: Kokpit výboru, upozornění a Rok výboru; Profil a pasport domu; postup, když shromáždění není usnášeníschopné. Odkaz na návod je přímo na obrazovce, které se týká.'],
        ['new', 'Pomoc AI s textem je nově i u pasportu domu, zápisu ze schůze výboru, odpovědi na žádost, oprav a úkolů. Kde dům nemá kredit, web řekne, co AI udělá a kolik to stojí.'],
        ['new', 'Hospodaření domu, účty domu a hlasování z telefonu jsou přeložené do angličtiny, slovenštiny, ukrajinštiny a vietnamštiny.'],
        ['fix', 'Nahrání stavů účtů z účetnictví už nesmaže datum poslední upomínky.'],
        ['fix', 'Stránka Můj byt nabízí vyúčtování jen v edici, která ho obsahuje.'],
    ]],
    ['version' => '2026.12.13.3', 'date' => '2026-12-13', 'title' => 'Kniha pohledávek, porovnání let a účty domu pro vlastníky', 'image' => ['help/hospodareni-3-porovnani.jpg', 'Porovnání let: opravy, úklid, výdaje a příjmy celkem a fond oprav za dva roky vedle sebe'], 'items' => [
        ['new', 'Kniha pohledávek domu: u každé jednotky vidíte, kolik zbývá uhradit, kolik je po splatnosti a jak dlouho (do 30 dnů, 31–90 dnů, přes 90 dnů). Najdete ji v Platby na jednotku; jde stáhnout jako tabulka nebo vytisknout pro schůzi výboru.'],
        ['new', 'Vlastník si u svého bytu otevře celou knihu pohledávek po letech: předpisy a vyúčtování se splatností, úhradou a tím, co zbývá, a přijaté platby.'],
        ['new', 'Konto bytu jde nahrát tabulkou z jakéhokoli účetnictví, nejen z POHODY. Správce nebo účetní uloží pohledávky a platby do tabulky CSV; web před uložením ukáže náhled a řádky s chybou.'],
        ['new', 'Porovnání let ve zprávě o hospodaření: výdaje podle kategorií, příjmy a fond oprav za poslední zveřejněné roky vedle sebe se změnou proti loňsku. Vidí ho výbor i vlastníci.'],
        ['new', 'Pohyby na účtech domu pro vlastníky: zapnete je v Hospodaření za rok. Vlastník vidí datum, částku a druh pohybu, u výdaje dodavatele z faktury; kdo platil zálohy, se neukazuje.'],
    ]],
    ['version' => '2026.12.13.2', 'date' => '2026-12-13', 'title' => 'Webhooky a AI asistent pro obyvatele', 'items' => [
        ['new', 'Webhooky: web sám dá vědět správcovské firmě nebo Vaší automatizaci, když přibude aktualita, dokument, termín nebo závada, změní se stav závady nebo začne či skončí hlasování. Nastavíte je v Administrace → API a napojení; zpráva nenese jména ani kontakty obyvatel.'],
        ['new', 'Obyvatel si může připojit vlastního AI asistenta a ptát se ho na zálohy, stav plateb, odečty a vyúčtování svého bytu. Asistent vidí jen jeho jednotky a nic nemění; adresu najde obyvatel na stránce Můj byt. Výbor to může vypnout v API a napojení.'],
        ['new', 'AI asistent výboru (MCP) umí nově na Váš pokyn zapsat odečty měřidel a předpisy a platby do konta bytu – když mu to při připojení výslovně povolíte.'],
    ]],
    ['version' => '2026.12.13.1', 'date' => '2026-12-13', 'title' => 'Upozornění v horní liště administrace', 'image' => ['help/kokpit-2-zvonek.jpg', 'Upozornění v horní liště: seznam Čeká na výbor s revizemi po termínu'], 'items' => [
        ['new', 'V horní liště administrace je nově zvonek s počtem věcí, které čekají na výbor po termínu nebo tento týden. Po klepnutí ukáže prvních pět a odkaz na stránku Co je potřeba, takže je máte po ruce z každé stránky administrace.'],
        ['new', 'Do hledání v administraci skočíte klávesou „/“.'],
    ]],
    ['version' => '2026.12.12.7', 'date' => '2026-12-12', 'title' => 'Pasport domu a hlídání ověření měřidel', 'image' => ['help/profil-2-pasport.jpg', 'Pasport domu: energetický průkaz, pojišťovna a výročí pojistné smlouvy'], 'items' => [
        ['new', 'V části Revize a údržba je nový Pasport domu: rok výstavby, konstrukce, střecha, fasáda, rozvody, vytápění, energetický průkaz a pojištění na jednom místě. Hodí se při předání agendy novému výboru i pro pojišťovnu a banku. Jde vytisknout nebo uložit jako PDF.'],
        ['new', 'Web nově hlídá tři další data: konec platnosti energetického průkazu (půl roku předem), výročí pojistné smlouvy (60 dní předem) a konec ověření měřidel (půl roku předem). Uvidíte je v kokpitu, na stránce Co je potřeba a na časové ose roku.'],
        ['new', 'Doporučení od AI na stránce Co je potřeba se nově připravuje jednou měsíčně, vždy prvního dne, a zůstává zdarma. U funkcí s AI web nově předem řekne, co AI udělá a kolik to stojí, když na ni v kreditu služeb nic nezbývá.'],
    ]],
    ['version' => '2026.12.12.6', 'date' => '2026-12-12', 'title' => 'Rok výboru na časové ose', 'image' => ['help/kokpit-3-rok.jpg', 'Rok výboru: povinnosti, revize a shromáždění na jedné časové ose'], 'items' => [
        ['new', 'Nová stránka Rok výboru (z kokpitu nebo ze stránky Co je potřeba): dvanáct měsíců na jedné ose s úkoly, ročními povinnostmi, revizemi, shromážděními a hlášením JMHZ. U každé věci je vidět, jestli je hotová, plánovaná, po termínu, nebo se zatím nehlídá.'],
        ['new', 'Výbor může vlastníkům ukázat přehled revizí domu (Revize a údržba → Profil domu). Přihlášení obyvatelé pak vidí, kdy která revize proběhla a kdy je další termín. Dodavatele, poznámky ani nálezy nevidí.'],
        ['fix', 'Profil domu rozlišuje komín od plynových spotřebičů a od spotřebičů na pevná paliva, takže už neupozorňuje na kontrolu spalinové cesty, která se domu netýká.'],
    ]],
    ['version' => '2026.12.12.5', 'date' => '2026-12-12', 'title' => 'Profil domu: jen revize, které se Vás týkají', 'items' => [
        ['new', 'V části Revize je nový Profil domu. Jednou odpovíte, jestli má dům výtah, plyn, komín, vlastní kotelnu a hromosvod. Katalog zákonných revizí pak nabízí jen to, co se Vašeho domu týká.'],
        ['new', 'Když podle profilu nějaké zařízení máte, ale jeho zákonná revize se nehlídá, web na to upozorní v kokpitu a na stránce Co je potřeba. Kde odpovíte „Nevím“, web nic nevyčítá.'],
    ]],
    ['version' => '2026.12.12.4', 'date' => '2026-12-12', 'title' => 'Kokpit výboru na úvodu administrace', 'items' => [
        ['new', 'Úvod administrace začíná kokpitem: nahoře „Čeká na Vás“ s tím, co je po termínu nebo na řadě tento týden, a pod tím čtyři oblasti (Finance, Technická správa, Rozhodování, Lidé a jednotky) se semaforem a jednou větou, co v nich hoří.'],
        ['new', 'V kokpitu je seznam „Co web hlídá za Vás“: revize, závady, faktury, smlouvy, nedoplatky, vyúčtování, shromáždění a další. U každé položky je vidět, jestli ji web pro Váš dům hlídá, nebo proč ne.'],
    ]],
    ['version' => '2026.12.12.3', 'date' => '2026-12-12', 'title' => 'Můj byt: vše k jednotce na jedné stránce', 'image' => ['landing/muj-byt.jpg', 'Stránka Můj byt v telefonu: platby a zálohy, stav plateb a odečty měřidel'], 'items' => [
        ['new', 'Obyvatelé mají v menu novou stránku Můj byt. U své jednotky na ní vidí zálohu a stav plateb, poslední odečty měřidel, poslední vyúčtování a závady, s odkazy na podrobnosti. Stránka ukazuje jen to, co obyvatel vidí i jinde na webu.'],
    ]],
    ['version' => '2026.12.12.2', 'date' => '2026-12-12', 'title' => 'Když shromáždění není usnášeníschopné', 'image' => ['help/shromazdeni-nahradni.jpg', 'Shromáždění nebylo usnášeníschopné: tři cesty podle zákona a založení náhradního shromáždění'], 'items' => [
        ['new', 'Když se na shromáždění nesejde potřebná většina hlasů, stránka shromáždění Vám hned ukáže, co dál: rozhodnutí mimo zasedání (per rollam) nebo náhradní shromáždění, s odkazem na příslušná ustanovení občanského zákoníku.'],
        ['new', 'Hlasování per rollam připravíte jedním tlačítkem: body programu, o kterých se mělo hlasovat, a lhůta 15 dnů se vyplní samy. Před zveřejněním je zkontrolujete a upravíte.'],
        ['new', 'Náhradní shromáždění založíte se stejným programem i návrhy usnesení, pokud ho připouštějí Vaše stanovy. Prezence u něj počítá s usnášeníschopností od 40 % všech hlasů.'],
    ]],
    ['version' => '2026.12.12.1', 'date' => '2026-12-12', 'title' => 'Vzory dokumentů přímo v administraci', 'items' => [
        ['new', 'V administraci v části Rozhodování jsou Vzory dokumentů: pozvánka na shromáždění, plná moc, prezenční listina, hlasovací lístek per rollam a zápis. Název, adresu a IČO společenství vyplní web sám, Vy doplníte zbytek a vytisknete nebo uložíte jako PDF.'],
        ['new', 'Weby v placených edicích mají v patičce nenápadný odkaz „Web domu běží na službě Společný WEB“. Kdo ho nechce, vypne ho v Nastavení webu u údajů o domě.'],
    ]],
    ['version' => '2026.12.11.2', 'date' => '2026-12-11', 'title' => 'Přehlednější administrace a vzory dokumentů', 'items' => [
        ['new', 'Administrace má vlastní lištu a menu podle práce výboru: Přehled, Lidé a jednotky, Finance, Technická správa, Rozhodování, Komunikace a web a Nastavení. Rozbalená je jen oblast, ve které právě jste, nad obsahem je vidět, kde jste (např. Finance › Platby a účetnictví), a na telefonu je dole lišta s hlavními oblastmi.'],
        ['new', 'Funkce, které Vaše edice nemá, jsou v menu šedé se zámkem; Připravujeme je jedna položka v Nastavení.'],
        ['new', 'Na webu služby jsou vzory zdarma – pozvánka na shromáždění, plná moc, prezenční listina, hlasovací lístek per rollam a zápis – a Průvodce pro výbory s odkazy na zákon.'],
    ]],
    ['version' => '2026.12.11.1', 'date' => '2026-12-11', 'title' => 'Připomínka JMHZ a kontrola vytápění', 'items' => [
        ['new', 'Co je potřeba: když SVJ vyplácí odměny členům výboru nebo kontrolní komise, zaškrtněte to v nastavení a web každý měsíc připomene jednotné měsíční hlášení (JMHZ) na ČSSZ do 20. dne. Po podání klepnete na Vyřízeno.'],
        ['new', 'Revize → Z katalogu: kontrola systému vytápění nad 70 kW (jednou za 5 let, provádí energetický specialista) – týká se domů s kotelnou nebo předávací stanicí pro více bytů.'],
    ]],
    ['version' => '2026.12.10.4', 'date' => '2026-12-10', 'title' => 'Hlídání dodavatelů v rejstříku', 'items' => [
        ['new', 'Výdaje: u dodavatelů s DIČ firmy web jednou týdně ověří v ARES, jestli firma nezanikla, není v likvidaci a nevede se proti ní insolvence. Když ano, přijde správcům e-mail a u nezaplacených faktur se ukáže „Dodavatel: pozor“.'],
        ['fix', 'Faktura vyplněná pomocí AI: údaje se najdou i na fakturách psaných bez háčků a čárek.'],
    ]],
    ['version' => '2026.12.10.3', 'date' => '2026-12-10', 'title' => 'Faktura vyplněná pomocí AI (beta)', 'items' => [
        ['new', 'Výdaje → Nová faktura (edice Premium, beta): nahrajte PDF nebo fotku faktury a klepněte „Vyplnit z faktury pomocí AI“. Web doplní dodavatele, DIČ, číslo, data, částku, účet a variabilní symbol; vy jen zkontrolujete a uložíte. Soubor se k faktuře rovnou přiloží.'],
    ]],
    ['version' => '2026.12.10.2', 'date' => '2026-12-10', 'title' => 'Kontrola dodavatelů v registru DPH', 'items' => [
        ['new', 'Výdaje: u faktury s DIČ dodavatele web ověří v registru plátců DPH, že dodavatel není nespolehlivý plátce a že účet na faktuře je mezi jeho zveřejněnými účty. Když nesedí, upozorní ještě před zaplacením – typicky při podvodné změně čísla účtu.'],
    ]],
    ['version' => '2026.12.10.1', 'date' => '2026-12-10', 'title' => 'Účty u jiných bank a starší historie z Fio', 'items' => [
        ['new', 'Bankovní účty: účet u jiné banky než Fio – stačí nahrát výpis z internetového bankovnictví (CAMT.053, MT940, GPC/ABO nebo CSV). Web z něj vezme příchozí i odchozí platby a zůstatek, spáruje zálohy s jednotkami a zahrne účet do hospodaření za rok.'],
        ['new', 'Fio: tlačítko „Stáhnout starší historii“ – po odemčení v internetovém bankovnictví stáhne pohyby i starší než 90 dní, třeba za celý loňský rok.'],
    ]],
    ['version' => '2026.12.09.3', 'date' => '2026-12-09', 'title' => 'Hospodaření za rok', 'image' => ['help/hospodareni-1-kontrola.jpg', 'Hospodaření za rok: kontrola, že čísla sedí, s vysvětlením ke každému bodu'], 'items' => [
        ['new', 'Zpráva o hospodaření za rok na jedno kliknutí (edice Premium): zůstatky na účtech, příjmy, výdaje podle kategorií, fond oprav a nedoplatky a přeplatky k 31. 12. – z údajů, které web už má. Jde vytisknout nebo uložit jako PDF.'],
        ['new', 'Před uzavřením roku web zkontroluje, že čísla sedí: nespárované platby, platby bez faktury, nezaplacené a neschválené faktury, neúplné pohyby v bance. Co nejde vyřešit, výbor vysvětlí poznámkou.'],
        ['new', 'Rozpočet na rok s průběžným plněním; návrh jde předvyplnit podle loňské skutečnosti.'],
        ['new', 'Uzavřenou zprávu výbor zveřejní vlastníkům (jen součty, bez stavu jednotlivých bytů) a jedním kliknutím přidá do programu shromáždění body Zpráva o hospodaření, Rozpočet a Příspěvek do fondu oprav s návrhem usnesení.'],
    ]],
    ['version' => '2026.12.09.2', 'date' => '2026-12-09', 'title' => 'Pohodlnější web', 'items' => [
        ['new', 'Aktualita, kterou výbor po zveřejnění upraví, ukazuje „Upraveno“ s datem – obyvatelé poznají, že se něco změnilo.'],
        ['new', 'U hesla je tlačítko s okem: heslo si před přihlášením můžete zobrazit a zkontrolovat.'],
        ['new', 'Na dlouhých stránkách (nápověda, delší aktuality) je tenký ukazatel, kolik zbývá, a tlačítko Nahoru.'],
        ['new', 'Když odkaz nikam nevede, stránka rovnou nabídne hledání na webu domu a odkazy na aktuality, dokumenty, termíny a kontakty.'],
    ]],
    ['version' => '2026.12.09.1', 'date' => '2026-12-09', 'title' => 'Byt a garáž jedním hlasem', 'items' => [
        ['new', 'Na shromáždění jde sloučit jednotky téhož vlastníka, typicky byt a garáž: v prezenci mají jeden řádek se součtem podílů, jeden hlas, jednu hlasovací kartu a jeden lístek. Návrhy web najde sám podle vlastníků z katastru (Shromáždění → Sloučení jednotek).'],
    ]],
    ['version' => '2026.12.07.2', 'date' => '2026-12-07', 'title' => 'Rozepsaný text i s ověřením kódem', 'items' => [
        ['fix', 'Kdo se přihlašuje i kódem z aplikace (dvoufázové ověření), dostane po odhlášení pro nečinnost napsaný text zpátky do formuláře stejně jako ostatní.'],
    ]],
    ['version' => '2026.12.07.1', 'date' => '2026-12-07', 'title' => 'Bezpečnější formuláře', 'items' => [
        ['fix', 'Po návratu tlačítkem Zpět jde formulář pro sčítání hlasovacích lístků na shromáždění a formulář Úkoly ze zápisu znovu vyplnit a odeslat – dřív z tabulky zmizela políčka.'],
        ['fix', 'Cizí web už nemůže návštěvníkovi předvyplnit formulář na webu domu a PIN firmy se po vypršení formuláře nikde neuchovává.'],
        ['fix', 'Přihlášenému, kterému formulář vypršel, se napsaný text opravdu vrátí do formuláře.'],
    ]],
    ['version' => '2026.12.06.3', 'date' => '2026-12-06', 'title' => 'Dostupnost i u nově hlídaného webu', 'items' => [
        ['fix', 'Stránka Stav služby ukazuje procenta dostupnosti i za období, které se měří teprve pár dní, a během právě probíhajícího výpadku poslední známá čísla místo 0 %.'],
    ]],
    ['version' => '2026.12.06.2', 'date' => '2026-12-06', 'title' => 'Přesnější čísla dostupnosti', 'items' => [
        ['fix', 'Stránka Stav služby u nově hlídaného webu neukazuje 0 % za dobu, kdy se ještě neměřilo; místo toho uvede, od kdy se měří.'],
    ]],
    ['version' => '2026.12.06.1', 'date' => '2026-12-06', 'title' => 'Rozepsaný text se už neztratí', 'items' => [
        ['fix', 'Když se formulář neodešle – chybná příloha, odhlášení po delší nečinnosti, stránka otevřená dlouho –, web vrátí do formuláře, co jste napsali. Po odhlášení stačí se přihlásit a text na Vás počká.'],
        ['fix', 'Přihlašovací stránka nechaná otevřená přes noc už neskončí chybou „Formulář vypršel“; stačí zadat heslo znovu.'],
        ['fix', 'Při pomalém připojení tlačítko ukáže „Odesílám…“ a druhé kliknutí se neodešle – nevzniknou dvě stejná hlášení závady ani dva stejné příspěvky.'],
        ['fix', 'Bez připojení k internetu web řekne, že je offline, a formulář neodešle, takže text zůstane na místě.'],
        ['fix', 'Hlasy zadané na shromáždění bez připojení se při výpadku serveru neztratí – web je odešle znovu, až server odpoví.'],
        ['fix', 'Když se na webu něco pokazí, stránka to srozumitelně vysvětlí, nabídne návrat k formuláři a uvede kód pro hlášení podpoře.'],
        ['fix', 'Vypnutá část webu (např. Diskuze) už nevypadá jako neexistující stránka: obyvatel se dozví, že ji výbor nezapnul, správce rovnou dostane odkaz na zapnutí.'],
        ['fix', 'Prázdné Aktuality, Kontakty a další seznamy v administraci vysvětlí, co do nich patří, a nabídnou tlačítko pro první záznam.'],
        ['fix', 'Po přihlášení se otevře přesně ta stránka, kterou jste chtěli, včetně filtru nebo zvoleného zobrazení.'],
    ]],
    ['version' => '2026.12.05.5', 'date' => '2026-12-05', 'title' => 'Čitelnější odkaz Hledat', 'items' => [
        ['fix', 'Ve vzhledech s barevnou hlavičkou je odkaz Hledat na počítači i lupa v telefonu dobře čitelná – dřív splývaly s pozadím.'],
    ]],
    ['version' => '2026.12.05.4', 'date' => '2026-12-05', 'title' => 'Drobné opravy po ručním proklikání', 'items' => [
        ['fix', 'Při oznámení hlasování e-mailem web upozorní, které jednotky e-mail nemají, a odkáže na tisk hlasovacích lístků.'],
        ['fix', 'Když je společný prostor v daném čase obsazený, obyvatel se dozví, kdo a kdy ho má rezervovaný.'],
        ['fix', 'Potvrzení „Zapsat provedení“ u revize uvádí, o kterou revizi jde.'],
        ['fix', 'Řádek se stavem účtu, který není číslo, se při nahrání stavu z účetnictví přeskočí a dosavadní údaje jednotky zůstanou – dřív se uložilo 0 Kč.'],
    ]],
    ['version' => '2026.12.05.3', 'date' => '2026-12-05', 'title' => 'Přehlednější Platby a Nastavení webu', 'items' => [
        ['fix', 'Platby a účetnictví začínají souhrnem – kolik jednotek má nedoplatek a kolik dluží – a nejčastějšími úkony; nastavení a mazání jsou až dole.'],
        ['fix', 'Když se nahrání stavu z účetnictví, výpisu z banky nebo souboru z POHODY nepovede, web řekne, který řádek nebo sloupec je špatně a jak má soubor vypadat; ke stažení jsou vzorové soubory.'],
        ['fix', 'Po nahrání web vypíše, kolik řádků přečetl, kolik jednotek aktualizoval a co přeskočil.'],
        ['fix', 'Nastavení webu má nahoře přehled částí s hledáním a po uložení Vás vrátí k části, kterou jste upravovali.'],
    ]],
    ['version' => '2026.12.05.2', 'date' => '2026-12-05', 'title' => 'Asistent řekne, proč odpovídá bez AI', 'items' => [
        ['fix', 'Když AI asistent odpovídá jen úryvky z podkladů domu, napíše proč – dům nemá kredit služeb, nebo je vyčerpaný měsíční limit – a správci webu i to, kde kredit dobije.'],
    ]],
    ['version' => '2026.12.05.1', 'date' => '2026-12-05', 'title' => 'Srozumitelnější názvy a texty, delší platnost klíčů API', 'items' => [
        ['fix', 'Je jasné, kdy se mluví o správci webu (výbor) a kdy o správcovské firmě, a o jaké žádosti jde – žádosti obyvatel, nebo žádosti o přiřazení k jednotce.'],
        ['fix', 'Texty o platbě za AI říkají všude totéž: AI se platí z kreditu služeb, týdenní doporučení je zdarma.'],
        ['fix', 'Nový klíč API má předvolenou platnost 1 rok místo 24 hodin a v seznamu klíčů je vidět, kdy který vyprší.'],
        ['fix', 'Chyby při přihlášení přístupovým klíčem (passkey) jsou česky a říkají, co udělat dál.'],
        ['fix', 'Přepínače v patičce mají popisky (Vzhled, Styl, Výzdoba, Jazyk…) a v cizích jazycích je přeložená i nápověda ke stránce a údaje u výsledků hledání.'],
        ['fix', 'Na stránce „Web je založen“ jde potvrzovací e-mail poslat znovu.'],
    ]],
    ['version' => '2026.12.04.4', 'date' => '2026-12-04', 'title' => 'Jasnější názvy, lepší hledání a přihlášení z webu služby', 'items' => [
        ['fix', 'Administrace: název v menu a nadpis stránky se shodují a nad záložkami je vidět, ve které části jste. Přehled toho, co se v domě dělo, je psaný česky místo vnitřních kódů.'],
        ['fix', 'Závady: po vyřešení web řekne, kde závadu najdete, a výbor může zapsat závadu nahlášenou telefonem.'],
        ['fix', 'Hledání najde i jiné tvary slov, hlasování a ankety, úryvky jsou bez hvězdiček a při prázdném výsledku nabídne, kam dál.'],
        ['fix', 'Platby: vedle QR kódu jsou číslo účtu, variabilní symbol a částka s tlačítkem Zkopírovat – pro placení z téhož telefonu.'],
        ['fix', 'Dokumenty se otevřou kliknutím na název, tlačítko ke stažení je větší. Po odpovědi v diskuzi skočíte na svůj příspěvek.'],
        ['fix', 'Úvodní stránka obyvatele ukazuje skutečný stav jeho hlášení a poslední odpověď výboru.'],
        ['fix', 'Po založení webu je jasně napsáno, že je potřeba potvrdit e-mail, a před dokončením vidíte výslednou adresu webu.'],
        ['new', 'Na webu služby je stránka Přihlásit se: zadáte e-mail a přijde Vám seznam webů domů, kde máte účet.'],
    ]],
    ['version' => '2026.12.04.3', 'date' => '2026-12-04', 'title' => 'Méně omylů: hlasování, pozvánky, rezervace a odečty', 'items' => [
        ['fix', 'Nové hlasování už nezačne potichu. Po uložení uvidíte, že běží a že vlastníkům zatím nic neodešlo, a hned vedle tlačítka: oznámit e-mailem, vytisknout lístky, zapsat listinný hlas.'],
        ['fix', 'Pozvánka na shromáždění: web ukáže, které jednotky nemají e-mail a pozvánku potřebují vytisknout. Svolání se neoznačí za hotové, dokud to nevyřešíte, a po odeslání Vás vrátí zpět ke svolání.'],
        ['fix', 'Rezervace zadaná výborem se už neuloží přes jinou rezervaci téhož prostoru – web řekne, kdo ho v tu dobu má.'],
        ['fix', 'Odečet nižší než minule se uloží až po potvrzení a u pole vidíte poslední známý stav. Překlep si obyvatel týž den sám smaže.'],
        ['fix', 'Před smazáním jednotky web vypíše, co zmizí s ní (předpis plateb, odečty, podíl). Zápis provedení revize a objednání edice se nejdřív zeptají a ukážou, co se stane.'],
        ['fix', 'Tabulka revizí se vejde na běžný monitor a opakování je uvedeno v měsících.'],
    ]],
    ['version' => '2026.12.04.2', 'date' => '2026-12-04', 'title' => 'AI asistent se připojí přihlášením – bez klíče', 'items' => [
        ['new', 'AI asistentovi (Claude, ChatGPT a dalším s vlastním konektorem) stačí dát adresu z Administrace → API a napojení. Asistent Vás pošle na web domu, přihlásíte se a zaškrtnete, co smí – čtení je předvybrané, zápis povolujete zvlášť. Žádný klíč se nikam nekopíruje a připojení jde jedním tlačítkem zrušit.'],
        ['new', 'Asistent nově čte i obsah webu: aktuality, termíny, kontakty, dokumenty domu včetně jejich textu, revize, úkoly výboru, výsledky hlasování a měsíční spotřeby. Zeptáte se třeba, co říkají stanovy o svolání shromáždění nebo co je potřeba zařídit v příštích týdnech. Osobní údaje obyvatel a dokumenty jednotlivých bytů nedostane.'],
        ['new', 'API pro dodavatele: čtení obsahu domu, stránkování dlouhých seznamů, přehlednější chyby a ochrana proti dvojímu zveřejnění aktuality při výpadku spojení. Stávající napojení fungují beze změny.'],
    ]],
    ['version' => '2026.12.04.1', 'date' => '2026-12-04', 'title' => 'Spuštění webu: plakát do každého vchodu', 'items' => [
        ['new', 'Spuštění webu má nový krok: vytisknout plakát „Zkoušíme nový web“ a vyvěsit ho na nástěnku v každém vchodu. Krok říká, kolik kusů a do kterých vchodů, a po vyvěšení ho potvrdíte tlačítkem „Plakáty visí“.'],
    ]],
    ['version' => '2026.12.03.10', 'date' => '2026-12-03', 'title' => 'PDF i na iPadu', 'items' => [
        ['new', 'Plakát a pozvánky do schránek: názory a dotazy směřují výboru s kontaktem z Kontaktů – a když dům na webu výbor nemá, kontrolní komisi.'],
        ['fix', 'Plakát „Zkoušíme nový web“ při tisku ze Safari na iPadu už nepřetéká zápatím na druhou stránku – je o něco menší, s rezervou na okraje Safari.'],
        ['fix', 'Web přidaný na plochu iPadu: tlačítko Vytisknout nic nedělalo, protože se iPad hlásí jako počítač Mac. Teď i na iPadu nabídne „Vytvořit PDF“ ke sdílení nebo tisku (bez prázdné stránky navíc). Stejně se na iPadu správně ukazuje návod k přidání na plochu a k upozorněním.'],
    ]],
    ['version' => '2026.12.03.9', 'date' => '2026-12-03', 'title' => 'Plakát na jednu stránku i ze Safari', 'items' => [
        ['fix', 'Plakát a pozvánky na web domu se vejdou na jednu stránku A4 i při tisku ze Safari na iPadu, iPhonu a Macu – Safari přidává vlastní okraje, záhlaví a zápatí, a plakát pak přetékal na druhou stránku.'],
    ]],
    ['version' => '2026.12.03.8', 'date' => '2026-12-03', 'title' => 'Face ID má přednost, PDF z telefonu', 'items' => [
        ['fix', 'Tisk z webu přidaného na plochu iPhonu: místo tlačítka Vytisknout, které tam nefungovalo, je „Vytvořit PDF“ – sestava se v telefonu převede do PDF, které vytisknete přes Sdílet → Tisk nebo uložíte.'],
        ['fix', 'Na telefonu, kde máte přihlášení otiskem prstu nebo Face ID, je na přihlašovací stránce nahoře právě toto tlačítko a heslo se nabízí až po rozkliknutí „Přihlásit se heslem“. Telefon navíc nabízí passkey přímo v poli e-mail, místo uloženého hesla.'],
    ]],
    ['version' => '2026.12.03.7', 'date' => '2026-12-03', 'title' => 'Přihlášení otiskem a hezčí tiskové sestavy', 'items' => [
        ['fix', 'Tisk z webu přidaného na plochu iPhonu: tlačítko Vytisknout dřív nic neudělalo. Teď stránku otevře v Safari, kde se tisk spustí sám.'],
        ['fix', 'Kdo už má na telefonu přihlášení otiskem prstu nebo Face ID, nedostává po přihlášení heslem znovu nabídku k zapnutí – a místo anglické chyby uvidí, jak se příště přihlásit bez hesla.'],
        ['fix', 'Hlasovací lístek per rollam se vejde na jednu stránku A4 (dřív přetekly dva řádky na další list) a tabulka výsledků v protokolu o hlasování už nepřetéká okraj stránky.'],
        ['new', 'Běžný plakát do vchodu a pozvánky do schránek mají nový vzhled – barevná hlavička, přehled toho, co web domu umí, a výrazný QR kód s postupem registrace.'],
    ]],
    ['version' => '2026.12.03.6', 'date' => '2026-12-03', 'title' => 'Plakát „Zkoušíme nový web“', 'items' => [
        ['new', 'Tiskové sestavy: plakát do vchodu a pozvánky do schránek ve variantě „Zkoušíme nový web“ – s přehledem, co web domu umí, QR kódem na registraci a prosbou o názor.'],
    ]],
    ['version' => '2026.12.03.5', 'date' => '2026-12-03', 'title' => 'Hledání na telefonu', 'items' => [
        ['fix', 'Na telefonu je hledání hned v horní liště (lupa vedle tlačítka Menu) – dřív bylo schované v menu jako malá ikona.'],
    ]],
    ['version' => '2026.12.03.4', 'date' => '2026-12-03', 'title' => 'Výběr modelu AI pro dům', 'items' => [
        ['new', 'Výbor si v Nastavení → Umělá inteligence vybere model AI podle kvality a ceny (Úsporný, Vyvážený, Nejpřesnější) – se srovnáním, na co se který hodí a kolik stojí běžné použití.'],
        ['new', 'AI se z kreditu služeb strhává přesně podle zvoleného modelu a délky textu, na haléře – krátká úprava textu úsporným modelem stojí jen pár haléřů.'],
        ['new', 'Asistent pro obyvatele funguje i bez kreditu: odpoví bez AI úryvky z dokumentů domu, zdarma. Výbor nastaví, kolik smí obyvatelé měsíčně z kreditu na AI použít (výchozí 50 Kč).'],
    ]],
    ['version' => '2026.12.03.3', 'date' => '2026-12-03', 'title' => 'AI pomocník s úspornějším modelem', 'items' => [
        ['fix', 'AI pomocník funguje i s úspornějším modelem, který může provozovatel služby zvolit kvůli ceně – dřív mohl hlásit chybu místo textu.'],
    ]],
    ['version' => '2026.12.03.2', 'date' => '2026-12-03', 'title' => 'Štítky na zvonky a dokumenty v telefonu', 'items' => [
        ['fix', 'Štítky na zvonky: u obyvatele, který zvolil „jen číslo bytu“, se číslo už netiskne dvakrát, a v editoru štítků je u každé jednotky vidět text, který se opravdu vytiskne.'],
        ['fix', 'Dokumenty v telefonu: stažený nebo otevřený soubor (např. stanovy) se otevře v samostatném okně s tlačítkem Hotovo – dřív u webu přidaného na plochu zabral celou obrazovku a nešlo se vrátit.'],
    ]],
    ['version' => '2026.12.03.1', 'date' => '2026-12-03', 'title' => 'Jmenovka na zvonku podle obyvatele', 'items' => [
        ['new', 'Obyvatel si v Můj účet zvolí, co má být na jeho zvonku a schránce: jméno, vlastní text (např. Novákovi), nebo jen číslo bytu. Výbor to vidí u tisku štítků a může tisknout jména jen se souhlasem.'],
    ]],
    ['version' => '2026.12.02.8', 'date' => '2026-12-02', 'title' => 'Face ID po každém přihlášení heslem', 'items' => [
        ['new', 'Po přihlášení heslem web nabídne přihlašování Face ID nebo otiskem prstu i později, nejen po úplně prvním přihlášení. Nabídka se ukáže jednou, jen na zařízení, které to umí; „Teď ne“ platí pro dané zařízení.'],
    ]],
    ['version' => '2026.12.02.7', 'date' => '2026-12-02', 'title' => 'Snazší první přihlášení na mobilu', 'items' => [
        ['new', 'Po aktivaci účtu web jednou větou řekne, co na něm vlastník najde, a pomůže přidat web na plochu telefonu: na Androidu tlačítkem, na iPhonu obrázkovým postupem.'],
        ['new', 'Hned po aktivaci účtu jde zapnout přihlašování otiskem prstu nebo obličejem – bez dalšího zadávání hesla.'],
    ]],
    ['version' => '2026.12.02.6', 'date' => '2026-12-02', 'title' => 'Kratší menu, hledání v administraci a snazší registrace', 'items' => [
        ['new', 'Menu administrace je kratší: související stránky jsou jedna položka se záložkami (Agenda výboru, Termíny a brigády, Žádosti a závady, Prostory, klíče a rezervace, Přehled správy…) a Připravujeme je sbalené.'],
        ['new', 'Pole „Najít v administraci“ nahoře v menu: při psaní nechá jen odpovídající položky (najde i podle slov jako „banka“, „tisk“ nebo „dluh“); Enter otevře celé hledání.'],
        ['new', 'Registrace obyvatel: jednotka se vybírá podle vchodu a patra („Vchod 12A · 3. patro – byt 5“), ne podle čísla z katastru. Kdo neví, zvolí „Nevím přesně“ a popíše, kde bydlí – jednotku pak vybere výbor při schválení.'],
        ['fix', 'Hledání na webu najde správcům i stránky administrace a články nápovědy – dřív hledalo jen v obsahu (aktuality, dokumenty, termíny…).'],
    ]],
    ['version' => '2026.12.02.5', 'date' => '2026-12-02', 'title' => 'Tiskové sestavy pro nástěnku a schránky', 'items' => [
        ['new', 'Tiskové sestavy: všechno, co web umí vytisknout, na jednom místě – nástěnka a schránky, shromáždění, hlasování a podklady pro výbor.'],
        ['new', 'Vývěska na nástěnku pro sousedy bez internetu: vyberete, co na ní bude – registrace na web s QR kódem, oznámení celým textem, nejbližší shromáždění s programem, termíny, havarijní telefony a kontakty na výbor.'],
        ['new', 'Pozvánky na web do schránek: pro každou jednotku zvlášť, s QR kódem, který rovnou vybere jednotku při registraci; výchozí jen pro jednotky, kde ještě nikdo nemá účet.'],
        ['new', 'Kontakty k tisku: výbor, správa domu a havarijní telefony na jedné stránce A4.'],
        ['new', 'Každá tisková sestava (zápis, prezenční listina, hlasovací lístky, vývěska, kontakty…) má na každé stránce dole QR kód a adresu stránky na webu, odkud je, a datum vytištění.'],
    ]],
    ['version' => '2026.12.02.4', 'date' => '2026-12-02', 'title' => 'Menu administrace a hlasování mobilem', 'items' => [
        ['new', 'Formulář shromáždění vysvětluje, že prezenční shromáždění může mít hlasování mobilem v sále – bez videohovoru, bez online formy.'],
        ['fix', 'Menu administrace: u stránek v části Připravujeme (např. Bankovní identita) se už nezvýrazňuje zároveň i Předplatné a kredit.'],
    ]],
    ['version' => '2026.12.02.3', 'date' => '2026-12-02', 'title' => 'Vlastní stránka Shromáždění a Fio banka naplno', 'items' => [
        ['new', 'Shromáždění má vlastní sekci v administraci i v menu pro obyvatele: připravovaná shromáždění a archiv s výsledky usnesení a zápisy. Stránka shromáždění vede výbor po krocích svolání, příprava, na místě a po shromáždění a hlídá lhůtu pozvánky.'],
        ['new', 'Program shromáždění po bodech: u každého bodu název, zda se o něm hlasuje, vysvětlení pro vlastníky a znění návrhu usnesení. Z bodů se skládá pozvánka, podklady k tisku, návrhy k hlasování i zápis.'],
        ['new', 'Hlasování kartami po skupinách: jednotky se stejným podílem mají kartu stejné barvy a písmena. Skrutátor zapíše jen počty zvednutých karet, web je přepočítá podle podílů a ohlídá, že jich není víc, než je lidí v sále.'],
        ['new', 'Hlasování mobilem v sále: kdo je na shromáždění osobně a má telefon, hlasuje na webu; ostatní kartami. Výsledek sečte všechny způsoby a zápis uvede, jak se hlasovalo.'],
        ['new', 'Podepsaný zápis zveřejníte jedním nahráním přímo na stránce shromáždění – vlastníci ho uvidí spolu s výsledky.'],
        ['new', 'Bankovní účty: víc účtů ve Fio bance (provozní, fond oprav) se zůstatkem na jednom místě; zůstatek fondu oprav se sám zapisuje do Plánu oprav.'],
        ['new', 'Faktury do banky k podpisu: schválenou fakturu (i víc najednou) web pošle do Fio jako platební příkaz – zaplatí se, až ho podepíšete v bankovnictví. Po zaplacení se faktura podle výpisu sama označí jako zaplacená.'],
        ['new', 'Platby bez variabilního symbolu: po ručním přiřazení si web zapamatuje účet plátce a další jeho platby přiřadí k jednotce sám.'],
        ['new', 'Automatické upomínky dlužníkům od zvolené částky, nejvýš jednou za zvolený počet dní.'],
        ['new', 'Hlídání tokenu Fio: e-mail výboru 14 dní před koncem platnosti a hned, když banka token odmítne.'],
        ['fix', 'Upozornění „Nedoplatek na zálohách“ na úvodní stránce a potvrzení o dluzích při prodeji bytu počítají i platby, které už přišly do banky.'],
        ['fix', 'Dokumenty: čtení dokumentů pomocí AI omylem navrhovalo název „Stanovy společenství“ i zápisům a jiným dokumentům, které stanovy jen zmiňují („viz stanovy“). Už přejmenované dokumenty web ukáže v Dokumentech a nabídne jejich nové přečtení.'],
        ['fix', 'Štítky na zvonky a schránky se zase tisknou na arch A4 bez okrajů – po úpravě okrajů tisku 2. 12. dostaly okraje běžného tisku a arch se posunul.'],
        ['fix', 'Nápověda ke katastru uváděla starou cenu kontroly 149 Kč; správně je 120 Kč za list vlastnictví.'],
        ['fix', 'Program shromáždění: bod „Zahájení a volba zapisovatele“ web nabídne k hlasování (dřív ho kvůli slovu „Zahájení“ vynechal).'],
    ]],
    ['version' => '2026.12.02.2', 'date' => '2026-12-02', 'title' => 'Oprava tisku a úplný export dat domu', 'items' => [
        ['fix', 'Tištěné dokumenty (prezenční listina, podklady na shromáždění, plné moci, protokoly) mají zase okraje stránky – dřív se tiskly až k okraji papíru a tiskárna je ořízla.'],
        ['fix', 'Data a smlouva: ZIP „všechna data domu“ a záloha v administraci nově obsahují i vyúčtování a námitky, plán oprav, smlouvy, hlasování per rollam, vlákna k jednotkám, inzeráty, účast na shromáždění online, předpisy a platby z účetnictví a z banky, historii odečtů, hlídání rejstříků, žádosti o přiřazení k jednotce a záznam odeslaných e-mailů a SMS. Ze zálohy se tato data i obnoví.'],
    ]],
    ['version' => '2026.12.02.1', 'date' => '2026-12-02', 'title' => 'Návrhy z průzkumu: agenda výboru', 'items' => [
        ['new', 'Podklady k tisku na shromáždění: jedním tiskem prezenční listina, hlasovací karty jednotek (vlastník je zvedá při hlasování), sčítací archy k návrhům, hlasovací lístky, prázdné plné moci a program.'],
        ['new', 'Prezence a hlasování na shromáždění i při výpadku internetu: zápisy se uloží v zařízení a samy se odešlou, jakmile se spojení obnoví.'],
        ['new', 'Přihlášení otiskem prstu nebo obličejem (passkeys): v Můj účet si přidáte passkey a pak se přihlásíte bez hesla. Je bezpečnější než heslo – nejde uhodnout ani vylákat na podvodném webu.'],
        ['new', 'Zápis v rejstříku: web jednou týdně porovná zapsaný výbor a kontrolní komisi s otevřenými daty justice.cz, upozorní na rozdíl proti webu a při změně zápisu pošle výboru e-mail. Sbírku listin otevřená data neobsahují – web na ni jen odkáže.'],
        ['new', 'Doporučení dodavatelů mezi domy: výbor ohodnotí své dodavatele a může hodnocení sdílet; při hledání firmy pak vidí, jak ji hodnotí jiné domy (bez údaje, který dům hodnotil).'],
        ['new', 'Plán oprav: u opravy lze zvolit financování úvěrem nebo bezúročným úvěrem z Nové zelené úsporám – výhled fondu započte splátky a ukáže, o kolik méně je potřeba zvýšit příspěvky. Kontrolní seznam podmínek NZÚ pro bytové domy.'],
        ['new', 'Rozbor stanov: web ukáže, zda stanovy upravují online shromáždění, hlasování per rollam, elektronické doručování a ověření totožnosti, a k chybějícím věcem nabídne vzorovou formulaci a návrh usnesení pro shromáždění.'],
        ['fix', 'Přístupnost: odkaz na účet v hlavičce neměl text pro čtečky obrazovky. Nová stránka Přístupnost popisuje, jak web testujeme.'],
        ['new', 'Předání agendy novému výboru: kontrolní seznam (rejstřík, datová schránka, banka, web, klíče) a předávací protokol vyplněný z webu.'],
        ['new', 'Připravenost na dálkové odečty 2027: u každé jednotky, zda data chodí dálkově, kdy končí ověření měřidel, a kontrolní seznam povinností.'],
        ['new', 'Hledání v naskenovaných dokumentech: web rozpozná text skenů a fotek dokumentů, pokud to server umožňuje (program tesseract).'],
        ['new', 'Opakované termíny: úklid, schůze výboru nebo odečty založíte jednou a zvolíte, jak často a do kdy se opakují; řadu lze zrušit celou.'],
        ['new', 'GDPR pro společenství (Data a smlouva): vzor záznamů o činnostech zpracování z toho, co web domu eviduje, informace pro obyvatele k vyvěšení a postup ke kamerovému systému.'],
        ['new', 'Fotogalerie: alba z brigád, oprav a akcí – pro obyvatele, nebo veřejná. Fotky se při nahrání samy zmenší.'],
        ['new', 'Brigády: u termínu výbor napíše úkoly a poučení o bezpečnosti, sousedé se přihlásí na konkrétní práci a potvrdí poučení; listina k tisku.'],
        ['new', 'Stránka Stav služby (/stav): ohlášená servisní okna, cílová dostupnost a poslední změny; pro hlášení bezpečnostních problémů security.txt.'],
        ['new', 'Žádosti: nový typ Porušení domovního řádu (hluk, nepořádek, poškozování) – vidí ho jen výbor, sousedé nepoznají, kdo ho podal.'],
        ['new', 'Žádosti: nový typ Nabíječka elektromobilu – žádost o souhlas s wallboxem v garáži s místem, výkonem, napájením a přílohami.'],
        ['new', 'Odeslané e-maily a SMS: výbor vidí, komu a kdy web poslal pozvánku, upozornění nebo připomínku (bez obsahu zpráv).'],
        ['new', 'Doklad o doručení měsíční informace o spotřebě: u každého bytu komu a kdy odešlo upozornění a kdo si informaci otevřel – k tisku pro kontrolu nebo spor.'],
    ]],
    ['version' => '2026.12.01.16', 'date' => '2026-12-01', 'title' => 'Dokumenty: čtení PDF a stahování', 'items' => [
        ['fix', 'Některá PDF z Wordu (např. stanovy) se při hledání a pro AI pomocníka četla bez písmen „t“ a bez celých vět. Dokumenty si web přečte znovu sám.'],
        ['fix', 'Dokumenty: šipka u dokumentu soubor opravdu stáhne; kliknutím na dlaždici se otevře.'],
    ]],
    ['version' => '2026.12.01.15', 'date' => '2026-12-01', 'title' => 'Připravujeme: hlídání katastru', 'items' => [
        ['fix', 'Připravujeme: popis hlídání změn v katastru odpovídá plánu – hlídání zdarma, platí se jen výpis z listu vlastnictví, když u jednotky probíhá řízení.'],
    ]],
    ['version' => '2026.12.01.14', 'date' => '2026-12-01', 'title' => 'Umělá inteligence, revize z katalogu, potvrzení o dluzích', 'items' => [
        ['new', 'Nová stránka Umělá inteligence pro SVJ: co AI ve webu domu umí, jak je to bezpečné a kolik stojí.'],
        ['new', 'Potvrzení o dluzích při prodeji bytu (§ 1186 občanského zákoníku): u jednotky jedním kliknutím k tisku, s částkou z účetnictví domu.'],
        ['new', 'Revize z katalogu: zaškrtnete, co v domě máte (výtah, plyn, komín, hromosvod, elektro, hasicí přístroje…), a revize se založí se zákonnou lhůtou podle přehledu MMR. Stačí doplnit, kdy byla naposledy.'],
    ]],
    ['version' => '2026.12.01.13', 'date' => '2026-12-01', 'title' => 'Čitelnost a zabezpečené adresy', 'items' => [
        ['fix', 'Web šel otevřít i přes nezabezpečenou adresu http://; teď vždy přesměruje na zabezpečené https://.'],
        ['fix', 'V tmavém vzhledu měly některé rámečky (reference na stránce Kdo za tím stojí) bílé pozadí se světlým, skoro neviditelným textem.'],
    ]],
    ['version' => '2026.12.01.12', 'date' => '2026-12-01', 'title' => 'Přehlednější přidání termínu do kalendáře', 'items' => [
        ['new', 'Termíny: jedno hlavní tlačítko „Přidat do kalendáře“ (funguje v telefonu i v Outlooku), ostatní kalendáře pod „Jiný kalendář“. U Outlooku je rozlišený pracovní a osobní účet.'],
    ]],
    ['version' => '2026.12.01.11', 'date' => '2026-12-01', 'title' => 'Rychlejší načítání', 'items' => [
        ['fix', 'Po přepnutí vzhledu v patičce (světlý/tmavý, Vánoce, sníh) stránka odjela nahoru; teď zůstane na místě.'],
        ['fix', 'Prohlížeč stahoval skript webu (80 kB, bez komprese) skoro při každé návštěvě znovu. Teď ho dostane zkomprimovaný a uloží si ho, stejně jako styly a obrázky.'],
        ['fix', 'První návštěvník dne čekal na stránku i několik sekund, než web dokončil denní úlohy (připomínky, banka, rejstříky, indexace dokumentů). Úlohy teď spouští brzy ráno plánovač; když se k domu nedostane, zkrácená verze proběhne při návštěvě až po 10. hodině.'],
    ]],
    ['version' => '2026.12.01.10', 'date' => '2026-12-01', 'title' => 'Rychlejší weby domů', 'items' => [
        ['fix', 'Vyhledávače dostávaly u webů domů místo souboru robots.txt chybovou stránku; teď ho dostanou hned.'],
    ]],
    ['version' => '2026.12.01.9', 'date' => '2026-12-01', 'title' => 'Rychlejší stránky s vánočním vzhledem', 'items' => [
        ['fix', 'S vánočními ozdobami se stránky načítaly a posouvaly pomalu (sníh a světýlka zatěžovaly prohlížeč). Ozdoby teď kreslí grafická karta a stránka běží plynule.'],
    ]],
    ['version' => '2026.12.01.8', 'date' => '2026-12-01', 'title' => 'Vánoční světýlka', 'items' => [
        ['new', 'Vánoční světýlka vypadají jako opravdové žárovičky: oválek se světlým středem, září kolem a paticí; blikají jasem.'],
        ['fix', 'Vánoční světýlka byla po stranách useknutá; teď jsou vidět celá i se září.'],
    ]],
    ['version' => '2026.12.01.7', 'date' => '2026-12-01', 'title' => 'Vánoční vzhled: hustota sněhu', 'items' => [
        ['new', 'Vánoční vzhled: v patičce si každý zvolí, kolik má padat sněhu (málo, středně, hodně), a světýlka může vypnout zvlášť.'],
        ['fix', 'Vánoční řetězy na webu služby stály při posouvání stránky na místě; teď jsou přichycené ke stránce a posouvají se s ní.'],
    ]],
    ['version' => '2026.12.01.6', 'date' => '2026-12-01', 'title' => 'Vánoční vzhled všude', 'items' => [
        ['new', 'Vánoční ozdoby jsou na všech stránkách webu služby (ceník, funkce, návody) a na ukázkových webech domů.'],
        ['fix', 'Vánoční řetězy světýlek končily pod úvodní sekcí; teď vedou po stranách celé stránky.'],
    ]],
    ['version' => '2026.12.01.5', 'date' => '2026-12-01', 'title' => 'Vánoční úvodní stránka', 'items' => [
        ['new', 'Úvodní stránka služby má do 6. 1. vánoční ozdoby: svislé řetězy světýlek po stranách a jemný sníh. Vypnout je jde v patičce (Bez ozdob).'],
    ]],
    ['version' => '2026.12.01.4', 'date' => '2026-12-01', 'title' => 'SMS zprávy vlastníkům', 'items' => [
        ['new', 'SMS zprávy vlastníkům jsou spuštěné pro všechny weby: důležité oznámení (havárie, odstávka) odejde i jako SMS – jen těm, kdo nemají e-mail, nebo všem. Platí se z kreditu služeb.'],
    ]],
    ['version' => '2026.12.01.3', 'date' => '2026-12-01', 'title' => 'Návod ke smazání údajů', 'items' => [
        ['new', 'Nová stránka Jak smazat své údaje (odkaz v patičce webu služby): jak zrušit propojení s Facebookem, Googlem nebo Microsoftem a jak požádat o smazání účtu.'],
    ]],
    ['version' => '2026.12.01.2', 'date' => '2026-12-01', 'title' => 'Vánoční vzhled a přihlášení přes Google', 'items' => [
        ['new', 'Vánoční vzhled webu: výbor ho zapne v Nastavení → Vzhled – řetěz světýlek pod hlavičkou a jemný sníh, jen od 1. 12. do 6. 1. Každý návštěvník si ozdoby může v patičce vypnout.'],
        ['new', 'Přihlášení přes Google je spuštěné pro všechny weby (Microsoft a Facebook přibudou). Přihlášení přes Apple se nenabízí.'],
    ]],
    ['version' => '2026.12.01.1', 'date' => '2026-12-01', 'title' => 'Drobné opravy', 'items' => [
        ['fix', 'Při zkoušce edice Premium se na několika místech psalo „Standard na zkoušku“; teď je uvedená skutečná edice.'],
        ['fix', 'Ve skleněném vzhledu byla aktivní záložka (bílý text na světlém podkladu) nečitelná.'],
    ]],
    ['version' => '2026.11.30.9', 'date' => '2026-11-30', 'title' => 'Spuštění webu: převod a pozvání přes QR kód', 'items' => [
        ['fix', 'Spuštění webu: hotový převod ze starého webu nešel uzavřít. Uzavře se zrušením klíče („Převod je hotový – zrušit klíč“), nebo tlačítkem „Převod je hotový“.'],
        ['new', 'Spuštění webu: sousedy můžete pozvat jen odkazem s QR kódem – zaregistrují se sami a Vy schválíte. Odkaz přijde i do oznámení a na plakát; web jde spustit i bez e-mailu, jen plakátem.'],
        ['fix', 'API: ověření klíče (GET /api/v1) odmítalo klíč, který neměl oprávnění ke čtení jednotek, i když smí zapisovat.'],
    ]],
    ['version' => '2026.11.30.8', 'date' => '2026-11-30', 'title' => 'Spuštění webu: návrat na krok', 'items' => [
        ['fix', 'Spuštění webu: po návratu z kroku („Hotovo, pokračovat“) se stránka otevřela na prvním nedokončeném kroku místo na tom, ze kterého jste přišli.'],
    ]],
    ['version' => '2026.11.30.7', 'date' => '2026-11-30', 'title' => 'Spuštění webu', 'items' => [
        ['new', 'Po založení webu jedna jasná cesta „Spuštění webu“: otázka, odkud začínáte, a pět kroků za sebou (Dům, Obsah, Lidé, Kontrola, Spustit). Web sám pozná, co je hotové, a napíše konkrétně co – třeba „6 jednotek, podíly dávají 100 %“.'],
        ['new', 'Na obrazovkách, kam krok vede, je nahoře lišta „Spuštění webu – hotovo, pokračovat“, takže se v administraci neztratíte.'],
        ['new', 'Plný přehled s grafy se ukáže až po spuštění webu; místo dlouhého průvodce nabízí jen tři doporučené další kroky.'],
        ['fix', 'Dlouhý název domu se v hlavičce překrýval s menu (tablet) a na telefonu rozšiřoval stránku.'],
    ]],
    ['version' => '2026.11.30.6', 'date' => '2026-11-30', 'title' => 'Převod ze starého webu', 'items' => [
        ['new', 'Převod ze starého webu: adresu starého webu vyplníte do pole a web ji sám doplní do zadání pro AI asistenta.'],
        ['fix', 'Převod ze starého webu: při zkoušce edice Premium stránka neříkala, že s objednaným Premium je převod za Vás zdarma.'],
        ['fix', 'Doporučení AI na tento týden a shrnutí dokumentů ukazovala hvězdičky místo tučného písma.'],
        ['fix', 'Formulář jednotky: pole Plocha bylo posunuté vedle spoluvlastnického podílu.'],
        ['new', 'Hesla si každý volí sám: nový uživatel dostane e-mail s odkazem, kde si heslo nastaví (a tím potvrdí svůj e-mail). „Nové heslo“ u uživatele pošle odkaz místo vygenerovaného hesla.'],
    ]],
    ['version' => '2026.11.30.5', 'date' => '2026-11-30', 'title' => 'Založení webu s vybranou edicí', 'items' => [
        ['fix', 'Založení webu tlačítkem u edice Standard nebo Premium vytvořilo web v edici Zdarma. Průvodce teď zvolenou edici ukazuje v každém kroku a web ji dostane rovnou na zkoušku; v Premium nabídne všech deset šablon a barev.'],
        ['fix', 'Předplatné: u zkoušky edice Premium psalo, že jde o zkoušku Standardu.'],
    ]],
    ['version' => '2026.11.30.4', 'date' => '2026-11-30', 'title' => 'Nápověda i pro obyvatele', 'items' => [
        ['new', 'Nápověda k této stránce i na stránkách pro obyvatele: co tu najdou a jak na to, s odkazem na podporu webu.'],
        ['new', 'Nový návod Pozvání obyvatel na web: import seznamu z tabulky s pozvánkami a odkaz s QR kódem, přes který se obyvatelé sami přihlásí k jednotce.'],
        ['new', 'Nový návod Kredit služeb: za co se kredit platí, dobití převodem s QR kódem a kde vidět, kdo a na co ho použil.'],
    ]],
    ['version' => '2026.11.30.3', 'date' => '2026-11-30', 'title' => 'Nápověda na každé obrazovce administrace', 'items' => [
        ['new', 'Na každé obrazovce administrace rámeček „Nápověda k této stránce“: k čemu obrazovka je, návody k ní a cesta k podpoře.'],
        ['new', 'Když se něco nepovede (chyba ve formuláři), nápověda se otevře sama a u chyby je odkaz na návod.'],
    ]],
    ['version' => '2026.11.30.2', 'date' => '2026-11-30', 'title' => 'Katalog funkcí', 'items' => [
        ['new', 'Katalog funkcí na stránce Co web umí: u každé funkce, jaký problém řeší, co dům získá, pro koho je a v jaké edici.'],
        ['fix', 'Stránka Co web umí: první zvýrazněná dlaždice byla na světlém pozadí nečitelná.'],
    ]],
    ['version' => '2026.11.30.1', 'date' => '2026-11-30', 'title' => 'Novinky a ohlášení údržby', 'items' => [
        ['new', 'Novinky: přehled nových funkcí a oprav s číslem verze, v administraci štítek „Co je nového“.'],
        ['new', 'Ohlášená údržba: pruh na webu nejméně 24 hodin předem, kdy může být web krátce nedostupný.'],
        ['fix', 'Popisy v části Připravujeme neodpovídaly aktuálnímu ceníku.'],
    ]],
    ['version' => '2026.11.29.5', 'date' => '2026-11-29', 'title' => 'Převod obsahu přes AI asistenta', 'items' => [
        ['new', 'Převod obsahu ze starého webu nebo ze zálohy si můžete udělat sami přes AI asistenta (MCP/API).'],
    ]],
    ['version' => '2026.11.29.4', 'date' => '2026-11-29', 'title' => 'Kredit služeb, spotřeba AI, hlídání insolvencí', 'items' => [
        ['new', 'Jeden kredit služeb pro AI, kontroly katastru, SMS, lustrace, Bank iD i jednorázové hlasování; ve výpisu je u každé položky, kdo a na co ho použil.'],
        ['new', 'Spotřeba AI: přehled, kdo, kdy a na co AI použil.'],
        ['new', 'Kontrola katastru: jak často kontrolovat si zvolí výbor (měsíčně, čtvrtletně, pololetně, ročně nebo ručně).'],
        ['new', 'Hlídání insolvencí vlastníků.'],
    ]],
    ['version' => '2026.11.29.3', 'date' => '2026-11-29', 'title' => 'Žádosti a formuláře', 'items' => [
        ['new', 'Obyvatelé podají žádost na webu (telefon, doručovací adresa, počet osob, podnájem, záloha, účet pro přeplatek, dokumenty) a vidí její stav. Po schválení výborem se změna sama zapíše do evidence.'],
        ['new', 'Správcovská firma vidí žádosti ze všech svých domů v partnerském portálu.'],
    ]],
    ['version' => '2026.11.29.2', 'date' => '2026-11-29', 'title' => 'Štítky na zvonky a práce dodavatelů', 'items' => [
        ['new', 'Štítky na zvonky: manželé a rodina jedním jménem („Novákovi“), tisk každého vchodu zvlášť.'],
        ['new', 'Práce dodavatelů: potvrzení QR kódem pro jakoukoli firmu, nejen pro úklid.'],
        ['fix', 'Štítky: z katastru se tiskla předpona „SJ“.'],
        ['fix', 'Nápověda: odkaz na návod Konto bytu z POHODY vedl na nenalezenou stránku.'],
    ]],
    ['version' => '2026.11.29.1', 'date' => '2026-11-29', 'title' => 'Shromáždění online s odpočtem a protokolem hlasování', 'items' => [
        ['new', 'Hlasování online na shromáždění s odpočtem: vlastník potvrdí souhlas, nesouhlas nebo zdržení; může požádat o víc času, předsedající hlasování prodlouží nebo ukončí.'],
        ['new', 'Protokol hlasování: kdo, jak, kdy a odkud hlasoval, včetně historie změn – podklad pro zápis i případný spor.'],
        ['new', 'Hlasování v sále aktivně; negativní hlasování („kdo se nepřihlásí, je pro“) jen když ho stanovy výslovně připouštějí.'],
    ]],
];
