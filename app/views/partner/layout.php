<?php $flash = flash(); $pu = $GLOBALS['PARTNER_USER'] ?? null; $partner = $GLOBALS['PARTNER'] ?? null; $path = $GLOBALS['PATH']; ?>
<!doctype html>
<html lang="cs" data-look="petrolej"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<?php if (!empty($refreshTo)): /* pokračování do domu po přihlášení (přepínač domů) – obyčejná navigace, ne přesměrování formuláře */ ?><meta http-equiv="refresh" content="0;url=<?= e($refreshTo) ?>"><?php endif ?>
<title><?= e(($title ?? '') . ' · Partnerský portál · ' . pset('service_name')) ?></title>
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('style.css') ?>"><link rel="stylesheet" href="<?= asset('ds-admin.css') ?>"><link rel="stylesheet" href="<?= asset('ds-pro.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="in-admin pro-shell">
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<?= staging_bar() ?>
<?php if (!empty($GLOBALS['PARTNER_DEMO'])): ?>
<div class="demo-bar" translate="no"><div class="wrap">
  <span class="demo-intro"><a class="demo-back" href="<?= e(platform_url('/pro-spravce')) ?>"><?= icon('arrow') ?> Zpět na stránku Pro správcovské firmy</a> <span><strong>Ukázka partnerského portálu.</strong> Smyšlená správcovská firma se třemi domy – vše si proklikejte, změny se neukládají.</span></span>
  <span class="demo-actions"><a class="btn btn-small btn-accent" href="<?= e(platform_url('/pro-spravce/ucet')) ?>">Chci partnerský účet</a></span>
</div></div>
<?php endif ?>
<?php if ($pu):
    $areas = partner_areas();
    [$areaCurrent, $itemCurrent] = partner_current($path);
    $menuN = $partner ? partner_menu_counts($partner) : [];
    $areaN = fn(string $ak): int => array_sum(array_map(fn($i) => $menuN[$i[0]] ?? 0, $areas[$ak][2]));
    $solo = fn(string $ak) => count($areas[$ak][2]) === 1;
?>
<header class="admin-top">
  <div class="admin-top-row">
    <a class="admin-brand" href="<?= url('/prehled') ?>" aria-label="Partnerský portál – přehled">
      <svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span><strong><?= e($partner['name'] ?? 'Partnerský portál') ?></strong><small>Partnerský portál</small></span>
    </a>
    <nav class="admin-top-links" aria-label="Portál – účet">
      <a href="<?= e(platform_url('/')) ?>"><?= icon('home') ?><span><?= e(pset('service_name')) ?></span></a>
      <a class="admin-top-user" href="<?= url('/ucet') ?>" title="Můj účet"><?= icon('user') ?><span><?= e($pu['name']) ?><small><?= $pu['role'] === 'owner' ? 'správce účtu firmy' : 'pracovník' ?></small></span></a>
      <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost admin-logout" type="submit" title="Odhlásit"><?= icon('logout') ?><span>Odhlásit</span></button></form>
    </nav>
  </div>
</header>
<div class="admin-shell">
<nav class="admin-nav" aria-label="Portál">
  <button class="admin-toggle" type="button" aria-expanded="false" aria-controls="admin-menu"><?= icon('menu') ?><span><?= $solo($areaCurrent) ? e($itemCurrent[1]) : e($areas[$areaCurrent][0]) . ' · ' . e($itemCurrent[1]) ?></span></button>
  <div class="admin-menu" id="admin-menu">
    <?php foreach ($areas as $ak => [$aLabel, $aIcon, $items]):
      if (count($items) === 1): $it = $items[0]; ?>
      <div class="admin-group admin-area admin-solo admin-area-<?= e($ak) ?>"><a class="admin-label" href="<?= url($it[0]) ?>"<?= ($it[0] === $itemCurrent[0]) ? ' aria-current="page"' : '' ?>><?= icon($aIcon) ?><span><?= e($it[1]) ?></span><?= ceka_badge($menuN[$it[0]] ?? 0) ?></a></div>
      <?php continue; endif ?>
      <details class="admin-group admin-area admin-area-<?= e($ak) ?>"<?= $ak === $areaCurrent ? ' open' : '' ?>><summary class="admin-label"><?= icon($aIcon) ?><span><?= e($aLabel) ?></span><?= ceka_badge($areaN($ak)) ?></summary>
        <ul><?php foreach ($items as $it): ?>
          <li><a href="<?= url($it[0]) ?>"<?= ($it[0] === $itemCurrent[0]) ? ' aria-current="page"' : '' ?>><?= e($it[1]) ?><?= ceka_badge($menuN[$it[0]] ?? 0) ?></a></li>
        <?php endforeach ?></ul>
      </details>
    <?php endforeach ?>
  </div>
</nav>
<nav class="admin-dock" aria-label="Oblasti portálu">
  <?php foreach (PARTNER_DOCK as $ak => $dLabel): ?>
    <a href="<?= url($areas[$ak][2][0][0]) ?>"<?= $ak === $areaCurrent ? ' aria-current="true"' : '' ?>><?= icon($areas[$ak][1]) ?><span><?= $dLabel ?></span><?= ceka_badge($areaN($ak)) ?></a>
  <?php endforeach ?>
  <button type="button" data-admin-dock-menu aria-controls="admin-menu" aria-expanded="false"><?= icon('menu') ?><span>Vše</span><?= ceka_badge(array_sum(array_map($areaN, array_diff(array_keys($areas), array_keys(PARTNER_DOCK))))) ?></button>
</nav>
<?php else: ?>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="<?= url('/') ?>"><svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span class="brand-text"><strong><?= e($partner['name'] ?? 'Partnerský portál') ?></strong><small>partnerský portál · <?= e(pset('service_name')) ?></small></span></a>
    <a class="btn btn-small btn-ghost console-back" href="<?= e(platform_url('/')) ?>">← Zpět na úvodní stránku</a>
  </div>
</header>
<?php endif ?>
<main id="obsah">
  <?php if ($pu && count($areas[$areaCurrent][2]) > 1): ?><div class="wrap"><nav class="admin-crumbs" aria-label="Kde jste"><a href="<?= url($areas[$areaCurrent][2][0][0]) ?>"><?= e($areas[$areaCurrent][0]) ?></a><span aria-hidden="true">›</span><span aria-current="location"><?= e($itemCurrent[1]) ?></span></nav></div><?php endif ?>
  <?php if ($flash): ?><div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div></div><?php endif ?>
  <?= $content ?>
</main>
<?php if ($pu): ?></div><?php endif ?>
<footer class="wrap console-foot"><a href="<?= e(platform_url('/')) ?>"><?= e(pset('service_name')) ?></a><?= theme_switch() ?></footer>
</body>
</html>
