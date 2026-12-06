<?php $k = $GLOBALS['KOMPAS']; $child = $k['child']; ?>
<?php if (count($k['children']) > 1): ?>
<form method="post" action="/kompas/profil" class="k-switch"><?= csrf_field() ?>
  <span>Kdo trénuje:</span>
  <?php foreach ($k['children'] as $c): ?><button class="k-chip" type="submit" name="id" value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $child['id'] ? ' aria-pressed="true"' : '' ?>><?= e($c['name']) ?></button><?php endforeach ?>
</form>
<?php endif ?>
<section class="k-card">
  <h1>Co dnes zvládneme?</h1>
  <p>Stačí 10–15 minut. Přečti zadání, najdi, na co se ptají, vypočítej a zkontroluj.</p>
  <?php if ((int) $stats['n'] === 0 && !$trend): ?>
  <p class="k-tip"><strong>Začínáme.</strong> Vyber si níže rozcvičku – osm krátkých úloh z matematiky a češtiny. Po prvním kole tu uvidíš svou úspěšnost a co procvičit. Až si budeš věřit, zkus <a href="/kompas/testy">celý test naostro</a>.</p>
  <?php else: ?>
  <div class="k-tiles">
    <div class="k-tile"><span>Vyřešené úlohy</span><strong><?= (int) $stats['n'] ?></strong></div>
    <div class="k-tile"><span>Úspěšnost za 7 dní</span><strong><?= $stats['last7']['pct'] === null ? '–' : (int) $stats['last7']['pct'] . ' %' ?></strong><small><?= (int) $stats['last7']['n'] ?> úloh</small></div>
    <div class="k-tile"><span>Dní v řadě</span><strong><?= (int) $stats['streak'] ?></strong></div>
    <div class="k-tile"><span>Poslední celý test</span><strong><?= $trend ? (int) $trend['last'] . ' b.' : '–' ?></strong><small>cíl <?= (int) $child['target'] ?> b.</small></div>
  </div>
  <?php endif ?>
  <?php if ($stats['weak']): ?><p class="k-tip"><strong>Co procvičit:</strong> <?= e(implode(', ', array_map(fn($t) => $t['topic'] . ' (' . ($t['subject'] === 'M' ? 'M' : 'ČJ') . ', ' . $t['pct'] . ' %)', $stats['weak']))) ?>.</p><?php endif ?>
</section>
<section class="k-card">
  <h2>Test naostro</h2>
  <p>Celý test jako u zkoušky – stejné úlohy, čas i bodování. Ukáže skutečné body z 50.</p>
  <p><a class="k-btn" href="/kompas/testy">Vybrat test</a></p>
</section>
<section class="k-modes">
  <?php foreach (KOMPAS_MODES as $key => [$name, $desc]): ?>
  <form method="post" action="/kompas/start" class="k-mode"><?= csrf_field() ?><input type="hidden" name="rezim" value="<?= e($key) ?>">
    <h2><?= e($name) ?></h2>
    <p><?= e($desc) ?><?= $key === 'chyby' ? ' Čeká jich ' . (int) $wrong . '.' : '' ?></p>
    <button class="k-btn<?= $key === 'rozcvicka' ? '' : ' k-btn-2' ?>" type="submit"<?= $key === 'chyby' && !$wrong ? ' disabled' : '' ?>>Začít</button>
  </form>
  <?php endforeach ?>
</section>
