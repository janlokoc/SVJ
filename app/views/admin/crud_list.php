<?php /* Odkazy evidence: u seznamu v záhlaví, dokud v něm nic není, sbalené pod prvním krokem (empty_crud). */ ob_start(); ?>
<?php if ($slug === 'odecty'): if ($rows): ?><a class="btn" href="<?= url('/admin/odecty/dalkove') ?>">Dálkové odečty a import</a><?php endif ?><a class="btn btn-ghost" href="<?= url('/admin/odecty/meridla') ?>">Měřidla<?php meters_ready(); $umN = (int) val('SELECT COUNT(*) FROM reading_unmatched'); echo $umN ? ' (' . $umN . ' bez jednotky)' : ''; ?></a><a class="btn btn-ghost" href="<?= url('/admin/odecty/export') ?>">Export do Excelu (CSV)</a><?php if (function_exists('spot_settings')): ?><a class="btn btn-ghost" href="<?= url('/admin/odecty/upozorneni') ?>">Neobvyklá spotřeba</a><?php endif ?><a class="btn btn-ghost" href="<?= url('/admin/odecty/sdileni') ?>">Sdílení elektřiny</a><?php endif ?>
      <?php if ($slug === 'dodavatele' && function_exists('suprate_rows')): ?><a class="btn btn-ghost" href="<?= url('/admin/dodavatele/doporuceni') ?>">Hodnocení a doporučení z jiných domů</a><?php endif ?>
      <?php if ($slug === 'revize'): if ($rows): ?><a class="btn btn-ghost" href="<?= url('/admin/revize/katalog') ?>">Z katalogu zákonných revizí</a><?php endif ?><a class="btn btn-ghost" href="<?= url('/admin/revize/profil-domu') ?>">Profil domu</a><a class="btn btn-ghost" href="<?= url('/admin/revize/pasport-domu') ?>">Pasport domu</a><?php endif ?>
      <?php if ($slug === 'revize' && function_exists('revf_open_by_revision')): $revfOpen = revf_open_by_revision(); ?><a class="btn btn-ghost" href="<?= url('/admin/revize/nalezy') ?>">Nálezy z revizí (<?= array_sum($revfOpen) ?>)</a><?php endif ?>
<?php $links = trim((string) ob_get_clean()); ?>
<div class="wrap page">
  <header class="page-head row"><h1><?= e($def['title']) ?></h1>
    <span class="actions"><?= $rows ? $links : '' ?>
      <a class="btn" href="<?= url("/admin/$slug/novy") ?>">+ Přidat <?= e($def['one']) ?></a></span></header>
  <?php if ($rows): ?><p class="lead"><?= e($def['lead']) ?></p><?php endif ?>
  <?php if (!$rows): ?><?= empty_crud($slug, $def, $links) ?><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><?php foreach ($def['fields'] as $f): ?><th><?= e(preg_replace('/\s*\(.*$/u', '', $f[0])) ?></th><?php endforeach ?><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $state = $slug === 'revize' ? maintenance_state($r['next_date']) : ''; ?>
      <tr>
        <?php $first = true; foreach ($def['fields'] as $name => $f): ?>
          <td data-label="<?= e(preg_replace('/\s*\(.*$/u', '', $f[0])) ?>"><?php if ($first): ?><a href="<?= url("/admin/$slug/" . $r['id']) ?>"><strong><?= e(crud_display($f, $r[$name])) ?></strong></a><?php elseif ($slug === 'revize' && $name === 'interval_months'): ?><?= (int) $r[$name] > 0 ? e(cz_plural((int) $r[$name], 'měsíc', 'měsíce', 'měsíců')) : '' ?><?php else: ?><?= e(crud_display($f, $r[$name])) ?><?php endif ?>
            <?php if ($name === 'next_date' && $state): ?> <span class="status status-<?= $state === 'overdue' ? 'new' : 'in_progress' ?>"><?= $state === 'overdue' ? 'po termínu' : 'blíží se' ?></span><?php endif ?></td>
        <?php $first = false; endforeach ?>
        <td class="t-actions<?= $slug === 'revize' ? ' t-stack' : '' ?>">
          <?php if ($slug === 'revize'): ?><form method="post" action="<?= url('/admin/revize/' . $r['id'] . '/provedeno') ?>" class="done-form" data-confirm-done="<?= (int) $r['interval_months'] ?>" data-confirm-name="<?= e((string) ($r['title'] ?? $r['name'] ?? '')) ?>"><?= csrf_field() ?><label class="sr-only" for="done-<?= (int) $r['id'] ?>">Kdy proběhla</label><input type="date" id="done-<?= (int) $r['id'] ?>" name="done_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required><button class="link" type="submit">Zapsat provedení</button></form><?php if (isset($revfOpen)): ?><a href="<?= url('/admin/revize/' . (int) $r['id'] . '/nalezy') ?>">Protokoly a nálezy<?= !empty($revfOpen[$r['id']]) ? ' (' . (int) $revfOpen[$r['id']] . ' otevř.)' : '' ?></a><?php endif ?><?php endif ?>
          <?php $fk = array_key_first($def['fields']); $rowName = trim((string) crud_display($def['fields'][$fk], $r[$fk] ?? '')); ?><?= row_delete("/admin/$slug/" . $r['id'] . '/smazat', 'Opravdu smazat' . ($rowName !== '' ? ' „' . $rowName . '“' : '') . '?', $rowName, 'Smazat ' . $def['one']) ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <?php endif ?>
</div>
