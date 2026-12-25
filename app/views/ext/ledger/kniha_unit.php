<?php /* Kniha pohledávek jednotky (návrh 35): $unit, $years, $book = kniha_unit(), $admin. */
$m = fn($v) => ledger_money((float) $v);
$row = function (array $r) use ($m) { ?>
    <tr><td data-label="Doklad" translate="no"><?= e($r['text'] !== '' ? $r['text'] : $r['number']) ?><?php if ($r['items']): ?><details class="kniha-items"><summary>Položky</summary><ul><?php foreach ($r['items'] as [$label, $price]): ?><li><span translate="no"><?= e($label) ?></span> <strong><?= $m($price) ?></strong></li><?php endforeach ?></ul></details><?php endif ?></td>
      <td data-label="Vystaveno"><?= e(cz_date($r['doc_date'])) ?></td><td data-label="Splatnost"><?= e(cz_date($r['due_date'] ?: $r['doc_date'])) ?></td>
      <td data-label="Částka" class="num"><?= $m($r['amount']) ?></td><td data-label="Uhrazeno" class="num"><?= $m($r['paid']) ?></td>
      <td data-label="Zbývá" class="num<?= $r['late_days'] ? ' is-debt' : '' ?>"><?= $r['open'] > 0 ? $m($r['open']) : '–' ?><?php if ($r['late_days']): ?> <small><?= (int) $r['late_days'] ?> <span>dnů po splatnosti</span></small><?php endif ?></td></tr>
<?php }; ?>
<div class="wrap page">
  <header class="page-head"><h1>Kniha pohledávek</h1>
    <p class="lead"><span>Jednotka</span> <strong translate="no"><?= e(unit_name($unit)) ?></strong>: <span>všechny předpisy a vyúčtování za rok se splatností a úhradou, a přijaté platby – tak, jak je vede účetnictví společenství.</span></p></header>
  <p class="no-print"><a href="<?= url($admin ? '/admin/platby/kniha' : '/platby') ?>">← <?= $admin ? 'Kniha pohledávek domu' : 'Platby a zálohy' ?></a></p>
  <?php if (!$years): ?>
  <p class="empty">K této jednotce zatím z účetnictví nic nepřišlo.</p>
  <?php else: ?>
  <p class="chips no-print"><?php foreach ($years as $y): ?><a href="<?= url('/platby/kniha/' . (int) $unit['id'] . '?rok=' . $y) ?>"<?= $y === $book['year'] ? ' aria-current="page"' : '' ?>><?= (int) $y ?></a><?php endforeach ?></p>
  <div class="stat-grid kniha-sum">
    <div class="stat"><span class="stat-num"><?= $m($book['charged']) ?></span> Předepsáno <?= (int) $book['year'] ?></div>
    <div class="stat"><span class="stat-num"><?= $m($book['paid']) ?></span> Uhrazeno</div>
    <div class="stat"><span class="stat-num<?= $book['overdue'] > 0 ? ' is-debt' : '' ?>"><?= $m($book['open'] + $book['carried_open']) ?></span> Zbývá uhradit <?php if ($book['overdue'] > 0): ?><small><span>z toho po splatnosti</span> <?= $m($book['overdue']) ?></small><?php endif ?></div>
  </div>
  <?php if ($book['carried']): ?>
  <section class="card"><h2>Neuhrazeno z dřívějších let</h2>
    <div class="table-wrap"><table class="table"><thead><tr><th>Doklad</th><th>Vystaveno</th><th>Splatnost</th><th>Částka</th><th>Uhrazeno</th><th>Zbývá</th></tr></thead><tbody>
      <?php foreach ($book['carried'] as $r) { $row($r); } ?>
    </tbody></table></div></section>
  <?php endif ?>
  <section class="card"><h2>Pohledávky <?= (int) $book['year'] ?></h2>
    <?php if (!$book['receivables']): ?><p class="empty">V tomto roce žádné.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Doklad</th><th>Vystaveno</th><th>Splatnost</th><th>Částka</th><th>Uhrazeno</th><th>Zbývá</th></tr></thead><tbody>
      <?php foreach ($book['receivables'] as $r) { $row($r); } ?>
      <tr class="sum"><td colspan="3">Celkem</td><td data-label="Částka" class="num"><?= $m($book['charged']) ?></td><td data-label="Uhrazeno" class="num"><?= $m($book['paid']) ?></td><td data-label="Zbývá" class="num"><?= $m($book['open']) ?></td></tr>
    </tbody></table></div><?php endif ?>
  </section>
  <?php if ($book['payments']): ?>
  <section class="card"><h2>Přijaté platby <?= (int) $book['year'] ?></h2>
    <div class="table-wrap"><table class="table"><thead><tr><th>Datum</th><th>Částka</th><th>Poznámka</th></tr></thead><tbody>
      <?php foreach ($book['payments'] as $r): ?><tr><td data-label="Datum"><?= e(cz_date($r['doc_date'])) ?></td><td data-label="Částka" class="num"><?= $m($r['amount']) ?></td><td data-label="Poznámka" translate="no"><?= e($r['text']) ?></td></tr><?php endforeach ?>
      <tr class="sum"><td data-label="Datum">Celkem</td><td data-label="Částka" class="num"><?= $m($book['payments_sum']) ?></td><td></td></tr>
    </tbody></table></div>
  </section>
  <?php endif ?>
  <p class="hint">Podle účetnictví společenství k <?= e(cz_datetime($book['as_of'])) ?>. Platby se v účetnictví objeví se zpožděním; nesrovnalosti řeší výbor nebo správce.</p>
  <p class="no-print"><button class="btn btn-ghost" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
  <?php endif ?>
</div>
