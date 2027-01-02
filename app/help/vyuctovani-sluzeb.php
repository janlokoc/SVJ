<p>Vyúčtování služeb (teplo, voda, výtah, úklid…) můžete vlastníkům doručit přes web. Každý vlastník uvidí jen vyúčtování své jednotky, potvrdí jeho převzetí a případně podá námitku. Web hlídá lhůty podle <strong>zákona č.&nbsp;67/2013&nbsp;Sb.</strong>:</p>
<ul>
  <li>vyúčtování je třeba doručit <strong>do 4 měsíců od konce zúčtovacího období</strong> (za rok 2025 tedy do 30. 4. 2026),</li>
  <li>vlastník může podat námitku <strong>do 30 dnů od doručení</strong>,</li>
  <li>námitku je třeba vyřídit <strong>do 30 dnů od jejího podání</strong>.</li>
</ul>

<p>Nemáte firmu, která vyúčtování spočítá? V edici Premium ho z nákladů, záloh a odečtů spočítá web: <a href="<?= url('/admin/napoveda/vypocet-vyuctovani') ?>">Výpočet vyúčtování služeb</a>.</p>

<h2>1. Připravte soubory od firmy, která vyúčtování zpracovala</h2>
<p>Odečtová nebo správcovská firma obvykle dodá vyúčtování jako jeden PDF soubor za každou jednotku. Web jednotku pozná z názvu souboru – například <code>A-5.pdf</code>, <code>B10.pdf</code> nebo <code>vyuctovani_A_3.pdf</code> (písmeno vchodu a číslo jednotky).</p>
<p class="callout">Jak soubory pojmenovává Vaše firma, jsme ověřit nemohli. Když dodá jeden velký PDF pro celý dům, požádejte ji o rozdělení po jednotkách.</p>

<h2>2. Založte vyúčtování a nahrajte soubory</h2>
<ol>
  <li>V administraci otevřete <strong>Vyúčtování služeb</strong>, vyplňte název a zúčtovací období a klikněte na <strong>Založit vyúčtování</strong>.</li>
  <li>V části <strong>Nahrát soubory jednotek</strong> vyberte všechny soubory najednou a klikněte na <strong>Nahrát soubory</strong>.</li>
  <li>Soubory, u kterých se jednotka z názvu nepoznala, jsou v části <strong>Soubory bez jednotky</strong> – otevřete je, vyberte jednotku a klikněte na <strong>Přiřadit</strong>.</li>
</ol>
<?= help_fig('vyuctovani-1-nahrano.jpg', 'Po nahrání: soubor, u kterého se jednotka z názvu nepoznala, přiřadíte ručně.') ?>

<h2>3. Zveřejněte</h2>
<p>V části <strong>Zveřejnit a doručit</strong> zadejte den doručení (obvykle dnešní den) a klikněte na <strong>Zveřejnit</strong>. Vlastníci jednotek dostanou e-mail. Od dne doručení běží 30 dnů pro námitky. Zveřejněné vyúčtování už nejde smazat – slouží jako doklad o doručení.</p>
<p class="callout">Vyúčtování vidí jen <strong>vlastníci</strong> jednotky s účtem na webu, ne nájemníci. Jednotkám bez účtu vlastníka (v přehledu označené „bez účtu vlastníka“) je třeba vyúčtování doručit jinak.</p>

<h2>4. Sledujte stav po jednotkách</h2>
<p>Tabulka <strong>Stav po jednotkách</strong> ukazuje, kdy bylo vyúčtování doručeno, kdo a kdy potvrdil převzetí, do kdy lze podat námitku a zda je námitka k vyřízení. Vlastník převzetí potvrdí v části <strong>Moje vyúčtování</strong> (odkaz má na stránce Můj účet) tlačítkem <strong>Potvrzuji převzetí</strong>.</p>
<?= help_fig('vyuctovani-2-vlastnik.jpg', 'Vlastník: otevření vyúčtování, potvrzení převzetí a námitka.') ?>

<h2>5. Vyřiďte námitky</h2>
<p>O nové námitce dostanou správci e-mail. Na stránce vyúčtování v části <strong>Námitky</strong> napište, jak byla vyřízena, a klikněte na <strong>Odeslat odpověď a uzavřít</strong>. Vlastník dostane odpověď e-mailem. Týden před koncem lhůty k vyřízení a po jejím uplynutí web správcům připomene nevyřízené námitky; stejně připomene i vyúčtování, které není zveřejněné 14 dní před zákonnou lhůtou.</p>
