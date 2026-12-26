<p>Web domu si můžete dát na plochu telefonu jako aplikaci – bez obchodu s aplikacemi a bez instalace. Pak Vám na displej chodí upozornění: nové aktuality, zprávy od výboru a sousedů, změny u Vašich hlášení závad a měsíční spotřeba.</p>

<h2>Hned po přijetí pozvánky</h2>
<p>Kdo si z pozvánky nastaví heslo, uvidí jako první obrazovku <strong>Vítejte</strong>: tady rovnou zapne upozornění na tomto zařízení a zvolí, jak mu máme dávat vědět – e-mailem, do telefonu, nebo obojím. Na iPhonu je potřeba nejdřív web přidat na plochu (níže).</p>
<?= help_fig('push-0-uvitani.jpg', 'Uvítání po přijetí pozvánky v telefonu.') ?>

<h2>1. Přidejte si web na plochu</h2>
<h3>iPhone a iPad</h3>
<ol>
  <li>Otevřete web domu v <strong>Safari</strong> a přihlaste se.</li>
  <li>Klepněte na tlačítko <strong>Sdílet</strong> (čtvereček se šipkou nahoru) a zvolte <strong>Přidat na plochu</strong>.</li>
  <li>Potvrďte <strong>Přidat</strong>. Na ploše přibude ikona webu – <strong>dál web otevírejte z ní</strong>.</li>
</ol>
<p class="callout">Na iPhonu a iPadu fungují upozornění jen u webu otevřeného z plochy, a to od iOS 16.4. V Safari bez přidání na plochu je zapnout nejde.</p>
<h3>Android</h3>
<ol>
  <li>Otevřete web domu v <strong>Chrome</strong> a přihlaste se.</li>
  <li>Klepněte na nabídku <strong>⋮</strong> vpravo nahoře a zvolte <strong>Přidat na plochu</strong> nebo <strong>Instalovat aplikaci</strong>.</li>
</ol>
<p class="hint">Na Androidu fungují upozornění i bez přidání na plochu, přímo v Chrome.</p>
<h2>Čtení bez signálu</h2>
<p>Web otevřený z plochy si po přihlášení postupně uloží úvod, Můj byt, kontakty, termíny a aktuality. Když nemáte signál, ukáže je a nahoře napíše, z kdy jsou. Uložené stránky se ukazují nejdéle 14 dní a odhlášením se z telefonu smažou.</p>

<h2>2. Zapněte upozornění</h2>
<p>Na telefonu klepněte vpravo nahoře na <strong>ozubené kolo</strong> a zapněte přepínač <strong>Upozornění do telefonu</strong>. Telefon se zeptá, zda upozornění povolit – zvolte <strong>Povolit</strong>. Stejným přepínačem je na tomto telefonu zase vypnete.</p>
<?= help_fig('push-3-nastaveni.jpg', 'Ozubené kolo → Nastavení: přepínač Upozornění do telefonu.') ?>
<p>Na počítači, nebo když chcete vidět všechna svá zařízení, otevřete <strong>Můj účet → Upozornění do telefonu</strong> a klepněte na <strong>Zapnout upozornění na tomto zařízení</strong>.</p>
<?= help_fig('push-1-zapnout.jpg', 'Můj účet → Upozornění do telefonu.') ?>
<p>Pak klepněte na <strong>Poslat zkušební upozornění</strong>. Za chvíli by se mělo objevit na displeji.</p>
<?= help_fig('push-2-zapnuto.jpg', 'Zapnuto: zařízení v seznamu a zkušební upozornění odeslané.') ?>

<h2>Dobré vědět</h2>
<ul>
  <li><strong>Číslo na ikoně.</strong> Web na ploše ukazuje na své ikoně, kolik věcí na Vás čeká, na iPhonu až po povolení upozornění. Číslo se srovná, když web otevřete.</li>
  <li><strong>Každé zařízení zvlášť.</strong> Upozornění zapínáte na každém telefonu nebo počítači samostatně. Vypnout je můžete na jednom zařízení, nebo všude naráz.</li>
  <li><strong>Obsah zprávy</strong> je zašifrovaný pro Váš telefon. Push služba (Apple, Google), přes kterou zpráva jde, ho nevidí.<?= apns_config() ? ' ' . e(APNS_PRIVACY) : '' ?></li>
  <li><strong>Nepřichází nic?</strong> Zkontrolujte, že má prohlížeč nebo web na ploše v nastavení telefonu povolená oznámení, a upozornění na webu vypněte a znovu zapněte.</li>
  <li><strong>E-maily</strong> dál chodí podle nastavení v účtu – upozornění je nenahrazují.</li>
</ul>
