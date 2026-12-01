<?php /* Album fotogalerie. $a, $photos */ ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/galerie') ?>">← Fotogalerie</a></p>
  <header class="page-head"><h1><?= e($a['title']) ?></h1><p class="lead"><?= cz_date($a['album_date'], true) ?><?= $a['note'] !== '' ? ' · ' . e($a['note']) : '' ?></p></header>
  <ul class="gal-grid"><?php foreach ($photos as $p): ?>
    <li><a href="<?= url('/galerie/foto/' . (int) $p['id']) ?>" target="_blank" rel="noopener"><img src="<?= url('/galerie/foto/' . (int) $p['id'] . '-t') ?>" alt="<?= e($p['caption'] !== '' ? $p['caption'] : $a['title']) ?>" loading="lazy" width="<?= (int) round($p['width'] * 480 / max(1, max($p['width'], $p['height']))) ?>" height="<?= (int) round($p['height'] * 480 / max(1, max($p['width'], $p['height']))) ?>"></a></li>
  <?php endforeach ?></ul>
</div>
