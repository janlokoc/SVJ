<?php /* Konzole → Provoz → Sken zranitelností. $runs, $findings, $problem z app/ext/sken_lib.php */
$when = fn(array $r) => cz_datetime(date('Y-m-d H:i:s', (int) $r['at']));
$result = fn(array $r) => $r['count'] > 0 ? 'Nálezy: ' . $r['count'] : ($r['ok'] ? 'Bez nálezu' : 'Neproběhl celý'); ?>
<div class="wrap page">
  <header class="page-head"><h1>Sken zranitelností</h1></header>
  <p class="lead">Každou noc se automaticky zkontroluje, co je v produkci: program, knihovny a nastavení webu zvenku.</p>
  <?php if (!$runs): ?><p class="empty">Sken zatím neproběhl. První výsledek přijde v noci po nasazení do produkce.</p><?php else: ?>
  <?php if ($problem): ?><div class="callout"><strong><?= e($problem[0]) ?>.</strong> <?= e($problem[1]) ?></div><?php endif ?>
  <h2>Poslední sken: <?= $when($runs[0]) ?></h2>
  <table class="table"><thead><tr><th>Co se kontroluje</th><th>Zkontrolováno</th><th>Výsledek</th></tr></thead><tbody>
    <?php foreach (SKEN_PARTS as $k => $label): $p = $runs[0]['parts'][$k]; ?><tr><td data-label="Co se kontroluje"><?= e($label) ?></td><td data-label="Zkontrolováno"><?= (int) $p['checked'] ?></td><td data-label="Výsledek"><?= e($result($p)) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <?php if ($findings): ?>
  <h2>Nálezy</h2>
  <p class="hint">Podrobnosti jsou jen tady, na veřejných stránkách ani na GitHubu nejsou.</p>
  <table class="table"><thead><tr><th>Nález</th><th>Kde</th><th>Popis od nástroje</th></tr></thead><tbody>
    <?php foreach ($findings as $f): ?><tr><td data-label="Nález"><strong><?= e($f['title']) ?></strong><br><small class="muted"><?= e(SKEN_PARTS[$f['part']]) ?></small></td><td data-label="Kde"><?= e($f['where']) ?></td><td data-label="Popis od nástroje"><?= e($f['detail']) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <?php endif ?>
  <?php if (count($runs) > 1): ?>
  <h2>Předchozí běhy</h2>
  <table class="table"><thead><tr><th>Kdy</th><th>Výsledek</th></tr></thead><tbody>
    <?php foreach (array_slice($runs, 1, 30) as $r): ?><tr><td data-label="Kdy"><?= $when($r) ?></td><td data-label="Výsledek"><?= e($result($r)) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <?php endif ?>
  <?php endif ?>
</div>
