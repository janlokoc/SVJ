<?php $id = (int) $task['id']; $dis = $ro ? ' disabled' : ''; $base = '/admin/ukoly/' . $id . '/akce'; ?>
<div class="wrap page narrow task-detail">
  <p class="crumbs"><a href="<?= url('/admin/ukoly') ?>">← Úkoly a usnesení</a></p>
  <h1><?= $id ? e($task['title']) : 'Nový úkol' ?><?php if ($id && (int) $task['done']): ?> <span class="status status-done">hotovo</span><?php elseif ($id && task_overdue($task)): ?> <span class="tag tag-late">po termínu</span><?php endif ?></h1>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($ro): ?><p class="callout">Kontrolní komise vidí úkol jen pro čtení.</p><?php endif ?>
  <?php if ($links): ?><ul class="plain-list task-links"><?php foreach ($links as [$label, $href]): ?><li><a href="<?= url($href) ?>"><?= e($label) ?></a></li><?php endforeach ?></ul><?php endif ?>

  <?php if ($id && !$ro): ?>
  <div class="task-quick">
    <form method="post" action="<?= url($base) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="done"><input type="hidden" name="done" value="<?= (int) $task['done'] ? '0' : '1' ?>">
      <button class="btn btn-small<?= (int) $task['done'] ? ' btn-ghost' : '' ?>" type="submit"><?= (int) $task['done'] ? 'Znovu otevřít' : 'Označit jako hotové' ?></button></form>
    <?php if (function_exists('cm_ready') && !(int) $task['done']): ?>
      <?php if ((int) $task['proposed'] && !(int) $task['cm_scheduled']): ?>
        <form method="post" action="<?= url($base) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="unpropose"><button class="btn btn-small btn-ghost" type="submit">Zrušit návrh do programu schůze výboru</button></form>
      <?php elseif (!(int) $task['cm_scheduled']): ?>
        <form method="post" action="<?= url($base) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="propose"><button class="btn btn-small btn-ghost" type="submit">Navrhnout do programu příští schůze výboru</button></form>
      <?php endif ?>
    <?php endif ?>
  </div>
  <?php if ((int) $task['proposed'] && !(int) $task['cm_scheduled']): ?><p class="hint">Navrženo do programu příští schůze výboru<?= $next ? ' (' . e(cz_date($next['meet_date'])) . ')' : '' ?> – při přípravě schůze se nabídne k zařazení.</p><?php endif ?>
  <?php endif ?>

  <form method="post" action="<?= url($id ? '/admin/ukoly/' . $id : '/admin/ukoly/novy') ?>" class="card form">
    <?= csrf_field() ?>
    <?php foreach (['ticket_id' => 'zavada', 'cm_item_id' => 'bod', 'motion_id' => 'usneseni'] as $col => $kind): if (!empty($from[$col])): ?><input type="hidden" name="from_<?= $kind ?>" value="<?= (int) $from[$col] ?>"><?php endif; endforeach ?>
    <label>Co je potřeba udělat <input type="text" name="title" value="<?= e($task['title']) ?>" maxlength="250" required<?= $dis ?>></label>
    <div class="form-row">
      <label>Kdo to má na starosti <select name="assignee_id"<?= $dis ?>><option value="0">—</option>
        <?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $task['assignee_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach ?></select></label>
      <label>Termín <input type="date" name="due_date" value="<?= e((string) $task['due_date']) ?>"<?= $dis ?>></label>
      <label>Připomenout dní předem <input type="number" name="remind_days" min="0" max="60" value="<?= (int) $task['remind_days'] ?>"<?= $dis ?>></label>
    </div>
    <?php if ($id && (int) $task['assignee_id'] === 0 && trim((string) $task['assignee']) !== ''): ?><p class="hint">Dříve zapsáno: „<?= e($task['assignee']) ?>“. Vyberte řešitele ze seznamu, aby mu chodily připomínky.</p><?php endif ?>
    <p class="hint">Řešiteli přijde e-mail zvolený počet dní před termínem a v den termínu (0 = jen v den termínu). V seznamu jsou správci webu a lidé s funkcí ve společenství.</p>
    <label>Z čeho úkol vzešel <small class="muted">(usnesení, schůze, závada)</small> <input type="text" name="source" value="<?= e($task['source']) ?>" maxlength="250"<?= $dis ?>></label>
    <label>Popis <textarea name="note" rows="3" maxlength="5000"<?= $dis ?>><?= e((string) $task['note']) ?></textarea></label>
    <?php if (!$ro): $aiTarget = 'textarea[name=note]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; endif ?>
    <?php if ($id): ?><label class="check"><input type="checkbox" name="done" value="1"<?= (int) $task['done'] ? ' checked' : '' ?><?= $dis ?>> Hotovo</label><?php endif ?>
    <?php if (!$ro): ?><div class="actions"><button class="btn btn-big" type="submit"><?= $id ? 'Uložit úkol' : 'Založit úkol' ?></button><a class="btn btn-ghost" href="<?= url('/admin/ukoly') ?>">Zpět</a></div><?php endif ?>
  </form>

  <?php if ($id): ?>
  <section class="card task-section" id="podukoly">
    <h2>Podúkoly</h2>
    <?php if (!$items): ?><p class="muted">Úkol můžete rozdělit na jednotlivé kroky a odškrtávat je.</p><?php else: ?>
    <ul class="task-checklist">
      <?php foreach ($items as $it): ?>
      <li class="<?= (int) $it['done'] ? 'is-done' : '' ?>">
        <?php if ($ro): ?><span class="task-box" aria-hidden="true"><?= (int) $it['done'] ? '☑' : '☐' ?></span> <?= e($it['text']) ?><?= (int) $it['done'] ? ' <span class="sr-only">(hotovo)</span>' : '' ?>
        <?php else: ?>
        <form method="post" action="<?= url($base) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="item-toggle"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>"><input type="hidden" name="done" value="<?= (int) $it['done'] ? '0' : '1' ?>">
          <button class="task-check" type="submit" aria-pressed="<?= (int) $it['done'] ? 'true' : 'false' ?>"><span class="task-box" aria-hidden="true"><?= (int) $it['done'] ? '☑' : '☐' ?></span> <?= e($it['text']) ?></button></form>
        <form method="post" action="<?= url($base) ?>" class="inline-form" data-confirm="Smazat podúkol?"><?= csrf_field() ?><input type="hidden" name="do" value="item-delete"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>"><button class="link-danger" type="submit" aria-label="Smazat podúkol <?= e($it['text']) ?>">smazat</button></form>
        <?php endif ?>
      </li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
    <?php if (!$ro): ?>
    <form method="post" action="<?= url($base) ?>" class="form-row task-add"><?= csrf_field() ?><input type="hidden" name="do" value="item-add">
      <label class="grow">Nový podúkol <input type="text" name="text" maxlength="300" required placeholder="např. Poptat tři nabídky"></label>
      <div class="actions"><button class="btn btn-small" type="submit">Přidat podúkol</button></div></form>
    <?php endif ?>
  </section>

  <section class="card task-section" id="prilohy">
    <h2>Přílohy</h2>
    <?php if (!$files): ?><p class="muted">Nabídky, fotografie, smlouvy k úkolu.</p><?php else: ?>
    <ul class="plain-list">
      <?php foreach ($files as $f): ?>
      <li><a href="<?= url('/admin/ukoly/priloha/' . $f['id']) ?>" target="_blank" rel="noopener"><?= icon('doc') ?> <?= e($f['original_name']) ?></a> <small class="muted"><?= cz_datetime($f['created_at']) ?></small>
        <?php if (!$ro): ?><form method="post" action="<?= url($base) ?>" class="inline-form" data-confirm="Smazat přílohu?"><?= csrf_field() ?><input type="hidden" name="do" value="file-delete"><input type="hidden" name="file_id" value="<?= (int) $f['id'] ?>"><button class="link-danger" type="submit">smazat</button></form><?php endif ?></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
    <?php if (!$ro): ?>
    <form method="post" action="<?= url($base) ?>" enctype="multipart/form-data" class="form-row task-add"><?= csrf_field() ?><input type="hidden" name="do" value="file-add">
      <label class="grow">Přidat soubory <input type="file" name="files[]" multiple accept=".<?= implode(',.', ALLOWED_EXT) ?>" required></label>
      <div class="actions"><button class="btn btn-small" type="submit">Nahrát soubory</button></div></form>
    <?php endif ?>
  </section>

  <section class="card task-section" id="poznamky">
    <h2>Poznámky</h2>
    <?php if (!$notes): ?><p class="muted">Průběh řešení – co se zjistilo, s kým se mluvilo.</p><?php else: ?>
    <ol class="plain-list task-notes">
      <?php foreach ($notes as $n): ?><li><small class="muted"><?= cz_datetime($n['at']) ?> · <?= e($n['user_name'] !== '' ? $n['user_name'] : 'Web') ?></small><div class="prose"><?= format_text((string) $n['text']) ?></div></li><?php endforeach ?>
    </ol>
    <?php endif ?>
    <?php if (!$ro): ?>
    <form method="post" action="<?= url($base) ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="note-add">
      <label>Nová poznámka <textarea name="text" rows="2" maxlength="5000" required></textarea></label>
      <div class="actions"><button class="btn btn-small" type="submit">Přidat poznámku</button></div></form>
    <?php endif ?>
  </section>

  <?php if (!$ro): ?>
  <form method="post" action="<?= url('/admin/ukoly/' . $id . '/smazat') ?>" data-confirm="Opravdu smazat úkol včetně podúkolů, příloh a poznámek?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat úkol</button></form>
  <?php endif ?>
  <?php endif ?>
</div>
