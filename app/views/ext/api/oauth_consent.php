<?php /* Souhlas správce s připojením aplikace (OAuth): $reqId, $clientName, $offer (nabízená oprávnění), $checked (předvybraná = čtení), $where, $known, $me. */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Připojit aplikaci k webu domu?</h1>
    <p class="lead">Aplikace <strong><?= e($clientName) ?></strong> žádá o přístup k datům webu <strong><?= e(site('name')) ?></strong>. Rozhodujete Vy – povolte jen to, co potřebuje.</p></header>
  <?php if (!$known): ?>
  <p class="callout"><strong>Tuto aplikaci neznáme.</strong> Po povolení se přístup předá na adresu <code><?= e($where) ?></code>. Pokračujte jen tehdy, pokud jste připojení sami právě spustili v aplikaci, které důvěřujete. Název aplikace si každý může zvolit sám – řiďte se adresou.</p>
  <?php else: ?>
  <p class="hint">Po povolení se přístup předá na: <strong><?= e($where) ?></strong>. Pokračujte, jen pokud jste připojení sami právě spustili.</p>
  <?php endif ?>
  <form method="post" action="<?= url('/oauth/authorize/' . $reqId) ?>" class="card form">
    <?= csrf_field() ?>
    <fieldset class="checks"><legend>Co aplikace smí</legend>
      <?php foreach ($offer as $s): $write = !in_array($s, oauth_read_scopes(), true); ?>
      <label class="check"><input type="checkbox" name="scopes[]" value="<?= e($s) ?>"<?= in_array($s, $checked, true) ? ' checked' : '' ?>> <span><?= e(API_SCOPES[$s]) ?><?= $write ? ' <small class="status status-new">zápis</small>' : '' ?> <small class="muted"><code><?= e($s) ?></code></small></span></label>
      <?php endforeach ?>
    </fieldset>
    <p class="hint">Čtení je předvybrané, zápis (mění web nebo oslovuje obyvatele) zaškrtněte jen vědomě. Osobní údaje obyvatel čtecí oprávnění nevracejí. Připojení platí, dokud jste správcem webu, a kdykoli ho zrušíte v Administrace → API a napojení.</p>
    <p class="hint">Přihlášen(a): <?= e($me['name']) ?> (<?= e($me['email']) ?>)</p>
    <div class="actions">
      <button class="btn" type="submit" name="do" value="allow">Povolit připojení</button>
      <button class="btn btn-ghost" type="submit" name="do" value="deny" formnovalidate>Odmítnout</button>
    </div>
  </form>
</div>
