<div class="wrap page narrow">
  <header class="page-head"><h1>Rezervace</h1><?php if ($resources): ?><p class="lead">Rezervace společných prostor a věcí v domě.</p><?php endif ?></header>
  <?php require __DIR__ . '/_errors.php'; ?>
  <?php if (!$resources): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady si zamluvíte společné prostory', 'text' => 'Až výbor nabídne třeba sušárnu nebo společenskou místnost, vyberete si tu volný čas.', 'rows' => ['Volno', 'Rezervováno', 'Volno'], 'href' => '/admin/prostory/novy', 'label' => 'Přidat první prostor']) ?><?php else: ?>
  <form method="post" action="<?= url('/rezervace') ?>" class="card form">
    <h2>Nová rezervace</h2>
    <?= csrf_field() ?>
    <label>Co <select name="resource_id" id="res-resource"><?php foreach ($resources as $r): ?><option value="<?= $r['id'] ?>"<?= (int) post('resource_id') === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach ?></select></label>
    <div class="form-row">
      <label>Den (první) <input type="date" name="res_date" value="<?= e(post('res_date') ?: date('Y-m-d')) ?>" min="<?= date('Y-m-d') ?>" required></label>
      <label>Poslední den <small class="muted">(jen u rezervace na více dní)</small> <input type="date" name="res_date_to" value="<?= e(post('res_date_to')) ?>" min="<?= date('Y-m-d') ?>"></label>
      <label>Od <input type="time" name="time_from" value="<?= e(post('time_from')) ?>" required></label>
      <label>Do <input type="time" name="time_to" value="<?= e(post('time_to')) ?>" required></label>
    </div>
    <p class="hint">Potřebujete prostor na víc dní po sobě? Vyplňte i poslední den – čas od–do pak platí pro každý den zvlášť. Najednou lze rezervovat nejvýše 14 dní.</p>
    <label>Poznámka (nepovinné) <input type="text" name="note" value="<?= e(post('note')) ?>" maxlength="255"></label>
    <button class="btn" type="submit">Rezervovat</button>
    <?php foreach ($resources as $r): if ($r['note']): ?><p class="hint"><strong><?= e($r['name']) ?>:</strong> <?= e($r['note']) ?></p><?php endif; endforeach ?>
  </form>
  <?php endif ?>
  <?php if ($resources || $rows): ?><h2>Nadcházející rezervace</h2><?php endif ?>
  <?php if (!$resources && !$rows): elseif (!$rows): ?><p class="empty">Žádná rezervace.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Den</th><th>Čas</th><th>Co</th><th>Kdo</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td data-label="Den"><strong><?= cz_date($r['res_date']) ?></strong> <small class="muted"><?= weekday_name((int) date('w', strtotime($r['res_date']))) ?></small></td>
        <td data-label="Čas"><?= e($r['time_from']) ?>–<?= e($r['time_to']) ?></td><td data-label="Co"><?= e($r['resource']) ?><?= $r['note'] ? '<br><small class="muted">' . e($r['note']) . '</small>' : '' ?></td>
        <td data-label="Kdo"><?= e(author_label($r)) ?></td>
        <td class="t-actions"><?php if ((int) $r['user_id'] === (int) user()['id']): ?><form method="post" action="<?= url('/rezervace/' . $r['id'] . '/zrusit') ?>" data-confirm="Zrušit tuto rezervaci?"><?= csrf_field() ?><button class="link-danger" type="submit">Zrušit rezervaci</button></form><?php endif ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</div>
