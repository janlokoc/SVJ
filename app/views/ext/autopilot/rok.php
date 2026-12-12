<?php /* Rok výboru na časové ose. $t = rok_timeline(), $thisYear. */
$y = (int) $t['year']; $c = $t['counts']; ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/autopilot') ?>">← Co je potřeba</a></p>
  <header class="page-head"><h1>Rok výboru <?= $y ?></h1>
    <p class="lead">Povinnosti, revize, shromáždění a úkoly s termínem na jedné ose. Co je „Nehlídá se“, web nepřipomene, dokud to nezaložíte jako úkol z ročního kalendáře.</p></header>

  <nav class="rok-years" aria-label="Rok">
    <a class="btn btn-ghost btn-sm" href="<?= url('/admin/autopilot/rok?rok=' . ($y - 1)) ?>">← <?= $y - 1 ?></a>
    <?php if ($y !== $thisYear): ?><a class="btn btn-ghost btn-sm" href="<?= url('/admin/autopilot/rok') ?>">Letošek</a><?php endif ?>
    <a class="btn btn-ghost btn-sm" href="<?= url('/admin/autopilot/rok?rok=' . ($y + 1)) ?>"><?= $y + 1 ?> →</a>
  </nav>

  <ul class="rok-legend">
    <?php foreach (ROK_STATES as $s => [$label, $light]): if ($s === 'past') { continue; } ?>
    <li><span class="light light-<?= $light ?>" aria-hidden="true"></span> <?= e($label) ?> <strong><?= (int) $c[$s] + ($s === 'done' ? (int) $c['past'] : 0) ?></strong></li>
    <?php endforeach ?>
  </ul>

  <ol class="rok-axis" aria-label="Měsíce roku <?= $y ?>">
    <?php foreach ($t['months'] as $n => $m): $w = $m['worst']; ?>
    <li class="<?= $m['current'] ? 'is-now' : '' ?>"><a href="#m<?= (int) $n ?>">
      <span class="light light-<?= $w === '' ? 'skip' : ROK_STATES[$w][1] ?>" aria-hidden="true"></span>
      <span class="rok-axis-m"><?= e(ROK_MONTHS_SHORT[$n - 1]) ?></span>
      <span class="rok-axis-n"><?= count($m['items']) ?></span>
      <span class="sr-only"><?= e($m['label']) ?>: <?= $w === '' ? 'nic' : e(ROK_STATES[$w][0]) ?></span></a></li>
    <?php endforeach ?>
  </ol>

  <div class="rok-months">
    <?php foreach ($t['months'] as $n => $m): ?>
    <section class="card rok-month<?= $m['current'] ? ' is-now' : '' ?>" id="m<?= (int) $n ?>">
      <h2><?= e(mb_convert_case($m['label'], MB_CASE_TITLE)) ?><?= $m['current'] ? ' <span class="tag">teď</span>' : '' ?></h2>
      <?php if (!$m['items']): ?><p class="muted">Nic s termínem.</p><?php else: ?>
      <ul class="rok-items">
        <?php foreach ($m['items'] as $it): [$label, $light] = ROK_STATES[$it['state']]; ?>
        <li><span class="light light-<?= $light ?>" aria-hidden="true"></span>
          <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a>
            <small class="muted"><?= cz_date($it['due']) ?> · <?= e($it['kind']) ?> · <?= e($label) ?></small></div></li>
        <?php endforeach ?>
      </ul>
      <?php endif ?>
    </section>
    <?php endforeach ?>
  </div>
</div>
