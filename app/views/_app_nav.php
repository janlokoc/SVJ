<?php
/**
 * Navigace na telefonu a tabletu (rozhodnutí provozovatele 23. 12. 2026): jediná spodní lišta pro obyvatele i výbor,
 * nabídky Vytvořit (+), Vše a Nastavení vyjíždějí odspodu. Na počítači (od 1001 px) je skrytá, platí horní / levé menu.
 * Nabídky jsou prvky popover: fungují i bez skriptu, zavřou se klepnutím vedle a klávesou Esc. Proměnné připravil layout.php.
 */
$appCanAdmin = $u && in_array($u['role'], ['admin', 'kontrola', 'ucetni'], true) && !$accountantOnly;
$appItem = fn(string $href, string $label, string $icon, bool $on, int $n = 0) => '<a href="' . url($href) . '"' . ($on ? ' aria-current="page"' : '') . '>' . icon($icon) . '<span>' . $label . '</span>'
    . ceka_badge($n, 'app-n') . '</a>';
$appOpen = fn(string $id, string $label, string $icon, bool $on = false, int $n = 0) => '<button type="button" popovertarget="' . $id . '"' . ($on ? ' aria-current="true"' : '') . '>' . icon($icon) . '<span>' . $label . '</span>' . ceka_badge($n, 'app-n') . '</button>';
$appRow = fn(string $href, string $label, string $sub, string $icon, bool $on = false, int $n = 0) => '<a class="app-row" href="' . url($href) . '"' . ($on ? ' aria-current="page"' : '') . '>' . ($icon !== '' ? '<span class="app-ico">' . icon($icon) . '</span>' : '')
    . '<span class="app-text"><strong>' . $label . '</strong>' . ($sub !== '' ? '<small>' . $sub . '</small>' : '') . '</span>' . ceka_badge($n, 'app-n') . '</a>';
$appSum = fn(array $hrefs): int => array_sum(array_map(fn($h) => $residentN[$h] ?? 0, $hrefs));
$appNew = $inAdmin && $accountant ? array_values(array_filter(ACCOUNTANT_CREATE, fn($i) => isset($adminNav[$i[1]]))) : ($inAdmin ? (is_admin() ? app_create('vybor', $adminNav) : []) : ($u ? app_create('obyvatel', $nav + $more) : []));
$appPlus = $appNew ? '<button class="app-plus" type="button" popovertarget="app-novy" aria-label="' . ($inAdmin ? 'Vytvořit' : 'Co potřebujete?') . '">' . icon('plus') . '</button>' : '';
$appGroups = $u && !$inAdmin ? resident_nav_groups($nav + $more) : [];
?>
<nav class="app-bar" aria-label="Hlavní navigace">
<?php if ($inAdmin): ?>
  <?php if ($accountant): ?>
  <?= $appItem('/admin', 'Přehled', 'home', $path === '/admin') ?>
  <?= isset($adminNav['/admin/platby']) ? $appItem('/admin/platby', 'Platby', 'wallet', str_starts_with($path, '/admin/platby')) : '' ?>
  <?= $appPlus ?>
  <?= isset($adminNav['/admin/vydaje']) ? $appItem('/admin/vydaje', 'Faktury', 'doc', str_starts_with($path, '/admin/vydaje')) : '' ?>
  <?= $appOpen('app-vse', 'Vše', 'grid', !preg_match('~^/admin(/platby|/vydaje|$)~', $path)) ?>
  <?php else: ?>
  <?= $appItem('/admin', 'Přehled', 'home', $areaCurrent === 'prehled', (int) ($bell['count'] ?? 0)) ?>
  <?= $appItem(isset($adminNav['/admin/uzivatele']) ? '/admin/uzivatele' : $areaFirst('lide'), $obor !== '' ? 'Členové' : 'Lidé', 'user', $areaCurrent === 'lide', $areaN('lide')) ?>
  <?= $appPlus ?>
  <?php $appMid = isset($adminAreas['finance']) ? 'finance' : 'rozhodovani';   /* ukázky oborů nemusí mít finance */ ?>
  <?= $appItem($areaFirst($appMid), $adminAreas[$appMid][0], $appMid === 'finance' ? 'wallet' : 'vote', $areaCurrent === $appMid, $areaN($appMid)) ?>
  <?= $appOpen('app-vse', 'Vše', 'grid', !in_array($areaCurrent, ['prehled', 'lide', $appMid], true), $demoSimple ? array_sum(array_map($hubN, array_diff(array_keys(DEMO_MENU), ['/admin', '/admin/uzivatele', '/admin/platby']))) : array_sum(array_map($areaN, array_diff(array_keys($adminAreas), ['prehled', 'lide', $appMid])))) ?>
