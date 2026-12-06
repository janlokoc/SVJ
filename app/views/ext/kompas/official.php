<?php $child = $GLOBALS['KOMPAS']['child']; ?>
<section class="k-card">
  <p class="k-step"><?= e(KOMPAS_SUBJECTS[$off['s']]) ?> · oficiální test CERMAT</p>
  <h1><?= (int) $off['year'] ?> · <?= e($off['term']) ?></h1>
  <p><a href="<?= e(kompas_official_url($off['ts'])) ?>" rel="noopener noreferrer" target="_blank">Zadání</a><?php if ($off['za'] !== ''): ?> · <a href="<?= e(kompas_official_url($off['za'])) ?>" rel="noopener noreferrer" target="_blank">záznamový arch</a><?php endif ?><?php if ($off['ksr'] !== ''): ?> · <a href="<?= e(kompas_official_url($off['ksr'])) ?>" rel="noopener noreferrer" target="_blank">klíč správných řešení</a><?php endif ?> <span class="k-muted">(web CERMAT, nové okno)</span></p>
  <ol>
    <li>Vytiskněte zadání a záznamový arch. Čas: <?= KOMPAS_FORMAT[$off['s']]['minutes'] ?> minut, pomůcky: <?= e(KOMPAS_FORMAT[$off['s']]['aids']) ?>.</li>
    <li>Po skončení opravte arch podle klíče – u každé úlohy klíč říká, za co je kolik bodů.</li>
    <li>Body zapište sem<?= $off['max'] ? ' po úlohách' : '' ?>.</li>
  </ol>
  <?php if ($error): ?><p class="k-flash k-flash-error" role="alert"><?= e($error) ?></p><?php endif ?>
  <form method="post" action="/kompas/oficialni/<?= e($ref) ?>" class="k-form"><?= csrf_field() ?>
    <label>Datum, kdy <?= e($child['name']) ?> test psal(a) <input type="date" name="datum" max="<?= date('Y-m-d') ?>" value="<?= e(post('datum', date('Y-m-d'))) ?>" required></label>
    <?php if ($off['max']): ?>
    <fieldset class="kx-points"><legend>Body za úlohy</legend>
      <?php foreach ($off['max'] as $i => $max): ?><label><?= $i + 1 ?> <small class="k-muted">max <?= (int) $max ?></small><input type="number" name="b[<?= $i + 1 ?>]" min="0" max="<?= (int) $max ?>" inputmode="numeric" value="<?= e((string) ($_POST['b'][$i + 1] ?? '')) ?>" required></label><?php endforeach ?>
    </fieldset>
    <?php else: ?>
    <label>Celkem bodů (0–50) <input type="number" name="celkem" min="0" max="50" inputmode="numeric" required></label>
    <p class="k-muted">U tohoto testu se nám body za jednotlivé úlohy nepodařilo ze zadání přečíst, zapisuje se jen součet.</p>
    <?php endif ?>
    <button class="k-btn" type="submit">Uložit výsledek</button>
  </form>
</section>
