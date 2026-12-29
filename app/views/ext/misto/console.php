<?php $num = fn(int|float $n) => number_format((float) $n, 0, ',', "\u{a0}"); ?>
<div class="wrap page">
  <header class="page-head row"><h1>Místo na hostingu</h1><span class="actions"><form method="post" action="<?= url('/misto') ?>"><?= csrf_field() ?><button class="btn btn-ghost" type="submit"><?= $m ? 'Změřit znovu' : 'Změřit teď' ?></button></form></span></header>
  <p class="lead">Hosting omezuje velikost i počet souborů. Web je jednou denně sečte a od <?= MISTO_WARN ?> % Vás upozorní na Přehledu.</p>
  <?php if (!$m): ?><p class="empty">Zatím neměřeno. První měření proběhne samo do rána, nebo klikněte na Změřit teď.</p><?php else: ?>
  <div class="usage-sum misto-sum">
    <div class="usage-bar"><span>Velikost</span><progress max="100" value="<?= min(100, $m['disk_pct']) ?>"><?= $m['disk_pct'] ?> %</progress><strong><?= misto_size($m['bytes']) ?> z <?= $m['limits']['disk_gb'] ?> GB (<?= $m['disk_pct'] ?> %)</strong></div>
    <div class="usage-bar"><span>Počet souborů</span><progress max="100" value="<?= min(100, $m['files_pct']) ?>"><?= $m['files_pct'] ?> %</progress><strong><?= $num($m['files']) ?> z <?= $num($m['limits']['files']) ?> (<?= $m['files_pct'] ?> %)</strong></div>
  </div>
  <?php if ($m['fits'] !== null): ?><p>Při dnešním průměru <?= misto_size($m['house_mb'] * 1048576) ?> a <?= $num($m['house_files']) ?> souborů na dům se vejde ještě asi <strong><?= $num($m['fits']) ?> domů</strong>. Je to horní odhad: dokumentů v domech časem přibývá.</p><?php endif ?>
  <h2>Co místo zabírá</h2>
  <table class="table"><thead><tr><th>Druh</th><th>Velikost</th><th>Souborů a složek</th></tr></thead><tbody>
    <?php foreach (MISTO_KINDS as $k => $label): if (isset($m['kinds'][$k])): ?><tr><td data-label="Druh"><?= e($label) ?></td><td data-label="Velikost"><?= misto_size($m['kinds'][$k][0]) ?></td><td data-label="Souborů a složek"><?= $num($m['kinds'][$k][1]) ?></td></tr><?php endif; endforeach ?>
    <?php foreach ($m['other'] as $dir => [$b, $f]): ?><tr><td data-label="Druh">Složka <code><?= e($dir) ?></code> vedle webu</td><td data-label="Velikost"><?= misto_size($b) ?></td><td data-label="Souborů a složek"><?= $num($f) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <p class="hint">Změřeno <?= cz_datetime(date('Y-m-d H:i:s', (int) $m['at'])) ?>.<?= $m['complete'] ? '' : ' Měření se do časového limitu nevešlo celé, skutečná čísla jsou vyšší.' ?> Hosting do limitu počítá i Git archiv uložený mimo web; ten odsud vidět není. Rozhodující je číslo v klientské sekci hostingu.</p>
  <?php endif ?>
</div>
