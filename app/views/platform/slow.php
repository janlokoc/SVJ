<?php /* Konzole → Provoz → Pomalé požadavky (app/slowlog_lib.php; dřív na stránce Provoz a novinky). */ ?>
<div class="wrap page">
  <?php $statsLead = 'Požadavky, které trvaly déle než ' . (int) SLOW_LOG_SECONDS . ' s. Pomůže najít, jestli zdržení vzniká v našem kódu, nebo na hostingu.'; $statsDays = null; $statsPath = '/pomale'; require __DIR__ . '/_stats_head.php'; ?>
  <section class="card" id="pomale">
    <p class="hint">Požadavky delší než <?= (int) SLOW_LOG_SECONDS ?> s, nejnovější první. „po:“ je práce po vyřízení stránky (fronta e-mailů, překlad, naplánované odeslání, denní úlohy) – na tomto hostingu na ni návštěvník čeká. Bez osobních údajů.</p>
    <?php if ($slow = slow_log_tail(30)): ?><div class="table-wrap"><table class="table">
      <thead><tr><th>Kdy</th><th>Trvalo</th><th>Web</th><th>Co</th><th>Kde se čekalo</th></tr></thead>
      <tbody><?php foreach ($slow as $r): ?><tr><td data-label="Kdy"><?= e($r[0]) ?></td><td data-label="Trvalo"><?= e($r[1]) ?></td><td data-label="Web"><?= e($r[2]) ?></td><td data-label="Co"><?= e($r[3] . ' ' . $r[4]) ?></td><td data-label="Kde se čekalo"><?= e($r[5]) ?></td></tr><?php endforeach ?></tbody>
    </table></div>
    <?php else: ?><p class="muted">Zatím žádný pomalý požadavek.</p><?php endif ?>
  </section>
</div>
