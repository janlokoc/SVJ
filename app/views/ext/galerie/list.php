<?php /* Fotogalerie – alba. $albums */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Fotogalerie</h1></header>
  <?php if (!$albums): ?><?= empty_state(['icon' => 'camera', 'title' => 'Tady budou fotky ze společných akcí', 'text' => 'Brigády, opravy i setkání. Alba zakládá výbor.', 'rows' => ['Brigáda', 'Oprava', 'Setkání'], 'href' => obor() === '' ? '/admin/galerie#nove-album' : '', 'label' => 'Založit první album']) ?><?php endif ?>
  <ul class="gal-albums"><?php foreach ($albums as $a): ?>
    <li><a href="<?= url('/galerie/' . (int) $a['id']) ?>"><?php if ($a['cover']): ?><img src="<?= url('/galerie/foto/' . (int) $a['cover'] . '-t') ?>" alt="" loading="lazy"><?php endif ?>
      <span class="gal-title"><?= e($a['title']) ?></span><span class="gal-meta"><?= cz_date($a['album_date']) ?> · <?= (int) $a['n'] ?> foto</span></a></li>
  <?php endforeach ?></ul>
</div>
