<?php $flash = flash(); $service = pset('service_name'); $sells = shop_shown() && !signup_from_app(); /* aplikace: bez nabídky edic a ceníku */ ?>
<!doctype html>
<html lang="cs" data-look="les" data-site="sluzba"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<?php /* Přechody mezi stránkami (ds-sluzba.css); stejný řádek jako v layout.php, CSP povoluje jeho otisk. */ ?>
<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php $pageTitle = ($title ?? '') !== '' ? $title . ' · ' . $service : 'Web pro SVJ zdarma: povinnosti výboru a pomoc AI'; /* bez názvu služby, delší titulek vyhledávače uříznou */ ?>
<title><?= e($pageTitle) ?></title>
<?php if (($faqLd = platform_faq_ld((string) ($content ?? ''))) !== null) { $GLOBALS['PLATFORM_JSONLD'][] = $faqLd; } ?>
<?php /* Neutrální stránka v aplikaci pro iPhone: bez popisu s cenami (app/ext/app_shell_lib.php). */ ?>
<?= shop_site_blocked((string) ($GLOBALS['PATH'] ?? '/')) ? '<meta name="robots" content="noindex">' : platform_seo_head((string) ($GLOBALS['PATH'] ?? '/'), $pageTitle) ?>
<?= $GLOBALS['HEAD_EXTRA'] ?? '' ?>
<?= favicon_links() ?>
<link rel="apple-touch-icon" href="<?= asset('icon-sluzba-180.png') ?>">
<meta name="apple-mobile-web-app-title" content="<?= e(pset('service_name')) ?>">
<link rel="stylesheet" href="<?= asset('style.css') ?>"><link rel="stylesheet" href="<?= asset('ds-sluzba.css') ?>"><link rel="stylesheet" href="<?= asset('ds-sluzba-stranky.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="lp"<?= app_shell_attr() ?><?php visit_page((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), (string) ($GLOBALS['PATH'] ?? '/'), (int) (http_response_code() ?: 200)) /* součty návštěv, jen na serveru */ ?>>
<?php $GLOBALS['FESTIVE_PAGE'] = true;   // vánoční ozdoby na všech stránkách webu služby; 90 světýlek po 81 px stačí na ~7 300 px (nejdelší stránka služby ~5 600 px); víc světýlek = pomalejší stránka, delší stránka je dál bez nich (1. 12.–6. 1.), návštěvník je vypne v patičce
if (festive_on()): ?><?php if (festive_lights_on()): ?><div class="festive-chain festive-chain-left" aria-hidden="true"><?= str_repeat('<i></i>', 260) ?></div><div class="festive-chain festive-chain-right" aria-hidden="true"><?= str_repeat('<i></i>', 260) ?></div><?php endif ?><?= festive_snow_html() ?><?php endif ?>
<?= staging_bar() ?>
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="<?= url(signup_from_app() ? '/registrace' : '/') ?>"><svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span class="brand-text"><strong><?= e($service) ?></strong><small>weby společenství vlastníků</small></span></a>
    <?php if ($sells): ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="hlavni-menu"><?= icon('menu') ?><span>Menu</span></button>
    <nav class="site-nav" id="hlavni-menu" aria-label="Hlavní menu">
      <ul>
        <?php $navPath = $GLOBALS['PATH'] ?? '/'; $navDemo = function_exists('demo_tenant') ? demo_tenant() : null; ?>
        <li class="nav-more"><details<?= str_starts_with($navPath, '/funkce') ? ' class="is-active"' : '' ?>><summary>Funkce</summary>
          <ul><li><a href="<?= url('/funkce') ?>"<?= $navPath === '/funkce' ? ' aria-current="page"' : '' ?>>Přehled všech funkcí</a></li>
            <?php foreach (SERVICE_AREAS as $navArea => $navA): ?><li><a href="<?= url('/funkce/' . $navArea) ?>"<?= $navPath === '/funkce/' . $navArea ? ' aria-current="page"' : '' ?>><?= e($navA[2]) ?></a></li><?php endforeach ?></ul></details></li>
        <?php $navWho = ['/' => 'Společenství vlastníků (SVJ)', '/pro-spravce' => 'Správcovské firmy'] + array_column(OBORY, 'nav', 'path'); $navWhoOn = $navPath !== '/' && (bool) array_filter(array_keys($navWho), fn($h) => $h !== '/' && str_starts_with($navPath, $h)); ?>
        <li class="nav-more"><details<?= $navWhoOn ? ' class="is-active"' : '' ?>><summary>Pro koho</summary>
          <ul><?php foreach ($navWho as $gh => $gl): ?><li><a href="<?= url($gh) ?>"<?= $navPath === $gh ? ' aria-current="page"' : '' ?>><?= e($gl) ?></a></li><?php endforeach ?></ul></details></li>
        <li><a href="<?= url('/cenik') ?>"<?= str_starts_with($navPath, '/cenik') ? ' aria-current="page"' : '' ?>>Ceník</a></li>
        <?php /* Právní články pro výbory (12/2026) pod jednou položkou. */
        /* Stránka nebo článek jiného oboru: články pro SVJ se tu nenabízejí. */
        $navObor = array_search($navPath, array_map(fn($o) => $o['path'], OBORY), true) ?: pruvodce_obor(str_starts_with($navPath, '/pruvodce/') ? substr($navPath, 10) : '');
        $navLaw = ['/pruvodce' => 'Průvodce pro výbory SVJ', '/vzory' => 'Vzory dokumentů ve Wordu', '/povinnosti-vyboru' => 'Povinnosti a lhůty výboru SVJ']; $navLawOn = (bool) array_filter(array_keys($navLaw), fn($h) => str_starts_with($navPath, $h)); ?>
        <?php if ($navObor === ''): ?><li class="nav-more"><details<?= $navLawOn ? ' class="is-active"' : '' ?>><summary>Zákon a povinnosti</summary>
          <ul><?php foreach ($navLaw as $gh => $gl): ?><li><a href="<?= url($gh) ?>"<?= str_starts_with($navPath, $gh) ? ' aria-current="page"' : '' ?>><?= $gl ?></a></li><?php endforeach ?></ul></details></li><?php endif ?>
        <?php if ($navDemo): ?><li><a href="<?= e(tenant_url($navDemo, '/vstup')) ?>">Ukázka webu</a></li><?php endif ?>
      </ul>
      <div class="nav-user"><a class="btn btn-small btn-ghost" href="<?= url('/prihlaseni') ?>"<?= $navPath === '/prihlaseni' ? ' aria-current="page"' : '' ?>>Přihlásit se</a><a class="btn btn-small" href="<?= url('/registrace') ?>">Založit web zdarma</a></div>
    </nav>
    <?php endif ?>
  </div>
