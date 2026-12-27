<?php /* Ukázka zahrádkářské osady: parcely, spotřeba a platba. $members */
$readings = [];
foreach (all('SELECT unit_id, kind, amount, read_date FROM readings ORDER BY read_date') as $r) { $readings[$r['unit_id']][] = $r; }
$accounts = array_column(all('SELECT unit_id, balance FROM unit_accounts'), 'balance', 'unit_id');
$n = fn(float $v) => number_format($v, 0, ',', "\u{a0}"); $sum = 0; ?>
<div class="wrap page">
  <header class="page-head"><h1>Parcely a odečty</h1><p class="lead">Členové zapíšou stav vodoměru a elektroměru, web spočítá spotřebu a platbu za rok.</p></header>
  <p>Ceny v ukázce: voda <?= $n(OBOR_GARDEN_RATES['sv']) ?> Kč/m³, elektřina <?= str_replace('.', ',', (string) OBOR_GARDEN_RATES['el']) ?> Kč/kWh, pachtovné <?= $n(OBOR_GARDEN_RATES['m2']) ?> Kč/m² za rok.</p>
  <table class="table">
    <thead><tr><th>Parcela</th><th>Člen</th><th>Výměra</th><th>Voda</th><th>Elektřina</th><th>Pachtovné</th><th>Celkem</th><th>Stav</th></tr></thead>
    <tbody><?php foreach ($members as $m): $use = obor_garden_use($readings[$m['id']] ?? []); $b = obor_garden_bill($m['area'], $use); $sum += $b['total']; $debt = (float) ($accounts[$m['id']] ?? 0) < 0; ?>
      <tr><td data-label="Parcela"><strong>č. <?= e($m['number']) ?></strong></td><td data-label="Člen"><?= e($m['name']) ?></td><td data-label="Výměra"><?= $n($m['area']) ?> m²</td>
        <td data-label="Voda"><?= $n($use['sv'] ?? 0) ?> m³ · <?= $n($b['sv']) ?> Kč</td><td data-label="Elektřina"><?= $n($use['el'] ?? 0) ?> kWh · <?= $n($b['el']) ?> Kč</td><td data-label="Pachtovné"><?= $n($b['lease']) ?> Kč</td>
        <td data-label="Celkem"><strong><?= $n($b['total']) ?> Kč</strong></td><td data-label="Stav"><span class="status <?= $debt ? 'status-new' : 'status-done' ?>"><?= $debt ? 'nezaplaceno' : 'zaplaceno' ?></span></td></tr>
    <?php endforeach ?></tbody>
    <tfoot><tr><td data-label="Celkem"><strong>Celkem</strong></td><td></td><td></td><td></td><td></td><td></td><td data-label="Za osadu"><strong><?= $n($sum) ?> Kč</strong></td><td></td></tr></tfoot>
  </table>
  <h2>Pachtovní smlouva s obcí</h2>
  <p>Od obce nebo státu se pozemek pachtuje nejméně na 10 let, od jiného vlastníka nejméně na 2 roky (§ 6 odst. 3 zahrádkářského zákona). Když žádná strana aspoň 3 měsíce před koncem neoznámí, že dál nechce, smlouva se prodlouží (§ 6 odst. 5).</p>
</div>
