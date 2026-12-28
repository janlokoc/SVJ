<?php /* Modul G: nabídka jednorázového hlasování ve formuláři nového hlasování, když web vyčerpal limit edice Zdarma. */
$voteT = plan_managed() ? plan_tenant() : null;
if (shop_shown() && $voteT && plan_limit_error('polls') !== null && vote_offerable($voteT)): $voteP = vote_payment($voteT); ?>
  <div class="card card-soft vote-offer" id="jednorazove-hlasovani">
    <h2>Jednorázové hlasování</h2>
    <?php if ($voteP): ?>
      <p>Jednorázové hlasování máte objednané<?= $voteP['status'] === 'claimed' ? ' a platbu jste nahlásili jako odeslanou' : '' ?>. Hlasování navíc zapneme po připsání platby.</p>
      <div class="actions"><a class="btn" href="<?= url('/admin/hlasovani/jednorazove') ?>">Platební údaje</a></div>
    <?php else: $voteOk = function_exists('credit_enough') && credit_enough($voteT['slug'], vote_price() * 100); ?>
      <p>Edice Zdarma má limit <?= plan_limit_of('free', 'polls') ?> shromáždění a hlasování za rok. Bez předplatného můžete vypsat <strong>jedno hlasování navíc za <?= money_czk(vote_price()) ?></strong><?= bez_dph(' <small class="muted">(bez DPH)</small>') ?> z kreditu služeb; vypsat ho můžete do <?= VOTE_PASS_DAYS ?> dní.</p>
      <div class="actions">
        <?php if ($voteOk): ?><form method="post" action="<?= url('/admin/hlasovani/jednorazove') ?>" data-confirm="Strhnout <?= e(money_czk(vote_price())) ?> z kreditu služeb za jedno hlasování navíc?"><?= csrf_field() ?><input type="hidden" name="action" value="buy"><button class="btn" type="submit">Koupit z kreditu služeb (<?= money_czk(vote_price()) ?>)</button></form>
        <?php else: ?><p class="hint">Kredit služeb nestačí (zůstatek <?= function_exists('credit_money') ? e(credit_money(credit_balance_h($voteT['slug']))) : '0 Kč' ?>).</p><a class="btn" href="<?= url('/admin/kredit') ?>#dobit">Dobít kredit služeb</a><?php endif ?>
        <a class="btn btn-ghost" href="<?= url('/admin/predplatne') ?>">Nebo předplatné Standard</a>
      </div>
    <?php endif ?>
  </div>
<?php endif ?>
