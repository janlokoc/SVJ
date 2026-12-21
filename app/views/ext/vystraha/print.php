<?php /* Písemná výstraha k tisku. $unit, $w */
$owners = all("SELECT u.name FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.active = 1 AND u.kind = 'owner' ORDER BY u.name", [(int) $unit['id']]);
$paras = preg_split('/\n{2,}/', warn_text($w)); ?>
<div class="wrap page narrow print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/jednotky/' . (int) $unit['id']) ?>#dodrzovani">← Zpět na jednotku</a> <button class="btn btn-small" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
  <p><strong><?= e(site('full')) ?></strong><?= setting('ico') !== '' ? '<br>IČO ' . e(setting('ico')) : '' ?><?= setting('address') !== '' ? '<br>' . e(setting('address')) : '' ?></p>
  <p class="vym-addressee">Vlastník jednotky <?= e(unit_name($unit)) ?><?= $owners ? '<br>' . e(implode(', ', array_column($owners, 'name'))) : '' ?><br>.......................................................</p>
  <p>V ...................... dne ......................</p>
  <?php foreach ($paras as $i => $p): ?><?= $i === 0 ? '<h1 class="h3">' . e($p) . '</h1>' : '<p>' . nl2br(e($p)) . '</p>' ?><?php endforeach ?>
  <p class="vym-sign">Za společenství:<br><br>......................................................<br>člen výboru (jméno, podpis)</p>
</div>
