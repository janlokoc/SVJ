<div class="wrap page auth">
  <div class="card auth-card">
    <h1>Přihlášení</h1>
    <p>Pro obyvatele domu a členy výboru.</p>
    <?php if (!empty($error)): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <?php
    $pkOn = function_exists('passkey_login_options') && empty($GLOBALS['DEMO']);
    // Zařízení, které už passkey má (cookie pk_has): Face ID / otisk nahoře jako hlavní tlačítko, heslo až po rozbalení –
    // jinak se na iPhonu hned nabídne uložené heslo a s Face ID se přetahuje. Po chybném hesle zůstane formulář s heslem otevřený.
    $pkFirst = $pkOn && !empty($_COOKIE['pk_has']) && empty($error) && (string) ($email ?? '') === '';
    ?>
    <?php if ($pkOn): ?>
    <form method="post" action="<?= url('/prihlaseni/passkey') ?>" class="form passkey-login<?= $pkFirst ? ' is-first' : '' ?>" data-passkey-login data-options="<?= url('/prihlaseni/passkey/volby') ?>" hidden>
      <?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="client"><input type="hidden" name="authdata"><input type="hidden" name="signature">
      <button class="btn <?= $pkFirst ? '' : 'btn-ghost ' ?>btn-big" type="submit">Přihlásit se otiskem prstu nebo obličejem</button>
    </form>
    <script src="<?= e(asset('passkey.js')) ?>" defer></script>
    <?php endif ?>
    <?php if ($pkFirst): ?><details class="auth-password"><summary>Přihlásit se heslem</summary><?php endif ?>
    <form method="post" action="<?= url('/prihlaseni') ?>" class="form">
      <?= csrf_field() ?>
      <label>E-mail <input type="email" name="email" value="<?= e($email) ?>" autocomplete="username<?= $pkOn ? ' webauthn' : '' ?>" required<?= $pkFirst ? '' : ' autofocus' ?>></label>
      <label>Heslo <input type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button>
    </form>
    <?php if ($pkFirst): ?></details><?php endif ?>
    <?= function_exists('sso_buttons') ? sso_buttons('site') : '' ?>
    <p class="hint"><a href="<?= url('/zapomenute-heslo') ?>">Zapomněli jste heslo?</a></p>
    <?php if (function_exists('magic_link_request')): ?><p class="hint"><a href="<?= url('/prihlaseni/odkaz') ?>">Poslat odkaz pro přihlášení</a> – bez hesla, na e-mail</p><?php endif ?>
    <p class="hint">Nemáte účet? Přístup Vám založí výbor SVJ – viz <a href="<?= url('/kontakty') ?>">Kontakty</a>.</p>
  </div>
</div>
