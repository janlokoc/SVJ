<?php /* Web služby: Jak začít. $steps, $open, $demo */
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'HowTo', 'name' => 'Jak založit web pro SVJ',
    'step' => array_map(fn($s, $i) => ['@type' => 'HowToStep', 'position' => $i + 1, 'name' => $s[0], 'text' => $s[1]], $steps, array_keys($steps))];
?>
<section class="wrap lp-section lp-page-head">
  <h1>Jak začít</h1>
  <p class="lead">Pět kroků od prvního kliknutí po web, který za výbor hlídá lhůty. Základ je zdarma a placené edice si můžete 60 dní vyzkoušet bez platby.</p>
</section>
<section class="lpx-section">
  <div class="wrap narrow">
    <ol class="start-steps">
      <?php foreach ($steps as [$h, $t]): ?><li><h2 class="h3"><?= e($h) ?></h2><p><?= e($t) ?></p></li><?php endforeach ?>
    </ol>
    <div class="actions lp-final">
      <?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?>
      <?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Nejdřív si prohlédnout ukázku</a><?php endif ?>
    </div>
    <p class="muted">Spravuje Váš dům správcovská firma? <a href="<?= url('/pro-spravce') ?>">Pro správcovské firmy</a> je partnerský portál se všemi domy na jednom místě.</p>
  </div>
</section>
