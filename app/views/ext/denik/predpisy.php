<?php /** Předpisy záloh pro účetní deník. @var int $y @var array $months @var array $rows @var bool $readonly @var bool $split */
$kc = fn(int $h) => modf_money($h / 100, $h % 100 ? 2 : 0);
$in = fn(int $h) => $h ? number_format($h / 100, $h % 100 ? 2 : 0, ',', '') : '';
$sum = fn(string $k) => array_sum(array_column($rows, $k)); ?>
<div class="wrap page ucd">
  <header class="page-head"><h1>Předpisy záloh <?= $y ?></h1></header>
  <p class="lead">Kolik má dům každý měsíc od vlastníků dostat a na co. Deník z toho pozná, kdo co dluží.</p>
  <?php if ($months): ?>
  <section class="card"><h2>Zapsané měsíce</h2>
    <table class="table" data-no-tools><thead><tr><th>Měsíc</th><?php foreach (UCP_PARTS as [$l]): ?><th><?= $l ?></th><?php endforeach ?><th>Celkem</th><th></th></tr></thead><tbody>
    <?php foreach ($months as $m => $s): ?><tr><td data-label="Měsíc"><strong><?= (int) substr($m, 5) ?>/<?= $y ?></strong></td><?php foreach (UCP_PARTS as $k => [$l]): ?><td data-label="<?= $l ?>"><?= $kc($s[$k]) ?></td><?php endforeach ?>
      <td data-label="Celkem"><strong><?= $kc($s['sluzby'] + $s['opravy'] + $s['sprava']) ?></strong></td>
      <td class="t-actions"><?php if (!$readonly): ?><form method="post" class="inline-form" data-confirm="Smazat předpis za <?= (int) substr($m, 5) ?>/<?= $y ?>?"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>"><input type="hidden" name="mesic" value="<?= e($m) ?>"><button class="link-btn" name="do" value="smazat">Smazat</button></form><?php endif ?></td></tr><?php endforeach ?>
    </tbody></table></section>
  <?php endif ?>
  <?php if (!$readonly): ?>
  <form class="card form" method="get" action="<?= url('/admin/vydaje/denik/predpisy') ?>"><input type="hidden" name="rok" value="<?= $y ?>">
    <h2>1. Rozdělit měsíční platbu</h2>
    <p>Web vyjde z měsíčního předpisu na stránce <a href="<?= url('/admin/platby') ?>">Platby na jednotku</a>. Opravy rozdělí podle podílů, správu všem stejně a zbytek jsou služby.</p>
    <div class="form-row"><label>Na opravy za celý dům (Kč měsíčně) <input type="text" inputmode="decimal" name="opravy" value="<?= e((string) ($_GET['opravy'] ?? '')) ?>"></label>
      <label>Na správu za jednotku (Kč měsíčně) <input type="text" inputmode="decimal" name="sprava" value="<?= e((string) ($_GET['sprava'] ?? '')) ?>"></label></div>
    <button class="btn btn-ghost">Rozdělit</button></form>
  <form class="card form" method="post" action="<?= url('/admin/vydaje/denik/predpisy') ?>"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
    <h2>2. Zkontrolovat a zapsat</h2>
    <?php if ($split): ?><p class="flash flash-ok">Rozděleno, zatím neuloženo. Částky můžete upravit.</p><?php endif ?>
    <table class="table ucp-table" data-no-tools><thead><tr><th>Jednotka</th><?php foreach (UCP_PARTS as [$l]): ?><th><?= $l ?> (Kč)</th><?php endforeach ?><th>Předpis v Platbách</th></tr></thead><tbody>
    <?php foreach ($rows as $id => $r): ?><tr><td data-label="Jednotka"><strong><?= e($r['label']) ?></strong></td>
      <?php foreach (UCP_PARTS as $k => [$l]): ?><td data-label="<?= $l ?>"><input type="text" inputmode="decimal" name="u[<?= $id ?>][<?= $k ?>]" value="<?= $in($r[$k]) ?>" aria-label="<?= e($l . ', ' . $r['label']) ?>"></td><?php endforeach ?>
      <td data-label="Předpis v Platbách"><?= $kc($r['total']) ?><?= $r['total'] && $r['sluzby'] + $r['opravy'] + $r['sprava'] !== $r['total'] ? ' <strong class="st-problem">součet nesedí</strong>' : '' ?></td></tr><?php endforeach ?>
    </tbody><tfoot><tr><td data-label=""><strong>Celkem za dům</strong></td><?php foreach (UCP_PARTS as $k => [$l]): ?><td data-label="<?= $l ?>"><strong><?= $kc($sum($k)) ?></strong></td><?php endforeach ?><td data-label="Předpis v Platbách"><?= $kc($sum('total')) ?></td></tr></tfoot></table>
    <div class="form-row"><?php foreach (['od' => 'Od měsíce', 'do_mesice' => 'Do měsíce'] as $f => $l): ?><label><?= $l ?> <select name="<?= $f ?>"><?php for ($m = 1; $m <= 12; $m++): $v = sprintf('%d-%02d', $y, $m); ?><option value="<?= $v ?>"<?= $m === ($f === 'od' ? 1 : 12) ? ' selected' : '' ?>><?= $m ?>/<?= $y ?></option><?php endfor ?></select></label><?php endforeach ?></div>
    <p class="hint">Už zapsané měsíce v tomto rozmezí se přepíšou.</p>
    <input type="hidden" name="konec" value="1"><button class="btn">Zapsat předpis</button></form>
  <?php endif ?>
  <p><a href="<?= url('/admin/vydaje/denik?rok=' . $y) ?>">Zpět na účetní deník</a></p>
</div>
