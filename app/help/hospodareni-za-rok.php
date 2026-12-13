<p><strong>Hospodaření za rok</strong> (edice Premium) sestaví zprávu o hospodaření z údajů, které web už má: zůstatky bankovních účtů, příjmy (předpisy záloh proti zaplaceným), výdaje podle kategorií z Faktur a výdajů, fond oprav a nedoplatky a přeplatky jednotek k 31. 12. Zprávu výbor zkontroluje, uzavře, zveřejní vlastníkům a dá ke schválení shromáždění.</p>

<h2>1. Kontrola, že to sedí</h2>
<p>V administraci otevřete <strong>Hospodaření za rok</strong> a zvolte rok. Nahoře je <strong>Kontrola, že to sedí</strong>: nespárované platby, platby bez faktury, nezaplacené a neschválené faktury, chybějící pohyby z banky. U každého bodu je odkaz, kde ho vyřešit. Co vyřešit nejde, vysvětlete krátkou poznámkou.</p>
<?= help_fig('hospodareni-1-kontrola.jpg', 'Kontrola před uzavřením roku.') ?>
<p>Chybí-li pohyby za část roku (účet propojený uprostřed roku), stáhněte starší historii z Fio nebo nahrajte výpis – viz <a href="<?= url('/admin/napoveda/ucet-jine-banky') ?>">Účet u jiné banky a starší pohyby z Fio</a>.</p>

<h2>2. Uzavřete a zveřejněte</h2>
<ol>
  <li>Doplňte komentář výboru (co se v roce dělo, mimořádné výdaje) a klikněte na <strong>Uzavřít rok</strong>. Bez vyřešení nebo vysvětlení všech bodů kontroly rok uzavřít nejde. Uzavřená zpráva se zmrazí – pozdější změny dat ji nezmění (do schválení ji jde znovu otevřít).</li>
  <li>Klikněte na <strong>Zveřejnit vlastníkům</strong>. Vlastníci zprávu najdou v sekci <strong>Hospodaření</strong> – vidí jen součty, ne stav jednotlivých bytů.</li>
</ol>
<?= help_fig('hospodareni-2-vlastnik.jpg', 'Zveřejněná zpráva, jak ji vidí vlastník.') ?>
<p>Zprávu jde vytisknout nebo uložit jako PDF tlačítkem <strong>Vytisknout / uložit jako PDF</strong>.</p>
<p><strong>Porovnání let.</strong> Jakmile jsou zveřejněné aspoň dva roky, přibude pod zprávou tabulka <em>Porovnání let</em>: výdaje podle kategorií, příjmy a fond oprav za poslední nejvýš tři zveřejněné roky vedle sebe a změna proti předchozímu roku v procentech. Nic se nenastavuje.</p>
<?= help_fig('hospodareni-3-porovnani.jpg', 'Porovnání zveřejněných let u vlastníka.') ?>

<h2>Pohyby na účtech pro vlastníky</h2>
<p>Dole na stránce <strong>Hospodaření za rok</strong> je část <em>Pohyby na účtech pro vlastníky</em>. Ve výchozím stavu je vypnutá. Po kliknutí na <strong>Zapnout pro vlastníky</strong> najdou přihlášení vlastníci v sekci Hospodaření stránku <strong>Účty domu</strong> s pohyby po měsících.</p>
<ul>
  <li>U příjmu vidí jen datum, částku a druh: <em>Platba vlastníka</em> nebo <em>Ostatní příjem</em>. Plátce, protiúčet, variabilní symbol ani zprávu web neukáže.</li>
  <li>U výdaje vidí dodavatele a kategorii z faktury, se kterou je platba spárovaná. Nespárovaný výdaj je uveden jako <em>Výdaj bez přiřazené faktury</em>.</li>
</ul>
<?= help_fig('hospodareni-4-ucty.jpg', 'Účty domu, jak je vidí vlastník.') ?>
<p class="hint">Jestli a v jakém rozsahu pohyby na účtech vlastníkům ukázat, je rozhodnutí výboru; právní posouzení (ochrana osobních údajů u dodavatelů – fyzických osob) jsme neověřovali.</p>

<h2>3. Schválení na shromáždění</h2>
<p>Tlačítkem <strong>Přidat do programu</strong> web vloží do nejbližšího shromáždění body Zpráva o hospodaření, Rozpočet a Příspěvek do fondu oprav s návrhem usnesení. Po schválení se rok označí jako schválený. Rozpočet na další rok připravíte tlačítkem <strong>Rozpočet na rok …</strong> – návrh jde předvyplnit podle skutečnosti.</p>
<p class="callout">Údaje na snímcích jsou smyšlené. Zpráva nenahrazuje účetní závěrku – ta zůstává na účetní společenství.</p>
