<?php /* Rok výboru na časové ose. $t = rok_timeline(), $thisYear. */
$y = (int) $t['year']; $c = $t['counts']; ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/autopilot') ?>">← Co je potřeba</a></p>
  <header class="page-head"><h1>Rok výboru <?= $y ?></h1>
    <p class="lead">Povinnosti, revize, shromáždění a úkoly s termínem na jedné ose. Co je „Nehlídá se“, web nepřipomene, dokud to nezaložíte jako úkol z ročního kalendáře. <?= function_exists('help_link') ? help_link('kokpit-vyboru', 'Jak osu číst?') : '' ?></p></header>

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

  <?php $ax = rok_axis($t); $A = ROK_AXIS; $fill = ['late' => 'must', 'plan' => 'wait', 'done' => 'done', 'past' => 'done', 'todo' => 'skip']; ?>
  <div class="card rok-osa-wrap">
    <svg class="rok-osa" viewBox="0 0 <?= (int) $A['w'] ?> <?= (int) $ax['h'] ?>" role="img" aria-label="Časová osa roku <?= $y ?>: <?= count($ax['dots']) ?> položek s termínem">
      <line class="rok-osa-line" x1="<?= (int) $A['x0'] ?>" y1="<?= (int) $ax['y'] ?>" x2="<?= (int) ($A['x0'] + $A['len']) ?>" y2="<?= (int) $ax['y'] ?>"/>
      <?php foreach ($ax['months'] as $am): $cur = $t['months'][$am['n']]['current']; ?>
      <line class="rok-osa-tick" x1="<?= e((string) $am['x']) ?>" y1="<?= (int) $ax['y'] - 6 ?>" x2="<?= e((string) $am['x']) ?>" y2="<?= (int) $ax['y'] + 6 ?>"/>
      <a href="#m<?= (int) $am['n'] ?>"><text class="rok-osa-m<?= $cur ? ' is-now' : '' ?>" x="<?= e((string) $am['xm']) ?>" y="<?= (int) $ax['y'] + 26 ?>" text-anchor="middle"><?= e(ROK_MONTHS_SHORT[$am['n'] - 1]) ?></text></a>
      <?php endforeach ?>
      <line class="rok-osa-tick" x1="<?= (int) ($A['x0'] + $A['len']) ?>" y1="<?= (int) $ax['y'] - 6 ?>" x2="<?= (int) ($A['x0'] + $A['len']) ?>" y2="<?= (int) $ax['y'] + 6 ?>"/>
      <?php if ($ax['today'] !== null): ?>
      <line class="rok-osa-today" x1="<?= e((string) $ax['today']) ?>" y1="18" x2="<?= e((string) $ax['today']) ?>" y2="<?= (int) $ax['y'] + 6 ?>"/>
      <text class="rok-osa-today-t" x="<?= e((string) $ax['today']) ?>" y="12" text-anchor="<?= $ax['today'] > $A['w'] - 50 ? 'end' : 'middle' ?>">dnes</text>
      <?php endif ?>
      <?php foreach ($ax['dots'] as $d): ?>
      <a href="#i<?= (int) $d['n'] ?>"><circle class="rok-dot rok-dot-<?= $fill[$d['state']] ?>" cx="<?= e((string) $d['x']) ?>" cy="<?= e((string) $d['y']) ?>" r="<?= e((string) $A['r']) ?>"><title><?= e($d['label']) ?></title></circle></a>
      <?php endforeach ?>
    </svg>
  </div>

  <div class="rok-months">
    <?php foreach ($t['months'] as $n => $m): ?>
    <section class="rok-month<?= $m['current'] ? ' is-now' : '' ?><?= $m['items'] ? '' : ' is-empty' ?>" id="m<?= (int) $n ?>">
      <h2><?= e(mb_convert_case($m['label'], MB_CASE_TITLE)) ?><?= $m['current'] ? ' <span class="tag">teď</span>' : '' ?><?= $m['items'] ? '' : ' <small class="muted">nic s termínem</small>' ?></h2>
      <?php if ($m['items']): ?>
      <ul class="rok-items">
        <?php foreach ($m['items'] as $it): [$label, $light] = ROK_STATES[$it['state']]; ?>
        <li id="i<?= (int) $it['n'] ?>"><span class="light light-<?= $light ?>" aria-hidden="true"></span>
          <div><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a>
            <small class="muted"><?= cz_date($it['due']) ?> · <?= e($it['kind']) ?> · <?= e($label) ?></small></div></li>
        <?php endforeach ?>
      </ul>
      <?php endif ?>
    </section>
    <?php endforeach ?>
  </div>
</div>
