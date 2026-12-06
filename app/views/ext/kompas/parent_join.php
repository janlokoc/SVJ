<?php $by = kompas_errors_by_field($errors); [$aH, $eH] = kompas_field_error($by, 'heslo'); [$aH2, $eH2] = kompas_field_error($by, 'heslo2'); ?>
<section class="k-card k-narrow">
  <h1>Pozvánka do Kompasu</h1>
  <p>Druhý rodič Vás zve ke společným profilům dětí. Uvidíte jejich výsledky a můžete s nimi trénovat.</p>
  <?php if ($errors): ?><p class="k-flash k-flash-error" role="alert"><?= e($by[''] ?? 'Opravte prosím označené pole a heslo zadejte znovu.') ?></p><?php endif ?>
  <form method="post" action="<?= e($action) ?>" class="k-form"><?= csrf_field() ?>
    <label>E-mail <input type="email" value="<?= e($invite['email']) ?>" readonly></label>
    <?php if ($invite['existing']): ?>
    <p>S tímto e-mailem už v Kompasu účet máte. Pro připojení zadejte jeho heslo.</p>
    <label>Heslo <input type="password" name="heslo" autocomplete="current-password" required<?= $aH ?>><?= $eH ?></label>
    <button class="k-btn" type="submit">Připojit se</button>
    <?php else: ?>
    <label>Heslo <small>(aspoň 10 znaků)</small> <input type="password" name="heslo" autocomplete="new-password" minlength="10" required<?= $aH ?>><?= $eH ?></label>
    <label>Heslo znovu <input type="password" name="heslo2" autocomplete="new-password" minlength="10" required<?= $aH2 ?>><?= $eH2 ?></label>
    <label class="k-check"><input type="checkbox" name="souhlas" value="1" required<?= post('souhlas') === '1' ? ' checked' : '' ?>> Jsem rodič nebo zákonný zástupce a souhlasím, aby se zde ukládaly výsledky tréninku mého dítěte.</label>
    <button class="k-btn" type="submit">Přijmout pozvánku</button>
    <?php endif ?>
  </form>
</section>
