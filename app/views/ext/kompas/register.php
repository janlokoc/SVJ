<?php $by = kompas_errors_by_field($errors); [$aE, $eE] = kompas_field_error($by, 'email'); [$aH, $eH] = kompas_field_error($by, 'heslo'); [$aH2, $eH2] = kompas_field_error($by, 'heslo2'); ?>
<section class="k-card k-narrow">
  <h1>Registrace rodiče</h1>
  <p>Účet zakládá rodič. Dítěti pak přidáte profil – stačí křestní jméno nebo přezdívka.</p>
  <?php if ($errors): ?><p class="k-flash k-flash-error" role="alert">Účet se nezaložil – opravte prosím označen<?= count($by) > 1 ? 'á pole' : 'é pole' ?> a heslo zadejte znovu.<?= isset($by['']) ? ' ' . e($by['']) : '' ?></p><?php endif ?>
  <form method="post" action="/kompas/registrace" class="k-form"><?= csrf_field() ?>
    <label>E-mail <input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required<?= $aE ?>><?= $eE ?></label>
    <label>Heslo <small>(aspoň 10 znaků)</small> <input type="password" name="heslo" autocomplete="new-password" minlength="10" required<?= $aH ?>><?= $eH ?></label>
    <label>Heslo znovu <input type="password" name="heslo2" autocomplete="new-password" minlength="10" required<?= $aH2 ?>><?= $eH2 ?></label>
    <label class="k-check"><input type="checkbox" name="souhlas" value="1" required<?= post('souhlas') === '1' ? ' checked' : '' ?>> Jsem rodič nebo zákonný zástupce a souhlasím, aby se zde ukládaly výsledky tréninku mého dítěte.</label>
    <button class="k-btn" type="submit">Založit účet</button>
  </form>
  <p class="k-muted">Ukládáme jen Váš e-mail, jméno nebo přezdívku dítěte a jeho odpovědi a výsledky. Vše si můžete kdykoli stáhnout nebo smazat v části Profily a účet.</p>
</section>