<?php endif ?>
<?php elseif ($u): $appHome = isset($appGroups['Můj byt']['/muj-byt']) ? '/muj-byt' : (string) array_key_first($appGroups['Můj byt'] ?? []); ?>
  <?= $appItem('/', 'Domů', 'home', $path === '/', array_sum($residentN)) ?>
  <?= $appHome !== '' ? $appItem($appHome, 'Můj byt', 'key', (bool) array_filter(array_keys($appGroups['Můj byt']), $active), $appSum(array_keys($appGroups['Můj byt']))) : '' ?>
  <?= $appPlus ?>
  <?= isset($appGroups['Dům']) ? $appOpen('app-dum', 'Dům', 'building', (bool) array_filter(array_keys($appGroups['Dům']), $active), $appSum(array_keys($appGroups['Dům']))) : '' ?>
  <?= $appOpen('app-vse', 'Vše', 'grid', (bool) array_filter(array_keys(array_merge($appGroups['Hlášení a žádosti'] ?? [], $appGroups['Hlasování'] ?? [])), $active), $appSum(array_keys(array_merge($appGroups['Hlášení a žádosti'] ?? [], $appGroups['Hlasování'] ?? [])))) ?>
<?php else: ?>
  <?php foreach ($nav as $href => $label): ?><?= $appItem($href, $label, APP_ICONS[$href] ?? 'doc', $active($href)) ?><?php endforeach ?>
  <?= $appItem(!empty($GLOBALS['DEMO']) ? '/vstup' : '/prihlaseni', !empty($GLOBALS['DEMO']) ? 'Vstoupit' : 'Přihlásit', 'user', false) ?>
<?php endif ?>
</nav>

<?php if ($appNew): ?>
<div class="app-sheet" id="app-novy" popover aria-label="<?= $inAdmin ? 'Vytvořit' : 'Co potřebujete?' ?>">
  <h2><?= $inAdmin ? 'Vytvořit' : 'Co potřebujete?' ?></h2>
  <?php /* Co se přidává na otevřené stránce, je první; totéž se níž neopakuje. */ if ($pageCreate ?? []): ?>
  <h3><?= $inAdmin ? 'Na této stránce' : 'Pro výbor' ?></h3>
  <div class="app-list app-here"><?php foreach ($pageCreate as [$aHref, $aLabel]): ?><a class="app-row" href="<?= $aHref ?>"><span class="app-ico"><?= icon('plus') ?></span><span class="app-text"><strong><?= $aLabel ?></strong></span></a><?php endforeach ?></div>
  <h3>Další</h3>
  <?php endif ?>
  <div class="app-list"><?php foreach ($appNew as [$aHref, , $aLabel, $aSub, $aIcon]): if (in_array(url($aHref), array_column($pageCreate ?? [], 0), true)) { continue; } ?><?= $appRow($aHref, $aLabel, $aSub, $aIcon) ?><?php endforeach ?></div>
</div>
<?php endif ?>

<?php if (!$inAdmin && isset($appGroups['Dům'])): ?>
<div class="app-sheet" id="app-dum" popover aria-label="Dům">
  <h2>Dům</h2>
  <div class="app-list"><?php foreach ($appGroups['Dům'] as $aHref => $aLabel): ?><?= $appRow($aHref, $aLabel, '', APP_ICONS[$aHref] ?? 'doc', $active($aHref), $residentN[$aHref] ?? 0) ?><?php endforeach ?></div>
</div>
<?php endif ?>

