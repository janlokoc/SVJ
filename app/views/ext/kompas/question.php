<?php $n = count($run['queue']); ?>
<section class="k-card">
  <p class="k-step"><?= e(KOMPAS_MODES[$run['mode']][0]) ?> · <?= e(KOMPAS_SUBJECTS[$q['s']]) ?> · <?= e($q['t']) ?> · <?= $run['pos'] + 1 ?> z <?= $n ?></p>
  <progress value="<?= (int) $run['pos'] ?>" max="<?= $n ?>">úloha <?= $run['pos'] + 1 ?> z <?= $n ?></progress>
  <h1 class="k-q"><?= e($q['q']) ?></h1>
  <?php if (!empty($q['f'])): ?><div class="kx-figure"><?= $q['f'] /* SVG z banky úloh, hlídá KompasUlohyTest */ ?></div><?php endif ?>
  <?php if (kompas_is_open($q)): $frac = (bool) array_filter($q['o']['accept'], fn($x) => str_contains((string) $x, '/')); ?>
  <form method="post" class="k-open"><?= csrf_field() ?>
    <label for="k-odpoved">Tvoje odpověď</label>
    <span class="k-open-row"><input id="k-odpoved" name="a" required maxlength="60" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus<?= $frac ? '' : ' inputmode="decimal"' ?>><?php if (($q['o']['unit'] ?? '') !== ''): ?> <span class="k-unit"><?= e($q['o']['unit']) ?></span><?php endif ?></span>
    <span class="k-muted"><?= $frac ? 'Zlomek napiš v základním tvaru s lomítkem, např. 3/4.' : 'Desetinná čárka i tečka platí stejně.' ?></span>
    <button class="k-btn" type="submit">Odeslat odpověď</button>
  </form>
  <?php else: ?>
  <form method="post" class="k-choices"><?= csrf_field() ?>
    <?php foreach ($order as $i): ?><button type="submit" name="a" value="<?= (int) $i ?>"><?= e($q['a'][$i]) ?></button><?php endforeach ?>
  </form>
  <?php endif ?>
  <?php if ($run['mode'] !== 'test'): ?>
    <?php if ($hint): ?><p class="k-hint" id="napoveda"><strong>Nápověda:</strong> <?= e($q['h']) ?></p>
    <?php else: ?><p><a class="k-btn k-btn-2" href="?napoveda=1#napoveda">Potřebuji nápovědu</a></p><?php endif ?>
  <?php else: ?><p class="k-muted">Mini test je bez nápovědy, výsledek uvidíš na konci.</p><?php endif ?>
</section>
