<p>Když dům sdílí elektřinu ze solárních panelů na střeše, každý byt může na webu vidět, kolik jí dostal. Data si jednou za měsíc stáhnete z portálu Elektroenergetického datového centra (EDC) a nahrajete sem.</p>

<h2>Co budete potřebovat</h2>
<ul>
  <li>Dům už elektřinu sdílí a má v EDC svou skupinu sdílení.</li>
  <li>Přihlášení do portálu EDC jako správce té skupiny. Ten vidí data všech zapojených míst.</li>
</ul>

<h2>1. Stáhněte data z portálu EDC</h2>
<ol>
  <li>Přihlaste se na <a href="https://www.edc-cr.cz/portal/" target="_blank" rel="noopener">portálu EDC</a> a otevřete <strong>Správa dat → Zobrazení a export dat</strong>.</li>
  <li>Zadejte číslo skupiny sdílení, měsíční data a celý minulý měsíc.</li>
  <li>Klepněte na <strong>Export</strong>. Hotový soubor CSV najdete ve <strong>Správa dat → Reporty</strong>.</li>
</ol>
<p>Měsíční data má EDC připravená sedmý pracovní den dalšího měsíce. Soubor před nahráním neotvírejte v Excelu, zkrátil by čísla odběrných míst.</p>

<h2>2. Nahrajte soubor</h2>
<p>Otevřete <strong>Odečty měřidel → Sdílení elektřiny</strong>, vyberte soubor a klepněte na <strong>Nahrát soubor</strong>. Poprvé pak u každého odběrného místa vyberte byt. Web si to zapamatuje.</p>
<?= help_fig('sdileni-1-mista.jpg', 'Přiřazení odběrných míst k bytům.') ?>

<h2>3. Zkontrolujte měsíc</h2>
<p>Co z výrobny odešlo, musí odběrná místa dostat. Když součty sedí, obyvatelé svá čísla hned uvidí v <strong>Odečtech měřidel</strong>, každý jen za svůj byt. Když nesedí, web je obyvatelům neukáže, dokud je nepotvrdíte.</p>
<?= help_fig('sdileni-2-byty.jpg', 'Přehled za měsíc po bytech.') ?>

<h2>Odhad úspory</h2>
<p>Zadejte, kolik Kč ušetří jedna sdílená kWh: cenu, kterou by byt zaplatil svému dodavateli, po odečtení toho, co za ni platí domu. Web jí vynásobí sdílené kWh. Je to odhad podle dnešní ceny, ne vyúčtování.</p>

<h2>Když se soubor nenačte</h2>
<p class="callout">Čtení jsme připravili podle veřejných popisů, EDC přesnou podobu souboru nezveřejňuje. Na skutečném souboru z portálu jsme ho zatím nezkoušeli. Když Vám web odpoví, že souboru nerozumí, pošlete nám jeho první řádek, čtení doplníme.</p>
<p>Rozdělení mezi byty se nastavuje v portálu EDC, na webu domu ho změnit nejde.</p>
