<?php $flash = flash(); $pu = $GLOBALS['PARTNER_USER'] ?? null; $partner = $GLOBALS['PARTNER'] ?? null; $path = $GLOBALS['PATH']; ?>
<!doctype html>
<html lang="cs" data-look="petrolej"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? '') . ' · Partnerský portál · ' . pset('service_name')) ?></title>
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('style.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="in-admin pro-shell">
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<?= staging_bar() ?>
<?php if (!empty($GLOBALS['PARTNER_DEMO'])): ?>
<div class="demo-bar" translate="no"><div class="wrap">
  <span class="demo-intro"><a class="demo-back" href="<?= e(($dt = demo_tenant()) ? tenant_url($dt, '/vstup') : platform_url('/')) ?>"><?= icon('arrow') ?> Zpět na rozcestník ukázky</a> <span><strong>Ukázka partnerského portálu.</strong> Smyšlená správcovská firma se třemi domy – vše si proklikejte, změny se neukládají.</span></span>
  <?php if (filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL)): ?><span class="demo-actions"><a class="btn btn-small btn-accent" href="mailto:<?= e(pset('contact_email')) ?>?subject=<?= rawurlencode('Partnerský účet pro správcovskou firmu') ?>">Chci partnerský účet</a></span><?php endif ?>
</div></div>
<?php endif ?>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="<?= url('/') ?>"><svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span class="brand-text"><strong><?= e($partner['name'] ?? 'Partnerský portál') ?></strong><small>partnerský portál · <?= e(pset('service_name')) ?></small></span></a>
    <?php if ($pu): ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="hlavni-menu"><?= icon('menu') ?><span>Menu</span></button>
    <nav class="site-nav" id="hlavni-menu" aria-label="Menu portálu">
      <?php
      // Menu portálu podle práce firmy (12/2026): skupina nahoře, její části jako záložky pod hlavičkou – stejně jako konzole a administrace domu.
      $pUnder = fn(string $p) => $path === $p || str_starts_with($path, $p . '/');
      $pExt = [];
      foreach ((array) ($GLOBALS['EXT_PARTNER_NAV'] ?? []) as $extHref => $extLabel) {   // Rozšíření: položky menu portálu z modulů (app/ext/*_lib.php)
          $pExt[] = [$extHref, $extLabel, $pUnder($extHref)];
      }
      $partnerGroups = [
          ['Přehled', [['/prehled', 'Přehled', $path === '/prehled']]],
          ['Domy', [['/', 'Domy', $path === '/' || $pUnder('/domy')]]],
          ['Agenda', [['/hlaseni', 'Hlášení', $pUnder('/hlaseni')], ['/zadosti', 'Žádosti obyvatel', $pUnder('/zadosti')], ['/kalendar', 'Kalendář', $pUnder('/kalendar')]]],
          ['Hromadné akce', [['/hromadne', 'Oznámení a dokumenty', $pUnder('/hromadne')], ['/sablony', 'Šablony', $pUnder('/sablony')]]],
          ['Fakturace', array_merge([['/fakturace', 'Fakturace', $pUnder('/fakturace')]], $pExt)],
          ['Firma a tým', [['/firma', 'Firma', $pUnder('/firma')], ['/tym', 'Tým', $pUnder('/tym')], ['/ucet', 'Můj účet', $pUnder('/ucet')]]],
      ];
      $partnerTabs = [];
      ?>
      <ul>
        <?php foreach ($partnerGroups as [$gLabel, $gTabs]): $gActive = (bool) array_filter($gTabs, fn($t) => $t[2]); if ($gActive && count($gTabs) > 1) { $partnerTabs = $gTabs; } ?>
        <li><a href="<?= url($gTabs[0][0]) ?>"<?= $gActive ? ' aria-current="page"' : '' ?>><?= e($gLabel) ?></a></li>
        <?php endforeach ?>
      </ul>
      <div class="nav-user">
        <a class="user-link" href="<?= url('/ucet') ?>"><?= icon('user') ?><span class="user-id"><strong><?= e($pu['name']) ?></strong><small><?= $pu['role'] === 'owner' ? 'správce účtu firmy' : 'pracovník' ?></small></span></a>
        <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Odhlásit</button></form>
      </div>
    </nav>
    <?php else: ?>
    <a class="btn btn-small btn-ghost console-back" href="<?= e(platform_url('/')) ?>">← Zpět na úvodní stránku</a>
    <?php endif ?>
  </div>
</header>
<main id="obsah">
  <?php if (!empty($partnerTabs)): ?><div class="wrap"><nav class="admin-tabs console-tabs" aria-label="Záložky"><?php foreach ($partnerTabs as [$th, $tl, $ta]): ?><a href="<?= url($th) ?>"<?= $ta ? ' aria-current="page"' : '' ?>><?= e($tl) ?></a><?php endforeach ?></nav></div><?php endif ?>
  <?php if ($flash): ?><div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div></div><?php endif ?>
  <?= $content ?>
</main>
<footer class="wrap console-foot"><a href="<?= e(platform_url('/')) ?>"><?= e(pset('service_name')) ?></a><?= theme_switch() ?></footer>
</body>
</html>
