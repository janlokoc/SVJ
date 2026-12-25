<?php /* Zpráva o hospodaření – obsah (správa i vlastníci). $r = hosp_report(), $rec = hosp_year(), $showUnits = seznam jednotek (jen správa). */
$m = fn($v) => $v === null ? '–' : hosp_money((float) $v);
$inc = $r['income'];
$exp = $r['expense'];
$fund = $r['fund'];
$ut = $r['unit_totals']; ?>
<section class="card hosp-sum" aria-labelledby="hosp-sum-h">
  <h2 id="hosp-sum-h">Souhrn roku <?= (int) $r['year'] ?></h2>
  <div class="dash-tiles">
    <div class="dash-tile"><span class="dash-num"><?= $m($inc['total']) ?></span><span class="dash-label">příjmy</span><span class="dash-sub">platby na účty SVJ v roce</span></div>
    <div class="dash-tile"><span class="dash-num"><?= $m($exp['total']) ?></span><span class="dash-label">výdaje</span><span class="dash-sub"><?= $exp['source'] === 'invoices' ? 'faktury podle data vystavení' : 'odchozí platby z banky' ?></span></div>
    <div class="dash-tile"><span class="dash-num"><?= $m($fund['end']) ?></span><span class="dash-label">fond oprav k 31. 12.</span><span class="dash-sub"><?= $fund['source'] === 'bank' ? 'podle účtu fondu' : ($fund['source'] === 'plan' ? 'podle Plánu oprav' : 'není nastaven') ?></span></div>
    <div class="dash-tile<?= $ut['debt'] < 0 ? ' is-bad' : '' ?>"><span class="dash-num"><?= $m(-$ut['debt']) ?></span><span class="dash-label">nedoplatky k 31. 12.</span><span class="dash-sub"><?= (int) $ut['debtors'] ?> <?= hosp_plural((int) $ut['debtors'], 'jednotka', 'jednotky', 'jednotek') ?></span></div>
  </div>
  <?php if (trim((string) $rec['comment']) !== ''): ?><div class="hosp-comment"><h3>Komentář výboru</h3><?= nl2br(e($rec['comment'])) ?></div><?php endif ?>
</section>

<?php if ($r['accounts']): ?>
<section class="card" aria-labelledby="hosp-acc-h">
  <h2 id="hosp-acc-h">Bankovní účty</h2>
  <table class="table"><thead><tr><th>Účet</th><th>1. 1.</th><th>Příjmy</th><th>Výdaje</th><th>31. 12.</th></tr></thead><tbody>
    <?php foreach ($r['accounts'] as $a): ?><tr><td data-label="Účet"><?= e($a['name']) ?><?php if (!$a['complete']): ?> <span class="tag">neúplné pohyby</span><?php endif ?></td>
      <td data-label="1. 1."><?= $m($a['start']) ?></td><td data-label="Příjmy"><?= $m($a['in']) ?></td><td data-label="Výdaje"><?= $m(-$a['out']) ?></td><td data-label="31. 12."><strong><?= $m($a['end']) ?></strong></td></tr><?php endforeach ?>
  </tbody></table>
  <p class="hint">Zůstatky k 1. 1. a 31. 12. web dopočítal z posledního zůstatku v bance a stažených pohybů. Platí, jen když má web všechny pohyby roku.</p>
</section>
<?php endif ?>

<section class="card" aria-labelledby="hosp-inc-h">
  <h2 id="hosp-inc-h">Příjmy</h2>
  <table class="table"><tbody>
    <?php foreach (HOSP_INCOME as $k => $label): ?><tr><th scope="row"><?= e($label) ?></th><td><?= $m($inc[$k]) ?></td></tr><?php endforeach ?>
    <tr><th scope="row">Celkem</th><td><strong><?= $m($inc['total']) ?></strong></td></tr>
  </tbody></table>
  <?php if ($inc['prescribed'] > 0): ?><p class="hint">Předpis plateb vlastníků za rok podle současných měsíčních záloh: <span><?= $m($inc['prescribed']) ?></span>. Změnila-li se výše záloh během roku, je skutečný předpis jiný.</p><?php endif ?>
</section>

<section class="card" aria-labelledby="hosp-exp-h">
  <h2 id="hosp-exp-h">Výdaje podle kategorií</h2>
  <table class="table"><thead><tr><th>Kategorie</th><th>Částka</th><th>Podíl</th></tr></thead><tbody>
    <?php foreach ($exp['cats'] as $c): if ((float) $c['sum'] == 0.0) { continue; } ?><tr><td data-label="Kategorie"><?= e($c['label']) ?></td><td data-label="Částka"><?= $m($c['sum']) ?></td>
      <td data-label="Podíl"><?= $exp['total'] > 0 ? str_replace('.', ',', (string) round($c['sum'] / $exp['total'] * 100, 1)) . ' %' : '–' ?></td></tr><?php endforeach ?>
    <tr><th scope="row">Celkem</th><td data-label="Částka"><strong><?= $m($exp['total']) ?></strong></td><td></td></tr>
  </tbody></table>
  <?php if ($exp['source'] === 'invoices' && $exp['unpaid'] > 0): ?><p class="hint">Z toho nezaplaceno k 31. 12.: <span><?= $m($exp['unpaid']) ?></span>.</p><?php endif ?>
