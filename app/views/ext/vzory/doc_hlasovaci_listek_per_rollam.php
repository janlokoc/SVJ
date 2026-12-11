<p class="vzor-head"><?= $val('svj') ?></p>
<h2>Návrh rozhodnutí mimo zasedání (per rollam)</h2>
<p>Navrhovatel: <?= $val('navrhovatel') ?></p>
<h3>Návrh rozhodnutí</h3>
<div class="vzor-box" data-vz-text="navrh" data-vz-empty="(celé znění návrhu)"></div>
<p>Podklady: <?= $val('podklady') ?></p>
<p>Lhůta pro vyjádření: do <strong><span data-vz="lhuta" data-vz-date data-vz-empty="……………………"></span></strong>. Vyplněný a podepsaný lístek odevzdejte: <?= $val('adresa') ?>.</p>
<h3>Hlasovací lístek</h3>
<p>Vlastník: …………………………………… Jednotka č. ……………</p>
<p class="vzor-vote">☐ s návrhem souhlasím &nbsp;&nbsp; ☐ s návrhem nesouhlasím</p>
<p>Den, měsíc a rok: ……………………</p>
<p class="vzor-sign">……………………………………<br>vlastnoruční podpis vlastníka</p>
