<div class="wrap page">
  <header class="page-head row"><h1>Úkoly a usnesení</h1>
    <span class="actions"><?php if (function_exists('cm_ready')): ?><a class="btn btn-ghost" href="<?= url('/admin/schuze-vyboru') ?>">Schůze výboru<?= $proposals ? ' (' . (int) $proposals . ' návrhů do programu)' : '' ?></a><?php endif ?>
      <?php if (!$ro): ?><a class="btn" href="<?= url('/admin/ukoly/novy') ?>">+ Přidat úkol</a><?php endif ?></span></header>
  <?php if ($counts['vse']): ?><p class="lead">Co se na shromáždění nebo na výboru rozhodlo, kdo to má zařídit a do kdy. Řešiteli přijde připomínka e-mailem před termínem a v den termínu. Vidí jen správci webu a kontrolní komise.</p><?php endif ?>
  <?php if ($counts['vse']): ?><nav class="chips" aria-label="Filtr úkolů">
    <?php foreach (TASK_FILTERS as $k => $label): ?>
      <a href="<?= url('/admin/ukoly' . ($k !== 'otevrene' ? '?f=' . $k : '')) ?>"<?= $filter === $k ? ' aria-current="page" class="is-active"' : '' ?>><?= $label ?> <small>(<?= (int) $counts[$k] ?>)</small></a>
    <?php endforeach ?>
  </nav><?php endif ?>
  <?php if (!$counts['vse']): ?><?= empty_state(['href' => '/admin/ukoly/novy', 'label' => 'Zapsat první úkol', 'wait' => 'Úkoly zapisuje výbor.'] + EMPTY_CRUD['ukoly']) ?><?php elseif (!$tasks): ?><p class="empty">V tomto výběru nic není.</p><?php else: ?>
  <table class="table task-table">
    <thead><tr><th>Úkol</th><th>Řešitel</th><th>Termín</th><th>Postup</th><th>Z čeho vzešel</th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): $late = task_overdue($t); ?>
      <tr class="<?= (int) $t['done'] ? 'is-done' : '' ?>">
        <td data-label="Úkol"><a href="<?= url('/admin/ukoly/' . $t['id']) ?>"><strong><?= e($t['title']) ?></strong></a>
          <?php if ((int) $t['done']): ?> <span class="status status-done">hotovo</span><?php endif ?>
          <?php if ((int) $t['proposed'] && !(int) $t['cm_scheduled']): ?> <span class="tag">navrženo na schůzi výboru</span><?php endif ?></td>
        <td data-label="Řešitel"><?= e($t['assignee_name'] ?? $t['assignee']) ?: '<span class="muted">—</span>' ?></td>
        <td data-label="Termín"><?= cz_date($t['due_date'] ? (string) $t['due_date'] : null) ?><?= $late ? ' <span class="tag tag-late">po termínu</span>' : '' ?></td>
        <td data-label="Postup"><?php if ((int) $t['items_total']): ?><?= (int) $t['items_done'] ?>/<?= (int) $t['items_total'] ?> podúkolů<?php endif ?>
          <?php if ((int) $t['files']): ?><span class="muted"> · <?= (int) $t['files'] ?> příloh</span><?php endif ?>
          <?php if ((int) $t['notes']): ?><span class="muted"> · <?= (int) $t['notes'] ?> poznámek</span><?php endif ?></td>
        <td data-label="Z čeho vzešel"><?= e($t['source']) ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
