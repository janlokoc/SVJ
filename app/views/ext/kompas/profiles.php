<?php $k = $GLOBALS['KOMPAS']; ?>
<section class="k-card">
  <h1>Profily dětí</h1>
  <?php if (!$k['children']): ?><p>Začněte tím, že přidáte profil dítěte. Stačí křestní jméno nebo přezdívka.</p><?php endif ?>
  <?php foreach ($k['children'] as $c): ?>
  <div class="k-profile">
    <form method="post" action="/kompas/profily" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="upravit"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      <label>Jméno <input type="text" name="jmeno" value="<?= e($c['name']) ?>" maxlength="30" required></label>
      <label>Cíl bodů ze 100 <input type="number" name="cil" value="<?= (int) $c['target'] ?>" min="1" max="100" required></label>
      <button class="k-btn k-btn-2" type="submit">Uložit</button>
    </form>
    <details><summary>Smazat profil <?= e($c['name']) ?></summary>
      <form method="post" action="/kompas/profily" class="k-form"><?= csrf_field() ?><input type="hidden" name="akce" value="smazat"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <label class="k-check"><input type="checkbox" name="potvrdit" value="1" required> Opravdu smazat profil <?= e($c['name']) ?> se všemi odpověďmi a výsledky. Nejde to vrátit.</label>
        <button class="k-btn k-btn-danger" type="submit">Smazat profil</button>
      </form>
    </details>
  </div>
  <?php endforeach ?>
  <?php if (count($k['children']) < KOMPAS_MAX_CHILDREN): ?>
  <h2>Přidat profil</h2>
  <form method="post" action="/kompas/profily" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="pridat">
    <label>Jméno nebo přezdívka <input type="text" name="jmeno" maxlength="30" required></label>
    <label>Cíl bodů ze 100 <input type="number" name="cil" value="70" min="1" max="100" required></label>
    <button class="k-btn" type="submit">Přidat profil</button>
  </form>
  <?php endif ?>
</section>
<section class="k-card">
  <h2>Účet</h2>
  <p>Přihlášen: <strong><?= e($k['account']['email']) ?></strong></p>
  <p><a class="k-btn k-btn-2" href="/kompas/export">Stáhnout všechna data (JSON)</a></p>
  <details><summary>Smazat účet a všechna data</summary>
    <form method="post" action="/kompas/profily" class="k-form"><?= csrf_field() ?><input type="hidden" name="akce" value="smazat-ucet">
      <p>Smaže se účet, všechny profily, odpovědi a výsledky. Nejde to vrátit.</p>
      <label>Pro potvrzení zadejte heslo <input type="password" name="heslo" autocomplete="current-password" required></label>
      <button class="k-btn k-btn-danger" type="submit">Smazat účet</button>
    </form>
  </details>
</section>
