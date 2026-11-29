<?php /* Novinky / Co je nového: $rows (changelog), $admin (administrace domu), $unseen (kolik verzí bylo nových). */ ?>
<div class="wrap page narrow novinky">
  <?php if ($admin): ?><p class="crumbs"><a href="<?= url('/admin') ?>">← Přehled</a></p><?php endif ?>
  <header class="page-head"><h1><?= $admin ? 'Co je nového' : 'Novinky' ?></h1>
    <p class="lead">Co jsme ve službě zlepšili a opravili. Aktuální verze <strong><?= e(app_version()) ?></strong>. Běžné úpravy nasazujeme bez výpadku; větší změny jen v ohlášeném servisním okně.</p></header>
  <?php foreach ($rows as $i => $r): ?>
  <section class="card novinky-rel<?= $admin && $i < ($unseen ?? 0) ? ' is-new' : '' ?>">
    <h2><?= e($r['title']) ?><?= !empty($r['pending']) ? ' <span class="tag">jen na zkušebním webu</span>' : '' ?><?= $admin && $i < ($unseen ?? 0) ? ' <span class="tag">nové</span>' : '' ?></h2>
    <p class="muted">Verze <?= e($r['version']) ?> · <?= e(cz_date($r['date'])) ?></p>
    <ul class="novinky-items">
      <?php foreach ($r['items'] as [$kind, $text]): ?><li><span class="novinky-kind novinky-<?= e($kind) ?>"><?= e(CHANGELOG_KINDS[$kind] ?? $kind) ?></span> <?= e($text) ?></li><?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>
</div>
