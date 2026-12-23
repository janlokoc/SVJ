<?php $authTitles = ['invite-bad' => 'Odkaz už neplatí', 'invite' => 'Nastavení hesla', 'reset-bad' => 'Odkaz už neplatí', 'reset' => 'Nové heslo', 'forgot' => 'Zapomenuté heslo', 'verify' => 'Dvoufázové ověření'];
$auth = ['title' => $authTitles[$mode] ?? 'Partnerský portál', 'lead' => isset($authTitles[$mode]) ? '' : 'Přihlášení pro správcovské firmy.', 'flip' => isset($authTitles[$mode]), 'still' => !empty($error)];
require __DIR__ . '/../_auth_open.php'; ?>
  <?php if ($mode === 'invite-bad'): ?>
    <p>Odkaz pro nastavení hesla vypršel nebo už byl použit. Požádejte kolegu, který Vás pozval, o novou pozvánku, nebo se <a href="<?= url('/') ?>">přihlaste</a>.</p>
  <?php elseif ($mode === 'invite'): ?>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <p><?= e($invitee['name']) ?>, nastavte si heslo k partnerskému portálu. Přihlašovat se budete e-mailem <strong><?= e($invitee['email']) ?></strong>.</p>
    <form method="post" class="form"><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="password" name="password" minlength="10" autocomplete="new-password" required autofocus><span>Heslo (alespoň 10 znaků)</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password2" minlength="10" autocomplete="new-password" required><span>Heslo znovu</span></label>
      <button class="btn btn-big" type="submit">Uložit heslo a přihlásit se</button></form>
  <?php elseif ($mode === 'reset-bad'): ?>
    <p>Odkaz na nové heslo vypršel (platí 1 hodinu) nebo už byl použit. <a href="<?= url('/zapomenute-heslo') ?>">Požádejte o nový</a>.</p>
  <?php elseif ($mode === 'reset'): ?>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <p>Nastavte si nové heslo k účtu <strong><?= e($invitee['email']) ?></strong>.</p>
    <form method="post" class="form"><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="password" name="password" minlength="10" autocomplete="new-password" required autofocus><span>Nové heslo (alespoň 10 znaků)</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password2" minlength="10" autocomplete="new-password" required><span>Nové heslo znovu</span></label>
      <button class="btn btn-big" type="submit">Uložit heslo a přihlásit se</button></form>
    <?php if (!empty($invitee['totp_enabled'])): ?><p class="hint">Potom ještě zadáte kód z ověřovací aplikace.</p><?php endif ?>
  <?php elseif ($mode === 'forgot'): ?>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <?php if (!empty($sent)): ?>
    <p>Pokud účet s tímto e-mailem existuje, poslali jsme na něj odkaz pro nastavení nového hesla. Platí 1 hodinu. Nepřišel? Podívejte se i do nevyžádané pošty.</p>
    <?php else: ?>
    <p>Zadejte e-mail, kterým se do partnerského portálu přihlašujete. Pošleme na něj odkaz pro nastavení nového hesla.</p>
    <form method="post" action="<?= url('/zapomenute-heslo') ?>" class="form"><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="email" name="email" autocomplete="username" required autofocus><span>E-mail</span></label>
      <button class="btn btn-big" type="submit">Poslat odkaz na nové heslo</button></form>
    <?php endif ?>
    <p class="hint"><a href="<?= url('/prihlaseni') ?>">Zpět na přihlášení</a></p>
  <?php elseif ($mode === 'verify'): ?>
    <p>Heslo je v pořádku. Teď otevřete v telefonu ověřovací aplikaci (Microsoft Authenticator, Google Authenticator…) a opište šestimístný kód u účtu partnerského portálu. Kód se mění každých 30 sekund.</p>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <form method="post" action="<?= url('/overeni') ?>" class="form"><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus><span>Kód z ověřovací aplikace</span></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button></form>
  <?php else: ?>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <p class="hint">Výbory a obyvatelé se přihlašují na webu svého domu.</p>
    <form method="post" action="<?= url('/prihlaseni') ?>" class="form" data-auth-enter><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="email" name="email" value="<?= e(post('email')) ?>" autocomplete="username" required autofocus><span>E-mail</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password" autocomplete="current-password" required><span>Heslo</span></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button></form>
    <p class="hint"><a href="<?= url('/zapomenute-heslo') ?>">Zapomněli jste heslo?</a></p>
    <?= function_exists('sso_buttons') ? sso_buttons('partner') : '' ?>
    <p class="hint">Chcete spravovat weby domů pro své klienty? <a href="<?= e(platform_url('/pro-spravce/ucet')) ?>">Požádat o partnerský účet</a></p>
  <?php endif ?>
<?php require __DIR__ . '/../_auth_close.php'; ?>
