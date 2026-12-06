<section class="k-card k-narrow">
  <h1>Registrace rodiče</h1>
  <p>Účet zakládá rodič. Dítěti pak přidáte profil – stačí křestní jméno nebo přezdívka.</p>
  <?php foreach ($errors as $er): ?><p class="k-flash k-flash-error"><?= e($er) ?></p><?php endforeach ?>
  <form method="post" action="/kompas/registrace" class="k-form"><?= csrf_field() ?>
    <label>E-mail <input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required></label>
    <label>Heslo <small>(aspoň 10 znaků)</small> <input type="password" name="heslo" autocomplete="new-password" minlength="10" required></label>
    <label>Heslo znovu <input type="password" name="heslo2" autocomplete="new-password" minlength="10" required></label>
    <label class="k-check"><input type="checkbox" name="souhlas" value="1" required> Jsem rodič nebo zákonný zástupce a souhlasím, aby se zde ukládaly výsledky tréninku mého dítěte.</label>
    <button class="k-btn" type="submit">Založit účet</button>
  </form>
  <p class="k-muted">Ukládáme jen Váš e-mail, jméno nebo přezdívku dítěte a jeho odpovědi a výsledky. Vše si můžete kdykoli stáhnout nebo smazat v části Profily a účet.</p>
</section>
