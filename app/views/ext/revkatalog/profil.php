<?php /* Profil domu. $profil (profil_get), $missing (profil_missing_revisions) */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/revize') ?>">← Revize a údržba</a></p>
  <header class="page-head"><h1>Profil domu</h1>
    <p class="lead">Řekněte webu, co v domě je. Podle toho nabídne jen revize, které se Vás týkají, a upozorní, když některá povinná chybí. Co nevíte, nechte na „Nevím“ – web se pak u té věci chová jako dosud.</p>
    <p><?= function_exists('help_link') ? help_link('profil-a-pasport-domu') : '' ?></p></header>
  <form method="post" action="<?= url('/admin/revize/profil-domu') ?>" class="card form"><?= csrf_field() ?>
    <?php foreach (PROFIL_QUESTIONS as $k => [$qText, $qHint]): $v = $profil[$k]; ?>
    <fieldset class="profil-q"><legend><?= e($qText) ?></legend>
      <?php if ($qHint !== ''): ?><p class="hint"><?= e($qHint) ?></p><?php endif ?>
      <div class="profil-opts">
        <?php foreach (['ano' => 'Ano', 'ne' => 'Ne', '' => 'Nevím'] as $val => $lab): ?>
        <label class="check"><input type="radio" name="p[<?= e($k) ?>]" value="<?= e($val) ?>"<?= $v === $val ? ' checked' : '' ?>> <span><?= $lab ?></span></label>
        <?php endforeach ?>
      </div>
    </fieldset>
    <?php endforeach ?>
    <p><button class="btn" type="submit">Uložit profil domu</button></p>
  </form>
  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="do" value="public">
    <h2>Ukázat revize vlastníkům</h2>
    <p class="hint">Přihlášení obyvatelé uvidí stránku Revize domu: název revize, kdy proběhla naposledy a další termín. Dodavatele, poznámky, protokoly ani nálezy neuvidí.</p>
    <label class="check"><input type="checkbox" name="revize_public" value="1"<?= revdom_on() ? ' checked' : '' ?>> <span>Obyvatelé vidí přehled revizí</span></label>
    <p><button class="btn btn-ghost" type="submit">Uložit zobrazení</button></p>
  </form>
  <?php if ($missing): ?>
  <div class="card card-soft">
    <h2>V evidenci revizí chybí</h2>
    <ul><?php foreach ($missing as [$mGroup, $mTitle]): ?><li><?= e($mTitle) ?> <small class="muted">(<?= e($mGroup) ?>)</small></li><?php endforeach ?></ul>
    <p><a class="btn btn-small" href="<?= url('/admin/revize/katalog') ?>">Přidat z katalogu</a></p>
  </div>
  <?php endif ?>
</div>
