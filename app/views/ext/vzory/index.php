<?php /* Web služby: seznam vzorů dokumentů zdarma (VZORY). */ ?>
<section class="wrap lp-section lp-page-head">
  <h1>Vzory dokumentů pro SVJ</h1>
  <p class="lead">Pozvánka, plná moc, prezenční listina, hlasovací lístek per rollam a zápis. Vyplníte je v prohlížeči bez registrace a vytisknete nebo uložíte jako PDF. Nic z toho, co napíšete, se k nám neodesílá.</p>
</section>
<section class="lpx-section">
  <div class="wrap">
    <ul class="area-links">
      <?php foreach (VZORY as $vs => $v): ?><li><a href="<?= url('/vzory/' . $vs) ?>"><?= icon('doc') ?><span><strong><?= e($v[0]) ?></strong><small><?= e($v[1]) ?></small></span></a></li><?php endforeach ?>
    </ul>
    <p class="muted">Vzory vycházejí z občanského zákoníku ve znění ověřeném k <?= cz_date(VZORY_VERIFIED) ?>. Lhůty a náležitosti, které zákon nechává na stanovách, si zkontrolujte ve stanovách svého společenství. Vzory nejsou právní rada.</p>
  </div>
</section>
