<?php $by = kompas_errors_by_field($error ? [$error] : []); [$aH, $eH] = kompas_field_error($by, 'heslo'); [$aH2, $eH2] = kompas_field_error($by, 'heslo2'); ?>
<section class="k-card k-narrow">
  <h1>Nové heslo</h1>
  <?php if (isset($by[''])): ?><p class="k-flash k-flash-error" role="alert"><?= e($by['']) ?></p><?php endif ?>
  <form method="post" class="k-form"><?= csrf_field() ?>
    <label>Nové heslo <small>(aspoň 10 znaků)</small> <input type="password" name="heslo" autocomplete="new-password" minlength="10" required<?= $aH ?>><?= $eH ?></label>
    <label>Nové heslo znovu <input type="password" name="heslo2" autocomplete="new-password" minlength="10" required<?= $aH2 ?>><?= $eH2 ?></label>
    <button class="k-btn" type="submit">Nastavit heslo</button>
  </form>
</section>
