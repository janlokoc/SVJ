<?php $flash = flash(); $super = $GLOBALS['SUPER'] ?? null; $path = $GLOBALS['PATH'];
// Menu konzole: oblasti a položky v app/console_nav_lib.php (CONSOLE_AREAS) – stejný rám jako administrace domu. ?>
<!doctype html>
<html lang="cs" data-look="grafit"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
<meta name="robots" content="noindex">
<title><?= e(($title ?? '') . ' · Správa platformy SVJ') ?></title>
<?= favicon_links() ?>
<link rel="apple-touch-icon" href="<?= asset('icon-sluzba-180.png') ?>">
<meta name="apple-mobile-web-app-title" content="<?= e(pset('service_name')) ?>">
<link rel="stylesheet" href="<?= asset('style.css') ?>"><link rel="stylesheet" href="<?= asset('ds-admin.css') ?>"><link rel="stylesheet" href="<?= asset('ds-pro.css') ?>"><link rel="stylesheet" href="<?= asset('ds-app.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="in-admin pro-shell">
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<?= staging_bar() ?>
<?php if ($super):
    $counts = console_counts();
    [$areaCurrent, $itemCurrent] = console_current($path);
    $setPage = in_array($path, ['/nastaveni', '/cenik-edice'], true);   // stránky se záložkami (app/console_settings_lib.php)
    $areaSum = fn(string $ak) => console_area_due($ak, $counts);
    [$content, $backUp] = page_back($content, $path);
    $pro = ['current' => $areaCurrent, 'page' => $itemCurrent[0], 'account' => [$super['name'], 'Můj účet a správci'], 'links' => [[platform_url('/'), 'Web služby', 'Úvodní stránka pro veřejnost', 'home']],
        'dock' => array_combine(array_keys(CONSOLE_DOCK), array_map(fn($ak) => [CONSOLE_DOCK[$ak], console_dock_target($ak, $counts)], array_keys(CONSOLE_DOCK))),
        'areas' => array_combine(array_keys(CONSOLE_AREAS), array_map(fn($ak) => [CONSOLE_AREAS[$ak][0], CONSOLE_AREAS[$ak][1], array_map(fn($i) => [$i[0], $i[1], $i[3] !== '' ? (int) ($counts[$i[3]] ?? 0) : 0], CONSOLE_AREAS[$ak][2]), $areaSum($ak)], array_keys(CONSOLE_AREAS)))];
    [$content, $pageCreate] = page_create($content);
    $pro['create'] = CONSOLE_CREATE;
    $pro['find'] = ['/', 'Najít dům nebo stránku', 'Název domu, e-mail nebo stránka'];
    $content = pro_area_pick($content, $pro);
?>
<header class="admin-top">
  <div class="admin-top-row">
    <?= page_back_button(url('/prehled'), $backUp) ?>
    <a class="admin-brand" href="<?= url('/prehled') ?>" aria-label="Konzole platformy – přehled">
      <svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span><strong><?= e(pset('service_name') !== '' ? pset('service_name') : 'Platforma SVJ') ?></strong><small>Konzole provozovatele</small></span>
    </a>
    <form class="top-hledat" method="get" action="<?= url('/') ?>" role="search"><input type="search" name="hledat" maxlength="100" placeholder="Najít dům" aria-label="Najít dům"></form>
    <nav class="admin-top-links" aria-label="Konzole – účet">
      <a href="<?= e(platform_url('/')) ?>"><?= icon('home') ?><span>Web služby</span></a>
      <a class="admin-top-user" href="<?= url('/ucet') ?>" title="Můj účet"><?= icon('user') ?><span><?= e($super['name']) ?><small>hlavní správce</small></span></a>
      <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost admin-logout" type="submit" title="Odhlásit"><?= icon('logout') ?><span>Odhlásit</span></button></form>
    </nav>
    <button class="app-set app-search" type="button" popovertarget="app-hledat" aria-label="Najít dům nebo stránku" title="Najít dům nebo stránku"><?= icon('search') ?></button>
    <button class="app-set" type="button" popovertarget="app-nastaveni" aria-label="Nastavení" title="Nastavení"><?= icon('gear') ?></button>
  </div>
