<?php /* Žádost – výbor: $z, $files, $current (co je teď v evidenci). */
$applies = ZADOST_TYPES[$z['type']][3]; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/zadosti') ?>">← Žádosti obyvatel</a></p>
  <header class="page-head"><h1><?= e(zadost_title($z)) ?></h1>
    <p><span class="status status-zad-<?= e($z['status']) ?>"><?= e(zadost_status_label($z)) ?></span></p></header>
  <section class="card">
    <dl class="zad-values">
      <dt>Podal(a)</dt><dd><?= e((string) $z['user_name']) ?> <small class="muted">(<?= ($z['user_kind'] ?? '') === 'tenant' ? 'nájemník' : 'vlastník' ?>, <?= e((string) $z['user_email']) ?>)</small></dd>
      <?php if ($z['unit'] !== ''): ?><dt>Jednotka</dt><dd><?= e($z['unit']) ?></dd><?php endif ?>
      <dt>Odesláno</dt><dd><?= e(cz_datetime($z['created_at'])) ?></dd>
      <?php foreach (zadost_rows($z) as [$label, $text]): ?><dt><?= e($label) ?></dt><dd><?= nl2br(e($text)) ?></dd><?php endforeach ?>
      <?php if ($applies && $z['status'] === 'new'): ?><dt>Teď v evidenci</dt><dd class="muted"><?= nl2br(e($current)) ?></dd><?php endif ?>
    </dl>
    <?php if ($files): ?><p>Přílohy: <?php foreach ($files as $i => $f): ?><?= $i ? ', ' : '' ?><a href="<?= url('/zadosti/priloha/' . $f['id']) ?>"><?= e($f['original_name']) ?></a><?php endforeach ?></p><?php endif ?>
  </section>
  <?php if ($z['status'] === 'new'): ?>
  <form method="post" action="<?= url('/admin/zadosti/' . $z['id']) ?>" class="card form zad-decide">
    <?= csrf_field() ?>
    <h2>Vyřídit</h2>
    <label>Poznámka pro obyvatele <small class="muted">(u vrácení povinná)</small> <textarea name="note" rows="3" maxlength="1000"></textarea></label>
    <?php /* Jen uhlazení: žádost obyvatele (osobní údaje) se AI neposílá a pole má nejvýše 1000 znaků. */
    $aiTarget = 'textarea[name=note]'; $aiTasks = ['polish']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
    <div class="actions">
      <button class="btn" type="submit" name="action" value="approve"><?= $applies ? 'Schválit a zapsat do evidence' : 'Vyřízeno' ?></button>
      <button class="btn btn-ghost" type="submit" name="action" value="return">Vrátit obyvateli</button>
    </div>
    <?php if ($applies): ?><p class="hint">Po schválení se do evidence zapíše hodnota z žádosti (místo údaje „Teď v evidenci“). Obyvatel dostane e-mail.</p><?php endif ?>
  </form>
  <?php else: ?>
  <section class="card">
    <h2><?= $z['status'] === 'returned' ? 'Vráceno' : 'Vyřízeno' ?></h2>
    <p><?= e(cz_datetime($z['decided_at'])) ?><?= $z['decided_name'] ? ' · ' . e($z['decided_name']) : '' ?></p>
    <?php if ($z['applied'] !== ''): ?><p>Zapsáno do evidence: <?= e($z['applied']) ?></p><?php endif ?>
    <?php if ($z['note'] !== ''): ?><p>Poznámka: <?= nl2br(e($z['note'])) ?></p><?php endif ?>
  </section>
  <?php endif ?>
</div>
