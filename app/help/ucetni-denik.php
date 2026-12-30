<p><strong>Účetní deník</strong> (edice Premium) zařadí platby z banky a přijaté faktury do podvojných zápisů a předá je Vaší účetní jako tabulku. Účetní závěrku nesestavuje a nikam nic neposílá.</p>

<h2>1. Otevřete deník</h2>
<p>V administraci otevřete <strong>Faktury a výdaje</strong> a klikněte na <strong>Účetní deník</strong>. Web potřebuje pohyby z banky: připojte účet, nebo nahrajte výpis (<a href="<?= url('/admin/napoveda/ucet-jine-banky') ?>">jak na to</a>).</p>

<h2>2. Potvrďte zařazení plateb</h2>
<p>Platby spárované s bytem nebo s fakturou zařadí web sám. U ostatních navrhne druh a napíše, podle čeho. Návrhy zkontrolujte, co web nepoznal, vyberte sami, a klikněte na <strong>Potvrdit zařazení</strong>.</p>
<?= help_fig('denik-1-zarazeni.jpg', 'Platby s návrhem druhu.') ?>
<ul>
  <li>Hradí-li platba fakturu, kterou máte na webu, vyberte ji v části <em>Úhrada faktury</em>. Faktura se označí jako zaplacená.</li>
  <li>Druh si web zapamatuje. Další platbu na stejný účet navrhne stejně.</li>
  <li>Chybu opravíte v části <strong>Zápisy</strong> tlačítkem <strong>Změnit druh</strong>.</li>
</ul>

<h3>Pomoc AI</h3>
<p>Platby, které web nepozná, může navrhnout AI. Přečte jen název příjemce a text odchozí platby. Smlouva o zpracování údajů to musí uvádět: rozbalte <strong>Zbylé platby může zařadit AI</strong> a doplnění odsouhlaste, nebo počkejte 30 dní od našeho oznámení. Souhlasit smí ten, kdo za společenství jedná. AI se platí z kreditu služeb.</p>

<h2>3. Zkontrolujte a předejte</h2>
<p>Část <strong>Co ještě zkontrolovat</strong> upozorní třeba na náklad, který by byl v deníku dvakrát. Pak klikněte na <strong>Stáhnout pro účetní (CSV)</strong>. Nezařazené platby jsou v tabulce označené.</p>
<?= help_fig('denik-2-zapisy.jpg', 'Zápisy za měsíc s účty Má dáti a Dal.') ?>

<h2>Čísla účtů</h2>
<p>Web používá obvyklá čísla účtů. Vyhláška č. 504/2002 Sb. určuje jen účtové skupiny, proto si dejte čísla potvrdit od účetní a případně je dole na stránce přepište.</p>
<p class="callout">V deníku nejsou předpisy záloh, počáteční stavy, pokladna ani mzdy. Doplní je účetní. Údaje na snímcích jsou smyšlené.</p>
