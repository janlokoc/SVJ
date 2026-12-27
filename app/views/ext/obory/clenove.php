<?php /* Ukázka oboru: seznam členů. $kind, $o, $members */ $total = array_sum(array_column($members, 'votes')); $ha = fn(float $v) => str_replace('.', ',', (string) round($v, 2)); ?>
<div class="wrap page">
  <header class="page-head"><h1>Seznam členů</h1>
    <p class="lead"><?= $kind === 'honebni' ? 'Hlasy web počítá z výměry: jeden za každý i započatý hektar (§ 22 odst. 3 zákona o myslivosti).' : 'Každý člen má jeden hlas (§ 252 odst. 1 občanského zákoníku).' ?></p></header>
  <table class="table">
    <thead><tr><th>Č.</th><th>Člen</th><th>Adresa</th><?php if ($kind === 'honebni'): ?><th>Výměra</th><th>Hlasy</th><th>Podíl hlasů</th><?php elseif ($kind === 'zahradky'): ?><th>Parcela</th><?php endif ?></tr></thead>
    <tbody><?php foreach ($members as $m): ?>
      <tr><td data-label="Č."><?= e($m['number']) ?></td><td data-label="Člen"><strong><?= e($m['name']) ?></strong></td><td data-label="Adresa"><?= e($m['address']) ?></td>
      <?php if ($kind === 'honebni'): ?><td data-label="Výměra"><?= $ha($m['area']) ?> ha</td><td data-label="Hlasy"><strong><?= $m['votes'] ?></strong></td><td data-label="Podíl hlasů"><?= percent_cz($m['votes'] / max(1, $total) * 100) ?></td>
      <?php elseif ($kind === 'zahradky'): ?><td data-label="Parcela">č. <?= e($m['number']) ?></td><?php endif ?></tr>
    <?php endforeach ?></tbody>
    <?php if ($kind === 'honebni'): ?><tfoot><tr><td></td><td data-label="Celkem"><strong>Celkem</strong></td><td></td><td data-label="Výměra"><?= $ha(array_sum(array_column($members, 'area'))) ?> ha</td><td data-label="Hlasy"><strong><?= $total ?></strong></td><td></td></tr></tfoot><?php endif ?>
  </table>
  <p class="hint obor-after"><?= $kind === 'honebni' ? 'Člen, který o to písemně požádá, dostane opis seznamu nejpozději do 7 dnů, za úhradu nákladů (§ 19 odst. 8 zákona o myslivosti).'
    : 'Kdo seznam uvidí, určí stanovy. Každý člen má na žádost dostat potvrzení s výpisem svých údajů (§ 236 občanského zákoníku).' ?></p>
</div>
