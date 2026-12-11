<p class="vzor-head"><?= $val('svj') ?><br><?= $val('sidlo') ?>, IČO <?= $val('ico') ?></p>
<h2>Pozvánka na shromáždění vlastníků jednotek</h2>
<p><span data-vz="svolava" data-vz-cap data-vz-empty="Výbor společenství"></span> svolává shromáždění vlastníků jednotek, které se koná</p>
<p class="vzor-big"><strong><span data-vz="datum" data-vz-date data-vz-empty="……………………"></span> v <?= $val('cas') ?></strong><br><?= $val('misto') ?></p>
<h3>Program</h3>
<ol data-vz-list="program"></ol>
<p>Podklady k bodům programu: <?= $val('podklady') ?>.</p>
<p>Nemůžete-li se zúčastnit, můžete se nechat zastoupit na základě plné moci.</p>
<p class="vzor-sign">V <?= $val('sidlo') ?> dne <span data-vz="odeslano" data-vz-date data-vz-empty="……………………"></span><br><br>……………………………………<br><span data-vz="svolava" data-vz-empty="výbor společenství"></span></p>
