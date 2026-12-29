<p>Vlastníkovi, který nemá na webu účet s e-mailem, pošlete pozvánku na shromáždění, vyúčtování nebo vlastní dopis na papíře. Web ho předá České poště, ta ho vytiskne, vloží do obálky a doručí.</p>

<h2>1. Vyberte adresáty</h2>
<ol>
  <li>U shromáždění klikněte v kroku <strong>Pozvánka</strong> na <strong>Poslat dopisem</strong>. U zveřejněného vyúčtování je tlačítko pod tabulkou jednotek. Obojí najdete i na stránce <strong>Dopisy poštou</strong>.</li>
  <li>Web předvybere jednotky, kde žádný vlastník nemá e-mail, a u každého vlastníka ukáže adresy, které o něm má. Předvybraná je korespondenční adresa, a když ji nemáme, ta z katastru. V katastru bývá trvalá adresa a vlastník na ní nemusí bydlet.</li>
  <li>Když má dopis jít jinam, zvolte <strong>Jiná adresa</strong> a vyplňte ji. Web ji uloží jako korespondenční i pro příště, pokud zaškrtnutí nezrušíte.</li>
  <li>Korespondenční adresu si vlastník zadá sám v části <strong>Můj účet</strong>. Všechny adresy najdete na stránce <strong>Korespondenční adresy</strong> a odtud se vlastníků zeptáte i e-mailem.</li>
  <li>Kdo chce poštu, i když e-mail má, toho přidáte přes <strong>Vybrat i z ostatních jednotek</strong>.</li>
</ol>
<?= help_fig('dopisy-1-adresy.jpg', 'Výběr adresátů: předvyplněné adresy a druh dopisu s cenou.') ?>

<h2>2. Zvolte druh dopisu</h2>
<table class="table"><thead><tr><th>Druh</th><th>Cena za 1 list<?= bez_dph() ?></th><th>Co doložíte</th></tr></thead><tbody>
<?php foreach (DOPIS_TYPES as $t => [$label, $why]): ?><tr><td data-label="Druh"><?= e($label) ?></td><td data-label="Cena"><?= e(credit_money(dopis_price_h($t))) ?></td><td data-label="Co doložíte"><?= e($why) ?></td></tr><?php endforeach ?>
</tbody></table>
<p>Druh platí pro celou zásilku. Když ho má jen některý vlastník mít jiný, vyberte mu ho v tabulce adresátů pod jménem.</p>
<ul>
  <li><strong>Pozvánka:</strong> způsob svolání určují stanovy. Podívejte se, jestli nevyžadují doporučený dopis.</li>
  <li><strong>Vyúčtování:</strong> vlastník ho musí dostat do čtyř měsíců od konce zúčtovacího období (§ 7 zákona č. 67/2013 Sb.). Počítá se den, kdy došlo, ne kdy odešlo. Pošlete ho raději doporučeně a s předstihem.</li>
</ul>

<h2>3. Přidejte, co má být v obálce</h2>
<ul>
  <li><strong>Dotaz na korespondenční adresu:</strong> list, který vlastník vyplní a vrátí. Web ho přidá jen těm, u kterých adresu neznáme, a každého se zeptá jednou.</li>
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
<p>U doporučeného dopisu web jednou denně zjistí u České pošty, jestli došel. Ukáže <strong>doručeno</strong>, <strong>uloženo na poště</strong> nebo <strong>vráceno</strong>. Vrácený dopis Vám ohlásí e-mailem a jeho adresu příště sám nevybere. U obyčejného dopisu doručení zjistit nejde.</p>
<p>Stav na webu berte jako informaci. Převzetí doložíte dodejkou.</p>
<?= help_fig('dopisy-3-prehled.jpg', 'Přehled odeslaných dopisů s podacím číslem.') ?>

<h2>Dobré vědět</h2>
<ul>
  <li>Dopis má nejvýš <?= DOPIS_MAX_SHEETS ?> listů, tedy <?= DOPIS_MAX_SHEETS * 2 ?> stran. Tiskne se oboustranně a barevně.</li>
  <li>Poslat jde jen na adresu v České republice.</li>
  <li>Zámek na PDF vyúčtování (heslo) tisk znemožní. Takový soubor web poslat nenabídne.</li>
  <li>České poště se předá jméno a adresa adresáta a obsah dopisu. Podle svých obchodních podmínek smí celou objednávku archivovat 10 let.</li>
</ul>
