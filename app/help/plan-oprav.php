<p>Plán oprav ukazuje, jestli fond oprav (dlouhodobá záloha na správu domu) vystačí na opravy, které dům čekají. Web spočítá zůstatek fondu na 10–20 let dopředu, zvýrazní roky, kdy by šel do mínusu, a navrhne, o kolik by bylo třeba zvýšit měsíční příspěvky.</p>

<h2>1. Nastavte fond</h2>
<ol>
  <li>V administraci otevřete <strong>Technická správa → Plán oprav a fond</strong> (v menu hned pod Revizemi a údržbou) a v části <strong>Nastavení fondu</strong> zadejte stav fondu a den, ke kterému platí. Stav zjistíte z účetnictví společenství (zůstatek účtu dlouhodobé zálohy / fondu oprav).</li>
  <li>Zvolte, jak se příspěvky počítají: <strong>celková částka za dům</strong> (rozpočítá se podle spoluvlastnických podílů jednotek), nebo <strong>stejná částka za každou jednotku</strong>. Stejnou částku musí určovat prohlášení vlastníka, jinak se přispívá podle podílů (§ 1180 odst. 1 občanského zákoníku). Dokud to v nastavení nepotvrdíte, web na to upozorní; výpočet běží i tak.</li>
  <li>Volitelně zadejte délku výhledu a odhad růstu cen oprav v procentech ročně.</li>
</ol>
<p class="callout">Údaje z účetnictví si přinášíte zvenku – web je nekontroluje. Příspěvky za měsíc, ke kterému stav platí, považuje za už započtené.</p>

<h2>2. Přidejte plánované opravy</h2>
<p>V části <strong>Plánované opravy</strong> klikněte na <strong>+ Přidat opravu</strong> (na telefonu tlačítko <strong>+</strong> ve spodní liště) a zadejte název, rok, odhad nákladů, prioritu a stav. Hotové opravy se do výhledu nepočítají; nehotové opravy z minulých let se počítají do prvního roku výhledu.</p>
<?= help_fig('plan-oprav-1-vyhled.jpg', 'Výhled fondu: roky v mínusu jsou zvýrazněné a nad grafem je potřebné zvýšení příspěvků.') ?>

<h2>3. Čtěte výhled</h2>
<p>V grafu je pro každý rok zůstatek fondu na konci roku a plánované náklady; roky v mínusu jsou podbarvené. Když fond nestačí, web nad grafem uvede nejnižší měsíční příspěvek domu, se kterým fond nikdy neklesne pod nulu, a o kolik je to víc (i průměrně na jednotku). V části <strong>Příspěvky jednotek</strong> je rozpočet na jednotlivé jednotky.</p>
<p class="callout">O výši příspěvků do fondu oprav rozhoduje shromáždění, pokud stanovy nesvěřují rozhodnutí výboru. Výhled je podklad, ne rozhodnutí.</p>

<h2>4. Zveřejněte obyvatelům (nepovinné)</h2>
<p>Zaškrtněte <strong>Zveřejnit přehled obyvatelům</strong>. Přihlášení obyvatelé pak na stránce <strong>Plán oprav</strong> (odkaz mají na stránce Můj účet) uvidí stav fondu, plánované opravy, výhled a svůj měsíční příspěvek – jen pro čtení.</p>
