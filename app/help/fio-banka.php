<p>Má-li společenství účty ve <strong>Fio bance</strong>, web s nimi umí pracovat naplno: jednou denně stáhne pohyby, příchozí platby přiřadí k jednotkám, odchozí k fakturám, ukáže zůstatky a schválenou fakturu pošle do banky jako platební příkaz – zaplatí se, až ho podepíšete v bance. Fio API je zdarma.</p>

<h2>1. Vytvořte token v bankovnictví Fio</h2>
<ol>
  <li>Přihlaste se do internetového bankovnictví Fio jako osoba oprávněná k účtu společenství a otevřete <strong>Nastavení → API</strong>.</li>
  <li>Přidejte token: vyberte účet, oprávnění a platnost. Pro samotné stahování plateb stačí <strong>Sledování účtu</strong>; aby web mohl posílat faktury k podpisu, zvolte <strong>Sledování účtu a zadávání platebních a inkasních příkazů</strong>.</li>
  <li>Platnost tokenu je nejvýš 180 dní. Zapnete-li automatické prodlužování, prodlouží se při každém přihlášení do bankovnictví.</li>
  <li>Token potvrďte (SMS nebo aplikace). Funguje asi 5 minut po potvrzení. Každý token platí jen k jednomu účtu – pro fond oprav vytvořte druhý.</li>
</ol>
<p class="callout">Postup v bankovnictví Fio jsme nemohli ověřit – je na webu banky a potřebuje skutečný účet. Popis vychází z dokumentace Fio API (verze 16. 10. 2025).</p>

<h2>2. Připojte účet na webu</h2>
<p>V administraci otevřete <strong>Finance → Platby a účetnictví</strong> a záložku <strong>Bankovní účty</strong> (na telefonu přes šipku u nadpisu) (nebo na stránce Platby na jednotku klepněte na <strong>Aktualizovat stav plateb → Automaticky z banky</strong>). Zadejte název, k čemu účet slouží (provozní, fond oprav), vložte token, datum platnosti a oprávnění a klikněte na <strong>Připojit a stáhnout pohyby</strong>. Web hned stáhne pohyby za posledních 90 dní.</p>
<?= help_fig('fio-1-pripojeni.jpg', 'Připojení účtu: token, platnost a oprávnění.') ?>
<?= help_fig('fio-2-ucet.jpg', 'Připojený účet se zůstatkem a stavem posledního stažení.') ?>
<p>Zůstatek účtu označeného jako <strong>Fond oprav</strong> se po každém stažení zapíše do Plánu oprav jako stav fondu.</p>

<h2>3. Příchozí platby</h2>
<p>Platby se přiřadí k jednotkám podle <strong>variabilního symbolu</strong> (jako u nahraného výpisu, viz <a href="<?= url('/admin/napoveda/parovani-plateb') ?>">Párování plateb s bankou</a>). Platbu bez symbolu přiřadíte v <strong>Platby na jednotku</strong> ručně; nechte zaškrtnuté <strong>i další platby z tohoto účtu</strong> a web si účet plátce zapamatuje – příště ji přiřadí sám.</p>

<h2>4. Faktury: platba k podpisu a kontrola zaplacení</h2>
<ol>
  <li>U faktury ve <strong>Výdajích</strong> vyplňte <strong>účet dodavatele</strong> a <strong>variabilní symbol</strong> z faktury. U dalších faktur téhož dodavatele z evidence se účet doplní sám.</li>
  <li>Schválenou fakturu pošlete tlačítkem <strong>Poslat do Fio k podpisu</strong> (u faktury, nebo více faktur najednou zaškrtnutím v přehledu). Datum platby je den splatnosti, po splatnosti dnešek.</li>
  <li>V bankovnictví nebo aplikaci Fio příkazy <strong>podepište</strong> (Příkazy k podpisu). Bez podpisu banka nic nezaplatí.</li>
  <li>Jakmile je platba ve výpisu, web ji spáruje s fakturou (stejná částka a variabilní symbol nebo účet dodavatele) a fakturu označí jako zaplacenou.</li>
</ol>
<?= help_fig('fio-3-faktura.jpg', 'Faktura s účtem dodavatele: poslat do Fio k podpisu, nebo stáhnout soubor příkazu.') ?>
<?= help_fig('fio-4-pohyby.jpg', 'Pohyby účtu: příchozí u jednotek, odchozí platba u zaplacené faktury.') ?>
<p>S tokenem jen pro sledování účtu web nabídne <strong>soubor příkazu (XML)</strong>, který v bankovnictví Fio naimportujete sami. <span class="muted">Import souboru v bankovnictví jsme neověřovali.</span></p>

<h2>5. Automatické upomínky</h2>
<p>V <strong>Platby na jednotku</strong> dole v části <strong>Automatické upomínky</strong> (rozbalíte klepnutím) lze zapnout <strong>automatické upomínky</strong>: po denním stažení plateb web pošle upomínku vlastníkům jednotek, které dluží aspoň nastavenou částku, nejvýš jednou za zvolený počet dní.</p>
<?= help_fig('fio-5-upominky.jpg', 'Automatické upomínky od 1 000 Kč, nejdřív po 30 dnech.') ?>

<h2>Dobré vědět</h2>
<ul>
  <li><strong>Token</strong> web nikde neukazuje a není ani v exportu dat domu. Při odpojení účtu ho web smaže – zrušte ho i v bankovnictví.</li>
  <li><strong>Konec platnosti tokenu</strong>: 14 dní předem přijde správcům e-mail. Když banka token odmítne, web to ukáže na přehledu a pošle e-mail.</li>
  <li>Mezi dvěma dotazy na stejný token musí být 30 sekund – při rychlém opakování „Stáhnout teď“ to web řekne.</li>
</ul>
