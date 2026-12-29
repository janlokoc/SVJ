<p>Vlastníci se mohou shromáždění zúčastnit a hlasovat na dálku – přes videohovor a web domu. Shromáždění může být <strong>hybridní</strong> (část vlastníků na místě, část online) nebo celé <strong>online</strong>. Prezence, usnášeníschopnost, hlasování i zápis počítají obě skupiny dohromady.</p>
<p class="callout"><strong>Nejdřív stanovy.</strong> Účast a hlasování technickými prostředky jsou platné jen tehdy, když to umožňují stanovy (§ 1206 odst. 2 občanského zákoníku). Bez takového ustanovení musí být shromáždění prezenční. Vzorové ustanovení najdete v administraci pod <strong>Shromáždění online</strong> – znění si nechte zkontrolovat; změnu stanov schvaluje shromáždění a zapisuje se do veřejného rejstříku.</p>

<h2>1. Zapnutí pro dům</h2>
<p><strong>Administrace → Shromáždění online.</strong> Zaškrtněte <em>Povolit shromáždění online a hybridní</em>. Pokud stanovy vyžadují silnější ověření totožnosti, zaškrtněte i <em>ověřit vlastníka kódem z e-mailu</em> – vlastník pak při připojení dostane šestimístný kód (platí 10 minut).</p>
<p>Shromáždění online je ve všech edicích a v ceně. Na formě nezáleží: edice omezuje jen počet shromáždění a hlasování mimo zasedání za rok dohromady (Zdarma 3, Standard 6, Premium bez omezení); náhradní shromáždění se nepočítá.</p>
<?= help_fig('shrom-online-1-nastaveni.jpg', 'Shromáždění online: zapnutí pro dům a vzorové ustanovení stanov.') ?>

<h2>2. Forma u termínu a odkaz na videohovor</h2>
<p><strong>Termíny → termín shromáždění.</strong> V části <em>Forma shromáždění</em> zvolte <em>Hybridní</em> nebo <em>Online</em>. Do pole <em>Odkaz na videohovor</em> vložte adresu z pozvánky do Microsoft Teams, Zoomu nebo Google Meet, nebo klikněte <strong>Vytvořit místnost Jitsi</strong> – web doplní adresu nové místnosti na meet.jit.si s náhodným názvem. Nakonec zaškrtněte <em>Stanovy umožňují účast a hlasování technickými prostředky</em> a do pole <em>Článek stanov</em> napište, kde to stanovy říkají (např. „čl. VIII odst. 4“) – článek se uvede v zápisu; bez toho termín uložit nejde.</p>
<?= help_fig('shrom-online-2-termin.jpg', 'Forma shromáždění, odkaz na videohovor a potvrzení stanov.') ?>
<p class="hint">Jitsi Meet (meet.jit.si) je veřejná služba zdarma. Místnost musí otevřít přihlášený uživatel – předsedající se přihlásí účtem Google, GitHub nebo Facebook (podle oznámení Jitsi z 22. 8. 2023); vlastníci se připojují bez účtu. Podle podmínek služby (z roku 2020) je bezplatné použití omezené na 25 připojení měsíčně – u velkého domu proto zvažte Teams, Zoom nebo Google Meet, které už výbor možná používá. Kdo zná adresu místnosti, může do ní vstoupit. Proto má místnost náhodný název a odkaz vidí jen vlastníci, kteří se v den konání připojí na webu. Videohovory web neprovozuje ani nenahrává. Chování služeb Jitsi, Teams, Zoom a Google Meet jsme neověřovali – jde o cizí weby.</p>

<h2>3. Vlastník se připojí</h2>
<p>V den konání vlastník na stránce termínu klikne <strong>Připojit se online</strong> a potvrdí. Web ho zapíše do prezence za všechny jeho jednotky (kromě těch, které už jsou na místě osobně nebo přes zmocněnce) a uloží čas, IP adresu a způsob ověření. Videohovor se otevře v nové kartě; stránka na webu zůstane otevřená kvůli hlasování.</p>
<?= help_fig('shrom-online-3-pripojeni.jpg', 'Pohled vlastníka: přítomen online, odkaz na videohovor.') ?>
<p>Zmocněnec se může připojit a hlasovat za zastoupenou jednotku, když jste jeho plnou moc předem potvrdili, viz <a href="<?= url('/admin/napoveda/hlasovani-v-zastoupeni') ?>">Hlasování v zastoupení</a>.</p>
<p>Když vlastník odchází dřív, klikne <strong>Odcházím</strong> – jeho podíly se přestanou počítat do přítomných. Vrátit se může stejným tlačítkem.</p>

