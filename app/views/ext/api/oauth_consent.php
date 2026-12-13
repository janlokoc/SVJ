<?php /* Souhlas správce s připojením aplikace (OAuth): $reqId, $clientName, $offer (nabízená oprávnění), $checked (předvybraná = čtení), $where, $known, $me, $personal (obyvatel – jen jeho jednotky). */ $personal = !empty($personal); ?>
<div class="wrap page narrow">
  <?php if ($personal): ?>
  <header class="page-head"><h1>Připojit aplikaci k údajům o Vašem bytě?</h1>
    <p class="lead">Aplikace <strong><?= e($clientName) ?></strong> žádá o přístup k údajům o Vašich jednotkách na webu <strong><?= e(site('name')) ?></strong>: záloha a stav plateb, poslední odečty a vyúčtování. Nic jiného z webu domu ani údaje sousedů neuvidí a nic nemůže měnit.</p></header>
  <?php else: ?>
  <header class="page-head"><h1>Připojit aplikaci k webu domu?</h1>
    <p class="lead">Aplikace <strong><?= e($clientName) ?></strong> žádá o přístup k datům webu <strong><?= e(site('name')) ?></strong>. Rozhodujete Vy – povolte jen to, co potřebuje.</p></header>
  <?php endif ?>
  <?php if (!$known): ?>
  <p class="callout"><strong>Tuto aplikaci neznáme.</strong> Po povolení se přístup předá na adresu <code><?= e($where) ?></code>. Pokračujte jen tehdy, pokud jste připojení sami právě spustili v aplikaci, které důvěřujete. Název aplikace si každý může zvolit sám – řiďte se adresou.</p>
  <?php else: ?>
  <p class="hint">Po povolení se přístup předá na: <strong><?= e($where) ?></strong>. Pokračujte, jen pokud jste připojení sami právě spustili.</p>
  <?php endif ?>
  <form method="post" action="<?= url('/oauth/authorize/' . $reqId) ?>" class="card form">
    <?= csrf_field() ?>
    <fieldset class="checks"><legend>Co aplikace smí</legend>
      <?php foreach ($offer as $s): $write = !str_ends_with($s, ':read'); ?>
      <label class="check"><input type="checkbox" name="scopes[]" value="<?= e($s) ?>"<?= in_array($s, $checked, true) ? ' checked' : '' ?>> <span><?= e(api_scope_label($s)) ?><?= $write ? ' <small class="status status-new">zápis</small>' : '' ?> <small class="muted"><code><?= e($s) ?></code></small></span></label>
      <?php endforeach ?>
    </fieldset>
    <?php if ($personal): ?><p class="hint">Připojení platí, dokud máte na webu účet a výbor osobní přístup nevypne. Kdykoli ho zrušíte na stránce Můj byt. Co aplikace s údaji udělá dál, se řídí jejími podmínkami.</p>
    <?php else: ?>
    <p class="hint">Čtení je předvybrané, zápis (mění web nebo oslovuje obyvatele) zaškrtněte jen vědomě. Osobní údaje obyvatel čtecí oprávnění nevracejí. Připojení platí, dokud jste správcem webu, a kdykoli ho zrušíte v Administrace → API a napojení.</p>
    <?php endif ?>
    <p class="hint">Přihlášen(a): <?= e($me['name']) ?> (<?= e($me['email']) ?>)</p>
    <div class="actions">
      <button class="btn" type="submit" name="do" value="allow">Povolit připojení</button>
      <button class="btn btn-ghost" type="submit" name="do" value="deny" formnovalidate>Odmítnout</button>
    </div>
  </form>
</div>
