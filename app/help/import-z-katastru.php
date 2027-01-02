<p>Pro začátek stačí webu říct, kolik je v domě bytů. Vlastníky a spoluvlastnické podíly potom nemusíte opisovat, web je načte z veřejné služby <strong>Nahlížení do katastru nemovitostí</strong>. Je zdarma, jména vlastníků ale ukáže jen po přihlášení, třeba bankovní identitou.</p>
<?php if (cadastre_api_ready()): ?>
<h2>Jedním klepnutím, i na telefonu</h2>
<p>Tlačítko <strong>Načíst jednotky</strong> založí jednotky i s podíly a druhem, stačí mít v nastavení IČO společenství. Před uložením uvidíte náhled. Jména vlastníků tudy katastr neposílá a dům s více čísly popisnými takto načíst nejde. Vlastníky doplníte na počítači.</p>
<?php else: ?>
<p><strong>Jednotky založte na počítači.</strong> Ostatní kroky Spuštění webu zvládnete i na telefonu.</p>
<?php endif ?>

<h2>Rychlý začátek: počet bytů</h2>
<p>Ve Spuštění webu klikněte u jednotek na <strong>Založit jednotky</strong>, napište počet bytů a potvrďte. Má-li dům víc vchodů, zadejte u každého první a poslední číslo bytu.</p>
<?= help_fig('katastr-0-pocet.jpg', 'Pro začátek stačí zadat počet bytů.') ?>
<p>Sousedé se pak mohou registrovat a Vy je přiřadíte k bytům. Podle podílů se hlasovat nedá, dokud je nedoplníte.</p>

<h2>1. Najděte dům v katastru</h2>
<ol>
  <li>Otevřete <a href="https://nahlizenidokn.cuzk.gov.cz/" target="_blank" rel="noopener noreferrer">nahlizenidokn.cuzk.gov.cz</a> a přihlaste se, třeba bankovní identitou. Bez přihlášení se vlastníci neukážou.</li>
  <li>Vyhledejte <strong>stavbu</strong> podle adresy nebo čísla popisného (ne parcelu ani jednotlivý byt).</li>
  <li>Otevře se stránka stavby. Dole na ní musí být oddíl <em>Vlastníci, jiní oprávnění</em> se seznamem vlastníků a řádky „Jednotka: …“.</li>
  <li>Označte celou stránku (<kbd>Ctrl</kbd>+<kbd>A</kbd>, na Macu <kbd>⌘</kbd>+<kbd>A</kbd>) a zkopírujte ji (<kbd>Ctrl</kbd>+<kbd>C</kbd>).</li>
</ol>
<p class="callout">Tuto část jsme nemohli ověřit automaticky – web katastru strojové procházení blokuje. Když bude stránka katastru vypadat jinak, než píšeme, dejte nám prosím vědět přes Hlášení.</p>

<h2>2. Vložte text do webu</h2>
<p>V administraci otevřete <strong>Jednotky → Import z katastru</strong> (v domě bez jednotek se tlačítko jmenuje <em>Načíst byty z katastru</em>), vložte zkopírovaný text (<kbd>Ctrl</kbd>+<kbd>V</kbd>) a klikněte na <strong>Zobrazit náhled</strong>. Nic se zatím neukládá.</p>
<?= help_fig('katastr-1-vlozit.jpg', 'Import z katastru: sem vložíte celou zkopírovanou stránku stavby.') ?>

<h2>3. Zkontrolujte náhled</h2>
<p>Web ukáže, kolik jednotek našel, a sečte podíly. Zkontrolujte hlavně:</p>
<ul>
  <li><strong>Součet podílů 100 %.</strong> Pokud nevychází, nezkopírovali jste celou stránku – vraťte se ke kroku 1.</li>
  <li><strong>Upozornění pod součtem.</strong> Když má jeden vlastník v katastru jeden podíl pro více jednotek, web ho rozdělí rovným dílem a upozorní na to. Skutečné rozdělení ověřte v prohlášení vlastníka.</li>
  <li><strong>Sloupec Stav:</strong> „nová“ jednotka se založí, u „změna“ se přepíše vlastník a podíl.</li>
</ul>
<?= help_fig('katastr-2-nahled.jpg', 'Náhled: 6 jednotek, součet podílů 100 % – sedí.') ?>

<h2>4. Uložte</h2>
<p>Klikněte na <strong>Uložit … jednotek</strong>. U jednotek, které už na webu jsou, se přepíše jen vlastník a podíl; patro, poznámka a přiřazené účty obyvatel zůstanou.</p>
<?= help_fig('katastr-3-hotovo.jpg', 'Hotovo: jednotky jsou založené i s vlastníky a podíly.') ?>

<h2>Dobré vědět</h2>
<ul>
  <li><strong>Import můžete kdykoli zopakovat</strong>, třeba po prodeji bytu. Změní se jen to, co se v katastru změnilo.</li>
  <li><strong>Byty založené podle počtu</strong> import doplní, nezaloží je podruhé. Platí to, když mají stejná čísla jako v katastru.</li>
  <li><strong>Dům s více čísly popisnými:</strong> vchody se pojmenují podle čísel popisných a jednotky stejně jako v katastru (např. 528/4).</li>
  <li><strong>Adresy vlastníků</strong> z katastru se uloží k jednotce pro seznam členů a doručování. Vidí je jen správci webu.</li>
  <li><strong>Účty obyvatel</strong> import nezakládá. Lidé se přidají sami přes odkaz pro přiřazení k jednotce, nebo jim účet založíte v Uživatelích.</li>
</ul>

<h2>Automatická kontrola změn v katastru</h2>
<?php if (function_exists('beta_visible') && beta_visible('katastr')): ?>
<p>Import je jednorázový. Aby se Vám evidence nerozcházela s katastrem, může web list vlastnictví kontrolovat sám a upozornit výbor, když se u jednotky změní vlastník nebo podíl. Změnu pak převezmete jedním kliknutím. Jak sledování zapnout, popisuje návod <a href="<?= e(url('/admin/napoveda/katastr-a-rejstriky')) ?>">Katastr, insolvence a exekuce</a>.</p>
<?php else: ?>
<p>Import je jednorázový – po prodeji bytu ho musíte zopakovat sami. <strong>Připravujeme</strong> automatickou kontrolu: web bude list vlastnictví pravidelně porovnávat s evidencí jednotek, při změně vlastníka nebo podílu upozorní výbor a změnu převezmete jedním kliknutím. Bude to placený doplněk pro všechny edice.<?php if (function_exists('platform_enabled') && platform_enabled() && shop_shown()): ?> <a href="<?= e(url('/admin/predplatne/funkce/katastr')) ?>">Více o připravované funkci</a> – tam nám také můžete dát vědět, že o ni máte zájem.<?php endif ?></p>
<?php endif ?>
