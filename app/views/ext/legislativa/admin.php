<?php /* Legislativní novinky v administraci domu. $rows = law_for_house(). */
$open = array_values(array_filter($rows, fn($n) => $n['state'] === ''));
$closed = array_values(array_filter($rows, fn($n) => $n['state'] !== ''));
$card = function (array $n, bool $isOpen): void { ?>
  <article class="card law-notice<?= $n['severity'] === 'duty' ? ' law-notice-duty' : '' ?>" id="n<?= (int) $n['id'] ?>">
    <header class="law-notice-head">
      <h2><?= e($n['title']) ?></h2>
      <p class="law-meta">
        <span class="law-tag<?= $n['severity'] === 'duty' ? ' law-tag-duty' : '' ?>"><?= e(LAW_SEVERITY[$n['severity']] ?? '') ?></span>
        <?php if ($n['effective'] !== ''): ?><span>Účinnost od <strong><?= e(cz_date($n['effective'])) ?></strong></span><?php endif ?>
        <?php if ($n['severity'] === 'duty' && $n['due'] !== ''): ?><span>Termín pro výbor <strong><?= e(cz_date($n['due'])) ?></strong><?= $isOpen && $n['due'] < date('Y-m-d') ? ' <span class="status status-new">po termínu</span>' : '' ?></span><?php endif ?>
        <span class="muted">Zveřejněno <?= e(cz_date(substr((string) $n['published_at'], 0, 10))) ?></span>
      </p>
    </header>
    <div class="law-body"><?= nl2br(e($n['body']), false) ?></div>
    <?php if ($n['steps'] !== ''): ?><h3>Co má výbor udělat</h3><div class="law-steps"><?= nl2br(e($n['steps']), false) ?></div><?php endif ?>
    <?php if ($n['source_url'] !== '' || $n['source_label'] !== ''): ?>
    <p class="law-source">Zdroj: <?php if ($n['source_url'] !== ''): ?><a href="<?= e($n['source_url']) ?>" rel="noopener noreferrer"><?= e($n['source_label'] !== '' ? $n['source_label'] : $n['source_url']) ?></a><?php else: ?><?= e($n['source_label']) ?><?php endif ?></p>
    <?php endif ?>
    <div class="law-actions">
      <?php if ($isOpen): ?>
        <?php foreach (LAW_HOUSE_STATES as $st => $label): ?>
        <form method="post" action="<?= url('/admin/novinky-legislativa') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><input type="hidden" name="state" value="<?= e($st) ?>">
          <button class="btn btn-small<?= $st === 'done' ? '' : ' btn-ghost' ?>" type="submit"><?= e($label) ?></button></form>
        <?php endforeach ?>
      <?php else: ?>
        <span class="status status-done"><?= e(LAW_HOUSE_STATES[$n['state']] ?? '') ?></span><?php if ($n['state_at'] !== ''): ?> <small class="muted"><?= e(cz_date(substr($n['state_at'], 0, 10))) ?></small><?php endif ?>
        <form method="post" action="<?= url('/admin/novinky-legislativa') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><input type="hidden" name="state" value="">
          <button class="link" type="submit">Vrátit mezi nevyřízené</button></form>
      <?php endif ?>
    </div>
  </article>
<?php }; ?>
<div class="wrap page law-page">
  <header class="page-head"><h1>Legislativní novinky</h1>
    <p class="lead">Změny zákonů a vyhlášek, které se týkají Vašeho společenství. Připravuje je provozovatel služby; každou si přečtěte a označte, zda je vyřízená, nebo se Vás netýká.</p></header>
  <?php if (!$rows): ?><p class="empty">Zatím žádná novinka.</p><?php endif ?>
  <?php if ($rows && !$open): ?><p class="empty">Všechny novinky máte vyřízené.</p><?php endif ?>
  <?php foreach ($open as $n) { $card($n, true); } ?>
  <?php if ($closed): ?>
  <details class="law-closed"<?= $open ? '' : ' open' ?>><summary>Vyřízené a netýkající se (<?= count($closed) ?>)</summary>
    <?php foreach ($closed as $n) { $card($n, false); } ?>
  </details>
  <?php endif ?>
</div>
