<?php /* Konzole → Přehled: kokpit (Čeká na Vás, cesta k zákazníkovi, Co běží samo) a služba v číslech (data: console_overview()).
   Karty Provoz a Nejnovější weby (12/2026) zrušeny: provoz je v Co běží samo, nové weby v čísle „+N za 30 dní“ a v Zákaznících. */ ?>
<div class="wrap page">
  <header class="page-head row"><h1>Přehled</h1>
    <span class="actions"><a class="btn" href="<?= url('/svj/nove') ?>">+ Nové společenství</a><a class="btn btn-ghost" href="<?= url('/obchod#kontakty') ?>">Zapsat kontakt</a></span></header>
  <?php $kokpit = function_exists('konzole_kokpit') ? konzole_kokpit(['numbers' => $numbers, 'version' => $version, 'live' => $live, 'maint' => $maint]) : null; if ($kokpit): require __DIR__ . '/_kokpit.php'; ?>
  <h2 class="kok-stats-h">Služba v číslech</h2>
  <?php else: ?>
  <section class="card ov-waiting">
    <h2>Čeká na Vás</h2>
    <?php if ($waiting): ?>
    <ul class="ov-list"><?php foreach ($waiting as [$n, $what, $href]): ?><li><a href="<?= url($href) ?>"><span class="ov-n"><?= $n ?></span> <?= e($what) ?></a></li><?php endforeach ?></ul>
    <?php else: ?><p class="muted">Nic nečeká – hlášení, platby, příprava webů i návrhy jsou vyřízené.</p><?php endif ?>
  </section>
  <?php endif ?>
  <section class="ov-numbers" aria-label="Služba v číslech">
    <a class="card ov-num" href="<?= url('/') ?>"><span>Weby SVJ</span><strong><?= $numbers['webs'] ?></strong><small>+<?= $numbers['new30'] ?> za 30 dní<?= $numbers['off'] ? ' · ' . $numbers['off'] . ' pozastaveno' : '' ?></small></a>
    <a class="card ov-num" href="<?= url('/') ?>"><span>Platí Premium</span><strong><?= $numbers['paid_premium'] ?></strong><small>Standard <?= $numbers['paid_standard'] ?><?= $numbers['grace'] ? ' · po splatnosti ' . $numbers['grace'] : '' ?></small></a>
    <a class="card ov-num" href="<?= url('/') ?>"><span>Zkoušejí</span><strong><?= $numbers['trial'] ?></strong><small>Zdarma <?= $numbers['basic'] ?></small></a>
    <a class="card ov-num" href="<?= url('/partneri') ?>"><span>Partneři</span><strong><?= $numbers['partners'] ?></strong><small>správcovské firmy</small></a>
  </section>
</div>
