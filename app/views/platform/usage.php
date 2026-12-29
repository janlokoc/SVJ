<div class="wrap page">
  <?php $statsLead = 'Které funkce společenství opravdu používají. Komu funkce chybí, tomu se hodí napsat nebo zavolat – a funkce, kterou nepoužívá skoro nikdo, je námět na lepší návod nebo úpravu obrazovky.'; $statsDays = null; $statsPath = '/vyuziti'; require __DIR__ . '/_stats_head.php'; ?>
  <?php if (!$rows): ?><p class="empty">Zatím tu není žádné aktivní společenství.</p><?php else: $n = count($rows); ?>
  <ul class="stats-kpi">
    <li><strong><?= $n ?></strong> aktivních webů domů</li>
    <li><strong><?= str_replace('.', ',', (string) round(array_sum(array_map(fn($r) => array_sum($r['use']), $rows)) / $n, 1)) ?></strong> funkcí v průměru z <?= count(USAGE_FEATURES) ?></li>
  </ul>
  <h2>Souhrn</h2>
  <div class="usage-sum">
    <?php foreach (USAGE_FEATURES as $k => [$label]): $c = count(array_filter($rows, fn($r) => $r['use'][$k])); ?>
      <div class="usage-bar"><span><?= e($label) ?></span><progress max="<?= $n ?>" value="<?= $c ?>"><?= $c ?></progress><strong><?= $c ?> z <?= $n ?></strong></div>
    <?php endforeach ?>
  </div>
  <?php usort($rows, fn($a, $b) => array_sum($a['use']) <=> array_sum($b['use'])); $list = stranka($rows, (int) ($_GET['strana'] ?? 1)); ?>
  <h2 id="domy">Po domech</h2>
  <div class="table-scroll"><table class="table usage-table"<?= $list['pages'] > 1 ? ' data-no-tools' : '' ?>><thead><tr><th>Dům</th><th>Edice</th><th>Využito</th><th class="usage-mobile"></th>
    <?php foreach (USAGE_FEATURES as $k => [$label]): ?><th title="<?= e($label) ?>"><span class="usage-th"><?= e($label) ?></span></th><?php endforeach ?></tr></thead><tbody>
    <?php foreach ($list['rows'] as $r): ?><tr>
      <td data-label="Dům"><a href="<?= url('/svj/' . $r['t']['slug']) ?>"><?= e($r['t']['name']) ?></a></td>
      <td data-label="Edice"><?= e(EDITIONS[$r['edition']] ?? $r['edition']) ?></td>
      <td data-label="Využito"><strong><?= array_sum($r['use']) ?></strong>/<?= count(USAGE_FEATURES) ?></td>
      <?php $usedL = $unusedL = []; foreach (USAGE_FEATURES as $k => [$label]) { if ($r['use'][$k]) { $usedL[] = $label; } else { $unusedL[] = $label; } } ?>
      <td class="usage-mobile"><?php if ($usedL): ?><p><span class="muted">Používá:</span> <?= e(implode(', ', $usedL)) ?></p><?php endif ?><?php if ($unusedL): ?><p><span class="muted">Nepoužívá:</span> <?= e(implode(', ', $unusedL)) ?></p><?php endif ?></td>
      <?php foreach (USAGE_FEATURES as $k => [$label]): ?><td class="usage-cell"><?= $r['use'][$k] ? '<span class="usage-yes" title="' . e($label) . ': ano">✓</span>' : '<span class="muted" title="' . e($label) . ': ne">·</span>' ?></td><?php endforeach ?>
    </tr><?php endforeach ?>
  </tbody></table></div>
  <?= strankovani($list, '/vyuziti', [], '#domy') ?>
  <p class="hint">Seřazeno od společenství, která používají nejméně funkcí. Ukázkový web se nepočítá. Údaje se obnovují jednou denně.</p>
  <?php endif ?>
</div>
