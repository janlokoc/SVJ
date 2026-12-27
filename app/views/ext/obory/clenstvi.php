<?php /* Ukázka oboru: co má člen o sobě. $kind, $members (jen jeho záznamy), $total */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Moje členství</h1><p class="lead">Údaje, které o Vás má seznam členů.</p></header>
  <?php if (!$members): ?><p class="empty">K Vašemu účtu není v seznamu členů žádný záznam.</p><?php endif ?>
  <?php foreach ($members as $m): ?>
  <section class="card"><h2 class="h3"><?= e($m['name']) ?></h2>
    <dl class="pay-data">
      <dt>Číslo v seznamu</dt><dd><?= e($m['number']) ?></dd><dt>Adresa</dt><dd><?= e($m['address']) ?></dd>
      <?php if ($kind === 'honebni'): ?><dt>Honební pozemky</dt><dd><?= str_replace('.', ',', (string) $m['area']) ?> ha</dd><dt>Hlasy</dt><dd><strong><?= $m['votes'] ?></strong> z <?= $total ?></dd>
      <?php else: ?><?php if ($kind === 'zahradky'): ?><dt>Parcela</dt><dd>č. <?= e($m['number']) ?>, <?= (int) $m['area'] ?> m²</dd><?php endif ?><dt>Hlasy</dt><dd><strong>1</strong></dd><?php endif ?>
    </dl></section>
  <?php endforeach ?>
  <p class="hint obor-after"><?= $kind === 'honebni' ? 'Nesedí výměra? Napište honebnímu starostovi, hlasy se podle ní počítají.' : 'Nesedí něco? Napište výboru.' ?></p>
</div>
