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
<p class="k-offline" id="k-offline" role="status" hidden>Jste bez připojení. Rozepsané zůstává na stránce.</p>
<main class="k-main">
  <header class="k-head">
    <a class="k-brand" href="/kompas"><small>Přijímačky · osobní trénink</small><strong>Kompas</strong></a>
    <?php if ($k && $k['child']): ?><p class="k-who">Trénuje <strong><?= e($k['child']['name']) ?></strong></p><?php endif ?>
  </header>
  <?php if ($k): ?>
  <nav class="k-nav" aria-label="Kompas">
    <a href="/kompas"<?= $path === '/kompas' ? ' aria-current="page"' : '' ?>>Trénink</a>
    <a href="/kompas/testy"<?= $path === '/kompas/testy' || str_starts_with($path, '/kompas/test/') || str_starts_with($path, '/kompas/oficialni/') ? ' aria-current="page"' : '' ?>>Testy naostro</a>
    <a href="/kompas/prehled"<?= $path === '/kompas/prehled' ? ' aria-current="page"' : '' ?>>Přehled a trend</a>
<?php if (empty($k['kid'])): ?>    <a href="/kompas/profily"<?= $path === '/kompas/profily' ? ' aria-current="page"' : '' ?>>Profily a účet</a><?php endif ?>
    <form method="post" action="/kompas/odhlaseni"><?= csrf_field() ?><button class="k-link" type="submit"><?= !empty($k['kid']) ? 'Odhlásit toto zařízení' : 'Odhlásit' ?></button></form>
  </nav>
  <?php endif ?>
  <?php if ($flash): ?><p class="k-flash k-flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></p><?php endif ?>
  <?= $content ?>
  <footer class="k-foot"><small>Úlohy a cvičné testy jsou vlastní, postavené a bodované podle pravidel jednotné přijímací zkoušky; nejsou to zadání CERMAT. Oficiální testy najdete na webu CERMAT, kam odkazujeme.</small></footer>
</main>
<script src="<?= asset('kompas.js') ?>" defer></script>
</body>
</html>
