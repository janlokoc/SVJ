<section class="k-card k-narrow">
  <h1>Zapomenuté heslo</h1>
  <form method="post" action="/kompas/heslo" class="k-form"><?= csrf_field() ?>
    <label>E-mail, kterým se přihlašujete <input type="email" name="email" autocomplete="username" required></label>
    <button class="k-btn" type="submit">Poslat odkaz</button>
  </form>
  <p><a href="/kompas">Zpět na přihlášení</a></p>
</section>