</section>

<section class="card" aria-labelledby="hosp-fund-h">
  <h2 id="hosp-fund-h">Fond oprav</h2>
  <?php if ($fund['source'] === ''): ?><p>Fond oprav není na webu nastavený.</p><?php else: ?>
  <table class="table"><tbody>
    <tr><th scope="row">Stav k 1. 1.</th><td><?= $m($fund['start']) ?></td></tr>
    <tr><th scope="row">Příspěvky</th><td><?= $m($fund['contrib']) ?><?= $fund['source'] === 'plan' ? ' <small class="muted">(podle nastaveného měsíčního příspěvku)</small>' : '' ?></td></tr>
    <tr><th scope="row">Čerpání</th><td><?= $m($fund['spent']) ?></td></tr>
    <tr><th scope="row">Stav k 31. 12.</th><td><strong><?= $m($fund['end']) ?></strong></td></tr>
  </tbody></table>
  <?php if ($fund['repairs']): ?><h3>Dokončené opravy</h3><ul><?php foreach ($fund['repairs'] as $p): ?><li><?= e($p['title']) ?> – <span><?= $m($p['cost']) ?></span> (plán)</li><?php endforeach ?></ul><?php endif ?>
  <?php endif ?>
</section>

<?php if ($r['budget']['has']): $bt = $r['budget']['totals']; ?>
<section class="card" aria-labelledby="hosp-bud-h">
  <h2 id="hosp-bud-h">Plnění rozpočtu</h2>
  <table class="table"><thead><tr><th></th><th>Plán</th><th>Skutečnost</th><th>Plnění</th></tr></thead><tbody>
    <?php foreach ($r['budget']['rows'] as $b): if ($b['plan'] == 0.0 && $b['actual'] == 0.0) { continue; } ?><tr><td data-label=""><?= $b['kind'] === 'income' ? 'Příjem' : 'Výdaj' ?>: <?= e($b['label']) ?></td>
      <td data-label="Plán"><?= $m($b['plan']) ?></td><td data-label="Skutečnost"><?= $m($b['actual']) ?></td><td data-label="Plnění"><?= $b['pct'] === null ? '–' : $b['pct'] . ' %' ?></td></tr><?php endforeach ?>
    <tr><th scope="row">Příjmy celkem</th><td data-label="Plán"><?= $m($bt['income']['plan']) ?></td><td data-label="Skutečnost"><?= $m($bt['income']['actual']) ?></td><td></td></tr>
    <tr><th scope="row">Výdaje celkem</th><td data-label="Plán"><?= $m($bt['expense']['plan']) ?></td><td data-label="Skutečnost"><?= $m($bt['expense']['actual']) ?></td><td></td></tr>
  </tbody></table>
</section>
<?php endif ?>

<section class="card" aria-labelledby="hosp-units-h">
  <h2 id="hosp-units-h">Nedoplatky a přeplatky k 31. 12.</h2>
  <p>Nedoplatky celkem <strong><?= $m(-$ut['debt']) ?></strong> <span>(<?= (int) $ut['debtors'] ?> <?= hosp_plural((int) $ut['debtors'], 'jednotka', 'jednotky', 'jednotek') ?>)</span>, přeplatky celkem <strong><?= $m($ut['over']) ?></strong>.</p>
  <?php if (!empty($showUnits) && !empty($r['units'])): ?>
  <table class="table"><thead><tr><th>Jednotka</th><th>Měsíční záloha</th><th>Stav k 31. 12.</th></tr></thead><tbody>
    <?php foreach ($r['units'] as $u): ?><tr><td data-label="Jednotka"><?= e($u['name']) ?></td><td data-label="Měsíční záloha"><?= $m($u['prescribed']) ?></td>
      <td data-label="Stav k 31. 12."><?php if ($u['balance'] === null): ?>neznámý<?php else: ?><strong class="<?= $u['balance'] < 0 ? 'is-debt' : 'is-ok' ?>"><?= $u['balance'] < 0 ? 'nedoplatek ' . $m(-$u['balance']) : ($u['balance'] > 0 ? 'přeplatek ' . $m($u['balance']) : 'vyrovnáno') ?></strong><?php if ($u['stale']): ?> <small class="muted">(evidence k <?= e(cz_date($u['as_of'])) ?>)</small><?php endif ?><?php endif ?></td></tr><?php endforeach ?>
  </tbody></table>
  <p class="hint no-print">Stav jednotlivých bytů vidí jen správci webu a kontrolní komise; vlastníkům se zveřejňují jen součty.</p>
  <?php endif ?>
</section>
<p class="hint">Zpráva je sestavená z údajů webu<?= $rec['status'] !== 'draft' ? ' k ' . e(cz_date(substr((string) $rec['closed_at'], 0, 10))) : '' ?>. Nenahrazuje účetní závěrku, kterou sestavuje účetní.</p>
