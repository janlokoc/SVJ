<?php /* Ukázka spolku: členské příspěvky. $members */ $acc = array_column(all('SELECT * FROM unit_accounts'), null, 'unit_id'); ?>
<div class="wrap page">
  <header class="page-head"><h1>Členské příspěvky</h1><p class="lead">Kdo zaplatil a kdo ještě ne. Člen má na webu platební údaje a QR kód.</p></header>
  <table class="table"><thead><tr><th>Člen</th><th>Příspěvek</th><th>Variabilní symbol</th><th>Stav</th></tr></thead><tbody>
    <?php foreach ($members as $m): $a = $acc[$m['id']] ?? ['prescribed' => 0, 'balance' => 0, 'vs' => '']; $debt = (float) $a['balance'] < 0; ?>
    <tr><td data-label="Člen"><strong><?= e($m['name']) ?></strong></td><td data-label="Příspěvek"><?= money_czk((int) $a['prescribed']) ?></td><td data-label="Variabilní symbol"><?= e($a['vs']) ?></td>
      <td data-label="Stav"><span class="status <?= $debt ? 'status-new' : 'status-done' ?>"><?= $debt ? 'nezaplaceno' : 'zaplaceno' ?></span></td></tr>
    <?php endforeach ?></tbody></table>
</div>
