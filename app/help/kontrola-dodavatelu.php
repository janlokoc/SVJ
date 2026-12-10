<p>Když u faktury vyplníte <strong>DIČ dodavatele</strong>, web dodavatele sám ověří ve dvou veřejných rejstřících a upozorní, když něco nesedí – ještě než fakturu zaplatíte. Nic nestojí a nic nemusíte nastavovat.</p>

<h2>Registr plátců DPH</h2>
<ul>
  <li><strong>Nespolehlivý plátce:</strong> finanční úřad některé firmy označí jako nespolehlivé plátce DPH. Web takovou fakturu označí „DPH: pozor“.</li>
  <li><strong>Účet na faktuře:</strong> plátci DPH zveřejňují své bankovní účty. Když účet na faktuře mezi nimi není, web upozorní. Podvodná faktura se změněným číslem účtu je častý podvod – účet si u dodavatele ověřte telefonicky na čísle, které znáte odjinud.</li>
  <li><strong>DIČ v registru není:</strong> neplátce DPH nemůže na faktuře účtovat DPH – zkontrolujte DIČ a fakturu.</li>
</ul>
<?= help_fig('dodavatel-1-ucet.jpg', 'Účet na faktuře není mezi účty zveřejněnými u finančního úřadu.') ?>
<p>Za DPH dodavatele by společenství ručilo jen tehdy, kdyby samo bylo plátcem DPH – většina SVJ není. Hlavní smysl kontroly je proto odhalit podvodně změněný účet a nespolehlivého dodavatele.</p>

<h2>Obchodní rejstřík a insolvence (ARES)</h2>
<p>U firem (DIČ ve tvaru CZ a 8 číslic) web v ARES ověří, jestli firma <strong>nezanikla</strong>, <strong>není v likvidaci</strong> a <strong>nevede se proti ní insolvenční řízení</strong>. Ověří to při uložení faktury a dál jednou týdně u dodavatelů nezaplacených faktur a faktur z posledního roku. Když se stav zhorší, přijde správcům webu e-mail.</p>
<?= help_fig('dodavatel-2-likvidace.jpg', 'Dodavatel v likvidaci: upozornění u faktury.') ?>

<h2>V přehledu faktur</h2>
<p>Nezaplacené faktury takových dodavatelů mají v přehledu <strong>Faktury a výdaje</strong> štítek „Dodavatel: pozor“ nebo „DPH: pozor“; po najetí myší se ukáže vysvětlení.</p>
<?= help_fig('dodavatel-3-prehled.jpg', 'Štítky u nezaplacených faktur v přehledu.') ?>
<p class="callout">Skutečný registr plátců DPH a ARES jsme ověřili dotazem na veřejnou firmu a na firmu v likvidaci (12/2026). V ověřovacím běhu nápovědy odpovídaly zkušební služby se stejným tvarem odpovědí; firmy a účty na snímcích jsou smyšlené.</p>