<h2>4. Prezence: na místě i online dohromady</h2>
<p>V <strong>Prezenci na místě</strong> vidíte u každé jednotky, zda je přítomna osobně, přes zmocněnce, nebo online. Souhrn podílů a usnášeníschopnost se obnovují samy každé 4 sekundy. V části <em>Účast a hlasování online</em> je seznam připojení (kdo, kdy, ověření, IP adresa).</p>
<?= help_fig('shrom-online-4-prezence.jpg', 'Prezence: součet podílů včetně online přítomných.') ?>

<h2>5. Hlasování online s odpočtem</h2>
<p>Až návrh přednesete, vyberte u něj v části <em>Účast a hlasování online</em> délku hlasování (30 s až 2 minuty, nebo bez limitu; výchozí 1 minuta) a klikněte <strong>Pustit k hlasování online</strong>. Připojení vlastníci ho do několika sekund uvidí na webu s odpočtem. Předvybraný je <strong>souhlas</strong> – platí, až ho vlastník tlačítkem <em>Potvrdit souhlas</em> potvrdí; může ho změnit na <em>Nesouhlasím</em> nebo <em>Zdržuji se</em>. Hlas platí za všechny jeho online jednotky podle podílů a do konce odpočtu ho může měnit.</p>
<?= help_fig('shrom-online-5-hlasovani.jpg', 'Pohled vlastníka: odpočet, potvrzení souhlasu, nesouhlas nebo zdržení se a žádost o víc času.') ?>
<p>U běžícího hlasování vidíte, <strong>kolik online jednotek už hlasovalo a kdo ještě ne</strong>. Vlastník může kliknout <em>Potřebuji víc času</em> – žádost se Vám ukáže se jménem a časem. Hlasování můžete <strong>prodloužit</strong> (+30 s, +1 min), nebo ho <strong>ukončit hned</strong>, jakmile všichni hlasovali, ať lidé v sále nečekají. Po vypršení času online hlasovat nejde; výsledek se průběžně sčítá u návrhu spolu s hlasy v sále.</p>
<?= help_fig('shrom-online-5b-rizeni.jpg', 'Pohled výboru: odpočet, kdo ještě nehlasoval, žádost o víc času, prodloužení a ukončení.') ?>
<p class="callout"><strong>Kdo online nepotvrdí, počítá se jako „zdržel se“</strong> – mlčení online může být jen výpadek spojení. Kdo se na web nepřipojí (nebo z něj odejde), není přítomen. Tato pravidla a časový limit uveďte v pozvánce spolu se způsobem připojení a ověření totožnosti.</p>
<p><strong>Hlasy v sále</strong> zapisuje výbor. Pokud stanovy výslovně připouštějí negativní hlasování („kdo se nepřihlásí, je pro“), zapněte ho v <strong>Nastavení webu</strong>, záložka <strong>Shromáždění</strong>, s uvedením článku stanov; jinak se hlasuje aktivně – u každé jednotky v sále zapíšete pro, proti, nebo zdržel se (po sečtení rukou jde zbylým v sále zapsat stejný hlas najednou), bez zapsaného hlasu se jednotka počítá jako zdržel se. Online hlasy výbor nepřepisuje. Hlasování ukončíte tlačítkem <strong>Uzavřít hlasování</strong> – výsledek i jmenovitý stav se zafixují.</p>

<h2>6. Protokol hlasování: kdo jak hlasoval</h2>
<p>Tlačítko <strong>Protokol hlasování</strong> v Prezenci na místě ukáže u každého návrhu jmenovitý přehled po jednotkách: podíl, způsob účasti (v sále osobně, zmocněnec, online), hlas, kdo ho zaznamenal (vlastník na webu, nebo člen výboru v sále), čas na sekundy a u hlasů online IP adresu; u změněného hlasu i historii změn a průběh hlasování (spuštění, prodloužení, ukončení, žádosti o víc času, uzavření). Záznamy se nemažou. Protokol je příloha zápisu – obsahuje osobní údaje, proto se uchovává u společenství a nezveřejňuje se na webu.</p>
<?= help_fig('shrom-online-7-protokol.jpg', 'Protokol hlasování: jmenovitě po jednotkách, s časem a způsobem.') ?>

<h2>7. Zápis a prezenční listina</h2>
<p><strong>Zápis ze shromáždění</strong> uvede formu shromáždění, článek stanov, službu videohovoru, pravidla hlasování online, kdo se účastnil online (s časy připojení a odchodu) a u každého návrhu přítomnost při hlasování a kolik hlasů přišlo online a kolik na místě. <strong>Prezenční listina</strong> má u online jednotek „online“ a v příloze seznam připojení a hlasů odevzdaných online s časem.</p>
<?= help_fig('shrom-online-6-zapis.jpg', 'Zápis: forma shromáždění a hlasy online a na místě.') ?>
