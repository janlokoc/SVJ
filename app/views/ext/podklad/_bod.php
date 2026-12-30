<?php /* Jeden bod podkladu: popis, zápisy a předpis. $it (app/ucetni_podklad_data.php), $n = pořadí. */ ?>
<h3><?= $n ?>. <?= e($it['title']) ?><?php if (!empty($it['disputed'])): ?> <span class="udot-sporne">Zdroje se liší</span><?php endif ?></h3>
<?php foreach ((array) $it['text'] as $par): ?><p><?= e($par) ?></p><?php endforeach ?>
<?php if (!empty($it['entries'])): ?>
<table class="table udot-zapisy" data-no-tools><thead><tr><th>Příklad</th><th>Má dáti</th><th>Dal</th><th>Kč</th></tr></thead><tbody>
  <?php foreach ($it['entries'] as [$what, $md, $d, $kc]): ?><tr><td data-label="Příklad"><?= e($what) ?></td><td data-label="Má dáti"><strong><?= e($md) ?></strong></td><td data-label="Dal"><strong><?= e($d) ?></strong></td><td data-label="Kč"><?= udot_money($kc) ?></td></tr><?php endforeach ?>
</tbody></table>
<?php endif ?>
<?php if (!empty($it['table'])): ?>
<table class="table udot-zapisy" data-no-tools><thead><tr><?php foreach ($it['table'][0] as $h): ?><th><?= e($h) ?></th><?php endforeach ?></tr></thead><tbody>
  <?php foreach (array_slice($it['table'], 1) as $row): ?><tr><?php foreach ($row as $i => $cell): ?><td data-label="<?= e($it['table'][0][$i]) ?>"><?= e(is_string($cell) ? $cell : udot_money($cell)) ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table>
<?php endif ?>
<?php if (!empty($it['disputed'])): ?><p><strong>Jiná možnost:</strong> <?= e($it['disputed']) ?></p><?php endif ?>
<?php if (!empty($it['law'])): ?><p class="hint"><?= e($it['law']) ?></p><?php endif ?>
