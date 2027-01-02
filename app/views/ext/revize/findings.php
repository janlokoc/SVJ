<?php /* Nálezy z revizí – přehled. $rows = revf_findings(), $filter ('open'|'all'), $counts. */ ?>
<?php $none = $none ?? false; ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/revize') ?>">← Revize a údržba</a></p>
  <header class="page-head"><h1>Nálezy z revizí</h1>
    <?php if (!$none): ?><p class="lead">Co revizní technici zjistili, do kdy se to má odstranit a kdo to řeší. Správcům webu přijde e-mail <?= revf_remind_days() ?> dní před termínem odstranění a znovu den po termínu, pokud nález není odstraněný. Nálezy zapisujete u jednotlivé revize.</p><?php endif ?></header>
  <?php if (!$none): ?><nav class="chips" aria-label="Které nálezy"><a href="<?= url('/admin/revize/nalezy') ?>"<?= $filter === 'open' ? ' aria-current="page"' : '' ?>>Otevřené (<?= (int) $counts['open'] ?>)</a><a href="<?= url('/admin/revize/nalezy?f=vse') ?>"<?= $filter === 'all' ? ' aria-current="page"' : '' ?>>Všechny</a></nav><?php endif ?>
  <?php if ($counts['overdue']): ?><div class="flash flash-error">Po termínu odstranění: <strong><?= (int) $counts['overdue'] ?></strong>.</div><?php endif ?>
  <?php if ($none): ?><?= empty_state(['icon' => 'alert', 'title' => 'Tady budou nálezy z revizí', 'text' => 'Co technik zjistil, kdo to opraví a do kdy. Před termínem Vám web napíše.', 'rows' => ['Otevřený', 'Blíží se', 'Odstraněno'], 'href' => '/admin/revize', 'label' => 'Vybrat revizi a zapsat nález', 'plus' => false, 'wait' => 'Nálezy zapisuje výbor.']) ?><?php elseif (!$rows): ?><p class="empty"><?= $filter === 'open' ? 'Žádný otevřený nález.' : 'Zatím žádný nález.' ?> Nález zapíšete v <a href="<?= url('/admin/revize') ?>">Revizích</a> odkazem „Protokoly a nálezy“ u konkrétní revize.</p><?php else: ?>
  <table class="table revf-table">
    <thead><tr><th>Nález</th><th>Revize</th><th>Závažnost</th><th>Termín odstranění</th><th>Kdo řeší</th><th>Stav</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $f): $st = revf_state($f); ?>
      <tr<?= $st === 'overdue' ? ' class="revf-overdue"' : '' ?>>
        <td data-label="Nález"><a href="<?= url('/admin/revize/' . (int) $f['maintenance_id'] . '/nalezy?upravit=' . (int) $f['id']) ?>#nalez-form"><?= e(mb_strimwidth((string) $f['description'], 0, 140, '…')) ?></a></td>
        <td data-label="Revize"><?= e($f['revize'] ?? '–') ?></td>
        <td data-label="Závažnost"><span class="revf-sev revf-sev-<?= e($f['severity']) ?>"><?= e(explode(' – ', REVF_SEVERITY[$f['severity']] ?? '')[0]) ?></span></td>
        <td data-label="Termín odstranění"><?= $f['due_date'] !== '' ? cz_date($f['due_date']) : '–' ?><?php if ($st): ?> <span class="status status-<?= $st === 'overdue' ? 'new' : 'in_progress' ?>"><?= $st === 'overdue' ? 'po termínu' : 'blíží se' ?></span><?php endif ?></td>
        <td data-label="Kdo řeší"><?= $f['supplier'] ? e($f['supplier']) . ($f['supplier_phone'] ? '<br><small class="muted">' . e($f['supplier_phone']) . '</small>' : '') : '–' ?></td>
        <td data-label="Stav"><?= $f['status'] === 'done' ? '<span class="status status-done">odstraněno ' . cz_date($f['done_date']) . '</span>' : '<span class="status status-in_progress">otevřený</span>' ?></td>
        <td class="t-actions"><?php if ($f['status'] === 'open'): ?><form method="post" action="<?= url('/admin/revize/' . (int) $f['maintenance_id'] . '/nalezy') ?>" class="done-form"><?= csrf_field() ?><input type="hidden" name="do" value="close"><input type="hidden" name="back" value="list"><input type="hidden" name="finding_id" value="<?= (int) $f['id'] ?>">
          <label class="sr-only" for="fd-<?= (int) $f['id'] ?>">Kdy odstraněno</label><input type="date" id="fd-<?= (int) $f['id'] ?>" name="done_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required><button class="link" type="submit">Odstraněno</button></form><?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