</header>
<div class="admin-shell">
<nav class="admin-nav" aria-label="Konzole">
  <div class="admin-menu" id="admin-menu">
    <?php foreach (CONSOLE_AREAS as $ak => [$aLabel, $aIcon, $items]): $sum = $areaSum($ak);
      if (count($items) === 1): $it = $items[0]; /* oblast s jedinou stránkou = přímý odkaz, bez opakování názvu */ ?>
      <div class="admin-group admin-area admin-solo admin-area-<?= e($ak) ?>"><a class="admin-label" href="<?= url($it[0]) ?>"<?= ($it[0] === $itemCurrent[0]) ? ' aria-current="page"' : '' ?>><?= icon($aIcon) ?><span><?= e($it[1]) ?></span></a></div>
      <?php continue; endif ?>
      <details class="admin-group admin-area admin-area-<?= e($ak) ?>"<?= $ak === $areaCurrent ? ' open' : '' ?>><summary class="admin-label"><?= icon($aIcon) ?><span><?= e($aLabel) ?></span><?php if ($sum): ?> <span class="admin-count is-due" title="Čeká na Vás"><?= $sum ?></span><?php endif ?></summary>
        <ul><?php foreach ($items as $it): [$ih, $il, , $ic] = $it; $n = $ic !== '' ? ($counts[$ic] ?? 0) : 0; ?>
          <li><a href="<?= url($ih) ?>"<?= ($it[0] === $itemCurrent[0]) ? ' aria-current="page"' : '' ?>><?= e($il) ?><?php if ($n): ?> <span class="admin-count is-due"><?= $n ?></span><?php endif ?><?php if ($ic === 'todo' && !empty($counts['todo_queue'])): ?> <small class="admin-queue"><?= (int) $counts['todo_queue'] ?> ve frontě</small><?php endif ?></a></li>
        <?php endforeach ?></ul>
      </details>
    <?php endforeach ?>
  </div>
</nav>
<main id="obsah">
  <?php if (count(CONSOLE_AREAS[$areaCurrent][2]) > 1): ?><div class="wrap"><nav class="admin-crumbs" aria-label="Kde jste"><a href="<?= url(CONSOLE_AREAS[$areaCurrent][2][0][0]) ?>"><?= e(CONSOLE_AREAS[$areaCurrent][0]) ?></a><span aria-hidden="true">›</span><?php if ($setPage): /* třetí díl = otevřená záložka, doplní ho app.js */ ?><a href="<?= url($itemCurrent[0]) ?>" data-set-crumb-page><?= e($itemCurrent[1]) ?></a><span aria-hidden="true" data-set-crumb hidden>›</span><span aria-current="location" data-set-crumb hidden></span><?php else: ?><span aria-current="location"><?= e($itemCurrent[1]) ?></span><?php endif ?></nav></div><?php endif ?>
  <?php if ($flash): ?><div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status" data-flash><?= e($flash['msg']) ?></div></div><?php endif ?>
  <?php if (empty($super['totp_enabled']) && $path !== '/ucet'): ?><div class="wrap"><div class="flash flash-info console-2fa">Konzole má přístup ke všem webům. <strong>Zapněte si ověření kódem z telefonu</strong> (dvoufázové ověření) – heslo samo nestačí. <a href="<?= url('/ucet') ?>">Zapnout v Účtu</a></div></div><?php endif ?>
  <?= $content ?>
  <footer class="wrap console-foot"><a href="<?= e(platform_url('/')) ?>">Úvodní stránka služby</a><?= theme_switch() ?></footer>
</main>
</div>
<?php require __DIR__ . '/../_app_nav_pro.php'; ?>
<?php else: ?>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="<?= url('/') ?>"><svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span class="brand-text"><strong>Platforma SVJ</strong><small>správa webů všech domů</small></span></a>
    <a class="btn btn-small btn-ghost console-back" href="<?= e(platform_url('/')) ?>">← Zpět na úvodní stránku</a>
  </div>
</header>
<main id="obsah">
  <?php if ($flash): ?><div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status" data-flash><?= e($flash['msg']) ?></div></div><?php endif ?>
  <?= $content ?>
</main>
<footer class="wrap console-foot"><a href="<?= e(platform_url('/')) ?>">Úvodní stránka služby</a><?= theme_switch() ?></footer>
<?php endif ?>
</body>
</html>
