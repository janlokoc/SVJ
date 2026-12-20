<?php
/** @var array $item @var array $d @var string $runAt @var array $errors @var array $docs @var array $rcptCounts */
$isPost = $item['kind'] === 'post';
?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/naplanovano') ?>">← Naplánované odeslání</a></p>
  <h1><?= e($title) ?></h1>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <?php if ($isPost): ?>
      <label>Nadpis <input type="text" name="title" value="<?= e((string) $d['title']) ?>" maxlength="200" required></label>
      <label>Text <textarea name="body" rows="10"><?= e((string) ($d['body'] ?? '')) ?></textarea></label>
      <div class="form-row"><?php $current = (string) ($d['visibility'] ?? 'public'); require __DIR__ . '/../../admin/_vis.php'; ?></div>
      <label class="check"><input type="checkbox" name="pinned"<?= !empty($d['pinned']) ? ' checked' : '' ?>> Důležité – připnout nahoru</label>
      <label class="check"><input type="checkbox" name="mail"<?= !empty($d['mail']) ? ' checked' : '' ?>> Při zveřejnění rozeslat e-mailem obyvatelům</label>
      <?php if ($docs): ?><p class="hint">Přílohy: <?= e(implode(', ', $docs)) ?>. Přílohy změníte až u zveřejněné aktuality.</p><?php endif ?>
    <?php else: ?>
      <?php $rcptWho = (string) ($d['audience'] ?? 'owners'); $rcptWhere = (string) ($d['scope'] ?? ''); $rcptWhoSelect = true; require __DIR__ . '/_recipients.php'; ?>
      <label>Předmět <input type="text" name="subject" value="<?= e((string) $d['subject']) ?>" maxlength="150" required></label>
      <label>Text zprávy <textarea name="body" rows="12" required><?= e((string) $d['body']) ?></textarea></label>
    <?php endif ?>
    <label><?= $isPost ? 'Zveřejnit' : 'Odeslat' ?> (den a čas) <input type="datetime-local" name="run_at" value="<?= e(str_replace(' ', 'T', substr($runAt, 0, 16))) ?>" min="<?= e(date('Y-m-d\TH:i', time() + 300)) ?>" required></label>
    <p class="hint"><?= e(sched_delay_note()) ?></p>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit změny</button><a class="btn btn-ghost" href="<?= url('/admin/naplanovano') ?>">Zpět bez uložení</a></div>
  </form>
</div>
