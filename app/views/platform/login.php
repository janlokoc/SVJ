<?php $auth = ['title' => $verify ? 'Dvoufázové ověření' : 'Správa platformy', 'lead' => $verify ? '' : 'Přihlášení hlavního správce.', 'flip' => (bool) $verify, 'still' => (bool) $error]; require __DIR__ . '/../_auth_open.php'; ?>
  <?php if ($verify): ?><p>Heslo je v pořádku. Teď otevřete v telefonu ověřovací aplikaci (Microsoft Authenticator, Google Authenticator…) a opište šestimístný kód u účtu <strong><?= e((pset('service_name') !== '' ? pset('service_name') : platform_main_domain()) . ' – správa') ?></strong>. Kód se mění každých 30 sekund.</p><?php endif ?>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <?php if ($verify): ?>
    <form method="post" action="<?= url('/overeni') ?>" class="form"><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="text" name="code" id="totp-code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus><span>Šestimístný kód</span></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button></form>
    <?php if (!empty($mailSent)): ?>
    <div class="card-soft"><h2>Kód z e-mailu</h2>
      <p>Na e-mail Vašeho účtu jsme poslali osmimístný kód. Platí 15 minut a jen jednou; dvoufázové ověření zůstává zapnuté.</p>
      <form method="post" action="<?= url('/overeni') ?>" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="mail_code">
        <label class="auth-f"><input placeholder=" " type="text" name="mail_code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required><span>Kód z e-mailu</span></label>
        <button class="btn" type="submit">Přihlásit se kódem z e-mailu</button></form></div>
    <?php elseif (!empty($recovery)): ?>
    <div class="card-soft"><h2>Obnova bez ověřovací aplikace</h2>
      <p>Na serveru je teď ve složce <code>storage</code> soubor <code>obnova-2fa-….txt</code>. Otevřete ho přes FTP (např. FileZilla) a kód z něj opište sem. Po přihlášení bude dvoufázové ověření vypnuté – v části Můj účet ho nastavte znovu. Kód platí 30 minut.</p>
      <form method="post" action="<?= url('/overeni') ?>" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="recovery">
        <label class="auth-f"><input placeholder=" " type="text" name="recovery_code" autocomplete="off" maxlength="20" required><span>Kód ze souboru</span></label>
        <button class="btn" type="submit">Vypnout 2FA a přihlásit se</button></form>
      <form method="post" action="<?= url('/overeni') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mail_start"><button class="btn btn-ghost btn-small" type="submit">Raději poslat kód e-mailem</button></form></div>
    <?php else: ?>
    <details><summary>Nemám přístup k ověřovací aplikaci</summary>
      <form method="post" action="<?= url('/overeni') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mail_start"><button class="btn btn-small" type="submit">Poslat kód e-mailem</button></form>
      <p class="hint">Když e-mail nedorazí nebo jste heslo v posledních 7 dnech obnovovali přes e-mail: web uloží jednorázový kód do souboru na serveru. Kdo má přístup na hosting přes FTP, kód přečte a dvoufázové ověření tím vypne.</p>
      <form method="post" action="<?= url('/overeni') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="recovery_start"><button class="btn btn-ghost btn-small" type="submit">Vytvořit kód na serveru</button></form></details>
    <?php endif ?>
  <?php else: ?>
    <p class="hint">Obyvatelé a výbory se přihlašují na webu svého společenství.</p>
    <form method="post" action="<?= url('/prihlaseni') ?>" class="form" data-auth-enter><?= csrf_field() ?>
      <label class="auth-f"><input placeholder=" " type="email" name="email" value="<?= e(post('email')) ?>" autocomplete="username" required autofocus><span>E-mail</span></label>
      <label class="auth-f"><input placeholder=" " type="password" name="password" autocomplete="current-password" required><span>Heslo</span></label>
      <button class="btn btn-big" type="submit">Přihlásit se</button></form>
    <?= function_exists('sso_buttons') ? sso_buttons('console') : '' ?>
    <p class="hint"><a href="<?= url('/obnova') ?>">Zapomenuté heslo</a></p>
  <?php endif ?>
<?php require __DIR__ . '/../_auth_close.php'; ?>
