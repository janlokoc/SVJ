<p>Jmenovky do zvonkového tabla a na poštovní schránky vytisknete přímo z webu se jmény z evidence jednotek – na arch samolepicích štítků A4, nebo na tvrdší papír, který nastříháte. Rozměry se zadávají v milimetrech podle obalu archu se štítky.</p>
<p class="callout"><strong>Jméno na zvonek a schránku jen se souhlasem obyvatele.</strong> Jmenovky visí na veřejném místě. Kdo jméno vystavené nechce, tomu jednotku vynechejte nebo napište jen číslo bytu (viz bod 3).</p>
<p class="callout">Tisk na skutečné tiskárně a skutečný arch se štítky jsme ověřit nemohli – ověřovací běh tiskárnu nemá. Ověřeno je, že web štítky na stránce rozmístí přesně podle zadaných milimetrů (včetně posunu z kalibrace) a že tisk z prohlížeče do PDF dá stránky A4.</p>

<h2>1. Šablona: štítek a arch</h2>
<ol>
  <li>V administraci otevřete <strong>Jednotky</strong> a nahoře klikněte na <strong>Štítky na zvonky</strong>. Poprvé se otevře nová šablona s výchozími hodnotami (štítek 60 × 18 mm, 3 sloupce × 14 řádků).</li>
  <li>Opište z obalu archu <strong>šířku a výšku štítku</strong>, <strong>počet sloupců a řádků</strong>, <strong>horní a levý okraj</strong> archu a <strong>mezery</strong> mezi štítky – vše v mm (desetinná místa s čárkou). Pod poli web ukáže, kolik štítků se na arch vejde.</li>
  <li>Když se štítky na A4 nevejdou nebo je písmo vyšší než štítek, web po uložení napíše, o kolik mm arch přesahují. Uložit jde i tak.</li>
</ol>
<?= help_fig('stitky-1-arch.jpg', 'Štítek a arch: rozměry v mm podle obalu archu.') ?>
<p>V části <strong>Co se tiskne</strong> zvolíte příjmení, nebo celé jméno, zda tisknout všechna jména na jednotce, číslo jednotky (hodí se na schránky) a u pronajatých bytů nájemníka. Jména se berou z pole <strong>Vlastník dle evidence</strong> (z katastru ve tvaru „Příjmení Jméno“), nebo z účtů vlastníků na webu; tituly, údaje v závorce a předpona „SJ“/„SJM“ (společné jmění manželů) se netisknou. V části <strong>Písmo a pořadí</strong> nastavíte písmo, velikost a pořadí štítků (např. podle patra shora dolů jako na tablu). Delší jméno se při tisku samo zmenší, aby se na štítek vešlo.</p>
<p>Volba <strong>Rodinu jedním jménem</strong> (zapnutá od začátku) dá manželům a rodině s jedním příjmením společnou jmenovku: „Novákovi“ místo „Novák, Nováková“, „Malí“ místo „Malý, Malá“, s celými jmény „Petr a Marie Novákovi“. Web to pozná z mužské a ženské podoby příjmení přímo na serveru, bez umělé inteligence – jména nikam neodcházejí. Různá příjmení (např. „Novák, Dvořáková“) nechá, jak jsou; kde se to nehodí, napište vlastní text (bod 3).</p>
<?= help_fig('stitky-5-rodina.jpg', 'Co se tiskne: rodina jedním jménem.') ?>
<p>Edice Zdarma má jednu šablonu; v edici Standard a vyšší můžete mít další (např. zvlášť pro zvonky a pro schránky) – přepínají se nad formulářem.</p>

<h2>2. Načatý arch: začít od štítku č.</h2>
<p>Když část archu už chybí, zadejte v poli <strong>Začít od štítku č.</strong> číslo prvního volného štítku. Štítky se počítají po řádcích zleva doprava; při 3 sloupcích je štítek č. 4 první v druhém řádku. Pozice před ním zůstanou prázdné.</p>

<h2>3. Ruční přepsání a vynechání</h2>
<p>Dole v tabulce <strong>Jmenovky</strong> je u každé jednotky text z evidence. Kde má být jinak (např. jen „Nováková“), napište ho do sloupce <strong>Vlastní text</strong>. Jednotku, jejíž obyvatelé jméno vystavit nechtějí, označte <strong>Vynechat</strong> – na arch se nevytiskne. Vlastní text i vynechání platí pro všechny šablony a nadpis tabulky ukazuje, kolik jmenovek se vytiskne.</p>
<?= help_fig('stitky-3-jmenovky.jpg', 'Jmenovky: vlastní text u jednotky A/2, jednotka B/3 vynechaná.') ?>

<h2>4. Zkušební tisk a kalibrace</h2>
<ol>
  <li>Klikněte na <strong>Uložit a zobrazit tisk</strong>. Otevře se náhled archů A4 s rozmístěnými štítky; nahoře je počet štítků a archů.</li>
  <li>Klikněte na <strong>Vytisknout</strong>. V okně tisku zvolte měřítko <strong>100 % (skutečná velikost)</strong>, ne „přizpůsobit stránce“, a bez okrajů a záhlaví.</li>
  <li>Nejdřív vytiskněte jeden arch na <strong>obyčejný papír</strong>, přiložte ho na arch se štítky a podívejte se proti světlu.</li>
  <li>Je-li text posunutý, zadejte v části <strong>Kalibrace tiskárny</strong> <strong>posun doprava</strong> a <strong>posun dolů</strong> v mm (záporné číslo posune doleva / nahoru) a tiskněte znovu. Ořezové značky na okraji archu ukazují hrany štítků – podle nich se papír stříhá a kontroluje posun.</li>
</ol>
<p><strong>Více vchodů:</strong> má-li každý vchod vlastní tablo, nechte v šabloně „Všechny vchody“ a v náhledu tisku nahoře klikněte na vchod (<em>Tisknout: všechny vchody · A · B …</em>). Náhled pak ukáže jen jmenovky toho vchodu – vytisknete je nebo uložíte do PDF zvlášť pro každý vchod.</p>
<?= help_fig('stitky-2-kalibrace.jpg', 'Kalibrace: posun o 1,5 mm doprava a 0,5 mm nahoru, ořezové značky.') ?>
<?= help_fig('stitky-4-nahled.jpg', 'Náhled tisku: začíná se štítkem č. 4, vynechaná jednotka chybí.') ?>
