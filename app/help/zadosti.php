<p>Obyvatelé tu výboru oznamují změny a o něco žádají: nový telefon nebo doručovací adresu, počet osob v bytě, podnájem, změnu zálohy, účet pro přeplatek, dokumenty nebo cokoli dalšího. Žádost má stav, který obyvatel vidí. Po schválení výborem se změna <strong>sama zapíše do evidence</strong> – nemusíte ji přepisovat ručně.</p>

<h2>1. Co obyvatel vyplní</h2>
<p>Přihlášený obyvatel najde v menu <strong>Hlášení a žádosti → Žádosti</strong>. Formuláře jsou ve skupinách <em>Osobní</em>, <em>Byt nebo nebytový prostor</em> a <em>Dům</em>; pod nimi je seznam <strong>Odeslaných žádostí</strong> se stavem (čeká na vyřízení, schváleno s datem, vráceno).</p>
<?= help_fig('zadosti-1-prehled.jpg', 'Žádosti v telefonu: formuláře ve skupinách.') ?>
<ul>
  <li><strong>Vlastník</strong> může podat všechny žádosti. <strong>Nájemník</strong> jen ty, které se ho týkají: změnu telefonu, počet osob v bytě, odeslání dokumentů a obecný požadavek – změnu zálohy, podnájem, doručovací adresu ani účet pro přeplatek ne.</li>
  <li>Web kontroluje hodnoty hned při odeslání: platné telefonní číslo, celé číslo u počtu osob, <strong>platné číslo účtu</strong> (kontrolní součet a kód banky, nebo IBAN), konec podnájmu po jeho začátku. K odeslání dokumentů je potřeba příloha (PDF, JPG, PNG, nejvýše 4 soubory).</li>
</ul>
<?= help_fig('zadosti-2-formular.jpg', 'Formulář Počet osob v bytě.') ?>
<p>V žádosti <strong>Nahlášení pronájmu nebo podnájmu</strong> vlastník vybere, zda byt pronajímá dlouhodobě, nebo <strong>krátkodobě</strong> (turistům, ubytování přes internet). U krátkodobého pronájmu musí uvést <strong>kontakt pro výbor</strong> – telefon na sebe nebo na správce pronájmu; bez něj web žádost neodešle.</p>
<?= help_fig('zadosti-5-pronajem.jpg', 'Nahlášení krátkodobého pronájmu s kontaktem pro výbor.') ?>
<p>Po odeslání dostanou všichni správci webu e-mail s odkazem na žádost (a upozornění do telefonu, pokud ho mají zapnuté). Žádost čekající na vyřízení se ukáže i v <strong>Přehledu</strong> administrace mezi úkoly.</p>

<h2>2. Vyřízení výborem</h2>
<ol>
  <li>V administraci otevřete <strong>Technická správa → Závady a žádosti obyvatel</strong>, záložka <strong>Žádosti obyvatel</strong> (na telefonu ji otevře šipka u nadpisu). Nahoře je počet čekajících; filtr přepíná na vyřízené nebo všechny.</li>
  <li>Klikněte na žádost. Vedle hodnot z formuláře je u žádostí, které se zapisují do evidence, řádek <strong>Teď v evidenci</strong> – vidíte, co se přepíše.</li>
  <li><strong>Schválit a zapsat do evidence</strong> zapíše hodnotu a obyvateli pošle e-mail. U dokumentů a obecného požadavku je tlačítko <strong>Vyřízeno</strong> (nic se nezapisuje).</li>
  <li><strong>Vrátit obyvateli</strong> jde jen s poznámkou – napište, co má upravit. Nic se nezapíše; obyvatel poznámku dostane e-mailem, uvidí ji u žádosti a může ji podat znovu.</li>
</ol>
<?= help_fig('zadosti-3-vyrizeni.jpg', 'Vyřízení žádosti: hodnota z formuláře a údaj, který je teď v evidenci.') ?>

<h2>3. Co se kam zapíše</h2>
<ul>
  <li><strong>Změna telefonu</strong> → telefon v účtu obyvatele (Uživatelé).</li>
  <li><strong>Změna doručovací adresy</strong> → pole Adresa pro doručování u jednotky: řádek „Jméno: adresa“ tohoto vlastníka se nahradí, řádky ostatních vlastníků zůstanou.</li>
  <li><strong>Změna zálohy</strong> → měsíční předpis jednotky v Platbách.</li>
  <li><strong>Počet osob, pronájem a účet pro přeplatek</strong> → panel <strong>Ze žádostí obyvatel</strong> v detailu jednotky.</li>
  <li><strong>Krátkodobý pronájem</strong> → navíc přehled <strong>Krátkodobě pronajímané byty</strong> pod seznamem žádostí: jednotka, od kdy a kontakt pro výbor, když hosté ruší. Přehled vidí jen výbor. Pod ním je stručně, co o oznamování pronájmu a o výstraze říká občanský zákoník.</li>
</ul>
<?= help_fig('zadosti-6-kratkodobe.jpg', 'Přehled krátkodobě pronajímaných bytů s kontaktem.') ?>
<p>Kdo a kdy žádost vyřídil a co se zapsalo, zůstává u žádosti a v historii změn webu.</p>

<h2>4. Správcovská firma</h2>
<p>Spravuje-li dům správcovská firma, vidí v partnerském portálu v menu <strong>Žádosti obyvatel</strong> žádosti ze všech svých domů. Tlačítko <strong>Otevřít</strong> ji přihlásí rovnou k žádosti ve webu domu, kde ji vyřídí stejně jako výbor.</p>

<h2>Dobré vědět</h2>
<ul>
  <li>Funkce je ve všech edicích. Vypnout ji můžete v <strong>Nastavení webu</strong>, záložka <strong>Obyvatelé a menu</strong> (položka Žádosti obyvatel); obyvatelům pak zmizí z menu.</li>
  <li>Obsah žádostí vidí jen autor a správci webu. E-mail výboru obsahuje jen druh žádosti, jednotku a jméno, ne vyplněné údaje.</li>
</ul>
