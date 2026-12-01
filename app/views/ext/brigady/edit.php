<?php /* Brigáda u termínu – nastavení a přihlášení. $ev, $b, $signups, $print */ ?>
<div class="wrap page narrow<?= $print ? ' print-doc' : '' ?>">
  <p class="crumbs no-print"><a href="<?= url('/admin/brigady') ?>">← Brigády</a></p>
  <h1><?= e($ev['title']) ?></h1>
  <p class="lead"><?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?><?= $ev['place'] ? ' · ' . e($ev['place']) : '' ?></p>
  <?php if (!$print): ?>
  <form method="post" action="<?= url('/admin/brigady/' . (int) $ev['id']) ?>" class="card form"><?= csrf_field() ?>
    <label>Úkoly <small class="muted">(každý na řádek; obyvatel si vybere)</small><textarea name="tasks" rows="5" maxlength="3000" placeholder="Hrabání listí na zahradě&#10;Úklid sklepa&#10;Natírání zábradlí"><?= e(implode("\n", $b['tasks'] ?? [])) ?></textarea></label>
    <label>Poučení o bezpečnosti <textarea name="safety" rows="7" maxlength="4000"><?= e($b ? ((string) $b['safety'] !== '' ? $b['safety'] : BRIGADE_SAFETY_DEFAULT) : BRIGADE_SAFETY_DEFAULT) ?></textarea>
      <small class="muted">Vzor – upravte podle prací (žebříky, chemie, elektro…). Připomeňte si i pojištění odpovědnosti domu v části Smlouvy a pojištění.</small></label>
    <div class="actions"><button class="btn" type="submit"><?= $b ? 'Uložit' : 'Zapnout brigádu' ?></button>
      <?php if ($b): ?><a class="btn btn-ghost" href="<?= url('/admin/brigady/' . (int) $ev['id']) ?>?tisk">Listina k tisku</a><a class="btn btn-ghost" href="<?= url('/terminy/' . (int) $ev['id']) ?>#brigada">Jak to vidí obyvatelé</a><?php endif ?></div>
  </form>
  <?php if ($b): ?><form method="post" action="<?= url('/admin/brigady/' . (int) $ev['id']) ?>" data-confirm="Zrušit brigádu u termínu i s přihláškami?"><?= csrf_field() ?><input type="hidden" name="remove" value="1"><button class="link" type="submit">Zrušit brigádu</button></form><?php endif ?>
  <?php else: ?><p class="no-print"><button class="btn btn-small" type="button" data-print>Vytisknout</button></p><?php endif ?>
  <?php if ($b): ?>
  <h2>Přihlášení (<?= count($signups) ?>)</h2>
  <?php if ($signups): ?><table class="table print-table"><thead><tr><th>Jméno</th><th>Jednotka</th><th>Úkol</th><th>Poučení potvrzeno</th><?php if ($print): ?><th>Podpis</th><?php endif ?></tr></thead><tbody>
    <?php foreach ($signups as $s): ?><tr><td><?= e($s['name']) ?></td><td><?= e((string) $s['units']) ?></td><td><?= e($s['task'] !== '' ? $s['task'] : 'cokoli') ?></td><td><?= e(cz_datetime(substr($s['safety_at'], 0, 16))) ?></td><?php if ($print): ?><td class="sign-cell"></td><?php endif ?></tr><?php endforeach ?>
  </tbody></table><?php else: ?><p class="empty">Zatím nikdo.</p><?php endif ?>
  <?php if ($print): ?><h2>Poučení o bezpečnosti</h2><p><?= nl2br(e((string) $b['safety'] !== '' ? $b['safety'] : BRIGADE_SAFETY_DEFAULT)) ?></p><?php endif ?>
  <?php endif ?>
</div>
