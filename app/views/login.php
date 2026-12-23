<?php $auth = ['title' => 'Vítejte doma', 'lead' => 'Pro obyvatele domu a členy výboru.', 'still' => !empty($error)]; require __DIR__ . '/_auth_open.php'; ?>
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
    <form method="post" action="<?= url('/prihlaseni') ?>" class="form" data-auth-enter>
      <?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="email" name="email" value="<?= e($email) ?>" autocomplete="username<?= $pkOn ? ' webauthn' : '' ?>" required<?= $pkFirst ? '' : ' autofocus' ?>><span>E-mail</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password" autocomplete="current-password" required><span>Heslo</span></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button>
    </form>
    <?php if ($pkFirst): ?></details><?php endif ?>
    <?= function_exists('sso_buttons') ? sso_buttons('site') : '' ?>
    <p class="auth-links"><a href="<?= url('/zapomenute-heslo') ?>">Zapomněli jste heslo?</a><?php if (function_exists('magic_link_request')): ?><a href="<?= url('/prihlaseni/odkaz') ?>">Přihlásit se bez hesla, odkazem</a><?php endif ?></p>
    <p class="hint">Nemáte účet? Přístup Vám založí výbor SVJ – viz <a href="<?= url('/kontakty') ?>">Kontakty</a>.</p>
<?php require __DIR__ . '/_auth_close.php'; ?>
