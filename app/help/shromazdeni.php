<p>Shromáždění vlastníků má v administraci vlastní sekci <strong>Shromáždění</strong> (běžné akce – úklid, odečty, brigády – zůstávají v Termínech). Stránka každého shromáždění vede po krocích: <strong>Svolání → Před shromážděním → Na místě → Po shromáždění</strong>. Postup níže je přesně ten, který jsme prošli na zkušebním webu.</p>
<?= help_fig('shrom-0-prehled.jpg', 'Stránka shromáždění: kroky, program po bodech a kontrola lhůty pozvánky.') ?>

<h2>1. Svolání a program po bodech</h2>
<p><strong>Shromáždění → Svolat shromáždění.</strong> Vyplňte datum, čas a místo. Program můžete napsat rovnou – každý bod na samostatný řádek s pomlčkou; řádek bez pomlčky je doprovodný text k předchozímu bodu.</p>
<?= help_fig('shrom-1-termin.jpg', 'Svolání shromáždění: program po řádcích s pomlčkou.') ?>
<p>Po uložení web program rozdělí na body. U bodů, o kterých se rozhoduje, předvyplní <em>O bodu se hlasuje</em> (zahájení, diskuzi a ukončení ne). V <strong>Upravit program</strong> má každý bod vlastní pole: název, zda se o něm hlasuje, <strong>vysvětlení pro vlastníky</strong> a <strong>návrh usnesení</strong> – přesné znění, o kterém se bude hlasovat – a potřebnou většinu. Z bodů se skládá pozvánka, stránka pro vlastníky, podklady k tisku, návrhy k hlasování i zápis.</p>
<?= help_fig('shrom-1b-bod-programu.jpg', 'Bod programu: hlasuje se, vysvětlení a návrh usnesení.') ?>
<p>Pozvánku pošlete tlačítkem <strong>Poslat pozvánku e-mailem</strong> – zpráva se předvyplní s odkazem na stránku shromáždění. Když pozvánku vyvěsíte v domě nebo doručíte jinak, zapište datum v kroku Svolání. Web porovná datum rozeslání s datem konání a upozorní, když je pozvánka později než 15 dní předem.</p>
<p class="callout">Lhůtu 15 dní přede dnem konání uvádíme podle § 1207 odst. 1 občanského zákoníku; stanovy mohou určit delší. <strong>Neověřeno</strong> – právní výklad ověřovací běh neověřuje, ověřte ho ve stanovách.</p>

<h2>2. Vlastníci se přihlásí a nahrají plnou moc</h2>
<p>Vlastník najde shromáždění v menu <strong>Pro obyvatele → Shromáždění</strong> (starší odkazy na Termíny vedou tamtéž). Zvolí, zda přijde, nebo ho zastoupí zmocněnec. U zastoupení si vytiskne předvyplněnou plnou moc, podepíše ji a <strong>nahraje sken nebo fotografii</strong>. Na shromáždění zmocněnec stejně přinese papírový originál.</p>
<?= help_fig('shrom-2-prihlaska.jpg', 'Pohled vlastníka na telefonu: zastoupení a nahraná plná moc.') ?>
<p>Přehled přihlášek je v kroku <em>Před shromážděním</em> pod <strong>Přihlášky</strong>.</p>

<h2>3. Hlasovací karty po skupinách</h2>
<p>Jednotky se <strong>stejným spoluvlastnickým podílem</strong> tvoří skupinu – web jim přidělí písmeno (A, B, C…) a barvu karty. Názvy a barvy změníte v <strong>Shromáždění → Hlasovací karty po skupinách</strong>. V <strong>Podkladech k tisku</strong> má každá jednotka svou kartu s písmenem a barevným pruhem; zmocněnec za tři jednotky dostane tři karty. Přibyly i <em>sčítací archy po skupinách</em>, kam skrutátor píše jen počty karet každé barvy.</p>
<?= help_fig('shrom-5b-karta.jpg', 'Hlasovací karta jednotky s písmenem a barvou skupiny.') ?>

<h2>4. Prezence na místě</h2>
<p>V den shromáždění otevřete <strong>Prezence a hlasování</strong>. U každé jednotky klikněte <em>Osobně</em> nebo <em>Zmocněnec</em> – uloží se to hned a nahoře se sečtou podíly. U zmocněnce zaškrtněte <em>plná moc předložena</em>. Kdo je osobně a chce hlasovat telefonem, tomu zaškrtněte <strong>hlasuje mobilem</strong> – kartu pak nezvedá. Zmocněnec hlasuje vždy kartou.</p>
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
