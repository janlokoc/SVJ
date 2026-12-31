<?php $auth = ['title' => 'Vítejte, ' . greeting_name((string) $inv['name']), 'still' => !empty($errors)]; require __DIR__ . '/_auth_open.php'; ?>
    <p><?php if (!empty($founder)): ?>Web <?= e(site('name')) ?> je Váš. Nastavte si heslo, tím potvrdíte i svůj e-mail.<?php else: ?>Byli jste pozváni na web <?= e(site('name')) ?><?= $unitNames && !(function_exists('obor') && obor() !== '') ? ' k jednotce ' . e(implode(', ', $unitNames)) : '' ?>. Nastavte si heslo a účet bude aktivní.<?php endif ?> Přihlašovat se budete e-mailem <strong><?= e($inv['email']) ?></strong>.</p>
    <?php require __DIR__ . '/_errors.php'; ?>
    <form method="post" action="<?= url('/pozvanka/' . $token) ?>" class="form">
      <?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="password" name="password" minlength="10" autocomplete="new-password" required autofocus><span>Heslo (alespoň 10 znaků)</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password2" minlength="10" autocomplete="new-password" required><span>Heslo znovu</span></label>
      <button class="btn btn-big" type="submit"><?= !empty($founder) ? 'Uložit heslo a pokračovat' : 'Aktivovat účet' ?></button>
    </form>
<?php require __DIR__ . '/_auth_close.php'; ?>
