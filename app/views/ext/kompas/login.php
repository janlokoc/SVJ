<section class="k-card k-narrow">
  <h1>Přihlášení</h1>
  <form method="post" action="/kompas/prihlaseni" class="k-form"><?= csrf_field() ?>
    <label>E-mail <input type="email" name="email" autocomplete="username" required></label>
    <label>Heslo <input type="password" name="heslo" autocomplete="current-password" required></label>
    <label class="k-check"><input type="checkbox" name="zustat" value="1"> Zůstat na tomto zařízení přihlášen <?= KOMPAS_REMEMBER_DAYS ?> dní <small class="k-muted">(ne na cizím nebo sdíleném počítači)</small></label>
    <button class="k-btn" type="submit">Přihlásit</button>
  </form>
  <form method="post" action="/kompas/otisk" class="k-form" data-kpk="login" data-options="/kompas/otisk/volby" hidden><?= csrf_field() ?>
    <input type="hidden" name="id"><input type="hidden" name="client"><input type="hidden" name="authdata"><input type="hidden" name="signature">
    <button class="k-btn k-btn-2" type="submit">Přihlásit otiskem prstu nebo obličejem</button>
    <p class="k-flash k-flash-info" data-kpk-msg role="status" hidden></p>
  </form>
  <p><a href="/kompas/heslo">Zapomenuté heslo</a></p>
  <p class="k-muted">Nový účet lze založit jen přes odkaz s pozvánkou. Dítě se přihlašuje odkazem, který mu vytvoří rodič.</p>
</section>
