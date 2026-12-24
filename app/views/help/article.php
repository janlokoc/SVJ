<?php /* Článek nápovědy: $slug, $a, $public, $verified */ ?>
<div class="wrap page narrow help-article">
  <?php if (!$public): ?><p class="crumbs"><a href="<?= url('/admin/napoveda') ?>">← Nápověda</a></p><?php endif ?>
  <header class="page-head"><p class="eyebrow">Nápověda</p><h1><?= e($a[0]) ?></h1>
    <p class="lead"><?= e($a[1]) ?></p></header>
  <div class="prose help-body"><?php require __DIR__ . '/../../help/' . $slug . '.php'; ?></div>
  <?php /* Ověření až za návodem (hlášení 24. 12. 2026: v barevném záhlaví nečitelné); podrobnosti jen na rozbalení. */ ?>
  <footer class="help-check">
    <p class="help-verified<?= $verified ? ' is-ok' : '' ?>"><?= $verified ? '✓ Postup ověřen ' . e(cz_date($verified['date'], true)) . ' automatickým průchodem na skutečném webu (' . (int) $verified['checks'] . ' kontrol).' : 'Postup zatím nebyl ověřen automatickým průchodem.' ?></p>
    <?php if (!empty($verified['steps']) || !empty($verified['note'])): ?><details class="help-steps"><summary>Co jsme ověřili a co ne</summary>
      <?php if (!empty($verified['note'])): ?><p><?= e($verified['note']) ?></p><?php endif ?>
      <?php if (!empty($verified['steps'])): ?><ul><?php foreach ($verified['steps'] as $st): ?><li><?= e($st) ?></li><?php endforeach ?></ul><?php endif ?></details><?php endif ?>
  </footer>
</div>
