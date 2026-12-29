<?php /** Ceny České pošty a cena dopisů pro domy. @var array $changes @var ?array $next */
$dearer = (bool) array_filter($changes, fn($c, $t) => $c['h'] > dopis_cost_h($t), ARRAY_FILTER_USE_BOTH); ?>
<div class="wrap page">
  <header class="page-head"><h1>Ceny pošty</h1></header>
  <p class="lead">U každého odeslaného dopisu web porovná, kolik si pošta účtovala. Když se cena změní, dostanete e-mail a tady návrh nové ceny pro domy. Sama se nezmění.</p>
  <?php if ($next): ?><p class="callout"><strong>Ohlášená změna.</strong> <?= e(dopis_price_next_text()) ?></p><?php endif ?>
  <?php if ($changes): ?>
  <form method="post" class="card form"<?= $dearer ? ' data-confirm="Potvrdit nové ceny? Zdražení oznámíme domům, které dopisy posílají, e-mailem."' : '' ?>><?= csrf_field() ?>
    <h2>Pošta změnila cenu</h2>
    <?php foreach ($changes as $t => $c): ?>
    <label><?= e(DOPIS_TYPES[$t][0]) ?> dopis, cena pro domy (Kč) <input type="text" inputmode="decimal" name="price_<?= $t ?>" required value="<?= e(str_replace('.', ',', (string) (dopis_price_suggest($t, $c['h']) / 100))) ?>"></label>
    <p class="hint">Pošta teď účtuje <?= e(credit_money($c['h'])) ?>, dosud <?= e(credit_money(dopis_cost_h($t))) ?>. Domy platí <?= e(credit_money(dopis_price_setting("dopis_price_{$t}_h"))) ?>. Zjištěno z dopisu <?= e(cz_date($c['on'])) ?>.</p>
    <?php endforeach ?>
    <p>Zdražení začne platit za <?= DOPIS_NOTICE_DAYS ?> dní, protože ho podle obchodních podmínek oznamujeme předem. Zlevnění platí hned. Když cenu měnit nechcete, vyplňte tu dosavadní.</p>
    <button class="btn" type="submit"<?= $next ? ' disabled' : '' ?>>Potvrdit ceny</button>
    <?php if ($next): ?><p class="hint">Potvrdit půjde, až začne platit předchozí ohlášená změna.</p><?php endif ?>
  </form>
  <?php endif ?>
  <section class="card"><h2>Dnešní ceny za jeden list</h2>
    <table class="table"><thead><tr><th>Druh</th><th class="num">Pošta s DPH</th><th class="num">Domy<?= bez_dph() ?></th></tr></thead><tbody>
    <?php foreach (DOPIS_TYPES as $t => [$label]): ?><tr>
      <td data-label="Druh"><strong><?= e($label) ?></strong></td>
      <td data-label="Pošta s DPH" class="num"><?= e(credit_money(dopis_cost_h($t))) ?></td>
      <td data-label="Domy<?= bez_dph() ?>" class="num"><?= e(credit_money(dopis_price_setting("dopis_price_{$t}_h"))) ?></td>
    </tr><?php endforeach ?></tbody></table>
    <p class="hint">Ceny pošty jsou z její odpovědi z 29. 12. 2026, dokud nepřijde první dopis s jinou cenou. Cenu pro domy změníte i ručně v <a href="<?= url('/cenik-edice') ?>">Ceníku a edicích</a>, zdražení pak ale domům oznamte sami 30 dní předem.</p>
  </section>
</div>
