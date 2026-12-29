<p>Shromáždění vlastníků má v administraci vlastní sekci <strong>Shromáždění</strong> (běžné akce – úklid, odečty, brigády – zůstávají v Termínech). Stránka každého shromáždění vede po krocích: <strong>Svolání → Před shromážděním → Na místě → Po shromáždění</strong>. Postup níže je přesně ten, který jsme prošli na zkušebním webu.</p>
<?= help_fig('shrom-0-prehled.jpg', 'Stránka shromáždění: kroky, program po bodech a kontrola lhůty pozvánky.') ?>

<h2>1. Svolání a program po bodech</h2>
<p>Nejrychlejší cesta je průvodce <strong>Shromáždění → Svolat shromáždění</strong>: datum a místo, program s obvyklými body, podklady a rozeslání pozvánky ve čtyřech krocích – viz článek <a href="<?= url('/admin/napoveda/svolat-shromazdeni') ?>">Svolat shromáždění ve čtyřech krocích</a>. Shromáždění můžete také jen zapsat: <strong>Shromáždění → Jen zapsat termín.</strong> Vyplňte datum, čas a místo. Program můžete napsat rovnou – každý bod na samostatný řádek s pomlčkou; řádek bez pomlčky je doprovodný text k předchozímu bodu.</p>
<?= help_fig('shrom-1-termin.jpg', 'Svolání shromáždění: program po řádcích s pomlčkou.') ?>
<p>Po uložení web program rozdělí na body. U bodů, o kterých se rozhoduje, předvyplní <em>O bodu se hlasuje</em> (zahájení, diskuzi a ukončení ne). V <strong>Upravit program</strong> má každý bod vlastní pole: název, zda se o něm hlasuje, <strong>vysvětlení pro vlastníky</strong> a <strong>návrh usnesení</strong> – přesné znění, o kterém se bude hlasovat – a potřebnou většinu. Z bodů se skládá pozvánka, stránka pro vlastníky, podklady k tisku, návrhy k hlasování i zápis.</p>
<?= help_fig('shrom-1b-bod-programu.jpg', 'Bod programu: hlasuje se, vysvětlení a návrh usnesení.') ?>
<p>Pozvánku pošlete tlačítkem <strong>Poslat pozvánku e-mailem</strong> – zpráva se předvyplní s odkazem na stránku shromáždění. Když pozvánku vyvěsíte v domě nebo doručíte jinak, zapište datum v kroku Svolání. Web porovná datum rozeslání s datem konání a upozorní, když pozvánka odešla později, než vyžaduje lhůta podle stanov (výchozí 15 dní; nastavíte ji v průvodci svoláním).</p>
<p class="callout">Lhůtu pozvánky určují stanovy; když ji neurčují, použije se pro společenství přiměřeně pravidlo pro spolek – nejméně 30 dní před zasedáním (§ 1221 odst. 1 a § 249 odst. 1 občanského zákoníku), viz <a href="<?= url('/admin/napoveda/svolat-shromazdeni') ?>#lhuta">Lhůta pozvánky</a>. <strong>Neověřeno</strong> – právní výklad ověřovací běh neověřuje, ověřte ho ve stanovách.</p>

<h2>2. Vlastníci se přihlásí a nahrají plnou moc</h2>
<p>Vlastník najde shromáždění v menu <strong>Hlasování → Shromáždění</strong> (starší odkazy na Termíny vedou tamtéž). Zvolí, zda přijde, nebo ho zastoupí zmocněnec. U zastoupení si vytiskne předvyplněnou plnou moc, podepíše ji a <strong>nahraje sken nebo fotografii</strong>. Na shromáždění zmocněnec stejně přinese papírový originál.</p>
<?= help_fig('shrom-2-prihlaska.jpg', 'Pohled vlastníka na telefonu: zastoupení a nahraná plná moc.') ?>
<p>Přehled přihlášek je v kroku <em>Před shromážděním</em> pod <strong>Přihlášky</strong>.</p>

<h2>3. Hlasovací karty po skupinách</h2>
<p>Jednotky se <strong>stejným spoluvlastnickým podílem</strong> tvoří skupinu – web jim přidělí písmeno (A, B, C…) a barvu karty. Názvy a barvy změníte v <strong>Shromáždění → Hlasovací karty po skupinách</strong>. V <strong>Podkladech k tisku</strong> má každá jednotka svou kartu s písmenem a barevným pruhem; zmocněnec za tři jednotky dostane tři karty. Přibyly i <em>sčítací archy po skupinách</em>, kam skrutátor píše jen počty karet každé barvy.</p>
<?= help_fig('shrom-5b-karta.jpg', 'Hlasovací karta jednotky s písmenem a barvou skupiny.') ?>

