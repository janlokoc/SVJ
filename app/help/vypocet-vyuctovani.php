<p>Web rozdělí náklady domu mezi jednotky, odečte zálohy a každé jednotce vytvoří vyúčtování v PDF. Výpočet je v edici Premium. Doručení hotového vyúčtování mají všechny edice, popisuje ho <a href="<?= url('/admin/napoveda/vyuctovani-sluzeb') ?>">Vyúčtování služeb přes web</a>.</p>

<h2>Co si připravit</h2>
<ul>
  <li>náklady domu za rok po službách (z účetnictví nebo faktur),</li>
  <li>odečty vodoměrů každé jednotky za celé období,</li>
  <li>rozúčtování tepla od firmy, která odečítá měřidla,</li>
  <li>počet osob v bytech a podlahové plochy,</li>
  <li>zálohy, které jednotky za rok zaplatily,</li>
  <li>pravidla dělení, která schválilo shromáždění nebo jsou ve stanovách.</li>
</ul>

<h2>1. Založte vyúčtování a začněte výpočet</h2>
<ol>
  <li>V administraci otevřete <strong>Vyúčtování služeb</strong> a klikněte na <strong>Založit vyúčtování</strong>.</li>
  <li>Klikněte na <strong>Spočítat vyúčtování</strong> a pak na <strong>Začít výpočet</strong>.</li>
</ol>

<h2>2. Nahrajte doklady, AI z nich čísla opíše</h2>
<ol>
  <li>V části <strong>Máte podklady? Nahrajte je</strong> vyberte faktury, rozúčtování tepla, odečty nebo přehled záloh. Jde vybrat víc souborů najednou.</li>
  <li>Klikněte na <strong>Nahrát a přečíst</strong>. Web přiřadí částky ke službám a údaje k jednotkám.</li>
  <li>Porovnejte návrh s dokumenty a klikněte na <strong>Vložit vybrané do výpočtu</strong>.</li>
</ol>
<?= help_fig('vypocet-4-doklady.jpg', 'Návrh z dokumentů. Do výpočtu se vloží jen to, co necháte vybrané.') ?>
<p>AI jen opisuje, počítá web. Upozorní na jiné období, dvakrát nahranou fakturu, neznámou jednotku nebo součet, který nesedí s dokumentem. Čtení se platí z kreditu služeb podle počtu stran. Bez AI vyplníte totéž ručně v dalších krocích.</p>

<h2>3. Zapište náklady a způsob dělení</h2>
<p>Web nabídne osm obvyklých služeb. Co dům nemá, odeberte smazáním názvu, další službu přidáte do prázdného řádku dole. U každé zapište náklad domu a zkontrolujte, <strong>jak se dělí</strong>. Pak klikněte na <strong>Uložit služby</strong>.</p>
<?= help_fig('vypocet-1-sluzby.jpg', 'Služby domu: název, náklad a způsob dělení. Kdo platí a záloha se rozbalí pod nimi.') ?>
<p>Dvě služby mohou mít jednu zálohu, třeba voda v teplé vodě a její ohřev. Nastavíte to po rozbalení řádku pod službou.</p>
<p class="callout">U tepla doporučujeme volbu <strong>Opsat částky jednotek (od firmy)</strong>. Dokument odečtové firmy obsahuje i srovnání s minulým rokem a další údaje, které vyžaduje vyhláška č. 269/2015 Sb. a web je nevytváří. Nahrajte ho jednotkám jako druhý soubor.</p>

<h2>4. Doplňte podklady jednotek</h2>
<p>V části <strong>Podklady jednotek</strong> klikněte u údaje na <strong>Vyplnit</strong>. Po <strong>Uložit a pokračovat</strong> se otevře další. Zálohu můžete zapsat měsíčně, web ji vynásobí počtem měsíců.</p>
<?= help_fig('vypocet-2-sloupec.jpg', 'Jeden údaj pro všechny jednotky. Prázdná jednotka znamená, že údaj chybí; nulovou spotřebu zapište jako 0.') ?>
<p>Rychlejší cesta pro větší dům: <strong>Stáhnout tabulku</strong>, doplnit ji v Excelu a <strong>Nahrát tabulku</strong>. Prázdné buňky nic nepřepíšou.</p>

<h2>5. Zkontrolujte výsledek</h2>
<p>Dokud něco chybí, web vypíše co a u kterých jednotek. Potom ukáže náklad, zálohy, přeplatek nebo nedoplatek a návrh měsíční zálohy na další rok. Součet jednotek vždy přesně odpovídá nákladům domu.</p>
<?= help_fig('vypocet-3-vysledek.jpg', 'Výsledek po jednotkách. Náhled PDF ukáže, co dostane vlastník.') ?>

<h2>6. Vytvořte a zveřejněte</h2>
<ol>
  <li>Klikněte na <strong>Vytvořit vyúčtování jednotek</strong>. Vlastníci zatím nic nevidí.</li>
  <li>Otevřete několik vyúčtování a porovnejte je s podklady.</li>
  <li>Klikněte na <strong>Zveřejnit</strong>. Vlastníci dostanou e-mail a běží lhůta 30 dnů na námitky.</li>
</ol>
<p>Po zveřejnění už výpočet změnit nejde. Když před ním změníte podklad, web hotová PDF smaže a vytvoříte je znovu.</p>
<p class="callout">Před prvním zveřejněním nechte výsledek zkontrolovat účetní nebo porovnejte s vyúčtováním z minulého roku. Způsob dělení a správnost podkladů web posoudit neumí. Vyúčtování při změně vlastníka během roku web nerozděluje.</p>
