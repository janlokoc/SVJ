<?php /* Žádost obyvatele: $z (zadost_get), $files. */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/zadosti') ?>">← Žádosti</a></p>
  <header class="page-head"><h1><?= e(zadost_title($z)) ?></h1>
    <p><span class="status status-zad-<?= e($z['status']) ?>"><?= e(zadost_status_label($z)) ?></span></p></header>
  <section class="card">
    <dl class="zad-values">
      <?php if ($z['unit'] !== ''): ?><dt>Jednotka</dt><dd translate="no"><?= e($z['unit']) ?></dd><?php endif ?>
      <dt>Odesláno</dt><dd><?= e(cz_datetime($z['created_at'])) ?></dd>
      <?php foreach (zadost_rows($z) as [$label, $text]): ?><dt><?= e($label) ?></dt><dd translate="no"><?= nl2br(e($text)) ?></dd><?php endforeach ?>
    </dl>
    <?php if ($files): ?><p>Přílohy: <?php foreach ($files as $i => $f): ?><?= $i ? ', ' : '' ?><a href="<?= url('/zadosti/priloha/' . $f['id']) ?>" translate="no"><?= e($f['original_name']) ?></a><?php endforeach ?></p><?php endif ?>
  </section>
  <?php if ($z['status'] === 'new'): ?>
    <p class="hint">Žádost čeká na vyřízení výborem. O výsledku Vám přijde e-mail.</p>
  <?php else: ?>
  <section class="card<?= $z['status'] === 'returned' ? '' : '' ?>">
    <h2><?= $z['status'] === 'returned' ? 'Výbor žádost vrátil' : 'Vyřízeno' ?></h2>
    <p><?= e(cz_datetime($z['decided_at'])) ?></p>
    <?php if ($z['note'] !== ''): ?><p translate="no"><?= nl2br(e($z['note'])) ?></p><?php endif ?>
    <?php if ($z['status'] === 'returned'): ?><p><a class="btn" href="<?= url('/zadosti/nova/' . $z['type']) ?>">Podat znovu</a></p><?php endif ?>
  </section>
  <?php endif ?>
</div>
