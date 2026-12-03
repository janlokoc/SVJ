<?php
/* Plakát / pozvánka „Zkoušíme nový web“ (A4 na výšku): $p (moda_poster()), $features (moda_trial_features()), $qr (SVG), $steps,
   $contact, volitelně $unitLabel (pozvánka do schránky) a $offline (věta pro sousedy bez internetu). */
$unitLabel ??= '';
?>
<article class="tposter<?= $unitLabel !== '' ? ' is-letter' : '' ?>">
  <header class="tp-head">
    <div class="tp-head-text">
      <p class="tp-house"><?= e($p['name']) ?><?= $p['address'] !== '' ? ' · ' . e($p['address']) : '' ?></p>
      <h1 class="tp-title">Zkoušíme nový web<br>našeho domu</h1>
      <p class="tp-sub"><?= $unitLabel !== '' ? 'Pro jednotku ' . e($unitLabel) . ' · ' : '' ?>pro obyvatele zdarma · funguje i v mobilu</p>
    </div>
    <span class="tp-head-icon"><?= icon('home') ?></span>
  </header>
  <p class="tp-lead">Výbor zkouší nový web domu. Zaregistrujte se, vyzkoušejte ho a řekněte nám, co se Vám líbí a co chybí.</p>
  <?php if ($features): ?>
  <ul class="tp-grid">
    <?php foreach ($features as [$ic, $t, $d]): ?><li><span class="tp-ic"><?= icon($ic) ?></span><span><strong><?= e($t) ?></strong><small><?= e($d) ?></small></span></li><?php endforeach ?>
  </ul>
  <?php endif ?>
  <section class="tp-join">
    <div class="tp-qr"><?= $qr ?><p><?= e($p['web']) ?></p></div>
    <div class="tp-steps">
      <h2>Jak začít</h2>
      <ol><?php foreach ($steps as $st): ?><li><?= e($st) ?></li><?php endforeach ?></ol>
    </div>
  </section>
  <?php if (!empty($offline)): ?><p class="tp-offline"><?= e($offline) ?></p><?php endif ?>
  <footer class="tp-foot">
    <span class="tp-ask"><?= icon('chat') ?><span>Názory a dotazy<?= $contact !== '' ? ': <strong>' . e($contact) . '</strong>' : ' posílejte výboru' ?></span></span>
    <span>Výbor <?= e($p['title']) ?> · <?= cz_date(date('Y-m-d')) ?></span>
  </footer>
</article>
