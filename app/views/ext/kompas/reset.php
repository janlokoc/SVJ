<section class="k-card k-narrow">
  <h1>Nové heslo</h1>
  <?php if ($error): ?><p class="k-flash k-flash-error"><?= e($error) ?></p><?php endif ?>
  <form method="post" class="k-form"><?= csrf_field() ?>
    <label>Nové heslo <small>(aspoň 10 znaků)</small> <input type="password" name="heslo" autocomplete="new-password" minlength="10" required></label>
    <label>Nové heslo znovu <input type="password" name="heslo2" autocomplete="new-password" minlength="10" required></label>
    <button class="k-btn" type="submit">Nastavit heslo</button>
  </form>
</section>
