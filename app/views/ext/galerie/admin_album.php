<?php /* Správa alba. $a, $photos */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/galerie') ?>">← Fotogalerie</a></p>
  <h1><?= e($a['title']) ?></h1>
  <form method="post" action="<?= url('/admin/galerie/' . (int) $a['id']) ?>" class="card form" enctype="multipart/form-data"><?= csrf_field() ?>
    <label>Přidat fotky <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" data-shrink-photos> <small class="muted">JPG, PNG nebo WebP; najednou klidně desítky. Nejvýše <?= GALLERY_PHOTOS_MAX ?> fotek v albu.</small></label>
    <div class="form-row"><label>Název <input type="text" name="title" value="<?= e($a['title']) ?>" maxlength="150" required></label><label>Datum <input type="date" name="album_date" value="<?= e($a['album_date']) ?>"></label></div>
    <label>Popis <input type="text" name="note" value="<?= e($a['note']) ?>" maxlength="1000"></label>
    <label>Kdo album uvidí <select name="visibility"><option value="residents"<?= $a['visibility'] === 'residents' ? ' selected' : '' ?>>Jen přihlášení obyvatelé</option><option value="public"<?= $a['visibility'] === 'public' ? ' selected' : '' ?>>Kdokoli (veřejný web)</option></select></label>
    <div class="actions"><button class="btn" type="submit">Uložit album</button><a class="btn btn-ghost" href="<?= url('/galerie/' . (int) $a['id']) ?>">Zobrazit album</a></div>
  </form>
  <ul class="gal-grid gal-admin"><?php foreach ($photos as $p): ?>
    <li><img src="<?= url('/galerie/foto/' . (int) $p['id'] . '-t') ?>" alt="" loading="lazy">
      <form method="post" action="<?= url('/admin/galerie/' . (int) $a['id']) ?>" data-confirm="Smazat fotku?"><?= csrf_field() ?><button class="link-danger" name="delete_photo" value="<?= (int) $p['id'] ?>" type="submit">Smazat fotku</button></form></li>
  <?php endforeach ?></ul>
  <form method="post" action="<?= url('/admin/galerie/' . (int) $a['id']) ?>" data-confirm="Smazat celé album i se všemi fotkami?"><?= csrf_field() ?><input type="hidden" name="delete_album" value="1"><button class="link-danger" type="submit">Smazat album</button></form>
</div>
