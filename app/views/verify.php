<?php $auth = ['title' => 'Dvoufázové ověření', 'flip' => true, 'still' => (bool) $error]; require __DIR__ . '/_auth_open.php'; ?>
    <p>Heslo je v pořádku. Teď opište šestimístný kód z ověřovací aplikace v telefonu (Microsoft Authenticator, Google Authenticator…). Kód se mění každých 30 sekund.</p>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <form method="post" action="<?= url('/prihlaseni/overeni') ?>" class="form">
      <?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="text" name="code" id="totp-code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus><span>Kód</span></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button>
    </form>
    <p class="hint">Nemáte telefon po ruce nebo jste o aplikaci přišli? Ověření Vám může vypnout jiný správce webu.</p>
<?php require __DIR__ . '/_auth_close.php'; ?>
