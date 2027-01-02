<?php /* Nová brigáda i její úprava a přihlášení. $ev, $b (null = ještě není), $f = ['tasks','safety'], $errors, $signups, $print */ $id = (int) $ev['id']; ?>
<div class="wrap page narrow<?= $print ? ' print-doc' : '' ?>">
  <p class="crumbs no-print"><a href="<?= url('/admin/brigady') ?>">← Brigády</a></p>
  <h1><?= $id ? e($ev['title']) : 'Nová brigáda' ?></h1>
  <?php if ($id): ?><p class="lead"><?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?><?= $ev['place'] ? ' · ' . e($ev['place']) : '' ?></p><?php endif ?>
  <?php if (!$print): ?>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <form method="post" action="<?= url('/admin/brigady/' . ($id ?: 'nova')) ?>" class="card form"><?= csrf_field() ?>
    <label>Název <input type="text" name="title" value="<?= e($ev['title']) ?>" required maxlength="200" placeholder="Např. Jarní brigáda"></label>
    <div class="form-row">
      <label>Datum <input type="date" name="event_date" value="<?= e($ev['event_date']) ?>" required></label>
      <label>Čas (nepovinné) <input type="time" name="event_time" value="<?= e($ev['event_time']) ?>"></label>
    </div>
    <label>Místo <input type="text" name="place" value="<?= e($ev['place']) ?>" maxlength="200" placeholder="Např. sraz před vchodem A"></label>
    <label>Co se bude dělat <small class="muted">(každý úkol na řádek; obyvatel si vybere)</small><textarea name="tasks" rows="5" maxlength="3000" placeholder="Hrabání listí na zahradě&#10;Úklid sklepa&#10;Natírání zábradlí"><?= e($f['tasks']) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=tasks]'; $aiTasks = ['polish']; $aiContext = 'Seznam úkolů na brigádu v domě, každý úkol na samostatný řádek bez odrážek.'; $aiFields = ['title' => 'Název']; require __DIR__ . '/../../admin/_ai.php'; unset($aiContext, $aiFields); ?>
    <details<?= $b ? ' open' : '' ?>><summary>Poučení o bezpečnosti (předvyplněné)</summary>
      <label><span class="sr-only">Poučení o bezpečnosti</span><textarea name="safety" rows="7" maxlength="4000"><?= e($f['safety']) ?></textarea>
      <small class="muted">Obyvatel ho při přihlášení potvrdí. Vzor upravte podle prací (žebříky, chemie, elektro…). Připomeňte si i pojištění odpovědnosti domu v části Smlouvy a pojištění.</small></label></details>
    <div class="actions"><button class="btn" type="submit"><?= $b ? 'Uložit brigádu' : 'Založit brigádu' ?></button>
      <?php if ($b): ?><a class="btn btn-ghost" href="<?= url('/admin/brigady/' . $id) ?>?tisk">Listina k tisku</a><a class="btn btn-ghost" href="<?= url('/terminy/' . $id) ?>#brigada">Jak to vidí obyvatelé</a><a class="btn btn-ghost" href="<?= url('/admin/aktuality/nova') ?>">Napsat o ní aktualitu</a><?php endif ?></div>
  </form>
  <?php if ($b): ?><form method="post" action="<?= url('/admin/brigady/' . $id) ?>" data-confirm="Zrušit brigádu i s přihláškami? Termín v kalendáři zůstane, smazat ho můžete v Termínech."><?= csrf_field() ?><input type="hidden" name="remove" value="1"><button class="link" type="submit">Zrušit brigádu</button></form><?php endif ?>
  <?php else: ?><p class="no-print"><button class="btn btn-small" type="button" data-print>Vytisknout</button></p><?php endif ?>
  <?php if ($b): ?>
  <h2>Přihlášení (<?= count($signups) ?>)</h2>
  <?php if ($signups): ?><table class="table print-table"><thead><tr><th>Jméno</th><th>Jednotka</th><th>Úkol</th><th>Poučení potvrzeno</th><?php if ($print): ?><th>Podpis</th><?php endif ?></tr></thead><tbody>
    <?php foreach ($signups as $s): ?><tr><td data-label="Jméno"><?= e($s['name']) ?></td><td data-label="Jednotka"><?= e((string) $s['units']) ?></td><td data-label="Úkol"><?= e($s['task'] !== '' ? $s['task'] : 'cokoli') ?></td><td data-label="Poučení potvrzeno"><?= e(cz_datetime(substr($s['safety_at'], 0, 16))) ?></td><?php if ($print): ?><td class="sign-cell"></td><?php endif ?></tr><?php endforeach ?>
  </tbody></table><?php else: ?><p class="empty">Zatím nikdo.</p><?php endif ?>
  <?php if ($print): ?><h2>Poučení o bezpečnosti</h2><p><?= nl2br(e((string) $b['safety'] !== '' ? $b['safety'] : BRIGADE_SAFETY_DEFAULT)) ?></p><?php endif ?>
  <?php endif ?>
</div>
