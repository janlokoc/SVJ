<?php /* Konzole → Přehled: co čeká na Vás, služba v číslech, provoz a nejnovější weby (data: console_overview()). */ ?>
<div class="wrap page">
  <header class="page-head row"><h1>Přehled</h1>
    <span class="actions"><a class="btn" href="<?= url('/svj/nove') ?>">+ Nové společenství</a><a class="btn btn-ghost" href="<?= url('/obchod#kontakty') ?>">Zapsat kontakt</a></span></header>
  <?php $kokpit = function_exists('konzole_kokpit') ? konzole_kokpit(['numbers' => $numbers]) : null; if ($kokpit): require __DIR__ . '/_kokpit.php'; ?>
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
  <div class="ov-cols">
    <section class="card">
      <h2>Provoz</h2>
      <ul class="ov-facts">
        <?php if ($version !== ''): ?><li>Verze služby <strong><?= e($version) ?></strong> · <a href="<?= url('/provoz') ?>">Servisní okno a verze</a></li><?php endif ?>
        <li><?= $live ? '<strong>Probíhá online shromáždění</strong> – nasazení počká, až skončí.' : 'Žádné online shromáždění právě neprobíhá.' ?></li>
        <li><?= $maint ? 'Ohlášené servisní okno ' . e(cz_datetime($maint['from'])) . ' – ' . e(cz_datetime($maint['to'])) . '.' : 'Žádné servisní okno není ohlášené.' ?></li>
        <li><a href="<?= url('/pomale') ?>">Pomalé požadavky</a> · <a href="<?= url('/zaznamy') ?>">Záznamy</a></li>
      </ul>
    </section>
    <section class="card">
      <h2>Nejnovější weby</h2>
      <?php if ($latest): ?><ul class="ov-facts"><?php foreach ($latest as $t): ?><li><a href="<?= url('/svj/' . $t['slug']) ?>"><?= e($t['name']) ?></a> <small class="muted"><?= e(cz_date(substr((string) $t['created_at'], 0, 10))) ?></small></li><?php endforeach ?></ul>
      <?php else: ?><p class="muted">Zatím žádný web.</p><?php endif ?>
    </section>
  </div>
</div>