<h2>4. Prezence na místě</h2>
<p>V den shromáždění otevřete <strong>Prezence a hlasování</strong>. U každé jednotky klikněte <em>Osobně</em> nebo <em>Zmocněnec</em> – uloží se to hned a nahoře se sečtou podíly. U zmocněnce zaškrtněte <em>plná moc předložena</em>. Kdo je osobně a chce hlasovat telefonem, tomu zaškrtněte <strong>hlasuje mobilem</strong> – kartu pak nezvedá. Zmocněnec hlasuje kartou; mobilem jen tehdy, když jste jeho plnou moc potvrdili (viz <a href="<?= url('/admin/napoveda/hlasovani-v-zastoupeni') ?>">Hlasování v zastoupení</a>).</p>
<p>Když přítomní potřebný podíl hlasů nemají, pokračujte oddílem <a href="#neusnasenischopne">Když shromáždění není usnášeníschopné</a>.</p>
<?= help_fig('shrom-3-prezence-soucet.jpg', 'Součet podílů přítomných a usnášeníschopnost.') ?>
<?= help_fig('shrom-4-prezence-tabulka.jpg', 'Prezence: přítomnost jednotek, hlasování mobilem, zmocněnec s plnou mocí.') ?>

<h2>5. Hlasování</h2>
<p>Pod prezencí web nabídne <strong>návrhy z programu</strong> – body „hlasuje se“ se zněním návrhu usnesení a většinou z programu.</p>
<?= help_fig('shrom-5-z-programu.jpg', 'Návrhy z programu: předvybrané jsou body, o kterých se hlasuje.') ?>
<p><strong>Mobilem:</strong> když v sále někdo hlasuje mobilem, klikněte u návrhu <em>Pustit na mobily</em>. Vlastník na stránce shromáždění klikne <em>Otevřít hlasování</em> a zvolí Pro / Proti / Zdržuji se. Výbor vidí, kolik z nich už hlasovalo. Kdo do konce nehlasuje, počítá se jako zdržel se.</p>
<?= help_fig('shrom-6b-mobil.jpg', 'Hlasování mobilem v sále (pohled vlastníka).') ?>
<p><strong>Kartami:</strong> klikněte <em>Sčítat kartami po skupinách</em>, zeptejte se „Kdo je pro? Kdo je proti? Kdo se zdržel?“ a u každé skupiny zapište jen <strong>počty zvednutých karet</strong>. Web ukáže, kolik karet ve skupině zbývá („nehlasoval“ – počítá se jako zdržel se), a odmítne víc karet, než kolik je ve skupině hlasujících kartou v sále. Výsledek přepočítá podle podílů a sečte ho s hlasy mobilem a online.</p>
<?= help_fig('shrom-6-hlasovani.jpg', 'Počty karet po skupinách; web hlídá, že jich není víc, než je v sále.') ?>
<p><strong>Jmenovitě:</strong> bez přepnutí na karty kliknete u každé jednotky její hlas (vhodné pro malý dům). Po hlasování klikněte <strong>Uzavřít hlasování</strong> – výsledek se zafixuje a nezmění ho, když pak někdo odejde.</p>
<p class="callout">Potřebnou většinu (nadpoloviční, 2/3 nebo 3/4 přítomných, většina všech vlastníků) určují zákon a stanovy. Web počítá podle té, kterou u bodu zvolíte. Hlasování mobilem osobně přítomného vlastníka v sále nepovažujeme za účast „technickými prostředky“, a proto pro ně web nevyžaduje ustanovení stanov o online shromáždění – <strong>tento výklad je neověřený</strong>; máte-li pochybnost, ověřte ho u právníka nebo ve stanovách.</p>

<h2>6. Zápis a zveřejnění</h2>
<p><strong>Zápis ze shromáždění</strong> (krok Po shromáždění) převezme účast, program a výsledky. U návrhů hlasovaných kartami uvede způsob sčítání a počty karet každé skupiny, u ostatních kolik hlasů přišlo mobilem, online a jmenovitě. Doplňte předsedajícího, zapisovatele a průběh, zápis vytiskněte nebo uložte jako PDF.</p>
<?= help_fig('shrom-7-zapis.jpg', 'Výsledky a způsob hlasování v zápisu.') ?>
<p>Podepsaný zápis nahrajte v kroku <strong>Zveřejnění zápisu</strong>. Uloží se do Dokumentů (Zápisy ze shromáždění) a vlastníci ho uvidí u shromáždění spolu s výsledky usnesení.</p>
<?= help_fig('shrom-8-vysledky.jpg', 'Výsledky a zápis na stránce shromáždění pro vlastníky.') ?>

