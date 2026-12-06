<section class="k-card k-narrow">
  <h1>Přihlášení</h1>
  <form method="post" action="/kompas/prihlaseni" class="k-form"><?= csrf_field() ?>
    <label>E-mail <input type="email" name="email" autocomplete="username" required></label>
    <label>Heslo <input type="password" name="heslo" autocomplete="current-password" required></label>
    <button class="k-btn" type="submit">Přihlásit</button>
  </form>
  <p><a href="/kompas/heslo">Zapomenuté heslo</a></p>
  <p class="k-muted">Nový účet lze založit jen přes odkaz s pozvánkou.</p>
</section>
