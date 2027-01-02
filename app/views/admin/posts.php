<div class="wrap page">
  <header class="page-head row"><h1>Aktuality</h1><a class="btn" href="<?= url('/admin/aktuality/nova') ?>">+ Nová aktualita</a></header>
  <?php if (sched_on() && ($schedPosts = array_values(array_filter(sched_list()[0], fn($x) => $x['kind'] === 'post')))): ?><p class="callout">Naplánované ke zveřejnění: <?= implode(', ', array_map(fn($x) => '<strong>' . e($x['title']) . '</strong> (' . e(cz_datetime($x['run_at'])) . ')', $schedPosts)) ?>. <a href="<?= url('/admin/naplanovano') ?>">Upravit nebo zrušit</a></p><?php endif ?>
  <?php if (!$posts): ?><?= empty_state(['icon' => 'megaphone', 'title' => 'Tady budou Vaše aktuality', 'text' => 'Odstávka vody, úklid nebo plánovaná oprava. Zprávu uvidí obyvatelé na webu a můžete jim ji rovnou poslat e-mailem.',
    'rows' => ['Důležité', 'Zveřejněno', 'Naplánováno'], 'href' => '/admin/aktuality/nova', 'label' => 'Napsat první aktualitu', 'wait' => 'Aktuality píše výbor.']) ?><?php else: ?>
  <table class="table">
    <thead><tr><th>Nadpis</th><th>Zveřejněno</th><th>Viditelnost</th><th>Přílohy</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($posts as $p): ?>
      <tr>
        <td data-label="Nadpis"><a href="<?= url('/admin/aktuality/' . $p['id']) ?>"><strong><?= e($p['title']) ?></strong></a><?php if ($p['pinned']): ?> <span class="tag tag-pin">důležité</span><?php endif ?></td>
        <td data-label="Zveřejněno"><?= cz_date($p['published_at']) ?><?= $p['published_at'] > date('Y-m-d') ? ' <span class="tag">naplánováno</span>' : '' ?></td>
        <td data-label="Viditelnost"><?= VISIBILITY[vis_key($p)] ?></td>
        <td data-label="Přílohy"><?= (int) $p['docs'] ?></td>
        <td class="t-actions"><a href="<?= url('/aktuality/' . $p['id']) ?>">Zobrazit</a> <a href="<?= url('/admin/zpravy/nova?aktualita=' . $p['id']) ?>">Poslat e-mailem</a>
          <?= row_delete('/admin/aktuality/' . $p['id'] . '/smazat', 'Opravdu smazat aktualitu „' . $p['title'] . '“?', $p['title'], 'Smazat aktualitu') ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
