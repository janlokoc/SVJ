<div class="wrap page auth">
  <div class="card auth-card">
    <h1>Přihlášení</h1>
    <p>Pro obyvatele domu a členy výboru.</p>
    <?php if (!empty($error)): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <form method="post" action="<?= url('/prihlaseni') ?>" class="form">
      <?= csrf_field() ?>
      <label>E-mail <input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus></label>
      <label>Heslo <input type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button>
    </form>
    <?php if (function_exists('passkey_login_options') && empty($GLOBALS['DEMO'])): ?>
    <form method="post" action="<?= url('/prihlaseni/passkey') ?>" class="form passkey-login" data-passkey-login data-options="<?= url('/prihlaseni/passkey/volby') ?>" hidden>
      <?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="client"><input type="hidden" name="authdata"><input type="hidden" name="signature">
      <button class="btn btn-ghost btn-big" type="submit">Přihlásit se otiskem prstu nebo obličejem</button>
    </form>
    <script src="<?= e(asset('passkey.js')) ?>" defer></script>
    <?php endif ?>
    <?= function_exists('sso_buttons') ? sso_buttons('site') : '' ?>
    <p class="hint"><a href="<?= url('/zapomenute-heslo') ?>">Zapomněli jste heslo?</a></p>
    <?php if (function_exists('magic_link_request')): ?><p class="hint"><a href="<?= url('/prihlaseni/odkaz') ?>">Poslat odkaz pro přihlášení</a> – bez hesla, na e-mail</p><?php endif ?>
    <p class="hint">Nemáte účet? Přístup Vám založí výbor SVJ – viz <a href="<?= url('/kontakty') ?>">Kontakty</a>.</p>
  </div>
</div>
