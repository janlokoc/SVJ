<?php /* Můj byt: $rows (mujbyt_data), $tickets (počet otevřených hlášení obyvatele, null = sekce vypnutá) */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Můj byt</h1><p class="lead">Co se týká Vaší jednotky, na jednom místě.</p></header>
  <?php if (!$rows): ?><p class="empty">K Vašemu účtu není přiřazena žádná jednotka.</p><?php endif ?>
  <?php foreach ($rows as $r): $un = $r['unit']; $acc = $r['account']; ?>
  <section class="card mybyt">
    <h2 translate="no"><?= e(unit_name($un)) ?></h2>
    <?php if ((string) $un['share'] !== ''): ?><p class="hint"><span>Spoluvlastnický podíl</span> <span translate="no"><?= e((string) $un['share']) ?></span></p><?php endif ?>
    <div class="mybyt-grid">
      <?php if ($r['payOn']): ?>
      <div class="mybyt-box">
        <h3>Platby a zálohy</h3>
        <?php if ($acc): $bal = $acc['balance']; ?>
        <dl class="pay-data"><dt>Měsíční záloha</dt><dd><?= account_money($acc['prescribed']) ?></dd>
          <dt>Stav plateb</dt><dd><strong class="<?= $bal < 0 ? 'is-debt' : 'is-ok' ?>"><?= $bal < 0 ? 'nedoplatek ' . account_money(-$bal) : ($bal > 0 ? 'přeplatek ' . account_money($bal) : 'vyrovnáno') ?></strong></dd></dl>
        <p><a href="<?= url('/platby') ?>"><?= $bal < 0 ? 'Zaplatit QR kódem' : 'Podrobnosti a QR platba' ?></a></p>
        <?php else: ?><p class="empty">Výbor zatím přehled plateb k Vaší jednotce nezveřejnil.</p><?php endif ?>
      </div>
      <?php endif ?>
      <?php if ($r['readOn']): ?>
      <div class="mybyt-box">
        <h3>Odečty měřidel</h3>
        <?php if ($r['readings']): ?>
        <dl class="pay-data"><?php foreach ($r['readings'] as $rd): ?><dt><?= e(READING_KINDS[$rd['kind']] ?? $rd['kind']) ?></dt><dd><?= e(str_replace('.', ',', (string) (float) $rd['amount'])) ?> <small>(<?= cz_date($rd['read_date']) ?>)</small></dd><?php endforeach ?></dl>
        <?php else: ?><p class="empty">Zatím tu není žádný odečet.</p><?php endif ?>
        <p><a href="<?= url('/odecty') ?>">Spotřeba a odečty</a></p>
      </div>
      <?php endif ?>
      <?php if ($r['statement']): $st = $r['statement']; ?>
      <div class="mybyt-box">
        <h3>Vyúčtování</h3>
        <p><?= e($st['title']) ?></p>
        <p><a href="<?= url('/vyuctovani') ?>#v<?= (int) $st['id'] ?>">Otevřít vyúčtování</a></p>
      </div>
      <?php endif ?>
      <?php if ($r['cases'] || $tickets !== null): ?>
      <div class="mybyt-box">
        <h3>Závady</h3>
        <?php if ($tickets !== null): ?><p><a href="<?= url('/zavady') ?>">Závady ve společných prostorách</a><?php if ($tickets): ?> <small>(<span>otevřená hlášení:</span> <?= (int) $tickets ?>)</small><?php endif ?></p><?php endif ?>
        <?php if ($r['cases']): ?><p><a href="<?= url('/byt') ?>">Závady v bytě</a></p><?php endif ?>
      </div>
      <?php endif ?>
    </div>
  </section>
  <?php endforeach ?>
  <?php if ($rows): ?><p class="hint">Údaje jsou stejné jako na jednotlivých stránkách; tady je máte pohromadě.</p><?php endif ?>
</div>
