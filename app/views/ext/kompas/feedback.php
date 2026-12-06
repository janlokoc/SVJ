<?php $q = $a['q']; $ok = (bool) $a['ok']; $last = $run['finished_at'] !== null; ?>
<section class="k-card">
  <p class="k-step"><?= e(KOMPAS_MODES[$run['mode']][0]) ?> · <?= e(KOMPAS_SUBJECTS[$q['s']]) ?> · <?= e($q['t']) ?></p>
  <h1 class="k-q"><?= e($q['q']) ?></h1>
  <?php if (!empty($q['f'])): ?><div class="kx-figure"><?= $q['f'] ?></div><?php endif ?>
  <p class="k-result <?= $ok ? 'k-good' : 'k-bad' ?>"><?= $ok ? '✓ Správně!' : '✗ Tentokrát ne.' ?></p>
  <?php if (!$ok): ?><p>Tvoje odpověď: <?= e(kompas_given_text($q, $a)) ?><br><strong>Správná odpověď: <?= e(kompas_right_text($q)) ?></strong></p><?php endif ?>
  <p class="k-expl"><?= e($q['e']) ?></p>
  <?php if (!$ok): ?>
  <form method="post" action="/kompas/duvod" class="k-reason"><?= csrf_field() ?>
    <input type="hidden" name="odpoved" value="<?= (int) $a['id'] ?>"><input type="hidden" name="kolo" value="<?= (int) $run['id'] ?>">
    <label>Co tě zmátlo? <select name="duvod" required><option value="">Vyber důvod</option><?php foreach (KOMPAS_REASONS as $rk => $rv): ?><option value="<?= e($rk) ?>"<?= $a['reason'] === $rk ? ' selected' : '' ?>><?= e($rv) ?></option><?php endforeach ?></select></label>
    <button class="k-btn" type="submit"><?= $last ? 'Uložit a ukázat výsledek' : 'Uložit a pokračovat' ?></button>
  </form>
  <p><a href="/kompas/kolo/<?= (int) $run['id'] ?>"><?= $last ? 'Ukázat výsledek bez důvodu' : 'Pokračovat bez důvodu' ?></a></p>
  <?php else: ?><p><a class="k-btn" href="/kompas/kolo/<?= (int) $run['id'] ?>"><?= $last ? 'Ukázat výsledek' : 'Další úloha' ?></a></p><?php endif ?>
</section>
