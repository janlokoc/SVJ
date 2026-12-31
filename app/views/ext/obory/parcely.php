<?php /* Zahrádkářská osada: parcely, spotřeba a platba. $members, $live */
$rates = obor_rates(); $draft = $live ? $_SESSION['obor_odecet'] ?? null : null; unset($_SESSION['obor_odecet']); $dec = fn(float $v) => str_replace('.', ',', (string) $v);
$readings = [];
foreach (all('SELECT unit_id, kind, amount, read_date FROM readings ORDER BY read_date') as $r) { $readings[$r['unit_id']][] = $r; }
$accounts = array_column(all('SELECT unit_id, balance FROM unit_accounts'), 'balance', 'unit_id');
$n = fn(float $v) => number_format($v, 0, ',', "\u{a0}"); $sum = 0; ?>
<div class="wrap page">
  <header class="page-head"><h1>Parcely a odečty</h1><p class="lead"><?= $live ? 'Zapište stavy měřidel, web spočítá spotřebu a platbu za rok.' : 'Členové zapíšou stav vodoměru a elektroměru, web spočítá spotřebu a platbu za rok.' ?></p></header>
  <?php if ($live): ?>
  <form method="post" action="<?= url('/admin/parcely/sazby') ?>" class="card form"><?= csrf_field() ?><h2 class="h3">Ceny</h2><div class="form-row">
    <label>Pachtovné za m² a rok (Kč) <input type="text" name="obor_rate_m2" value="<?= e($dec($rates['m2'])) ?>" inputmode="decimal"></label><label>Voda za m³ (Kč) <input type="text" name="obor_rate_sv" value="<?= e($dec($rates['sv'])) ?>" inputmode="decimal"></label><label>Elektřina za kWh (Kč) <input type="text" name="obor_rate_el" value="<?= e($dec($rates['el'])) ?>" inputmode="decimal"></label></div>
    <div class="actions"><button class="btn btn-ghost" type="submit">Uložit ceny</button></div></form>
  <?php if (!$members): ?><p class="empty">Nejdřív <a href="<?= url('/admin/clenove') ?>">doplňte seznam členů</a> s čísly parcel.</p><?php endif ?>
  <?php else: ?><p>Ceny v ukázce: voda <?= $n(OBOR_GARDEN_RATES['sv']) ?> Kč/m³, elektřina <?= str_replace('.', ',', (string) OBOR_GARDEN_RATES['el']) ?> Kč/kWh, pachtovné <?= $n(OBOR_GARDEN_RATES['m2']) ?> Kč/m² za rok.</p><?php endif ?>
  <table class="table">
    <thead><tr><th>Parcela</th><th>Člen</th><th>Výměra</th><th>Voda</th><th>Elektřina</th><th>Pachtovné</th><th>Celkem</th><th>Stav</th></tr></thead>
    <tbody><?php foreach ($members as $m): $use = obor_garden_use($readings[$m['id']] ?? []); $b = obor_garden_bill($m['area'], $use, $rates); $sum += $b['total']; $debt = (float) ($accounts[$m['id']] ?? 0) < 0; ?>
      <tr><td data-label="Parcela"><strong>č. <?= e($m['number']) ?></strong></td><td data-label="Člen"><?= e($m['name']) ?></td><td data-label="Výměra"><?= $n($m['area']) ?> m²</td>
        <td data-label="Voda"><?= $n($use['sv'] ?? 0) ?> m³ · <?= $n($b['sv']) ?> Kč</td><td data-label="Elektřina"><?= $n($use['el'] ?? 0) ?> kWh · <?= $n($b['el']) ?> Kč</td><td data-label="Pachtovné"><?= $n($b['lease']) ?> Kč</td>
        <td data-label="Celkem"><strong><?= $n($b['total']) ?> Kč</strong></td><td data-label="Stav"><?php if ($live && !isset($accounts[$m['id']])): ?>nepředepsáno<?php else: ?><span class="status <?= $debt ? 'status-new' : 'status-done' ?>"><?= $debt ? 'nezaplaceno' : 'zaplaceno' ?></span><?php if ($live): ?> <form method="post" action="<?= url('/admin/parcely/' . $m['id'] . '/zaplaceno') ?>" class="inline-form" id="c<?= $m['id'] ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit" name="stav" value="<?= $debt ? 1 : 0 ?>"><?= $debt ? 'Označit za zaplacené' : 'Vrátit' ?></button></form><?php endif ?><?php endif ?></td></tr>
    <?php endforeach ?></tbody>
    <tfoot><tr><td data-label="Celkem"><strong>Celkem</strong></td><td></td><td></td><td></td><td></td><td></td><td data-label="Za osadu"><strong><?= $n($sum) ?> Kč</strong></td><td></td></tr></tfoot>
  </table>
  <?php if ($live && $members): ?>
  <form method="post" action="<?= url('/admin/parcely/predepsat') ?>"<?= $accounts ? ' data-confirm="Předepsat znovu? Všechny platby se označí jako nezaplacené."' : '' ?>><?= csrf_field() ?><button class="btn" type="submit">Předepsat platby na rok <?= date('Y') ?></button><p class="hint">Člen pak částku uvidí v části Moje členství. Spotřeba je rozdíl dvou posledních odečtů.</p></form>
  <?php $aiNote = ai_budget_note('AI přečte stavy vodoměrů a elektroměrů z fotek a doplní je do tabulky.'); ?>
  <?php if ($aiNote !== ''): ?><?= $aiNote ?><?php elseif (obor_ai_on()): ?>
  <form method="post" enctype="multipart/form-data" action="<?= url('/admin/parcely/fotky') ?>" class="card form" data-ai-files="#odecet" data-ai-max="<?= OBOR_AI_FILES ?>" id="fotky"><?= csrf_field() ?><h2 class="h3">Stavy z fotek</h2>
    <label>Fotky měřidel nebo opsaného seznamu <input type="file" name="soubor[]" multiple required accept="image/jpeg,image/png,image/webp"><small>Nejvýš <?= OBOR_AI_FILES ?> najednou. Číslo parcely ať je na fotce nebo v názvu souboru.</small></label>
    <div class="actions"><button class="btn btn-ghost" type="submit">Přečíst pomocí AI</button></div>
    <p class="ai-status" role="status"></p>
    <p class="hint">AI stavy jen doplní do tabulky, uložíte je Vy. Fotky pošleme službě Claude (Anthropic) a na webu je neukládáme. <?= credit_shown() ? 'Platí se z kreditu služeb.' : '' ?></p></form>
  <?php endif ?>
  <form method="post" action="<?= url('/admin/parcely/odecet') ?>" class="card form" id="odecet"><?= csrf_field() ?><h2 class="h3">Nový odečet</h2>
    <label>Den odečtu <input type="date" name="read_date" value="<?= e($draft['date'] ?? date('Y-m-d')) ?>" max="<?= date('Y-m-d') ?>" required></label>
    <table class="table"><thead><tr><th>Parcela</th><th>Vodoměr (m³)</th><th>Elektroměr (kWh)</th></tr></thead><tbody><?php foreach ($members as $m): $last = []; foreach ($readings[$m['id']] ?? [] as $r) { $last[$r['kind']] = $dec((float) $r['amount']); } ?>
      <tr><td data-label="Parcela"><strong>č. <?= e($m['number']) ?></strong> <?= e($m['name']) ?></td><?php foreach (['sv' => 'Vodoměr (m³)', 'el' => 'Elektroměr (kWh)'] as $k => $l): ?><td data-label="<?= $l ?>"><input type="text" name="<?= $k ?>[<?= $m['id'] ?>]" value="<?= e((string) ($draft[$k][$m['id']] ?? '')) ?>" inputmode="decimal" aria-label="<?= $l ?>, parcela <?= e($m['number']) ?>" placeholder="<?= isset($last[$k]) ? 'minule ' . e($last[$k]) : '' ?>"></td><?php endforeach ?></tr><?php endforeach ?></tbody></table>
    <div class="actions"><button class="btn" type="submit">Uložit odečet</button></div></form>
  <?php endif ?>
  <h2>Pachtovní smlouva s obcí</h2>
  <p>Od obce nebo státu se pozemek pachtuje nejméně na 10 let, od jiného vlastníka nejméně na 2 roky (§ 6 odst. 3 zahrádkářského zákona). Když žádná strana aspoň 3 měsíce před koncem neoznámí, že dál nechce, smlouva se prodlouží (§ 6 odst. 5).</p>
</div>
