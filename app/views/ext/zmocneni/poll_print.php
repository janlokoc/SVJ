<div class="wrap page narrow print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/hlasovani/' . $poll['id']) ?>">← Zpět</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <h1>Plná moc</h1>
  <p>Já, níže podepsaný(á) <strong><?= e($owner) ?></strong>, vlastník jednotky <strong><?= e(unit_name($unit)) ?></strong> v domě <?= e(setting('address')) ?><?= $unit['share'] ? ' (spoluvlastnický podíl na společných částech ' . e($unit['share']) . ')' : '' ?>,</p>
  <p class="center"><strong>zmocňuji</strong></p>
  <p>pana / paní <strong><?= $proxy !== '' ? e($proxy) : '.......................................................' ?></strong>, datum narození ......................, bytem ..............................................................................,</p>
  <p>aby mě zastupoval(a) při rozhodování <?= e(site('full')) ?> mimo zasedání (per rollam, § 1211 až 1214 občanského zákoníku) v hlasování „<strong><?= e($poll['title']) ?></strong>“ se lhůtou do <strong><?= cz_date($poll['closes_at'], true) ?></strong>, a aby za mě o všech bodech hlasoval(a), a to i podpisem hlasovacího lístku.</p>
  <ol class="poll-items"><?php foreach ($items as $it): ?><li><?= e($it['question']) ?></li><?php endforeach ?></ol>
  <p>V ...................... dne ......................</p>
  <div class="sign-row"><div>...............................................<br>podpis zmocnitele (vlastníka)</div><div>...............................................<br>zmocnění přijímám – podpis zmocněnce</div></div>
  <p class="hint no-print">Vzor pro běžné použití. U jednotky ve spoluvlastnictví nebo ve společném jmění manželů podepisují všichni spoluvlastníci, případně jejich společný zástupce. Požadavky na plnou moc mohou upravovat stanovy.</p>
</div>
