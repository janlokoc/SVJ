<?php $auth = ['title' => 'Nové heslo', 'flip' => true, 'still' => !empty($errors)]; require __DIR__ . '/_auth_open.php'; ?>
    <p>Nastavte si nové heslo k účtu <strong><?= e($u['email']) ?></strong>.</p>
    <?php require __DIR__ . '/_errors.php'; ?>
    <form method="post" action="<?= url('/obnova-hesla/' . $token) ?>" class="form">
      <?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="password" name="password" minlength="10" autocomplete="new-password" required autofocus><span>Nové heslo (alespoň 10 znaků)</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password2" minlength="10" autocomplete="new-password" required><span>Nové heslo znovu</span></label>
      <button class="btn btn-big" type="submit">Uložit nové heslo</button>
    </form>
<?php require __DIR__ . '/_auth_close.php'; ?>
