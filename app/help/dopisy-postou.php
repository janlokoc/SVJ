<p>Vlastníkovi, který nemá na webu účet s e-mailem, pošlete pozvánku na shromáždění, vyúčtování nebo vlastní dopis na papíře. Web ho předá České poště, ta ho vytiskne, vloží do obálky a doručí.</p>

<h2>1. Vyberte adresáty</h2>
<ol>
  <li>U shromáždění klikněte v kroku <strong>Pozvánka</strong> na <strong>Poslat dopisem</strong>. U zveřejněného vyúčtování je tlačítko pod tabulkou jednotek. Obojí najdete i na stránce <strong>Dopisy poštou</strong>.</li>
  <li>Web předvybere jednotky, kde žádný vlastník nemá e-mail, a adresy vezme z evidence jednotek. Neúplnou adresu doplňte. Oprava platí jen pro tento dopis, trvale ji změníte v <strong>Jednotkách</strong>.</li>
  <li>Kdo chce poštu, i když e-mail má, toho přidáte přes <strong>Vybrat i z ostatních jednotek</strong>.</li>
</ol>
<?= help_fig('dopisy-1-adresy.jpg', 'Výběr adresátů: předvyplněné adresy a druh dopisu s cenou.') ?>

<h2>2. Zvolte druh dopisu</h2>
<table class="table"><thead><tr><th>Druh</th><th>Cena za 1 list bez DPH</th><th>Co doložíte</th></tr></thead><tbody>
<?php foreach (DOPIS_TYPES as $t => [$label, $why]): ?><tr><td data-label="Druh"><?= e($label) ?></td><td data-label="Cena"><?= e(credit_money(dopis_price_h($t))) ?></td><td data-label="Co doložíte"><?= e($why) ?></td></tr><?php endforeach ?>
</tbody></table>
<ul>
  <li><strong>Pozvánka:</strong> způsob svolání určují stanovy. Podívejte se, jestli nevyžadují doporučený dopis.</li>
  <li><strong>Vyúčtování:</strong> vlastník ho musí dostat do čtyř měsíců od konce zúčtovacího období (§ 7 zákona č. 67/2013 Sb.). Počítá se den, kdy došlo, ne kdy odešlo. Pošlete ho raději doporučeně a s předstihem.</li>
</ul>

<h2>3. Přidejte, co má být v obálce</h2>
<ul>
  <li><strong>Vlastní PDF:</strong> třeba pozvánka, plná moc nebo informace od družstva či správce. Soubor dostanou všichni vybraní, proto v něm nesmí být údaje jen jednoho vlastníka. Stránky musí mít velikost A4. Když posíláte jen hotové PDF, text dopisu smažte.</li>
  <li><strong>Plná moc:</strong> u pozvánky ji web přiloží sám, s datem a místem shromáždění. Vlastník doplní jména a podepíše.</li>
  <li><strong>Vyúčtování jednotky:</strong> u pozvánky vyberete zveřejněné vyúčtování a každý dostane jen to svoje. Platíte jeden dopis místo dvou.</li>
</ul>
<?= help_fig('dopisy-4-obalka.jpg', 'Co vložit do obálky: plná moc a vlastní PDF.') ?>
<p>Jiný dopis napíšete na stránce <strong>Dopisy poštou</strong> tlačítkem <strong>Napsat dopis nebo vložit PDF</strong>. Pro odečty, revize a odstávky tam jsou předlohy.</p>

<h2>4. Zkontrolujte souhrn a odešlete</h2>
<p>Na souhrnu vidíte adresy tak, jak budou na obálkách, a celkovou cenu. Pozvánku si otevřete tlačítkem <strong>Zobrazit dopis (PDF)</strong>. Potom klikněte na <strong>Odeslat</strong>. Odeslaný dopis už vzít zpět nejde.</p>
<?= help_fig('dopisy-2-souhrn.jpg', 'Souhrn: adresy na obálkách, druh dopisu a cena.') ?>
<p>Platí se z kreditu služeb. Dopis, který pošta nepřijme, se do kreditu vrátí.</p>

<h2>5. Co na webu zůstane</h2>
<p>Stránka <strong>Dopisy poštou</strong> ukazuje den předání poště, adresu a samotný dopis. U doporučeného dopisu je i podací číslo se sledováním zásilky a <strong>Podací lístek</strong>. Dodejka se vrátí poštou na adresu společenství.</p>
<?= help_fig('dopisy-3-prehled.jpg', 'Přehled odeslaných dopisů s podacím číslem.') ?>

<h2>Dobré vědět</h2>
<ul>
  <li>Dopis má nejvýš <?= DOPIS_MAX_SHEETS ?> listů, tedy <?= DOPIS_MAX_SHEETS * 2 ?> stran. Tiskne se oboustranně a barevně.</li>
  <li>Poslat jde jen na adresu v České republice.</li>
  <li>Zámek na PDF vyúčtování (heslo) tisk znemožní. Takový soubor web poslat nenabídne.</li>
  <li>České poště se předá jméno a adresa adresáta a obsah dopisu.</li>
</ul>
