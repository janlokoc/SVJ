<div class="wrap page narrow">
  <header class="page-head"><h1>Aktuality</h1><?php if ($posts): ?><p class="lead">Oznámení výboru, pozvánky na shromáždění a informace o dění v domě.</p><?php endif ?></header>
  <?php if (!$posts): ?><?= empty_state(['icon' => 'megaphone', 'title' => 'Tady najdete zprávy od výboru', 'text' => 'Píše sem o odstávkách, opravách a schůzích.',
    'rows' => ['Důležité', 'Oznámení', 'Pozvánka'], 'href' => '/admin/aktuality/nova', 'label' => 'Napsat první aktualitu']) ?><?php endif ?>
  <div class="post-list">
    <?php foreach ($posts as $p): require __DIR__ . '/_postcard.php'; endforeach ?>
  </div>
</div>
