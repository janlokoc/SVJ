<?php $n = count($run['queue']); ?>
<section class="k-card">
  <p class="k-step"><?= e(KOMPAS_MODES[$run['mode']][0]) ?> · <?= e(KOMPAS_SUBJECTS[$q['s']]) ?> · <?= e($q['t']) ?> · <?= $run['pos'] + 1 ?> z <?= $n ?></p>
  <progress value="<?= (int) $run['pos'] ?>" max="<?= $n ?>">úloha <?= $run['pos'] + 1 ?> z <?= $n ?></progress>
  <h1 class="k-q"><?= e($q['q']) ?></h1>
  <form method="post" class="k-choices"><?= csrf_field() ?>
    <?php foreach ($order as $i): ?><button type="submit" name="a" value="<?= (int) $i ?>"><?= e($q['a'][$i]) ?></button><?php endforeach ?>
  </form>
  <?php if ($run['mode'] !== 'test'): ?>
    <?php if ($hint): ?><p class="k-hint" id="napoveda"><strong>Nápověda:</strong> <?= e($q['h']) ?></p>
    <?php else: ?><p><a class="k-btn k-btn-2" href="?napoveda=1#napoveda">Potřebuji nápovědu</a></p><?php endif ?>
  <?php else: ?><p class="k-muted">Mini test je bez nápovědy, výsledek uvidíš na konci.</p><?php endif ?>
</section>
