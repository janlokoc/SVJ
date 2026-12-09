<?php /* Konzole → Co je potřeba zařídit. $items (operator_todo()), $showDone = ukázat i splněné (?vse=1; jinak schované, 12/2026) */
$stageLabel = ['off' => 'vypnuto', 'beta' => 'beta (jen Premium)', 'on' => 'spuštěno'];
$open = array_filter($items, fn($t) => !$t['ready']);
$showDone = !empty($showDone);
$doneCount = count($items) - count($open); ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Co je potřeba zařídit</h1>
    <p class="lead">Všechno, co musíte zařídit Vy: účty a smlouvy u externích služeb a nastavení na serveru. Stav web zjistí sám (jakmile údaje vložíte do <code>storage/config.php</code>, položka se změní na „nastaveno“); co poznat nemůže, potvrdíte tlačítkem „Hotovo“. Přístupové údaje patří jen tam – ne do repozitáře, e-mailu ani chatu.</p></header>
  <p><strong><?= count($open) ?></strong> z <?= count($items) ?> čeká na zařízení. Funkci pak zapnete v <a href="<?= url('/nastaveni') ?>#beta">Nastavení služby → Beta program</a> (beta = jen domy v edici Premium, spuštěno = všichni).</p>
  <p class="hint">Postupy na cizích webech (Google, Microsoft, Meta, banky, úřady) jsou podle jejich dokumentace – vyzkoušet je odtud nešlo a jejich obrazovky se mění; když se popis neshoduje, řiďte se jejich průvodcem.</p>
  <?php if ($doneCount > 0): ?><p class="zar-toggle"><?= $showDone ? '<a href="' . url('/zarizeni') . '">Skrýt splněné</a>' : '<a href="' . url('/zarizeni?vse=1') . '">Zobrazit splněné (' . $doneCount . ')</a>' ?></p><?php endif ?>
  <?php if (!$open && !$showDone): ?><p class="callout">Všechno je zařízené. Nic teď nečeká.</p><?php endif ?>
  <?php foreach ($showDone ? $items : $open as $t): ?>
  <details class="card zar-item<?= $t['ready'] ? ' is-ready' : '' ?>" id="<?= e($t['key']) ?>"<?= $t['ready'] ? '' : ' open' ?>>
    <summary><strong><?= e($t['title']) ?></strong>
      <span class="status <?= $t['ready'] ? 'status-done' : 'status-new' ?>"><?= $t['ready'] ? 'nastaveno' : 'chybí' ?></span>
      <?php if ($t['stage'] !== ''): ?><span class="tag">funkce: <?= e($stageLabel[$t['stage']] ?? $t['stage']) ?></span><?php endif ?>
    </summary>
    <p><?= e($t['why']) ?> <span class="muted">Náklady: <?= e($t['cost']) ?>.</span></p>
    <?php if ($t['missing'] !== ''): ?><p class="st-problem"><?= e($t['missing']) ?><?= $t['key'] === 'sms' ? ' <a href="' . e(url('/sms')) . '">Otevřít SMS</a>' : '' ?></p><?php endif ?>
    <ol class="zar-steps"><?php foreach ($t['steps'] as $s): ?><li><?= e($s) ?></li><?php endforeach ?></ol>
    <?php if ($t['callback'] !== ''): ?><p>Návratová adresa: <code><?= e(rtrim(platform_url('/'), '/') . $t['callback']) ?></code></p><?php endif ?>
    <?php if ($t['config'] !== ''): ?><p>Řádek do <code>storage/config.php</code> (místo … Vaše údaje):</p><pre class="zar-config"><?= e($t['config']) ?></pre><?php endif ?>
    <?php if (!empty($t['manual'])): ?><form method="post" action="<?= url('/zarizeni/hotovo/' . $t['key']) ?>"><?= csrf_field() ?><?php if ($t['ready']): ?><input type="hidden" name="undo" value="1"><button class="btn btn-small btn-ghost" type="submit">Vrátit mezi čekající</button><?php else: ?><button class="btn btn-small" type="submit">Hotovo</button><?php endif ?></form><?php endif ?>
    <?php if ($t['ready'] && $t['beta'] !== '' && $t['stage'] === 'off'): ?><p class="callout">Údaje jsou nastavené – funkci teď zapněte v <a href="<?= url('/nastaveni') ?>#beta">Beta programu</a>.</p><?php endif ?>
  </details>
  <?php endforeach ?>
</div>
