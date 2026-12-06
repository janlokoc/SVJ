<?php $n = count($run['queue']); $done = count($answers); $wrong = array_values(array_filter($answers, fn($a) => !$a['ok']));
$bySubject = []; foreach ($answers as $a) { $s = $a['q']['s']; $bySubject[$s] ??= [0, 0]; $bySubject[$s][0] += (int) $a['ok']; $bySubject[$s][1]++; } ?>
<section class="k-card">
  <h1>Hotovo!</h1>
  <p class="k-score"><strong><?= (int) $run['score'] ?></strong> z <?= $n ?> správně<?= $n ? ' · ' . (int) round($run['score'] * 100 / $n) . ' %' : '' ?></p>
  <?php if (count($bySubject) > 1): ?><p><?= e(implode(' · ', array_map(fn($s) => KOMPAS_SUBJECTS[$s] . ' ' . $bySubject[$s][0] . ' z ' . $bySubject[$s][1], array_keys($bySubject)))) ?></p><?php endif ?>
  <p class="k-muted">Výsledek tréninku není počet bodů z přijímaček.</p>
  <p><a class="k-btn" href="/kompas">Zpět na trénink</a> <a class="k-btn k-btn-2" href="/kompas/prehled">Přehled a trend</a></p>
</section>
<?php if ($wrong): ?>
<section class="k-card">
  <h2>Co se nepovedlo</h2>
  <?php foreach ($wrong as $a): $q = $a['q']; ?>
  <div class="k-review">
    <p class="k-step"><?= e(KOMPAS_SUBJECTS[$q['s']]) ?> · <?= e($q['t']) ?></p>
    <p><strong><?= e($q['q']) ?></strong></p>
    <p>Tvoje odpověď: <?= e($q['a'][(int) $a['choice']] ?? '') ?> · správně: <strong><?= e($q['a'][$q['c']]) ?></strong></p>
    <p class="k-expl"><?= e($q['e']) ?></p>
  </div>
  <?php endforeach ?>
  <p class="k-muted">Tyhle úlohy najdeš v tréninku Oprava chyb.</p>
</section>
<?php endif ?>
