<div class="wrap page">
  <header class="page-head row"><h1>Aktuality</h1><a class="btn" href="<?= url('/admin/aktuality/nova') ?>">+ Nová aktualita</a></header>
  <?php if (sched_on() && ($schedPosts = array_values(array_filter(sched_list()[0], fn($x) => $x['kind'] === 'post')))): ?><p class="callout">Naplánované ke zveřejnění: <?= implode(', ', array_map(fn($x) => '<strong>' . e($x['title']) . '</strong> (' . e(cz_datetime($x['run_at'])) . ')', $schedPosts)) ?>. <a href="<?= url('/admin/naplanovano') ?>">Upravit nebo zrušit</a></p><?php endif ?>
  <?php if (!$posts): ?><div class="empty"><p>Zatím tu není žádná aktualita. Napište první – třeba o úklidu, odečtech nebo plánované opravě. Obyvatelé ji uvidí na webu a můžete ji rovnou poslat e-mailem.</p><p><a class="btn" href="<?= url('/admin/aktuality/nova') ?>">+ Napsat první aktualitu</a></p></div><?php else: ?>
  <table class="table">
    <thead><tr><th>Nadpis</th><th>Zveřejněno</th><th>Viditelnost</th><th>Přílohy</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($posts as $p): ?>
      <tr>
        <td data-label="Nadpis"><a href="<?= url('/admin/aktuality/' . $p['id']) ?>"><strong><?= e($p['title']) ?></strong></a><?php if ($p['pinned']): ?> <span class="tag tag-pin">důležité</span><?php endif ?></td>
        <td data-label="Zveřejněno"><?= cz_date($p['published_at']) ?><?= $p['published_at'] > date('Y-m-d') ? ' <span class="tag">naplánováno</span>' : '' ?></td>
        <td data-label="Viditelnost"><?= VISIBILITY[$p['visibility']] ?></td>
        <td data-label="Přílohy"><?= (int) $p['docs'] ?></td>
        <td class="t-actions"><a href="<?= url('/aktuality/' . $p['id']) ?>">Zobrazit</a> <a href="<?= url('/admin/zpravy/nova?aktualita=' . $p['id']) ?>">Poslat e-mailem</a>
          <form method="post" action="<?= url('/admin/aktuality/' . $p['id'] . '/smazat') ?>" data-confirm="Opravdu smazat aktualitu „<?= e($p['title']) ?>“?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat</button></form></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
