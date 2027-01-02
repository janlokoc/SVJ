<?php /* Spolek: členské příspěvky. $members, $live */ $acc = array_column(all('SELECT * FROM unit_accounts'), null, 'unit_id'); ?>
<div class="wrap page">
  <header class="page-head"><h1>Členské příspěvky</h1><p class="lead">Kdo zaplatil a kdo ještě ne. Člen má na webu platební údaje a QR kód.</p></header>
  <?php if ($live): ?>
  <form method="post" action="<?= url('/admin/prispevky/sazby') ?>" class="card form"><?= csrf_field() ?><label>Příspěvek na člena a rok (Kč) <input type="text" name="obor_fee" value="<?= e(str_replace('.', ',', setting('obor_fee'))) ?>" inputmode="decimal" placeholder="600"></label><div class="actions"><button class="btn btn-ghost" type="submit">Uložit výši příspěvku</button></div></form>
  <?php if ((float) setting('obor_fee', '0') > 0 && $members): ?><form method="post" action="<?= url('/admin/prispevky/predepsat') ?>"<?= $acc ? ' data-confirm="Předepsat znovu? Všechny platby se označí jako nezaplacené."' : '' ?>><?= csrf_field() ?><button class="btn" type="submit">Předepsat všem na rok <?= date('Y') ?></button></form><?php endif ?>
  <?php if (setting('account') === ''): ?><p class="hint"><a href="<?= url('/admin/nastaveni') ?>">Doplňte číslo účtu</a>, členové pak uvidí i QR kód.</p><?php endif ?>
  <?php endif ?>
  <table class="table"><thead><tr><th>Člen</th><th>Příspěvek</th><th>Variabilní symbol</th><th>Stav</th></tr></thead><tbody>
    <?php foreach ($members as $m): if ($live && !isset($acc[$m['id']])) { continue; } $a = $acc[$m['id']] ?? ['prescribed' => 0, 'balance' => 0, 'vs' => '']; $debt = (float) $a['balance'] < 0; ?>
    <tr><td data-label="Člen"><strong><?= e($m['name']) ?></strong></td><td data-label="Příspěvek"><?= money_czk((int) $a['prescribed']) ?></td><td data-label="Variabilní symbol"><?= e($a['vs']) ?></td>
      <td data-label="Stav"><span class="status <?= $debt ? 'status-new' : 'status-done' ?>"><?= $debt ? 'nezaplaceno' : 'zaplaceno' ?></span><?php if ($live): ?> <form method="post" action="<?= url('/admin/prispevky/' . $m['id'] . '/zaplaceno') ?>" class="inline-form" id="c<?= $m['id'] ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit" name="stav" value="<?= $debt ? 1 : 0 ?>"><?= $debt ? 'Označit za zaplacené' : 'Vrátit' ?></button></form><?php endif ?></td></tr>
    <?php endforeach ?></tbody></table>
</div>