</header>
<main id="obsah">
  <?php if ($flash): ?><div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status" data-flash><?= e($flash['msg']) ?></div></div><?php endif ?>
  <?= $content ?>
</main>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div>
      <strong class="footer-title"><?= e($service) ?></strong>
      <?php $op = operator(); if ($op['name'] !== ''): ?><p><?= e($op['name']) ?><?= $op['address'] !== '' ? ', ' . e($op['address']) : '' ?><?= $op['ico'] !== '' ? '<br>IČO ' . e($op['ico']) : '' ?><?= $op['phone'] !== '' ? ' · ' . e($op['phone']) : '' ?></p><?php endif ?>
    </div>
    <nav class="footer-cols" aria-label="Patička">
      <?php if ($sells): ?>
      <div><h2 class="footer-head">Funkce</h2><ul>
        <li><a href="<?= url('/funkce') ?>">Přehled všech funkcí</a></li>
        <?php foreach (SERVICE_AREAS as $fArea => $fA): ?><li><a href="<?= url('/funkce/' . $fArea) ?>"><?= e($fA[2]) ?></a></li><?php endforeach ?></ul></div>
      <div><h2 class="footer-head">Služba</h2><ul>
        <li><a href="<?= url('/cenik') ?>">Ceník</a></li>
        <li><a href="<?= url('/pro-spravce') ?>">Pro správcovské firmy</a></li>
        <?php if (app_store_links()): ?><li><a href="<?= url('/aplikace') ?>">Aplikace do telefonu</a></li><?php endif ?>
        <li><a href="<?= url('/o-nas') ?>">O nás</a></li>
        <li><a href="<?= url('/proc-my') ?>">Proč my</a></li>
        <li><a href="<?= url('/cenik') ?>#pripravujeme">Zvažujeme</a></li>
        <li><a href="<?= url('/novinky') ?>">Novinky<?= function_exists('app_version') && app_version() !== '' ? ' <small>(verze ' . e(app_version()) . ')</small>' : '' ?></a></li>
        <?php if (pset_int('referral_reward', 0, 100000)): ?><li><a href="<?= url('/doporuceni') ?>">Doporučte nás</a></li><?php endif ?></ul></div>
      <div class="footer-stack">
      <?php if ($navObor === ''): ?><div><h2 class="footer-head">Pro výbory SVJ</h2><ul>
        <li><a href="<?= url('/pruvodce') ?>">Průvodce</a></li>
        <li><a href="<?= url('/vzory') ?>">Vzory ke stažení</a></li>
        <li><a href="<?= url('/povinnosti-vyboru') ?>">Povinnosti a lhůty výboru</a></li>
        <li><a href="<?= url('/umela-inteligence') ?>">Umělá inteligence</a></li>
        <li><a href="<?= url('/mesicni-informace-o-spotrebe') ?>">Měsíční informace o spotřebě</a></li>
        <li><a href="<?= url('/cena-servisu-vytahu') ?>">Kolik stojí servis výtahu</a></li></ul></div><?php endif ?>
      <div><h2 class="footer-head">Nejste SVJ?</h2><ul>
        <?php foreach (OBORY as $fO): ?><li><a href="<?= url($fO['path']) ?>"><?= e($fO['nav']) ?></a></li><?php endforeach ?></ul></div>
      </div>
      <?php endif ?>
      <div><h2 class="footer-head">Smlouvy a bezpečnost</h2><ul>
        <li><a href="<?= url('/podminky') ?>">Obchodní podmínky</a></li>
        <li><a href="<?= url('/ochrana-udaju') ?>">Ochrana osobních údajů</a></li>
        <li><a href="<?= url('/smazani-udaju') ?>">Jak smazat své údaje</a></li>
        <li><a href="<?= url('/zpracovani-udaju') ?>">Smlouva o zpracování údajů</a></li>
        <li><a href="<?= url('/bezpecnost') ?>">Bezpečnost a ochrana dat</a></li>
        <li><a href="<?= url('/stav') ?>">Stav služby</a></li>
        <li><a href="<?= url('/pristupnost') ?>">Přístupnost</a></li></ul></div>
      <div><h2 class="footer-head">Kontakt a podpora</h2><ul>
        <?php if (pset('contact_email') !== ''): ?><li><a href="mailto:<?= e(pset('contact_email')) ?>"><?= e(pset('contact_email')) ?></a></li><?php endif ?>
        <li><a href="<?= e(PLATFORM_FACEBOOK) ?>" rel="noopener">Jsme na Facebooku</a></li>
        <li><a href="<?= url('/hlaseni') ?>?z=<?= e(rawurlencode(report_back($GLOBALS['PATH'] ?? '/'))) ?>" data-report-open>Chyba nebo nápad k webu</a></li>
        <li><a href="<?= url('/prihlaseni') ?>">Přihlásit se na web domu</a></li>
        <li><a href="<?= url('/partner/prihlaseni') ?>">Vstup pro partnery</a></li>
        <li><a href="<?= url('/sprava') ?>" rel="nofollow">Pro provozovatele</a></li></ul></div>
    </nav>
  </div>
  <div class="wrap footer-bottom"><?= theme_switch() ?></div>
</footer>
<?php require __DIR__ . '/../reports/_widget.php'; ?>
</body>
</html>
