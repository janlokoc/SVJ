<?php /* Správa fotogalerie. $albums */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Fotogalerie</h1><p class="lead">Fotky z brigád, oprav a akcí v domě. Album může být veřejné, nebo jen pro přihlášené obyvatele. Fotky se při nahrání zmenší a počítají se do úložiště webu.</p></header>
  <form method="post" action="<?= url('/admin/galerie') ?>" class="card form" id="nove-album" data-create="Nové album"><?= csrf_field() ?>
    <h2>Nové album</h2>
    <div class="form-row"><label>Název <input type="text" name="title" maxlength="150" required placeholder="Např. Jarní brigáda 2027"></label>
      <label>Datum <input type="date" name="album_date" value="<?= date('Y-m-d') ?>"></label></div>
    <label>Kdo album uvidí <select name="visibility"><option value="residents">Jen přihlášení obyvatelé</option><option value="public">Kdokoli (veřejný web)</option></select></label>
    <p class="hint">Na veřejné album nedávejte fotky, na kterých jsou poznat lidé, bez jejich souhlasu.</p>
    <button class="btn" type="submit">Vytvořit album</button>
  </form>
  <?php if ($albums): ?><ul class="thread-list"><?php foreach ($albums as $a): ?>
    <li><a href="<?= url('/admin/galerie/' . (int) $a['id']) ?>"><span class="thread-title"><?= e($a['title']) ?></span><span class="thread-meta"><?= cz_date($a['album_date']) ?> · <?= (int) $a['n'] ?> foto · <?= $a['visibility'] === 'public' ? 'veřejné' : 'jen přihlášení' ?></span></a></li>
  <?php endforeach ?></ul><?php endif ?>
</div>
