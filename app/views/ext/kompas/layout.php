<?php $flash = flash(); $k = $GLOBALS['KOMPAS'] ?? null; $path = $GLOBALS['PATH'] ?? ''; ?>
<!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? '') . ' · Kompas') ?></title>
<link rel="stylesheet" href="<?= asset('kompas.css') ?>">
</head>
<body>
<main class="k-main">
  <header class="k-head">
    <a class="k-brand" href="/kompas"><small>Přijímačky · osobní trénink</small><strong>Kompas</strong></a>
    <?php if ($k && $k['child']): ?><p class="k-who">Trénuje <strong><?= e($k['child']['name']) ?></strong></p><?php endif ?>
  </header>
  <?php if ($k): ?>
  <nav class="k-nav" aria-label="Kompas">
    <a href="/kompas"<?= $path === '/kompas' ? ' aria-current="page"' : '' ?>>Trénink</a>
    <a href="/kompas/prehled"<?= $path === '/kompas/prehled' ? ' aria-current="page"' : '' ?>>Přehled a trend</a>
    <a href="/kompas/profily"<?= $path === '/kompas/profily' ? ' aria-current="page"' : '' ?>>Profily a účet</a>
    <form method="post" action="/kompas/odhlaseni"><?= csrf_field() ?><button class="k-link" type="submit">Odhlásit</button></form>
  </nav>
  <?php endif ?>
  <?php if ($flash): ?><p class="k-flash k-flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></p><?php endif ?>
  <?= $content ?>
  <footer class="k-foot"><small>Úlohy jsou vlastní tréninkové úlohy ve stylu jednotné přijímací zkoušky, ne zadání CERMAT. Body z tréninku nejsou body z přijímaček.</small></footer>
</main>
</body>
</html>