<?php if ($u): ?>
<div class="app-sheet" id="app-vse" popover aria-label="Vše">
  <h2>Vše</h2>
  <?php if ($appCanAdmin): ?><nav class="app-seg" aria-label="Pohled"><a href="<?= url('/') ?>"<?= $inAdmin ? '' : ' aria-current="true"' ?>>Obyvatel</a><a href="<?= url('/admin') ?>"<?= $inAdmin ? ' aria-current="true"' : '' ?>><?= ['kontrola' => 'Kontrola', 'ucetni' => 'Účetnictví'][$u['role']] ?? 'Výbor' ?></a></nav><?php endif ?>
  <?php if ($inAdmin && $demoSimple): /* ukázka: krátké menu (app/ext/ukazka_lib.php) */ ?>
  <section class="app-group"><div class="app-list app-list-2"><?php foreach (array_intersect_key(DEMO_MENU, $adminNav) as $h => $aLabel): ?><a class="app-link" href="<?= url($h) ?>"<?= $hubActive($h) ? ' aria-current="page"' : '' ?>><?= e($aLabel) ?><?= ceka_badge($h === '/admin' ? 0 : $hubN($h), 'app-n') ?></a><?php endforeach ?></div></section>
  <p class="demo-menu-all"><a href="<?= url('/ukazka/vse') ?>">Zobrazit všechny funkce</a></p>
  <?php elseif ($inAdmin): if (function_exists('demo_visitor') && demo_visitor()): ?><p class="demo-menu-all"><a href="<?= url('/ukazka/zaklad') ?>">Zobrazit jen základ</a></p><?php endif; foreach ($adminAreas as $ak => [$aLabel, $aIcon, $hrefs]): $aItems = array_filter($hrefs, fn($h) => isset($adminNav[$h]) && !in_array($h, ADMIN_MENU_HIDDEN, true)); if (!$aItems) { continue; } ?>
  <section class="app-group"><h3><?= e($aLabel) ?></h3><div class="app-list app-list-2"><?php foreach ($aItems as $h): ?><a class="app-link" href="<?= url($h) ?>" data-find="<?= e(ADMIN_SEARCH_WORDS[$h] ?? '') ?>"<?= $adminActive($h) ? ' aria-current="page"' : '' ?>><?= e($adminNav[$h]) ?><?= $navTag($h) ?><?= ceka_badge($adminN[$h] ?? 0, 'app-n') ?></a><?php endforeach ?></div></section>
  <?php endforeach; else: foreach ($appGroups as $group => $items): ?>
  <section class="app-group"><h3><?= $group ?></h3><div class="app-tiles"><?php foreach ($items as $h => $aLabel): $aN = $residentN[$h] ?? 0; ?><a class="app-tile" href="<?= url($h) ?>"<?= $active($h) ? ' aria-current="page"' : '' ?>><span class="app-ico"><?= icon(APP_ICONS[$h] ?? 'doc') ?></span><span><?= $aLabel ?></span><?= $aN ? '<b class="app-n">' . $aN . '</b>' : '' ?></a><?php endforeach ?></div></section>
  <?php endforeach; endif ?>
</div>
<?php endif ?>

<?php if ($inAdmin && count($areaPages) > 1): ?>
<div class="app-sheet" id="app-oblast" popover aria-label="<?= e($adminAreas[$areaCurrent][0]) ?>">
  <h2><?= e($adminAreas[$areaCurrent][0]) ?></h2>
  <div class="app-list"><?php foreach ($areaPages as $h): ?><?= $appRow($h, e($adminNav[$h]), '', '', $adminActive($h), $adminN[$h] ?? 0) ?><?php endforeach ?></div>
</div>
<?php endif ?>

<?php $appLang = $obor === '' && !$inAdmin && plan_has('jazyky') && page_translatable(); ?>
<?php if (!$inAdmin || !$accountant): ?>
<?php /* Jediné hledání na telefonu: lupa v záhlaví. Při psaní nabízí stránky z nabídky Vše, odeslání prohledá celý web. */ ?>
<div class="app-sheet" id="app-hledat" popover aria-label="Hledat na webu">
  <h2>Hledat</h2>
  <form class="app-find" method="get" action="<?= url('/hledat') ?>" role="search"><input type="search" name="q" placeholder="Najít na webu…" aria-label="Najít na webu" autocomplete="off" enterkeyhint="search" data-app-find><button class="btn" type="submit">Hledat</button></form>
  <div data-app-hits hidden><h3>Přejít na</h3><div class="app-list"></div></div>
  <p class="app-none">Prohledá stránky, aktuality, kontakty i text uvnitř dokumentů.</p>
</div>
<?php endif ?>

