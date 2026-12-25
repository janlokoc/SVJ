<?php /* Rozpočet na rok. $y, $plan = ['income' => [kat => částka], 'expense' => …], $cmp = hosp_budget_compare(), $errors, $readonly. */
$val = function (string $kind, string $k) use ($plan) {
    $v = $plan[$kind][$k] ?? '';
    return is_numeric($v) && (float) $v > 0 ? number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2, ',', ' ') : (is_string($v) ? $v : '');
};
$m = fn($v) => hosp_money((float) $v); ?>
<div class="wrap page hosp">
  <header class="page-head row"><h1>Rozpočet na rok <?= $y ?></h1>
    <span class="actions no-print"><a class="btn btn-ghost" href="<?= url('/admin/hospodareni?rok=' . ($y - 1)) ?>">Hospodaření za rok <?= $y - 1 ?></a><button class="btn btn-ghost" type="button" data-print>Vytisknout / uložit jako PDF</button></span></header>
  <p class="lead">Plán příjmů a výdajů po kategoriích. Během roku web ukazuje, jak se plní (příjmy z plateb v bance, výdaje z Faktur a výdajů). Rozpočet pak jedním kliknutím dáte do programu shromáždění u zprávy o hospodaření za rok <?= $y - 1 ?>.</p>
  <p class="no-print"><a href="<?= url('/admin/hospodareni/rozpocet?rok=' . ($y - 1)) ?>">← <?= $y - 1 ?></a> · <a href="<?= url('/admin/hospodareni/rozpocet?rok=' . ($y + 1)) ?>"><?= $y + 1 ?> →</a></p>
  <?php if ($errors): ?><div class="flash flash-error" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach ?></ul></div><?php endif ?>
  <form method="post" action="<?= url('/admin/hospodareni/rozpocet') ?>" class="card"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
    <?php if (!$readonly): ?><p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/hospodareni/rozpocet?rok=' . $y . '&z=1') ?>">Předvyplnit podle skutečnosti roku <?= $y - 1 ?></a></p><?php endif ?>
    <div class="hosp-budget">
      <fieldset><legend>Příjmy</legend>
        <?php foreach (HOSP_INCOME as $k => $label): ?><label><?= e($label) ?> <input type="text" inputmode="decimal" name="income[<?= e($k) ?>]" value="<?= e($val('income', $k)) ?>" placeholder="0"<?= $readonly ? ' disabled' : '' ?>> <span class="muted">Kč</span></label><?php endforeach ?>
      </fieldset>
      <fieldset><legend>Výdaje</legend>
        <?php foreach (hosp_expense_cats() as $k => $label): ?><label><?= e($label) ?> <input type="text" inputmode="decimal" name="expense[<?= e($k) ?>]" value="<?= e($val('expense', $k)) ?>" placeholder="0"<?= $readonly ? ' disabled' : '' ?>> <span class="muted">Kč</span></label><?php endforeach ?>
      </fieldset>
    </div>
    <?php if (!$readonly): ?><p><button class="btn">Uložit rozpočet</button></p><?php endif ?>
  </form>
  <?php if ($cmp['has']): $bt = $cmp['totals']; ?>
  <section class="card" aria-labelledby="hosp-bud-h">
    <h2 id="hosp-bud-h">Plnění<?= (int) date('Y') === $y ? ' k dnešku' : '' ?></h2>
    <table class="table"><thead><tr><th></th><th>Plán</th><th>Skutečnost</th><th>Plnění</th></tr></thead><tbody>
      <?php foreach ($cmp['rows'] as $b): if ($b['plan'] == 0.0 && $b['actual'] == 0.0) { continue; } ?><tr><td data-label=""><?= $b['kind'] === 'income' ? 'Příjem' : 'Výdaj' ?>: <?= e($b['label']) ?></td>
        <td data-label="Plán"><?= $m($b['plan']) ?></td><td data-label="Skutečnost"><?= $m($b['actual']) ?></td>
        <td data-label="Plnění"><?php if ($b['pct'] === null): ?>–<?php else: ?><span class="<?= $b['kind'] === 'expense' && $b['pct'] > 100 ? 'is-debt' : '' ?>"><?= $b['pct'] ?> %</span><?php endif ?></td></tr><?php endforeach ?>
      <tr><th scope="row">Příjmy celkem</th><td data-label="Plán"><?= $m($bt['income']['plan']) ?></td><td data-label="Skutečnost"><?= $m($bt['income']['actual']) ?></td><td></td></tr>
      <tr><th scope="row">Výdaje celkem</th><td data-label="Plán"><?= $m($bt['expense']['plan']) ?></td><td data-label="Skutečnost"><?= $m($bt['expense']['actual']) ?></td><td></td></tr>
      <tr><th scope="row">Rozdíl (příjmy − výdaje)</th><td data-label="Plán"><?= $m($bt['income']['plan'] - $bt['expense']['plan']) ?></td><td data-label="Skutečnost"><?= $m($bt['income']['actual'] - $bt['expense']['actual']) ?></td><td></td></tr>
    </tbody></table>
  </section>
  <?php endif ?>
</div>
