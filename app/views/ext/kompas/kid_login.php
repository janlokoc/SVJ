<section class="k-card k-narrow">
  <h1>Ahoj!</h1>
  <p>Tímhle odkazem se přihlásíš do Kompasu jako <strong><?= e($name) ?></strong>. Tohle zařízení si přihlášení zapamatuje.</p>
  <form method="post" action="<?= e($action) ?>" class="k-form"><?= csrf_field() ?>
    <button class="k-btn" type="submit">Přihlásit se jako <?= e($name) ?></button>
  </form>
  <p class="k-muted">Nejsi <?= e($name) ?>? Tak se nepřihlašuj a řekni to rodiči.</p>
</section>
