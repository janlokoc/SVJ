<p>Web umí sám zjistit, kdo zálohy zaplatil: příchozí platby z výpisu účtu společenství přiřadí podle <strong>variabilního symbolu</strong> k jednotkám a připočte je ke stavu z účetnictví. Vlastníci pak vidí aktuální stav a upomínky dostanou jen ti, kdo opravdu dluží.</p>

<h2>1. Stav z účetnictví a variabilní symboly</h2>
<p>V administraci otevřete <strong>Platby na jednotku</strong>, klepněte na <strong>Aktualizovat stav plateb</strong> a zvolte <strong>Z účetnictví</strong>. V části <em>Řádky z tabulky</em> vložte stav účtů jednotek (jednotka ; měsíční záloha ; stav účtu ; variabilní symbol) a klikněte na <strong>Nahrát řádky</strong>. Důležitý je <strong>variabilní symbol</strong> – podle něj se platby z banky přiřazují – a <strong>den, ke kterému stav platí</strong>.</p>
<p class="callout">Z banky se připočítají jen platby, které přišly <strong>po</strong> tomto dni. Ty starší už má v sobě stav z účetnictví, takže se nic nezapočítá dvakrát. Když příště nahrajete nový stav z účetnictví, počítá se zase od nového dne.</p>

<h2>2. Nahrajte výpis z banky</h2>
<ol>
  <li>V internetovém bankovnictví si stáhněte výpis nebo pohyby na účtu společenství ve formátu <strong>GPC (ABO)</strong>, <strong>XML camt.053</strong>, případně <strong>CSV</strong>. GPC nabízí většina českých bank; CSV musí mít sloupce Datum, Částka (nebo Objem) a VS. Formát poznáme podle obsahu souboru, na příponě nezáleží.</li>
  <li>Na stránce Platby na jednotku klepněte na <strong>Aktualizovat stav plateb</strong> a zvolte <strong>Nahrát výpis z banky</strong>. Otevře se stránka <strong>Bankovní účty</strong>; v části <em>Nahrát výpis z banky</em> vyberte soubor a klikněte na <strong>Načíst výpis</strong>.</li>
  <li>Web Vás vrátí na Platby na jednotku: stav jednotek je přepočtený a pod tabulkou jednotek je část <strong>Příchozí platby z banky</strong>.</li>
</ol>
<p class="callout">Kde přesně se výpis v bankovnictví stahuje, se u každé banky liší a ověřit jsme to nemohli – hledejte volbu „Export“ nebo „Stáhnout výpis“ a formát GPC/ABO nebo XML camt.053. Načtení výpisu camt.053 jsme ověřili na vzorových souborech podle standardu ISO 20022, ne na výpisu konkrétní banky – kdyby web Váš výpis nenačetl, napište nám.</p>
<?= help_fig('banka-1-nacteno.jpg', 'Po načtení: platba s VS jednotky se spárovala, platba s neznámým VS čeká na ruční přiřazení.') ?>
<p>Výpis můžete nahrát i opakovaně nebo se překrývajícím obdobím – platby, které už web má, přeskočí.</p>

<h2>3. Přiřaďte nespárované platby</h2>
<p>Platba bez variabilního symbolu nebo s neznámým symbolem je v části <strong>Příchozí platby z banky</strong> v tabulce <strong>Nespárované</strong> a je podbarvená. Vyberte u ní jednotku a klikněte na <strong>Uložit jednotku</strong>. Stav jednotky se hned přepočítá. Už spárované platby jsou sbalené pod <em>Spárované platby – změnit přiřazení</em>; tam přiřazení opravíte nebo zrušíte.</p>
<?= help_fig('banka-2-prirazeno.jpg', 'Ručně přiřazená platba se připočetla ke stavu jednotky.') ?>

<h2>Automaticky z Fio banky</h2>
<p>Má-li společenství účet u Fio banky, nemusíte výpisy nahrávat: stačí token Fio API v <strong>Bankovních účtech</strong> (z Plateb na jednotku: <strong>Aktualizovat stav plateb → Automaticky z banky</strong>). Web pak pohyby stahuje sám, páruje i odchozí platby s fakturami a ukáže zůstatky – postup je v článku <a href="<?= url('/admin/napoveda/fio-banka') ?>">Fio banka: účty, faktury a příkazy k podpisu</a>.</p>

<h2>Dobré vědět</h2>
<ul>
  <li>Z výpisu <strong>XML camt.053</strong> web bere zaúčtované příchozí platby v korunách. Variabilní symbol čte z reference platby („VS:4801“), jinak ze zprávy pro příjemce („VS:4801“ nebo „/VS4801“).</li>
  <li><strong>Odchozí platby</strong> z nahraného výpisu web nepáruje; z Fio API je spáruje s fakturami ve Výdajích.</li>
  <li>Platbu bez symbolu přiřazenou ručně si web zapamatuje podle <strong>účtu plátce</strong> a další platby z něj přiřadí sám.</li>
  <li><strong>Variabilní symbol s úvodními nulami</strong> („0004801“) se spáruje stejně jako „4801“.</li>
  <li><strong>Vlastník</strong> v části Platby a zálohy vidí platby přijaté po dni stavu z účetnictví a stav včetně nich.</li>
</ul>
