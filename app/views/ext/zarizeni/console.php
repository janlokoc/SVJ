<?php /* Konzole → Co je potřeba zařídit. $items (operator_todo()), $showDone = ukázat i splněné (?vse=1; jinak schované, 12/2026) */
$stageLabel = ['off' => 'vypnuto', 'beta' => 'beta (jen Premium)', 'on' => 'spuštěno'];
$open = array_filter($items, fn($t) => !$t['ready'] && !$t['parked']);
$parked = array_filter($items, fn($t) => $t['parked']);
$showDone = !empty($showDone);
$showParked = !empty($showParked);
$doneCount = count(array_filter($items, fn($t) => $t['ready']));
$urgent = count(array_filter($open, fn($t) => $t['priority']));   // totéž číslo jako odznak v menu (operator_todo_urgent)
$nextCount = count(array_filter($open, fn($t) => $t['next'] && !$t['priority']));
$list = $showParked ? $parked : ($showDone ? array_filter($items, fn($t) => !$t['parked']) : $open); ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Co je potřeba zařídit</h1>
    <p class="lead">Všechno, co musíte zařídit Vy. Co web pozná sám, označí za splněné, zbytek potvrdíte tlačítkem „Hotovo“.</p></header>
  <p class="zar-toggle"><?= implode(' · ', array_filter([
      $urgent ? '<strong>' . $urgent . ' ' . ($urgent === 1 ? 'naléhavý úkol' : ($urgent < 5 ? 'naléhavé úkoly' : 'naléhavých úkolů')) . '</strong>' : '',
      $nextCount ? $nextCount . ' na řadě' : '',
      count($open) - $urgent - $nextCount . ' později',
      $showDone || $showParked ? '<a href="' . url('/zarizeni') . '">Zpět na čekající</a>' : '',
      $doneCount > 0 && !$showDone ? '<a href="' . url('/zarizeni?vse=1') . '">Zobrazit splněné (' . $doneCount . ')</a>' : '',
      $parked && !$showParked ? '<a href="' . url('/zarizeni?parkovane=1') . '">Zobrazit zaparkované (' . count($parked) . ')</a>' : '',
  ])) ?></p>
  <?php if (!$open && !$showDone && !$showParked): ?><p class="callout">Všechno je zařízené. Nic teď nečeká.</p><?php endif ?>
  <?php $group = null; $first = true; foreach ($list as $t):
    if (!$showDone && !$showParked && $group !== ($g = $t['priority'] || $t['next'] ? 'Na řadě teď' : 'Později')): $group = $g; ?>
  <h2><?= e($g) ?></h2>
  <?php endif ?>
  <details class="card zar-item<?= $t['ready'] ? ' is-ready' : '' ?>" id="<?= e($t['key']) ?>"<?= $first && !$t['ready'] && !$t['parked'] ? ' open' : '' ?>><?php $first = false ?>
    <summary><strong><?= e($t['title']) ?></strong>
      <span class="status <?= $t['ready'] ? 'status-done' : ($t['parked'] ? 'status-wait' : 'status-new') ?>"><?= $t['ready'] ? 'nastaveno' : ($t['parked'] ? 'zaparkováno' : 'čeká') ?></span>
      <?php if ($t['priority'] && !$t['ready']): ?><span class="tag tag-warn">nejvyšší priorita</span><?php endif ?>
      <?php if ($t['added'] !== ''): ?><span class="muted zar-added">přidáno <?= e(cz_date(substr($t['added'], 0, 10))) ?></span><?php endif ?>
      <?php if ($t['stage'] !== ''): ?><span class="tag">funkce: <?= e($stageLabel[$t['stage']] ?? $t['stage']) ?></span><?php endif ?>
      <?php if ($t['edited'] !== ''): ?><span class="tag"><?= $t['own'] ? 'přidala' : 'upravila' ?> AI <?= e(cz_date(substr($t['edited'], 0, 10))) ?></span><?php endif ?>
    </summary>
    <p><?= e($t['why']) ?> <span class="muted">Náklady: <?= e($t['cost']) ?>.</span></p>
    <?php if ($t['missing'] !== ''): ?><p class="st-problem"><?= e($t['missing']) ?><?= $t['key'] === 'sms' ? ' <a href="' . e(url('/sms')) . '">Otevřít SMS</a>' : '' ?><?= in_array($t['key'], ['podklad-ucetni', 'podklad-pravnik'], true) ? ' <a href="' . e(url('/' . $t['key'])) . '">Otevřít podklad</a>' : '' ?><?= $t['key'] === 'smlouva-ai' ? ' <a href="' . e(url('/nastaveni/smlouva-ai')) . '">Otevřít oznámení</a>' : '' ?><?= in_array($t['key'], ['zkouska-zaloh', 'zalohy-r2'], true) ? ' <a href="' . e(url('/zalohy')) . '">Otevřít kontrolu záloh</a>' : '' ?></p><?php endif ?>
    <ol class="zar-steps"><?php foreach ($t['steps'] as $s): ?><li><?= e($s) ?></li><?php endforeach ?></ol>
    <?php if ($t['callback'] !== ''): ?><p>Návratová adresa: <code><?= e(rtrim(platform_url('/'), '/') . $t['callback']) ?></code></p><?php endif ?>
    <?php if ($t['config'] !== ''): ?><p><?= $t['key'] === 'zaloha-otevrit' ? 'Příkaz:' : 'Řádek do <code>storage/config.php</code> (místo … Vaše údaje):' ?></p><pre class="zar-config"><?= e($t['config']) ?></pre><?php endif ?>
    <?php if (!empty($t['manual'])): ?><form method="post" action="<?= url('/zarizeni/hotovo/' . $t['key']) ?>"><?= csrf_field() ?><?php if ($t['ready']): ?><input type="hidden" name="undo" value="1"><button class="btn btn-small btn-ghost" type="submit">Vrátit mezi čekající</button><?php else: ?><button class="btn btn-small" type="submit">Hotovo</button><?php endif ?></form><?php endif ?>
    <?php if (!$t['ready']): ?><form method="post" action="<?= url('/zarizeni/parkovat/' . $t['key']) ?>" class="zar-park"><?= csrf_field() ?><?php if ($t['parked']): ?><input type="hidden" name="undo" value="1"><button class="btn btn-small" type="submit">Vrátit mezi čekající</button><?php else: ?><button class="btn btn-small btn-ghost" type="submit">Zaparkovat</button> <span class="muted">Schová úkol, dokud ho nevrátíte.</span><?php endif ?></form><?php endif ?>
    <?php if ($t['edited'] !== ''): ?><form method="post" action="<?= url('/zarizeni/vratit/' . $t['key']) ?>" class="zar-park" data-confirm="<?= $t['own'] ? 'Smazat tento úkol?' : 'Vrátit původní znění úkolu?' ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit"><?= $t['own'] ? 'Smazat úkol' : 'Vrátit původní znění' ?></button></form><?php endif ?>
    <?php if ($t['ready'] && $t['beta'] !== '' && $t['stage'] === 'off'): ?><p class="callout">Údaje jsou nastavené – funkci teď zapněte v <a href="<?= url('/nastaveni') ?>#beta">Beta programu</a>.</p><?php endif ?>
  </details>
  <?php endforeach ?>
  <p class="hint">Přístupové údaje patří jen do <code>storage/config.php</code>, ne do repozitáře, e-mailu ani chatu. Novou funkci pak zapnete v <a href="<?= url('/nastaveni') ?>#beta">Nastavení služby → Beta program</a> (beta = jen domy v edici Premium, spuštěno = všichni). Postupy na cizích webech jsou podle jejich dokumentace; když se popis neshoduje, řiďte se jejich průvodcem.</p>
</div>
