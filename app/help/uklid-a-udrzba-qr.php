<p>Pravidelné práce kterékoli firmy v domě – úklid schodiště, údržbu zeleně, mytí oken, kontrolu kotelny nebo výtahu, zimní údržbu chodníku – si můžete nechat potvrzovat přímo na místě. Na místo vyvěsíte list s QR kódem; pracovník firmy ho po práci načte telefonem, zadá PIN své firmy a klepne na <strong>Hotovo</strong>. Výbor pak v přehledu vidí, který termín je potvrzený a který ne, a když potvrzení chybí, dostane e-mail.</p>
<p class="callout">Načtení QR kódu skutečným telefonem (fotoaparátem iPhonu nebo Androidu) jsme ověřit nemohli – ověřovací běh nemá skutečný telefon. Ověřeno je, že QR kód na listu obsahuje adresu stránky pro potvrzení, a stránka sama v prohlížeči o šířce telefonu (390 px).</p>

<h2>1. Založte činnost</h2>
<ol>
  <li>Firma, která práci dělá, musí být v <strong>evidenci dodavatelů</strong> (Technická správa → Dodavatelé a smlouvy). Pokud tam není, přidejte ji nejdřív.</li>
  <li>V administraci otevřete <strong>Technická správa → Revize a údržba</strong>, záložku <strong>Práce dodavatelů (QR)</strong> (na telefonu přes šipku u nadpisu), a klikněte na <strong>+ Přidat činnost</strong> (v novém domě <strong>+ Přidat první činnost</strong>).</li>
  <li>Vyplňte, <strong>co se dělá</strong> a <strong>kde</strong> (to uvidí pracovník i obyvatelé), vyberte <strong>firmu</strong>, <strong>jak často</strong> (každý týden, každý druhý týden, každý měsíc) a <strong>den</strong> – u týdenní činnosti den v týdnu, u měsíční den v měsíci. <strong>Platí od</strong> je den, od kterého se termíny hlídají.</li>
  <li>Volba <strong>Ukázat obyvatelům, kdy se naposledy dělalo</strong> přidá přihlášeným obyvatelům do menu stránku <strong>Práce v domě</strong> s datem posledního potvrzení a příštím termínem (bez poznámek a fotek).</li>
</ol>
<?= help_fig('uklid-1-cinnost.jpg', 'Nová činnost: co, kde, firma, jak často a od kdy.') ?>
<p>Potvrzení se počítá k <strong>nejbližšímu termínu</strong>: úklid „v pátek“ může proběhnout i ve čtvrtek. U týdenní činnosti se potvrzení započítá nejvýš 3 dny od termínu, u činnosti každý druhý týden 7 dní, u měsíční 15 dní. Potvrzení až po dni termínu se v přehledu označí jako <strong>hotovo pozdě</strong>.</p>

<h2>2. Nastavte firmě PIN</h2>
<p>Na stránce Práce dodavatelů (QR) dole v části <strong>PIN firem</strong> vyberte firmu, zadejte <strong>nový PIN</strong> (4 až 8 číslic) a klikněte na <strong>Uložit PIN</strong>. PIN sdělte firmě – všichni její pracovníci potvrzují stejným PINem.</p>
<?= help_fig('uklid-2-pin.jpg', 'PIN firem: u firmy je vidět, kdy byl PIN nastaven.') ?>
<p class="callout">Web si PIN uloží jen v nevratně zašifrované podobě – po uložení ho už neuvidíte, můžete jen nastavit nový. Dokud firma PIN nemá, pracovník práci nepotvrdí; přehled u činnosti ukazuje „chybí PIN firmy“. Po 8 chybných PINech z jednoho zařízení se zadávání na 15 minut zablokuje.</p>

<h2>3. Vytiskněte list s QR kódem</h2>
<p>U činnosti klikněte na <strong>Vytisknout QR list (A5)</strong> (v přehledu odkaz <strong>Vytisknout QR list</strong>) a na otevřené stránce na <strong>Vytisknout</strong>. List je na formát A5; na A4 se vytiskne do horní poloviny. Na listu je název domu a činnosti, místo, rozvrh, QR kód a třikrokový návod pro pracovníka. List vyvěste tam, kde se práce dělá (např. u vchodu nebo na nástěnce v přízemí).</p>
<?= help_fig('uklid-3-list.jpg', 'List s QR kódem k vyvěšení na místě.') ?>
<p>Když se list ztratí nebo ho vyfotí někdo nepovolaný, otevřete činnost a klikněte na <strong>Vytvořit nový QR kód</strong>. Starý kód přestane fungovat a list vytiskněte znovu. (Bez PINu firmy by přes starý kód stejně nikdo nic nepotvrdil.)</p>

<h2>4. Co uvidí pracovník</h2>
<p>Po načtení QR kódu se pracovníkovi v telefonu otevře stránka bez přihlášení. Vidí na ní jen název domu, název a místo činnosti – žádné jiné údaje domu. Zadá <strong>PIN firmy</strong>, volitelně <strong>poznámku</strong> (např. „rozbitá žárovka ve 2. patře“) a <strong>fotku</strong> a klepne na <strong>Hotovo</strong>. Stránka potvrdí „Děkujeme, zapsáno“ s časem a termínem, ke kterému se potvrzení započítalo.</p>
<?= help_fig('uklid-4-telefon.jpg', 'Stránka z QR kódu v telefonu.') ?>
<?= help_fig('uklid-5-zapsano.jpg', 'Po klepnutí na Hotovo.') ?>
<p>Při špatném PINu stránka napíše „PIN nesouhlasí“ a nic neuloží. Ukládá se čas potvrzení, poznámka, fotka a zkrácená IP adresa (bez posledního čísla); vidí je jen správci webu.</p>

<h2>5. Jak poznáte chybějící potvrzení</h2>
<ul>
  <li><strong>Přehled</strong> na stránce Práce dodavatelů (QR) ukazuje u každé činnosti posledních šest termínů: <strong>hotovo</strong>, <strong>hotovo pozdě</strong>, <strong>chybí</strong>, <strong>dnes</strong> nebo <strong>plán</strong>.</li>
  <li>V <strong>detailu činnosti</strong> je tabulka termínů s časem potvrzení, poznámkou a odkazem na fotku.</li>
  <li>Když k termínu potvrzení nepřijde, pošle web <strong>správcům webu e-mail</strong> při denní kontrole po dni termínu (každý termín jen jednou; kontrola se dívá 14 dní zpět).</li>
  <li>Na stránce <strong>Co je potřeba</strong> je položka „Chybí potvrzení práce dodavatele“ s počtem chybějících potvrzení za posledních 30 dní; patří-li mezi pět nejnaléhavějších, je i v rámečku Co čeká na úvodní stránce administrace.</li>
</ul>
<?= help_fig('uklid-6-prehled.jpg', 'Přehled: tři termíny bez potvrzení, dnešní potvrzený.') ?>
<?= help_fig('uklid-7-historie.jpg', 'Detail činnosti: kdy pracovník potvrdil, poznámka a fotka.') ?>
<p>Chybějící potvrzení ještě neznamená, že se neuklízelo – pracovník mohl zapomenout kód načíst. Ověřte to s firmou; opakované chybění je dobrý podklad pro reklamaci.</p>
