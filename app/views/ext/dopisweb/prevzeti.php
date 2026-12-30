<?php /** Převzetí webu založeného z dopisu: jméno a e-mail. @var array $errors @var array $officers @var string $person @var string $email */ ?>
<div class="wrap page narrow">
  <h1>Uložte si přístup k webu</h1>
  <p class="lead">Potom můžete web upravovat. Na e-mail Vám pošleme odkaz, kterým si nastavíte heslo.</p>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <form method="post" action="<?= url('/prevzeti') ?>" class="card form">
    <?= csrf_field() ?>
    <?php if ($officers): ?><div class="ares-officers"><p class="h-small">Kdo jste? Podle veřejného rejstříku:</p>
      <?php foreach ($officers as $o): ?><button type="button" class="asst-chip" data-fill-target="#prevzeti-jmeno" data-fill-value="<?= e($o['name']) ?>"><?= e($o['name']) ?> <small>· <?= e($o['function'] ?: $o['body']) ?></small></button><?php endforeach ?></div><?php endif ?>
    <label>Jméno a příjmení <input type="text" name="person" id="prevzeti-jmeno" value="<?= e($person) ?>" required minlength="3" maxlength="120" autocomplete="name"></label>
    <label>E-mail <input type="email" name="email" value="<?= e($email) ?>" required maxlength="190" autocomplete="email"></label>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit přístup</button></div>
    <p class="hint">Hned potom dostane web <?= e(opinion_gift_text()) ?>.</p>
    <p class="hint">E-mailem se budete přihlašovat a pošleme na něj zprávy o provozu webu (<a href="<?= e(platform_url('/ochrana-udaju')) ?>" target="_blank" rel="noopener">ochrana osobních údajů</a>).</p>
  </form>
</div>
