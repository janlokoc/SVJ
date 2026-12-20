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

<h2>3. Jeden vlastník rovnou u jednotky</h2>
<ol>
  <li>V <strong>Jednotky</strong> otevřete jednotku, nebo klikněte na <strong>Nová jednotka</strong>.</li>
  <li>V části <strong>Vlastník na webu</strong> vyplňte jméno a e-mail vlastníka.</li>
  <li>Klikněte na <strong>Uložit jednotku</strong>. Web vlastníkovi založí účet (bez přístupu do administrace), přiřadí ho k jednotce a pošle mu pozvánku s odkazem, kde si zvolí heslo. Když je pole <strong>Vlastník dle evidence</strong> prázdné, doplní se jménem z pozvánky. Má-li e-mail na webu už účet vlastníka, jen se k jednotce přiřadí.</li>
</ol>
<?= help_fig('pozvani-5-jednotka.jpg', 'Nová jednotka s vlastníkem: jméno a e-mail v části Vlastník na webu.') ?>

<h2>4. Kdo to je: vlastník, nájemník, výbor</h2>
<p>U jednotlivého uživatele (<strong>Uživatelé → Nový uživatel</strong>, nebo klik na jméno) vybíráte jen <strong>Kdo to je</strong>: vlastník, nájemník, člen výboru, předseda výboru, člen kontrolní komise, nebo správce webu bez bytu. Člen výboru nebo komise, který v domě vlastní byt, má zaškrtnuté <strong>Vlastní byt v domě</strong> a vybranou jednotku.</p>
<p>Pod volbou web ukáže, jaký přístup do administrace účet má. Nový účet ho dostane podle volby (výbor spravuje web, kontrolní komise administraci jen čte, ostatní administraci nevidí). <strong>U stávajícího účtu se přístup změnou volby nemění</strong> – změníte ho jen v <strong>Další možnosti → Přístup do administrace</strong>. Tam je i přesný název funkce (například místopředseda), e-mailová upozornění a vypnutí účtu.</p>
<?= help_fig('pozvani-6-kdo-to-je.jpg', 'Z vlastníka člen výboru, který dál vlastní byt; přístup do administrace se nezměnil.') ?>

<h2>5. Výbor na stránce Kontakty</h2>
<p>Výbor a kontrolní komise se na stránce Kontakty sestaví z uživatelů s funkcí – nikoho tam nepřidáváte ručně. V administraci <strong>Kontakty → Výbor a kontrolní komise</strong> u každého jen zaškrtnete, zda se má zveřejnit telefon a e-mail; bez zaškrtnutí se nezveřejní. Chcete-li na webu jiný údaj než v účtu (například společnou adresu výboru), vyplňte ho do pole pod zaškrtávátkem.</p>
<p>Dřívější ruční kontakty výboru web převedl k účtům se stejným jménem nebo e-mailem a ponechal, co bylo zveřejněné. Když ruční kontakt uváděl jinou funkci než účet, platí funkce z účtu a web ji ukáže jako <strong>K ověření</strong>. Pravidla havarijního servisu upravíte také v Kontaktech (dřív byla v Nastavení).</p>
<?= help_fig('pozvani-7-kontakty.jpg', 'Kontakty v administraci: zveřejnění telefonu a e-mailu u členů výboru.') ?>
