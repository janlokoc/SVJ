<?php /* Tiskové sestavy: všechno, co web umí vytisknout. $groups = moda_print_catalog() */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Tiskové sestavy</h1>
    <p class="lead">Všechno, co web umí připravit k tisku – pro nástěnku, schránky, shromáždění i agendu výboru. Každá sestava se otevře jako náhled s tlačítkem Vytisknout (nebo uložit jako PDF).</p></header>
  <?php foreach ($groups as $label => $items): ?>
  <section class="card print-hub">
    <h2><?= e($label) ?></h2>
    <ul class="print-hub-list">
      <?php foreach ($items as [$name, $href, $desc, $locked]): ?><li><a href="<?= url($href) ?>"><strong><?= e($name) ?></strong></a><?= $locked !== '' ? ' <span class="plan-tag">vyšší edice</span>' : '' ?><br><span class="muted"><?= e($desc) ?></span></li><?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>
</div>
