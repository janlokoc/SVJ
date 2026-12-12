<?php $flash = flash(); $super = $GLOBALS['SUPER'] ?? null; $path = $GLOBALS['PATH'];
// Statistiky: návštěvnost, zájem o funkce, využití funkcí a záznamy pod jednou položkou menu; záložky jsou na stránce (platform/_stats_head.php).
$statsTabs = ['/navstevnost' => 1, '/zajem' => 1, '/vyuziti' => 1, '/zaznamy' => 1, '/pomale' => 1];
$consoleTabs = []; ?>
<!doctype html>
<html lang="cs" data-look="grafit"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? '') . ' · Správa platformy SVJ') ?></title>
<?= favicon_links() ?>
<link rel="apple-touch-icon" href="<?= asset('icon-sluzba-180.png') ?>">
<meta name="apple-mobile-web-app-title" content="<?= e(pset('service_name')) ?>">
<link rel="stylesheet" href="<?= asset('style.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="in-admin pro-shell">
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<?= staging_bar() ?>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="<?= url('/') ?>"><svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>
      <span class="brand-text"><strong>Platforma SVJ</strong><small>správa všech společenství</small></span></a>
    <?php if ($super): ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="hlavni-menu"><?= icon('menu') ?><span>Menu</span></button>
    <nav class="site-nav" id="hlavni-menu" aria-label="Menu platformy">
      <?php
      // Pět skupin nahoře, každá má na stránce záložky (12/2026, rozhodnutí provozovatele). Číslo = co čeká na Vás.
      $claimed = (int) pq("SELECT COUNT(*) FROM payments WHERE status = 'claimed'")->fetchColumn();
      $newReports = reports_open_count();
      $prepCount = function_exists('prep_pending_count') ? prep_pending_count() : 0;   // weby, které čekají na přípravu za výbor (app/ext/priprava_lib.php)
      $todoOpen = function_exists('operator_todo_open') ? operator_todo_open() : 0;
      $propNew = function_exists('proposals_waiting') ? proposals_waiting() : 0;
      $under = fn(string $p) => $path === $p || str_starts_with($path, $p . '/');
      $consoleGroups = [
          ['Společenství', [['/', 'Weby', $path === '/' || str_starts_with($path, '/svj'), 0], ['/partneri', 'Partneři', $under('/partneri'), 0]]],
          ['Obchod', [['/obchod', 'Prodej', $under('/obchod'), 0], ['/priprava', 'Příprava webů', $under('/priprava'), $prepCount], ['/platby', 'Platby', $under('/platby'), $claimed],
              ['/kredit', 'Kredit služeb', $under('/kredit'), 0], ['/kompas-sprava', 'Kompas', $under('/kompas-sprava'), 0]]],
          ['Úkoly', [['/hlaseni', 'Hlášení', $under('/hlaseni'), $newReports], ['/zarizeni', 'Co je potřeba zařídit', $under('/zarizeni'), $todoOpen],
              ['/navrhy', 'Návrhy zlepšení', $under('/navrhy'), $propNew], ['/legislativa', 'Legislativa', $under('/legislativa'), 0], ['/rejstriky', 'Rejstříky', $under('/rejstriky'), 0]]],
          ['Statistiky', [['/navstevnost', 'Statistiky', isset($statsTabs[$path]), 0]]],   // záložky Statistik jsou v platform/_stats_head.php
          // Části stránky Nastavení služby jsou přímo záložkami konzole (jedna řada, ne dvě nad sebou); páté pole = část pro JS.
          ['Nastavení', [['/nastaveni#sluzba', 'Služba', $path === '/nastaveni', 0, 'sluzba'], ['/nastaveni#ceny', 'Ceník', false, 0, 'ceny'],
              ['/nastaveni#platby', 'Platby a faktury', false, 0, 'platby'], ['/nastaveni#emaily', 'E-maily', false, 0, 'emaily'], ['/nastaveni#ai', 'AI', false, 0, 'ai'],
              ['/nastaveni#funkce', 'Funkce a napojení', false, 0, 'funkce'], ['/nastaveni#pravni', 'Právní texty', false, 0, 'pravni'], ['/nastaveni#zaloha', 'Záloha', false, 0, 'zaloha'],
              ['/provoz', 'Provoz a novinky', $under('/provoz'), 0], ['/sms', 'SMS brána', $under('/sms'), 0], ['/pristup-ai', 'Přístup AI', $under('/pristup-ai'), 0]]],
      ];
      ?>
      <ul>
        <?php foreach ($consoleGroups as [$label, $tabs]): $active = (bool) array_filter($tabs, fn($t) => $t[2]); $count = array_sum(array_column($tabs, 3));
            if ($active && count($tabs) > 1) { $consoleTabs = $tabs; } ?>
        <li><a href="<?= url($tabs[0][0]) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($count): ?> <span class="count"><?= $count ?></span><?php endif ?></a></li>
        <?php endforeach ?>
      </ul>
      <div class="nav-user">
        <a class="user-link" href="<?= url('/ucet') ?>"><?= icon('user') ?><span class="user-id"><strong><?= e($super['name']) ?></strong><small>hlavní správce</small></span></a>
        <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Odhlásit</button></form>
      </div>
    </nav>
    <?php else: ?>
    <a class="btn btn-small btn-ghost console-back" href="<?= e(platform_url('/')) ?>">← Zpět na úvodní stránku</a>
    <?php endif ?>
  </div>
</header>
<main id="obsah">
  <?php if ($flash): ?><div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status" data-flash><?= e($flash['msg']) ?></div></div><?php endif ?>
  <?php if ($super && empty($super['totp_enabled']) && $path !== '/ucet'): ?><div class="wrap"><div class="flash flash-info console-2fa">Konzole má přístup ke všem webům. <strong>Zapněte si ověření kódem z telefonu</strong> (dvoufázové ověření) – heslo samo nestačí. <a href="<?= url('/ucet') ?>">Zapnout v Účtu</a></div></div><?php endif ?>
  <?php if ($consoleTabs): ?><div class="wrap"><?php $setPage = $path === '/nastaveni'; ?><nav class="admin-tabs console-tabs" aria-label="Záložky"<?= $setPage ? ' data-set-tabs' : '' ?>><?php foreach ($consoleTabs as $ct): [$th, $tl, $ta, $tc] = $ct; $sk = $setPage ? ($ct[4] ?? '') : ''; ?><a href="<?= url($th) ?>"<?= $sk !== '' ? ' data-set-tab="' . e($sk) . '"' : '' ?><?= $ta ? ' aria-current="page"' : '' ?>><?= e($tl) ?><?php if ($tc): ?> <span class="count"><?= $tc ?></span><?php endif ?></a><?php endforeach ?></nav></div><?php endif ?>
  <?= $content ?>
</main>
<footer class="wrap console-foot"><a href="<?= e(platform_url('/')) ?>">Úvodní stránka služby</a><?= theme_switch() ?></footer>
</body>
</html>
