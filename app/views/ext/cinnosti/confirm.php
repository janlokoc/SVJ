<?php /* Stránka z QR kódu (bez přihlášení): jen název a místo činnosti, PIN firmy, poznámka, fotka. $t, $result, $note. */ ?>
<main class="cin-confirm">
  <p class="cin-sheet-house"><?= e(site('name')) ?></p>
  <h1><?= e($t['title']) ?></h1>
  <?php if ($t['place'] !== ''): ?><p class="muted"><?= e($t['place']) ?></p><?php endif ?>
  <?php if ($result && $result['ok']): ?>
    <div class="flash flash-ok" role="status"><strong>Děkujeme, zapsáno.</strong><br>Potvrzeno <?= e(cz_datetime($result['at'])) ?><?= $result['due'] !== '' ? ' (termín ' . e(cz_date($result['due'])) . ')' : '' ?>.</div>
    <p class="muted">Stránku můžete zavřít.</p>
  <?php else: ?>
    <?php if ($result): ?><div class="flash flash-error" role="alert"><?= e($result['error']) ?></div><?php endif ?>
    <?php if (empty($result['blocked'])): ?>
    <form method="post" enctype="multipart/form-data" class="form cin-confirm-form">
      <?= csrf_field() ?>
      <label>PIN firmy <input type="password" name="pin" inputmode="numeric" pattern="\d{4,8}" minlength="4" maxlength="8" autocomplete="off" required autofocus></label>
      <label>Poznámka <small class="muted">(nepovinné)</small> <textarea name="note" rows="2" maxlength="500" placeholder="Např. rozbitá žárovka ve 3. patře"><?= e($note) ?></textarea></label>
      <label>Fotka <small class="muted">(nepovinné)</small> <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment"></label>
      <button class="btn btn-big cin-done" type="submit">Hotovo</button>
    </form>
    <p class="hint">Ukládá se čas potvrzení, poznámka, fotka a zkrácená IP adresa. Vidí je jen výbor společenství.</p>
    <?php endif ?>
  <?php endif ?>
</main>
