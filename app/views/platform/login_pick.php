<?php /* Heslo sedí na více webech domů (site_login_check): výběr, kam se přihlásit. Jen weby, kde heslo sedí. */ ?>
<div class="wrap page narrow">
  <header class="page-head ds-pruh"><h1>Vyberte web domu</h1>
  <p class="lead">S tímto e-mailem a heslem máte účet na více webech. Kam se chcete přihlásit?</p></header>
  <?php foreach ($sites as $t): ?>
  <form method="post" action="<?= url('/prihlaseni/vyber') ?>" class="card form">
    <?= csrf_field() ?><input type="hidden" name="web" value="<?= e($t['slug']) ?>">
    <h2><?= e($t['name']) ?></h2>
    <p class="hint"><?= e(preg_replace('~^https?://~', '', rtrim(tenant_url($t), '/'))) ?></p>
    <button class="btn" type="submit">Přihlásit se sem</button>
  </form>
  <?php endforeach ?>
  <p><a href="<?= url('/prihlaseni') ?>">← Zpět na přihlášení</a></p>
</div>
