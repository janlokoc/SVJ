<p>Stránka opravy Vás provede od odhadu ceny po konec záruky. Nahoře v části <strong>Postup opravy</strong> vidíte, co je hotové a co je na řadě. Web to pozná z toho, co u opravy zapíšete.</p>

<h2>1. Založte opravu a zapište odhad</h2>
<ol>
  <li>Otevřete <strong>Opravy a pojistné události</strong> a založte novou opravu. Zapište název, popis a <strong>Odhad ceny</strong>. Máte-li ji v Plánu oprav, klikněte tam na <strong>Začít opravu</strong> a web údaje převezme.</li>
  <li>Web podle ceny a počtu jednotek ukáže, <strong>kdo rozhoduje</strong>. Výbor smí sám rozhodnout, když oprava stojí v průměru nejvýš 1 000 Kč na jednotku (§ 13 odst. 2 nařízení vlády č. 366/2013 Sb.). Dům s 24 jednotkami má tedy hranici 24 000 Kč.</li>
</ol>
<?= help_fig('oprava-1-postup.jpg', 'Postup opravy: hotové kroky, krok na řadě a kdo o opravě rozhoduje.') ?>
<p class="callout">Stanovy mohou určit jiný limit, podívejte se nejdřív do nich. Limit neplatí pro opravu po havárii. Úvěr musí předem schválit shromáždění vždy (§ 1208 občanského zákoníku). Jiné rozhodnutí nastavíte v <strong>Změnit, kdo rozhoduje</strong>.</p>

<h2>2. Nahrajte nabídky, AI je opíše</h2>
<ol>
  <li>V části <strong>Výběr dodavatele</strong> vyberte soubory s nabídkami. Jde nahrát víc souborů najednou.</li>
  <li>Klikněte na <strong>Nahrát a přečíst</strong>. AI opíše firmu, cenu bez DPH, termín, záruku a co v ceně není.</li>
  <li>Porovnejte údaje s nabídkou, opravte, co nesedí, a klikněte na <strong>Uložit vybrané nabídky</strong>.</li>
</ol>
<?= help_fig('oprava-2-nabidky.jpg', 'Přečtená nabídka ke kontrole. Uloží se jen to, co necháte zaškrtnuté.') ?>
<p>Web upozorní, když ceny nebo součet položek nesedí. Čtení se platí z kreditu služeb podle počtu stran. Bez AI zapíšete totéž ručně tlačítkem <strong>Přidat oslovenou firmu</strong>.</p>

<h2>3. Zjistěte, jestli nabídky obsahují totéž</h2>
<p>Nejnižší cena může být nižší jen proto, že v ní něco chybí. Tlačítko <strong>Srovnat rozsah nabídek</strong> připraví tabulku, co která nabídka obsahuje, a otázky pro firmy. AI žádnou firmu nedoporučuje.</p>
<?= help_fig('oprava-3-srovnani.jpg', 'Srovnání rozsahu nabídek a otázky pro firmy.') ?>
<p>Pak zvolte firmu, napište důvod a klikněte na <strong>Vybrat dodavatele</strong>. Záznam o výběru si můžete vytisknout jako podklad pro shromáždění.</p>

<h2>4. Nechte opravu schválit vlastníky</h2>
<p>Tento krok se ukáže, jen když rozhoduje shromáždění. V <strong>Zařadit do programu</strong> vyberte shromáždění, zkontrolujte návrh usnesení a klikněte na <strong>Přidat bod k hlasování</strong>. Výsledek hlasování web převezme sám. Jde to jen do odeslání pozvánky, potom už web program nemění.</p>
<p>Nechcete kvůli opravě svolávat schůzi? Klikněte na <strong>Hlasovat mimo zasedání</strong>. Web předvyplní odůvodnění i návrh usnesení, Vy doplníte místa označená [doplnit], hlavně kde jsou podklady k nahlédnutí. Po konci hlasování si oprava výsledek prvního bodu převezme.</p>
<p class="callout">Hlasování mimo zasedání jde použít, jen když ho připouštějí stanovy, nebo když svolané shromáždění nebylo usnášeníschopné (§ 1211 občanského zákoníku). Pravidla jsou v návodu <?= help_link('hlasovani-per-rollam', 'Hlasování mimo zasedání (per rollam)') ?>.</p>
<p>Schválilo opravu shromáždění dřív nebo jinak? Zapište datum v <strong>Už je schválená? Zapište to</strong>.</p>

<h2>5. Objednejte a dejte vědět domu</h2>
<p>Po podpisu smlouvy klikněte na <strong>Označit jako objednané</strong>. Smlouvu nahrajte do příloh. Odkaz <strong>Dát vědět domu</strong> připraví aktualitu, kterou jen doplníte a zveřejníte.</p>

<h2>6. Zapojte sousedy</h2>
<p>V části <strong>Sousedé</strong> pod postupem jsou dvě možnosti:</p>
<ul>
  <li><strong>Zeptat se sousedů anketou:</strong> web předvyplní otázku na termín prací, můžete ji přepsat třeba na barvu fasády. Hodí se před oslovením firem. Anketa o opravě nerozhoduje.</li>
  <li><strong>Ukázat postup sousedům:</strong> přihlášení obyvatelé uvidí na stránce Opravy v domě, v jakém kroku oprava je. Ceny, nabídky, popis ani vady neuvidí. Dokud to nezapnete, nevidí nic.</li>
</ul>
<?= help_fig('oprava-5-sousede.jpg', 'Co vidí obyvatelé na stránce Opravy v domě: kroky opravy bez cen a nabídek.') ?>

<h2>7. Převezměte dílo a hlídejte záruku</h2>
<ol>
  <li>Klikněte na <strong>Zapsat převzetí</strong>. <strong>Protokol k tisku</strong> si vezměte s sebou na obhlídku.</li>
  <li>Zapište datum, délku záruky, skutečnou cenu a vady s termínem, dokdy je firma odstraní.</li>
</ol>
<?= help_fig('oprava-4-prevzeti.jpg', 'Převzetí opravy s vadou a termínem jejího odstranění.') ?>
<p>Termíny vad připomene <strong>Co čeká</strong> 14 dní předem, konec záruky 60 dní předem. Před koncem záruky dílo znovu projděte, vady pak ještě stihnete vytknout.</p>
<p class="callout">Stavbu nejde odmítnout převzít kvůli ojedinělým drobným vadám, které nebrání jejímu užívání (§ 2628 občanského zákoníku). Zapište je do protokolu.</p>
