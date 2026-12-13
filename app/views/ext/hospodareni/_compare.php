<?php /* Porovnání zveřejněných let (návrh 37): $compare = hosp_compare(). */
$cm = fn($v) => $v === null ? '–' : hosp_money((float) $v);
$cp = fn($p) => $p === null ? '–' : ($p > 0 ? '+' : ($p < 0 ? '−' : '')) . abs($p) . ' %';
$cy = $compare['years'];
$cRow = function (array $row, bool $strong = false) use ($cy, $cm, $cp) { ?>
  <tr<?= $strong ? ' class="sum"' : '' ?>><td class="cmp-label"><?= e($row['label']) ?></td>
    <?php foreach ($cy as $yy): ?><td data-label="<?= (int) $yy ?>" class="num"><?= $cm($row['vals'][$yy]) ?></td><?php endforeach ?>
    <td data-label="Změna" class="num"><?= $cp($row['pct']) ?></td></tr>
<?php }; ?>
<section class="card hosp-compare" aria-labelledby="hosp-cmp-h">
  <h2 id="hosp-cmp-h">Porovnání let</h2>
  <div class="table-wrap"><table class="table"><thead><tr><th>Výdaje podle kategorií</th><?php foreach ($cy as $yy): ?><th class="num"><?= (int) $yy ?></th><?php endforeach ?><th class="num">Změna</th></tr></thead><tbody>
    <?php foreach ($compare['rows'] as $row) { $cRow($row); } ?>
    <?php $cRow($compare['expense'], true); $cRow($compare['income'], true); $cRow($compare['fund'], true); ?>
  </tbody></table></div>
  <p class="hint">Změna je rozdíl roku <?= (int) end($cy) ?> proti roku <?= (int) $cy[count($cy) - 2] ?>. Porovnávají se zprávy, které výbor zveřejnil.</p>
</section>