<div class="app-sheet" id="app-nastaveni" popover aria-label="Nastavení">
  <h2>Nastavení</h2>
  <div class="app-list">
    <?= $u && $obor !== '' && !$oborLive ? '' : ($u ? $appRow('/muj-ucet', e($u['name']), 'Můj účet a heslo', 'user') : $appRow(!empty($GLOBALS['DEMO']) ? '/vstup' : '/prihlaseni', !empty($GLOBALS['DEMO']) ? 'Vstoupit do ukázky' : 'Přihlásit se', 'Pro obyvatele domu a členy výboru', 'user')) ?>
    <?php if ($appLang): ?><button class="app-row" type="button" popovertarget="app-jazyk"><span class="app-ico"><?= icon('globe') ?></span><span class="app-text"><strong>Jazyk</strong></span><span class="app-val" translate="no"><?= e(LANGS[current_lang()] ?? '') ?></span></button><?php endif ?>
    <?= app_change_house_row() ?>
    <?php if (app_shell() !== '' && $u && !$accountantOnly && plan_has('push') && empty($GLOBALS['DEMO'])): /* Aplikace pro iPhone: upozornění zapíná její obal (app.js); bez něj řádek zůstane skrytý. */ ?>
    <button class="app-row app-push" type="button" role="switch" aria-checked="false" data-push-obal hidden>
      <span class="app-ico"><?= icon('bell') ?></span><span class="app-text"><strong>Upozornění do telefonu</strong><small data-obal-text="ok">Zprávy z domu přijdou na displej</small><small data-obal-text="zakaz" hidden>Zakázaná v Nastavení iPhonu</small></span><span class="tset-sw" aria-hidden="true"></span>
    </button>
    <?php elseif ($u && !$accountantOnly && plan_has('push') && empty($GLOBALS['DEMO'])): /* Přepínač platí pro toto zařízení; bez skriptu a kde prohlížeč nestačí, vede na postup v Můj účet. */ ?>
    <a class="app-row app-push" href="<?= url('/muj-ucet') ?>#upozorneni" role="switch" aria-checked="false" data-push-switch data-key="<?= e(push_public_key()) ?>" data-sw="<?= e(url('/sw.js')) ?>" data-scope="<?= e(url('/')) ?>" data-sub="<?= e(url('/push/prihlasit')) ?>" data-unsub="<?= e(url('/push/odhlasit')) ?>" data-csrf="<?= e(csrf_token()) ?>">
      <span class="app-ico"><?= icon('bell') ?></span><span class="app-text"><strong>Upozornění do telefonu</strong><small data-push-text="ok">Zprávy z domu přijdou na displej</small><small data-push-text="plocha" hidden>Nejdřív přidejte web na plochu telefonu</small><small data-push-text="zakaz" hidden>Zakázaná v nastavení prohlížeče</small><small data-push-text="nejde" hidden>Tento prohlížeč upozornění neumí</small><small data-push-text="chyba" hidden>Nepodařilo se, klepnutím otevřete postup</small></span><span class="tset-sw" aria-hidden="true"></span>
    </a>
    <?php endif ?>
    <?php if ($oborLive && $inAdmin && is_admin()): ?><?= $appRow('/admin/nastaveni', 'Nastavení webu', 'Název, adresa a účet', 'building') ?><?php endif ?>
    <?php if ($obor === '' && $inAdmin && is_admin()): ?><?= $appRow('/admin/nastaveni', 'Nastavení webu', 'Údaje domu a funkce pro všechny', 'building') ?><?= $appRow('/admin/napoveda', 'Nápověda', 'Návody krok za krokem', 'chat') ?><?php endif ?>
  </div>
  <div data-theme-menu><?= theme_panel(plan_has('sablony'), $u && empty($GLOBALS['DEMO'])) ?></div>
  <?php if ($u): ?><form class="app-list" method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="app-row" type="submit"><span class="app-ico"><?= icon('logout') ?></span><span class="app-text"><strong>Odhlásit se</strong></span></button></form><?php endif ?>
</div>
<?php if ($appLang): ?>
<div class="app-sheet" id="app-jazyk" popover aria-label="Jazyk">
  <button class="app-back" type="button" popovertarget="app-nastaveni"><?= icon('chevron') ?> Nastavení</button>
  <h2>Jazyk</h2>
  <div class="app-list" translate="no"><?php foreach (LANGS as $code => $langName): ?><a class="app-row" href="<?= url('/jazyk/' . $code) ?>" lang="<?= $code ?>" hreflang="<?= $code ?>" rel="nofollow"<?= current_lang() === $code ? ' aria-current="true"' : '' ?>><span class="app-text"><strong><?= e($langName) ?></strong></span></a><?php endforeach ?></div>
</div>
<?php endif ?>
