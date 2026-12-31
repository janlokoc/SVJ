<?php /* schůze očima člena. $kind, $o, $ev, $mine (moje záznamy s účastí), $docs, $quorum */ ?>
<div class="wrap page narrow">
  <header class="page-head"><p class="crumbs"><a href="<?= url('/terminy') ?>">← Termíny</a></p>
    <h1><?= e($ev['title']) ?></h1><p class="lead"><?= e(cz_date($ev['event_date'], true) . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '') . ', ' . $ev['place']) ?></p></header>
  <p class="actions"><a class="btn btn-small btn-ghost" href="<?= url('/terminy/' . $ev['id'] . '.ics') ?>">Přidat do kalendáře</a></p>
  <?php if ($ev['event_date'] >= date('Y-m-d')): foreach ($mine as $m): ?>
  <form method="post" action="<?= url('/terminy/' . $ev['id'] . '/ucast') ?>" class="card form"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $m['id'] ?>">
    <h2>Přijdete?</h2>
    <?php if ($m['status'] !== 'none'): ?><p>Zaznamenáno: <strong><?= e(RSVP[$m['status']] ?? '') ?></strong></p><?php endif ?>
    <label>Kdo Vás zastoupí <small class="muted">(jen když nepřijdete sami)</small> <input type="text" name="proxy_name" value="<?= e($m['proxy']) ?>" maxlength="190"></label>
    <div class="actions"><?php foreach (RSVP as $k => $label): ?><button class="btn<?= $m['status'] === $k ? '' : ' btn-ghost' ?>" type="submit" name="status" value="<?= $k ?>"><?= $label ?></button><?php endforeach ?></div>
    <p class="hint"><?= $m['votes'] === 1 ? 'Máte 1 hlas.' : 'Máte hlasů: ' . $m['votes'] . '.' ?> <?= e($quorum) ?></p>
  </form>
  <?php endforeach; endif ?>
  <?php if ($ev['program'] !== ''): ?><h2>Program</h2><div class="prose"><?= format_text($ev['program'], true) ?></div><?php endif ?>
  <?php if ($docs): ?><h2>Podklady</h2><?php require dirname(__DIR__, 2) . '/_doclist.php'; ?><?php endif ?>
  <?php if (is_admin()): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/schuze' . (obor_live() ? '/' . $ev['id'] : '')) ?>">Příprava schůze (<?= e($o['board']) ?>)</a></p><?php endif ?>
</div>