<h2 id="neusnasenischopne">7. Když shromáždění není usnášeníschopné</h2>
<p>Web porovnává podíl hlasů zapsaných v prezenci s hranicí z <strong>Nastavení</strong> (výchozí je „více než 50 % všech hlasů“). Když je shromáždění dnes nebo už proběhlo, prezence se zapisovala a přítomní hranici nepřekročili, ukáže se nahoře na stránce shromáždění rámeček <strong>Shromáždění nebylo usnášeníschopné. Co dál?</strong> Uvádí, kolik hlasů bylo přítomno a kolik je potřeba. V den konání ho uvidíte už během zapisování prezence, dokud přítomní potřebný podíl nemají. Dokud prezenci nezapíšete, web nic netvrdí.</p>
<?= help_fig('shromazdeni-nahradni.jpg', 'Rámeček „Co dál?“ na stránce shromáždění: hlasování mimo zasedání z programu a náhradní shromáždění.') ?>
<h3>Rozhodnutí mimo zasedání (per rollam)</h3>
<p>Tlačítko <strong>Připravit hlasování z programu</strong> je v rámečku, když má program aspoň jeden bod, o kterém se hlasuje. Otevře formulář nového hlasování a předvyplní:</p>
<ul>
  <li><strong>název</strong> „Rozhodnutí mimo zasedání: “ a název shromáždění,</li>
  <li><strong>úvodní text</strong> – že shromáždění svolané na daný den nebylo usnášeníschopné a že se navrhuje rozhodnout o týchž záležitostech mimo zasedání,</li>
  <li><strong>body, o kterých se hlasuje</strong> – za každý bod programu označený „hlasuje se“ jeden řádek se zněním návrhu usnesení; kde návrh usnesení chybí, použije se název bodu,</li>
  <li><strong>lhůtu</strong> – hlasuje se ode dneška a konec je nastaven o 15 dní později,</li>
  <li>vazbu na shromáždění (pole <em>Patří ke shromáždění</em>); zveřejnění výsledků po ukončení je vypnuté, dokud ho nezaškrtnete.</li>
</ul>
<p>Hranice přijetí zůstává podle Nastavení a platí pro celé hlasování – většina zvolená u jednotlivých bodů programu se nepřenáší. Předvyplněním se nic neuloží – hlasování vznikne a spustí se až tlačítkem <strong>Uložit a spustit hlasování</strong>; do té doby můžete vše upravit.</p>
<h3>Náhradní shromáždění</h3>
<p>U běžného shromáždění je v rámečku i formulář <strong>Svolat náhradní shromáždění</strong>: zadejte datum (nejdříve zítřek), začátek (předvyplněný je čas původního shromáždění) a zaškrtněte, že ho Vaše stanovy připouštějí – bez zaškrtnutí ho web nezaloží. Tlačítko <strong>Založit náhradní shromáždění</strong> vytvoří nový termín s názvem „Náhradní shromáždění: …“, se stejným místem a <strong>se stejným programem</strong> – body včetně vysvětlení, návrhů usnesení a zvolené většiny. Prezence se nepřenáší. Po založení web připomene, že pozvánku máte rozeslat podle stanov.</p>
<p>Na stránce náhradního shromáždění je nahoře upozornění s odkazem na původní shromáždění a prezence ho počítá jako usnášeníschopné už při <strong>alespoň 40 % všech hlasů</strong>. U původního shromáždění se místo formuláře ukáže odkaz <em>Založeno</em>. K náhradnímu shromáždění už další náhradní založit nejde (hlídá to automatický test, ověřovací běh v prohlížeči to nezkoušel).</p>
<p class="callout">Právní část uvádíme podle občanského zákoníku: shromáždění je usnášeníschopné za přítomnosti vlastníků s většinou všech hlasů (§ 1206 odst. 2); připouštějí-li to stanovy, je náhradní shromáždění usnášeníschopné při alespoň 40 % všech hlasů a kdo a v jaké lhůtě ho svolává, hledejte ve stanovách (§ 1210); o týchž záležitostech může ten, kdo shromáždění svolal, navrhnout rozhodnutí mimo zasedání, i když to stanovy výslovně neupravují (§ 1211 odst. 1), se lhůtou k vyjádření 15 dnů, neurčí-li stanovy delší, a většinou počítanou z hlasů všech vlastníků (§ 1214); krajní možností je návrh kteréhokoli vlastníka, aby rozhodl soud (§ 1209). <strong>Neověřeno</strong> – ověřovací běh zkouší jen to, co dělá web; právní výklad neověřuje a web nehlídá, co k náhradnímu shromáždění a k rozhodování mimo zasedání říkají Vaše stanovy. Rozhodující jsou stanovy a zákon, v pochybnostech se poraďte s právníkem.</p>
