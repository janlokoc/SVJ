<?php /* Kniha pohledávek domu (návrh 35): $book = kniha_house(). */
$m = fn($v) => (float) $v > 0 ? ledger_money((float) $v) : '–';
$t = $book['total']; ?>
<div class="wrap page">
  <header class="page-head"><h1>Kniha pohledávek</h1>
    <?php if ($book['rows']): ?><p class="lead">Kolik která jednotka dluží podle účetnictví, kolik z toho je po splatnosti a jak dlouho. Řazeno od největšího dluhu po splatnosti.</p><?php endif ?></header>
  <p class="no-print"><a href="<?= url('/admin/platby') ?>">← Platby na jednotku</a></p>
  <?php if (!$book['rows']): ?>
  <?= empty_state(['icon' => 'wallet', 'title' => 'Tady uvidíte, kdo domu dluží', 'text' => 'Kolik která jednotka dluží a jak dlouho. Čísla web vezme z účetnictví domu.', 'rows' => ['Po splatnosti', 'Zbývá uhradit', 'Uhrazeno'], 'href' => '/admin/ucetnictvi#tabulka', 'label' => 'Nahrát doklady z účetnictví', 'plus' => false, 'wait' => 'Doklady nahrává výbor nebo účetní.']) ?>
  <?php else: ?>
  <div class="stat-grid kniha-sum">
    <div class="stat"><span class="stat-num"><?= ledger_money($t['open']) ?></span> Zbývá uhradit <small>jednotek s doklady: <?= (int) $t['units'] ?></small></div>
    <div class="stat"><span class="stat-num<?= $t['overdue'] > 0 ? ' is-debt' : '' ?>"><?= ledger_money($t['overdue']) ?></span> Po splatnosti <small>jednotek: <?= (int) $t['debtors'] ?></small></div>
    <div class="stat"><span class="stat-num<?= $t['b90p'] > 0 ? ' is-debt' : '' ?>"><?= ledger_money($t['b90p']) ?></span> Přes 90 dnů <small>do 30 dnů <?= ledger_money($t['b30']) ?> · 31–90 dnů <?= ledger_money($t['b90']) ?></small></div>
  </div>
  <div class="table-wrap"><table class="table kniha-house"><thead><tr><th>Jednotka</th><th>Měsíční předpis</th><th>Zbývá uhradit</th><th>Po splatnosti</th><th>Do 30 dnů</th><th>31–90 dnů</th><th>Přes 90 dnů</th><th>Nejstarší splatnost</th></tr></thead><tbody>
    <?php foreach ($book['rows'] as $r): ?><tr>
      <td data-label="Jednotka"><a href="<?= url('/platby/kniha/' . (int) $r['unit_id']) ?>"><strong><?= e($r['unit']) ?></strong></a><?= $r['vs'] !== '' ? ' <small class="muted">VS ' . e($r['vs']) . '</small>' : '' ?></td>
      <td data-label="Měsíční předpis" class="num"><?= $m($r['prescribed']) ?></td><td data-label="Zbývá uhradit" class="num"><?= $m($r['open']) ?></td>
      <td data-label="Po splatnosti" class="num<?= $r['overdue'] > 0 ? ' is-debt' : '' ?>"><?= $m($r['overdue']) ?></td>
      <td data-label="Do 30 dnů" class="num"><?= $m($r['b30']) ?></td><td data-label="31–90 dnů" class="num"><?= $m($r['b90']) ?></td><td data-label="Přes 90 dnů" class="num<?= $r['b90p'] > 0 ? ' is-debt' : '' ?>"><?= $m($r['b90p']) ?></td>
      <td data-label="Nejstarší splatnost"><?= $r['oldest'] !== '' ? e(cz_date($r['oldest'])) . ' <small class="muted">(' . (int) $r['days'] . ' dnů)</small>' : '–' ?><?= $r['overdue'] > 0 && function_exists('vym_case') ? ' <a class="btn btn-small btn-ghost" href="' . e(url('/admin/platby/vymahani/' . (int) $r['unit_id'])) . '">Vymáhání</a>' : '' ?></td>
    </tr><?php endforeach ?>
    <tr class="sum"><td colspan="2">Celkem</td><td data-label="Zbývá uhradit" class="num"><?= $m($t['open']) ?></td><td data-label="Po splatnosti" class="num"><?= $m($t['overdue']) ?></td><td data-label="Do 30 dnů" class="num"><?= $m($t['b30']) ?></td><td data-label="31–90 dnů" class="num"><?= $m($t['b90']) ?></td><td data-label="Přes 90 dnů" class="num"><?= $m($t['b90p']) ?></td><td></td></tr>
  </tbody></table></div>
  <?php if ($book['unassigned'][0]): ?><p class="callout">Bez jednotky: <strong><?= (int) $book['unassigned'][0] ?></strong> (neuhrazeno <?= ledger_money($book['unassigned'][1]) ?>). Variabilní symbol těchto pohledávek nemá žádná jednotka. Doplňte VS jednotek na stránce <a href="<?= url('/admin/ucetnictvi#z-uctu') ?>">Účetnictví – export a import</a> a doklady nahrajte znovu.</p><?php endif ?>
  <p class="hint">Podle účetnictví společenství k <?= e(cz_datetime($book['as_of'])) ?>. Web nic nepřepočítává: „uhrazeno“ je stav z účetnictví. Platby z banky spárované po tomto dni vidíte na stránce Platby na jednotku. Upomínky dlužníkům pošlete tamtéž.</p>
  <p class="no-print actions"><a class="btn btn-ghost" href="<?= url('/admin/platby/kniha?csv=1') ?>">Stáhnout jako tabulku (CSV)</a> <button class="btn btn-ghost" type="button" data-print>Vytisknout</button></p>
  <?php endif ?>
</div>
