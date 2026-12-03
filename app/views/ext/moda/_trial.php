<?php
/* Plakát / pozvánka na web domu (A4 na výšku): $p (moda_poster()), $features (moda_trial_features()), $qr (SVG), $steps,
   $feedback (moda_feedback()), $trial (varianta „Zkoušíme nový web“), volitelně $unitLabel a $unitOwner (pozvánka do schránky)
   a $offline (věta pro sousedy bez internetu). */
$unitLabel ??= '';
$unitOwner ??= '';
$feedback ??= moda_feedback();
$features ??= [];
$trial = !empty($trial);
?>
<article class="tposter<?= $unitLabel !== '' ? ' is-letter' : '' ?>">
  <header class="tp-head">
    <div class="tp-head-text">
      <p class="tp-house"><?= e($p['name']) ?><?= $p['address'] !== '' ? ' · ' . e($p['address']) : '' ?></p>
      <h1 class="tp-title"><?= $trial ? 'Zkoušíme nový web<br>našeho domu' : 'Náš dům má<br>nový web' ?></h1>
      <p class="tp-sub"><?= $unitLabel !== '' ? ($trial ? 'Pro jednotku ' : 'Jednotka ') . e($unitLabel) . ($unitOwner !== '' ? ' (' . e($unitOwner) . ')' : '') . ' · ' : '' ?>pro obyvatele zdarma · funguje i v mobilu</p>
    </div>
    <span class="tp-head-icon"><?= icon('home') ?></span>
  </header>
  <p class="tp-lead"><?= $trial ? 'Výbor zkouší nový web domu. Zaregistrujte se, vyzkoušejte ho a řekněte nám, co se Vám líbí a co chybí.'
    : 'Oznámení výboru, dokumenty, hlášení závad, hlasování a termíny – na jednom místě, i v mobilu.' ?></p>
  <?php if ($features): ?>
  <ul class="tp-grid">
    <?php foreach ($features as [$ic, $t, $d]): ?><li><span class="tp-ic"><?= icon($ic) ?></span><span><strong><?= e($t) ?></strong><small><?= e($d) ?></small></span></li><?php endforeach ?>
  </ul>
  <?php endif ?>
  <section class="tp-join">
    <div class="tp-qr"><?= $qr ?><p><?= e($p['web']) ?></p></div>
    <div class="tp-steps">
      <h2><?= $trial ? 'Jak začít' : (!empty($p['join']) || $unitLabel !== '' ? 'Jak se zaregistrovat' : 'Jak získat účet') ?></h2>
      <ol><?php foreach (array_values($steps) as $i => $st): ?><li><span class="tp-n" aria-hidden="true"><?= $i + 1 ?></span><?= e($st) ?></li><?php endforeach ?></ol>
    </div>
  </section>
  <?php if (!empty($offline)): ?><p class="tp-offline"><?= e($offline) ?></p><?php endif ?>
  <footer class="tp-foot">
    <span class="tp-ask"><?= icon('chat') ?><span><?= $trial ? 'Názory a dotazy' : 'Dotazy' ?> posílejte <?= e($feedback['to']) ?><?= $feedback['contact'] !== '' ? ': <strong>' . e($feedback['contact']) . '</strong>' : '' ?></span></span>
    <span><?= e($feedback['signed']) ?> <?= e($p['title']) ?> · <?= cz_date(date('Y-m-d')) ?></span>
  </footer>
</article>
