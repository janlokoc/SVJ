<p>Účet ve <strong>Fio bance</strong> web propojí přímo (viz <a href="<?= url('/admin/napoveda/fio-banka') ?>">Fio banka</a>). Účet u <strong>jiné banky</strong> přidáte také – pohyby a zůstatek se do něj načtou z výpisu, který si stáhnete z internetového bankovnictví a nahrajete. Web s ním pak pracuje stejně jako s Fio: spáruje zálohy s jednotkami, odchozí platby s fakturami a zahrne účet do hospodaření za rok.</p>

<h2>1. Založte účet</h2>
<p>V administraci otevřete <strong>Bankovní účty</strong> a v části <strong>Účet u jiné banky</strong> vyplňte název a k čemu účet slouží (provozní, fond oprav…). Číslo účtu zadávat nemusíte – web ho vezme z prvního výpisu.</p>
<?= help_fig('jina-banka-1-ucet.jpg', 'Založení účtu u jiné banky: název a k čemu slouží.') ?>

<h2>2. Stáhněte výpis z banky a nahrajte ho</h2>
<ol>
  <li>V internetovém bankovnictví stáhněte výpis nebo pohyby za zvolené období v některém z formátů <strong>CAMT.053</strong> (XML), <strong>MT940</strong>, <strong>GPC/ABO</strong> nebo <strong>CSV</strong>. Kde přesně je volba v bankovnictví vaší banky, se liší – hledejte „Výpisy“ nebo „Export pohybů“.</li>
  <li>U účtu na webu vyberte stažený soubor výpisu a klikněte na <strong>Nahrát výpis</strong>. První výpis můžete vybrat rovnou při zakládání účtu.</li>
</ol>
<p>Web vypíše, kolik pohybů načetl a kolik plateb spároval, a ukáže zůstatek k poslednímu dni výpisu. Výpis jiného účtu odmítne, stejný výpis nahraný podruhé nic nezdvojí. Zůstatek účtu označeného jako <strong>Fond oprav</strong> se zapíše do Plánu oprav.</p>
<?= help_fig('jina-banka-2-vypis.jpg', 'Účet z nahraného výpisu se zůstatkem.') ?>
<p class="callout">Stažení výpisu v bankovnictví jednotlivých bank jsme ověřit nemohli – je na webu banky. Ověřeno je načtení výpisu CAMT.053 na webu; ostatní formáty pokrývají unit testy se vzorovými soubory, ne skutečnými exporty bank.</p>

<h2>3. Starší pohyby z Fio</h2>
<p>Z Fio se automaticky stahuje jen posledních 90 dní. Když účet propojíte uprostřed roku a chcete zprávu o hospodaření za celý rok, stáhněte i starší pohyby:</p>
<ol>
  <li>V internetovém bankovnictví Fio otevřete <strong>Nastavení → API</strong>, u tokenu klikněte na <strong>ikonu zámku</strong> a pokyn potvrďte. Starší historie je pak 10 minut přístupná.</li>
  <li>Na webu v části <strong>Starší historie</strong> zvolte účet a den, od kterého pohyby chcete, a klikněte na <strong>Stáhnout starší historii</strong>.</li>
</ol>
<?= help_fig('jina-banka-3-historie.jpg', 'Starší historie: účet a den, od kterého stáhnout pohyby.') ?>
<p>Pohyby, které web už má, se nezdvojí. Když povolení v bance chybí nebo vypršelo, web napíše, co udělat.</p>
<p class="callout">Odemčení historie v bankovnictví Fio jsme ověřit nemohli – postup je podle dokumentace Fio API (verze 16. 10. 2025). Ověřeno je stažení pohybů od zvoleného dne na straně webu.</p>
