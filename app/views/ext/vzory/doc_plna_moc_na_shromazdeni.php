<h2>Plná moc</h2>
<p>Já, <strong><?= $val('zmocnitel') ?></strong>, vlastník jednotky č. <strong><?= $val('jednotka') ?></strong> ve společenství <?= $val('svj') ?>,</p>
<p class="center"><strong>zmocňuji</strong></p>
<p><strong><?= $val('zmocnenec') ?></strong>, narozen(a) ……………………, bytem ……………………………………………,</p>
<p>aby mě zastupoval(a) na shromáždění vlastníků jednotek <span data-vz-if="datum">konaném dne <strong><span data-vz="datum" data-vz-date></span></strong></span><span data-vz-ifnot="datum">a to na všech shromážděních až do odvolání</span> a hlasoval(a) za mě o všech bodech programu.</p>
<p class="vzor-sign">V <?= $val('misto_podpisu') ?> dne ……………………</p>
<div class="sign-row"><div>……………………………………<br>podpis vlastníka (zmocnitele)</div><div>……………………………………<br>plnou moc přijímám – podpis zmocněnce</div></div>
