<p class="vzor-head"><?= $val('svj') ?></p>
<h2>Zápis ze shromáždění vlastníků jednotek</h2>
<p>Datum a místo: <span data-vz="datum" data-vz-date data-vz-empty="……………………"></span>, <?= $val('misto') ?></p>
<p>Přítomno: <?= $val('pritomno') ?> % všech hlasů (podle prezenční listiny, která je přílohou zápisu)</p>
<p>Předsedající: <?= $val('predsedajici') ?> · Zapisovatel: <?= $val('zapisovatel') ?></p>
<h3>Usnesení</h3>
<ol data-vz-list="usneseni"></ol>
<div class="sign-row"><div>……………………………………<br>předsedající</div><div>……………………………………<br>zapisovatel</div></div>
