<p>Jak dostat sousedy na web: kdo je v evidenci se jménem a e-mailem, toho <strong>založíte najednou ze seznamu</strong> a web mu pošle pozvánku. Pro ostatní vyvěsíte <strong>odkaz s QR kódem</strong> – obyvatel se sám přihlásí k jednotce a výbor žádost schválí.</p>

<h2>1. Import ze seznamu (máte jména a e-maily)</h2>
<ol>
  <li>V administraci otevřete <strong>Uživatelé → Import ze seznamu</strong>.</li>
  <li>V tabulce (Excel, Google Tabulky) připravte sloupce v pořadí <strong>jméno, příjmení, telefon, e-mail, vlastník/nájemník</strong> a nepovinně <strong>jednotka</strong> ve tvaru, jak ji vidíte v Jednotkách (např. 12A/1). Označte buňky, zkopírujte je a vložte do pole. Řádek se záhlavím web sám vynechá.</li>
  <li><strong>Zobrazit náhled</strong> ukáže, kolik účtů se založí a které řádky se přeskočí a proč (chybný e-mail, e-mail dvakrát, účet už existuje).</li>
</ol>
<?= help_fig('pozvani-1-nahled.jpg', 'Náhled importu: dva účty se založí, řádek s chybným e-mailem se přeskočí.') ?>
<ol start="4">
  <li>Nechte zaškrtnuté <strong>Rozeslat novým uživatelům e-mail s odkazem na nastavení hesla</strong> a klikněte na <strong>Založit … účtů</strong>. Web účty založí, přiřadí je k jednotkám a každému pošle pozvánku. Bez pozvánky se uživatel nepřihlásí – poslat ji jde později u jeho účtu.</li>
</ol>

<h2>2. Odkaz pro obyvatele (e-maily nemáte)</h2>
<ol>
  <li>V <strong>Uživatelé → Odkaz pro obyvatele a žádosti o přiřazení</strong> klikněte na <strong>Zapnout odkaz pro přiřazení</strong>. Web ukáže odkaz a QR kód – pošlete ho sousedům nebo ho vytiskněte do vchodu.</li>
</ol>
<?= help_fig('pozvani-2-odkaz.jpg', 'Odkaz a QR kód pro přiřazení k jednotce.') ?>
<ol start="2">
  <li>Obyvatel na odkazu vyplní jméno, e-mail, jednotku a zda je vlastník, nebo nájemník, a odešle žádost.</li>
</ol>
<?= help_fig('pozvani-3-formular.jpg', 'Formulář pro obyvatele v telefonu.') ?>
<ol start="3">
  <li>Žádost se objeví v <strong>Odkaz pro obyvatele a žádosti o přiřazení</strong>. U ní vidíte, kdo už je k jednotce přiřazený a zda e-mail na webu účet má. <strong>Jméno nestačí</strong> – e-mail mohl vyplnit kdokoli; ověřte ho u člověka osobně, telefonem nebo podle evidence vlastníků.</li>
  <li>Zaškrtněte, že jste ověřili (bez toho schválit nejde), a klikněte na <strong>Schválit a založit účet</strong>. Žadatel dostane e-mail s odkazem na nastavení hesla.</li>
</ol>
<?= help_fig('pozvani-4-schvalit.jpg', 'Schválení žádosti po ověření.') ?>
<p>Odkaz jde kdykoli vypnout nebo vytvořit nový – ten dosavadní pak přestane fungovat.</p>
