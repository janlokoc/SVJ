<?php /* Výzva k tisku. $c, $text, $addressee */ ?>
<div class="wrap page narrow print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/platby/vymahani/' . (int) $c['unit']['id']) ?>">← Zpět na případ</a> <button class="btn btn-small" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
  <p><strong><?= e(site('full')) ?></strong><?= setting('ico') !== '' ? '<br>IČO ' . e(setting('ico')) : '' ?><?= setting('address') !== '' ? '<br>' . e(setting('address')) : '' ?></p>
  <?php if ($addressee !== ''): ?><p class="vym-addressee"><?= nl2br(e($addressee)) ?></p><?php endif ?>
  <p>V ...................... dne ......................</p>
  <?php foreach (preg_split('/(?:\r?\n){2,}/', $text) as $i => $para): ?>
    <?= $i === 0 ? '<h1 class="h3">' . e($para) . '</h1>' : '<p>' . nl2br(e($para)) . '</p>' ?>
  <?php endforeach ?>
  <p class="vym-sign">Za společenství:<br><br>......................................................<br>člen výboru (jméno, podpis)</p>
</div>
