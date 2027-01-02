<?php
$path = $GLOBALS['PATH'];
$u = user();
$nav = ['/' => 'Úvod', '/aktuality' => 'Aktuality', '/dokumenty' => 'Dokumenty', '/kontakty' => 'Kontakty'];
$more = $u ? ['/zpravy' => 'Zprávy', '/diskuze' => 'Diskuze', '/zavady' => 'Závady a požadavky', '/hlasovani' => 'Hlasování', '/ankety' => 'Ankety', '/shromazdeni' => 'Shromáždění', '/terminy' => 'Termíny', '/platby' => 'Platby a zálohy', '/odecty' => 'Odečty měřidel', '/rezervace' => 'Rezervace'] + (function_exists('ai_available') && ai_available() ? ['/asistent' => 'AI asistent'] : []) : [];
// Rozšíření: položky menu Pro obyvatele z modulů ($GLOBALS['EXT_RESIDENT_NAV'][adresa] = [název, nepovinně funkce „ukázat?“]).
foreach ($u ? (array) ($GLOBALS['EXT_RESIDENT_NAV'] ?? []) : [] as $extHref => $extItem) {
    if (!isset($extItem[1]) || ($extItem[1])()) {
        $more[$extHref] = $extItem[0];
    }
}
// Schované části webu z menu vypadnou.
$hiddenPaths = [];
foreach (FEATURES as $key => [$label, $public, $adminPaths]) {
    if (!feature_on($key)) {
        array_push($hiddenPaths, ...$public, ...$adminPaths);
    }
}
// Funkce, které nejsou v edici a nikdo je nezkoušel, obyvatelé v menu nevidí; správce je v administraci vidí se štítkem edice.
$planPublic = ['ankety' => '/ankety', 'platby' => '/platby', 'rezervace' => '/rezervace'];
$planAdmin = ['/admin/ankety' => 'ankety', '/admin/platby' => 'platby', '/admin/rezervace' => 'rezervace', '/admin/prostory' => 'rezervace', '/admin/revize' => 'revize', '/admin/klice' => 'klice', '/admin/ukoly' => 'ukoly', '/admin/dodavatele' => 'dodavatele', '/admin/zaloha' => 'zaloha'];
$planHidden = [];
foreach ($planPublic as $pf => $pp) {
    if (plan_state($pf) === 'available') {
        $planHidden[] = $pp;
    }
}
$nav = array_diff_key($nav, array_flip($hiddenPaths));
$more = array_diff_key($more, array_flip($hiddenPaths), array_flip($planHidden));
$obor = function_exists('obor') ? obor() : '';   // web nebo ukázka jiného oboru než SVJ (app/ext/obory_lib.php): jen stránky, které pro něj dávají smysl
if ($obor !== '') {
    $nav = array_filter($nav, fn($h) => obor_page_ok($obor, (string) $h), ARRAY_FILTER_USE_KEY);
    $more = array_filter($more, fn($h) => obor_page_ok($obor, (string) $h), ARRAY_FILTER_USE_KEY) + ($u ? ['/clenstvi' => 'Moje členství'] : []);
}
$oborLive = $obor !== '' && obor_live();   // skutečný web oboru, ne ukázka
$chatUnread = $u && isset($more['/zpravy']) ? (int) val('SELECT COUNT(*) FROM messages WHERE to_id = ? AND read_at IS NULL', [$u['id']]) : 0;
// Závady v bytě (nájemník ↔ vlastník): nepřečtené zprávy u položky Nahlásit závadu, nebo u samostatné Závady v bytě (závady pro výbor vypnuté).
$caseHref = isset($more['/byt']) ? '/byt' : '/zavady';
$caseUnread = $u && isset($more[$caseHref]) && function_exists('unitcase_enabled') && unitcase_enabled() ? unitcase_unread($u) : 0;
$residentN = $u && !str_starts_with($path, '/admin') ? ceka_for_menu(ceka_resident(), array_keys($nav + $more)) : [];
$residentN['/zpravy'] = $chatUnread;
$residentN[$caseHref] = ($residentN[$caseHref] ?? 0) + $caseUnread;
$active = fn(string $href) => $href === '/' ? $path === '/' : str_starts_with($path, $href);
$adminNav = ADMIN_NAV_BASE;
if (!reports_central()) {
    $adminNav['/admin/hlaseni'] = 'Hlášení';
}
$adminNav = array_diff_key($adminNav, array_flip($hiddenPaths));
$billing = $GLOBALS['BILLING'] ?? ['mode' => 'free', 'until' => '', 'days' => 0];
// Předplatné je v Nastavení vedle Kreditu služeb u každého webu na službě, i v edici Zdarma (12/2026 – drobečky ukazovaly „Přehled › Přehled“).
if ($billing['mode'] !== 'free' || (function_exists('plan_managed') && plan_managed())) {
    $adminNav['/admin/predplatne'] = 'Předplatné';
}
if (function_exists('plan_managed') && plan_managed()) {
    $adminNav['/admin/spravce-domu'] = 'Správce domu (firma)';
}
$adminBeta = [];   // položky menu, které jsou v beta programu
if (function_exists('beta_visible') && beta_visible('insolvence')) {
    $adminNav['/admin/insolvence'] = 'Insolvence vlastníků';
    if (beta_is('insolvence')) {
        $adminBeta['/admin/insolvence'] = true;
    }
}
// Rozšíření: položky menu administrace z modulů ($GLOBALS['EXT_ADMIN_NAV'][adresa] = [název, skupina]).
foreach ((array) ($GLOBALS['EXT_ADMIN_NAV'] ?? []) as $extHref => $extItem) {
    if (!isset($extItem[2]) || ($extItem[2])()) {   // [název, skupina, nepovinně funkce „ukázat?“ – např. fn() => beta_visible('klic')]
        $adminNav[$extHref] = $extItem[0];
        if (function_exists('beta_menu_tag') && beta_menu_tag((string) $extHref) !== '') {
            $adminBeta[$extHref] = true;   // v menu výrazný štítek Beta
        }
    }
}
// Insolvence jsou součástí rozcestníku „Katastr a rejstříky“ – v menu by byly dvakrát (stránka /admin/insolvence zůstává, otevírá se odtud).
if (isset($adminNav['/admin/rejstriky'])) {
    unset($adminNav['/admin/insolvence'], $adminBeta['/admin/insolvence']);
}
$adminNav = $obor !== '' ? obor_admin_nav($obor) : $adminNav;
$adminNav = array_filter($adminNav, fn($h) => !shop_blocked((string) $h), ARRAY_FILTER_USE_KEY);   // aplikace pro iPhone: bez Předplatného a Kreditu služeb
$accountant = $obor === '' && is_accountant($u);   // účetní domu: jen svoje stránky (app/ext/ucetni_lib.php)
$accountantOnly = $accountant && accountant_only($u);
if ($accountant) {
    $adminNav = array_intersect_key($adminNav, array_flip(ACCOUNTANT_NAV));
}
$billingNote = !is_admin() || $path === '/admin/predplatne' || !shop_shown() ? '' : match (true) {
    $billing['mode'] === 'grace' => 'Předplatné edice ' . EDITIONS[$billing['edition']] . ' skončilo. Bez platby web brzy přejde na edici Zdarma.',
    $billing['mode'] === 'trial' && $billing['days'] <= 7 => 'Edice ' . (EDITIONS[$billing['edition']] ?? 'Standard') . ' na zkoušku končí ' . cz_date($billing['until']) . ', potom web poběží v edici Zdarma.',
    $billing['mode'] === 'paid' && $billing['days'] <= 14 => 'Předplatné edice ' . EDITIONS[$billing['edition']] . ' končí ' . cz_date($billing['until']) . '.',
    default => '',
};
$inAdmin = (str_starts_with($path, '/admin') && (can_view_admin() || $accountant)) || $accountantOnly;   // účetní bez bytu nemá web pro obyvatele, i Můj účet má v rozvržení administrace
// Hláška se zobrazí jen na skutečné stránce; požadavek prohlížeče na neexistující soubor (např. /favicon.ico) ji nesmí spotřebovat.
$nosigFetch = ($_SERVER['HTTP_X_NOSIG'] ?? '') === '1';   // web si na pozadí ukládá stránku pro čtení bez signálu: jednorázové hlášky a nabídky nechat pro člověka
$flash = $nosigFetch || (http_response_code() >= 400 && http_response_code() !== 422) ? null : flash();
?>
<!doctype html>
<html lang="<?= e(page_translatable() ? current_lang() : 'cs') ?>" data-look="<?= e(look_visitor()) ?>"<?= theme_attr() ?><?= festive_on() ? ' data-festive="1"' : '' ?>>
<head>
<meta charset="utf-8">
<?php /* Zapnutí přechodů mezi stránkami (ds-app.css). Musí být přímo tady: ze souboru se stylem ho prohlížeč asi u každé desáté stránky nestihl. V CSP (index.php) je povolený jen otisk tohoto řádku. */ ?>
<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php $demoSeo = !empty($GLOBALS['DEMO']) && function_exists('demo_seo') ? demo_seo($title ?? '') : null; ?>
<title><?= e($demoSeo ? $demoSeo['title'] : (!empty($title) ? $title . ' · ' . site('name') : trim(site('name') . ' ' . site('accent')))) ?></title>
<meta name="description" content="<?= e($GLOBALS['PAGE_META']['description'] ?? ($demoSeo ? $demoSeo['description'] : site('full') . ' – aktuality, dokumenty a kontakty.')) ?>">
<?= page_meta_html((array) ($GLOBALS['PAGE_META'] ?? [])) ?>
<?= $demoSeo && !isset($GLOBALS['PAGE_META']['og:image']) ? page_meta_html(demo_share_meta($demoSeo)) : '' /* náhled odkazu jen u ukázky, ne u skutečného domu */ ?>
<?= favicon_links() ?>
<link rel="manifest" href="<?= url('/manifest.webmanifest') ?>">
<link rel="apple-touch-icon" href="<?= url('/apple-touch-icon.png') ?>?v=<?= e(substr(md5(site_look_used() . site_logo_used()), 0, 8)) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e(mb_substr(site('title'), 0, 14)) ?>">
<meta name="theme-color" content="<?= e(LOOK_COLORS[look_visitor()]) ?>">
<link rel="stylesheet" href="<?= asset('style.css') ?>"><link rel="stylesheet" href="<?= asset('ds-dum.css') ?>"><?php if ($inAdmin): ?><link rel="stylesheet" href="<?= asset('ds-admin.css') ?>"><?php endif; ?><link rel="stylesheet" href="<?= asset('ds-app.css') ?>"><?= print_source_link($path) ?>
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<?php $jsLang = page_translatable() ? current_lang() : 'cs'; /* texty, které doplňuje až skript (assets/app.js), v jazyce stránky */ ?>
<?php /* Číslo na ikoně aplikace na ploše (app.js): výbor = Co čeká, obyvatel = co čeká na něj; po odhlášení nula. */
$bellFresh = in_array(rtrim((string) ($GLOBALS['PATH'] ?? ''), '/'), ['/admin', '/admin/autopilot'], true);   // na Přehledu čerstvě: ikona i zvonek ukazují totéž
$iconN = !$u || !empty($GLOBALS['DEMO']) ? 0 : ($obor === '' && is_admin() && function_exists('kokpit_bell') ? (int) (kokpit_bell($bellFresh)['count'] ?? 0) : array_sum($residentN));
apns_badge_seen($iconN);   // aplikace v iPhonu: další upozornění přičte jedničku k tomuto číslu
/* Čtení bez signálu v aplikaci z plochy (app.js, /sw.js): které stránky si telefon uloží. Jen vlastní účet obyvatele nebo výboru, ne ukázka, podpora ani správcovská firma. */
$nosig = $u && empty($GLOBALS['DEMO']) && !support_mode() && empty($_SESSION['partner']) ? array_values(array_filter(NOSIG_PAGES, fn($h) => $h === '/' || isset(($nav + $more)[$h]))) : []; ?>
<body<?= $inAdmin ? ' class="in-admin"' : '' ?><?= app_shell_attr() ?><?php function_exists('demo_visit') && !empty($GLOBALS['DEMO']) && demo_visit((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) ?> data-ceka="<?= $iconN ?>" data-uid="<?= $u && empty($GLOBALS['DEMO']) ? (int) $u['id'] : 0 ?>" data-nosig="<?= e(json_encode(array_map('url', $nosig), JSON_UNESCAPED_SLASHES)) ?>" data-sw="<?= e(url('/sw.js')) ?>" data-stav="<?= e(trim(t('Uloženo v telefonu', $jsLang))) ?>" data-koncept-text="<?= e(trim(t('Vrátili jsme rozepsaný text.', $jsLang))) ?>" data-koncept-smazat="<?= e(trim(t('Smazat', $jsLang))) ?>" data-sending="<?= e(trim(t('Odesílám…', $jsLang))) ?>" data-ceka-zpracovani="<?= e(trim(t('Zpracovávám…', $jsLang))) ?>" data-ceka-nacitani="<?= e(trim(t('Načítám…', $jsLang))) ?>" data-ceka-chvilku="<?= e(trim(t('Ještě chvilku, stále na tom pracujeme…', $jsLang))) ?>" data-offline-msg="<?= e(trim(t('Nejste připojeni k internetu. Co jste napsali, zůstává ve formuláři – odešlete to, až se připojení vrátí.', $jsLang))) ?>" data-offline-bar="<?= e(trim(t('Bez připojení k internetu – zobrazená stránka nemusí být aktuální.', $jsLang))) ?>" data-copied="<?= e(trim(t('Zkopírováno', $jsLang))) ?>" data-copy-select="<?= e(trim(t('Označeno – zkopírujte', $jsLang))) ?>" data-pw-show="<?= e(trim(t('Zobrazit heslo', $jsLang))) ?>" data-pw-hide="<?= e(trim(t('Skrýt heslo', $jsLang))) ?>" data-to-top="<?= e(trim(t('Nahoru', $jsLang))) ?>">
<?php [$content, $backUp] = page_back($content, $path); ?>
<?= staging_bar() ?>
<?= support_bar() ?>
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<?php if ($u && !$nosigFetch && !empty($_SESSION['uvitani'])): unset($_SESSION['uvitani']); ?><div class="uvitani" aria-hidden="true"><i></i><i></i><i></i><p><?php if (letter_unclaimed() || !empty($GLOBALS['DEMO'])): /* v ukázce jméno smyšleného účtu neříkat (rozhodnutí provozovatele 24. 12. 2026), web z dopisu ho nemá */ ?><?= e(site('name')) ?><?php else: ?>Dobrý den, <?= e(greeting_name((string) $u['name'])) ?>.<?php endif ?></p></div>
<?php endif ?>
<?php if ($inAdmin): ?>
<header class="admin-top">
  <div class="admin-top-row">
    <?= page_back_button(url('/admin'), $backUp) ?>
    <?php $brandMark = site_logo_used() !== '' ? '<img class="brand-logo" src="' . url('/logo') . '?v=' . e(substr(site_logo_used(), 0, 8)) . '" alt="">'
        : '<svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg>';
    /* Pracovník správcovské firmy: název domu je přepínač mezi domy firmy (vstup do druhého domu jde přes partnerský portál). */
    $houseSwitch = function_exists('partner_switch_menu') ? partner_switch_menu($path) : null; ?>
    <?php if ($houseSwitch): ?>
    <details class="house-switch" data-house-switch>
      <summary aria-label="Dům <?= e($houseSwitch['name']) ?> – přepnout na jiný dům"><?= $brandMark ?>
        <span><strong><?= e($houseSwitch['name']) ?></strong><small>Přepnout dům <?= icon('chevron') ?></small></span></summary>
      <div class="house-switch-panel">
        <p class="house-switch-title">Domy, které spravujete (<?= count($houseSwitch['houses']) ?>)</p>
        <?php if (count($houseSwitch['houses']) > 8): ?><input class="house-switch-find" type="search" placeholder="Hledat dům nebo adresu" aria-label="Hledat dům" data-filter-list="#house-switch-list" autocomplete="off"><?php endif ?>
        <ul id="house-switch-list">
          <?php foreach ($houseSwitch['houses'] as $hs): ?><li>
            <?php if ($hs['current']): ?><span class="house-switch-here" aria-current="true"><strong><?= e($hs['name']) ?></strong><small><?= $hs['address'] !== '' ? e($hs['address']) . ' · ' : '' ?>právě otevřený</small></span>
            <?php else: ?><a href="<?= e($hs['href']) ?>"><strong><?= e($hs['name']) ?></strong><?php if ($hs['address'] !== ''): ?><small><?= e($hs['address']) ?></small><?php endif ?></a><?php endif ?>
          </li><?php endforeach ?>
        </ul>
        <p class="house-switch-portal"><a href="<?= e($houseSwitch['portal']) ?>"><?= icon('arrow') ?> Partnerský portál</a></p>
      </div>
    </details>
    <?php else: ?>
    <a class="admin-brand" href="<?= url('/admin') ?>" aria-label="<?= e(site('name')) ?> – přehled administrace"><?= $brandMark ?>
      <span><strong><?= e(site('title')) ?></strong><small><?= $accountant ? 'Účetnictví domu' : 'Administrace' ?></small></span>
    </a>
    <?php endif ?>
    <nav class="admin-top-links" aria-label="Administrace – účet">
      <?php if (!$houseSwitch && !empty($_SESSION['partner']) && empty($GLOBALS['DEMO'])): ?><a class="admin-top-partner" href="<?= e(platform_url('/partner/')) ?>"><?= icon('arrow') ?><span>Domy partnera</span></a><?php endif ?>
      <?php /* Upozornění (návrh 41): co čeká na výbor po termínu a tento týden; na úvodu administrace a na Co je potřeba se přepočítá hned. */
      $bell = $obor === '' && is_admin() && function_exists('kokpit_bell') ? kokpit_bell($bellFresh && !$iconN) : null;
      if ($bell): ?>
      <details class="admin-bell" data-admin-bell>
        <summary title="Co čeká na výbor"><?= icon('bell') ?><span>Upozornění</span><?php if ($bell['count']): ?><b class="admin-bell-n<?= $bell['late'] ? ' is-late' : '' ?>" aria-hidden="true"><?= (int) $bell['count'] ?></b><?php endif ?><em class="sr-only"><?= $bell['count'] ? ': čeká ' . (int) $bell['count'] : ': nic nečeká' ?></em></summary>
        <div class="admin-bell-panel">
          <p class="admin-bell-title">Čeká na výbor</p>
          <?php if (!$bell['items']): ?><p class="admin-bell-ok"><span class="light light-done" aria-hidden="true"></span> Tento týden nic nehoří.</p>
          <?php else: ?><ul>
            <?php foreach ($bell['items'] as $bi): ?><li><span class="light light-<?= $bi['level'] === 'late' ? 'must' : 'wait' ?>" aria-hidden="true"></span>
              <a href="<?= url($bi['href']) ?>"><strong><?= e($bi['title']) ?></strong><small><?= $bi['level'] === 'late' ? 'Po termínu' : 'Tento týden' ?><?= $bi['due'] !== '' ? ' · ' . cz_date($bi['due']) : '' ?></small></a></li><?php endforeach ?>
          </ul><?php endif ?>
          <p class="admin-bell-all"><a href="<?= url('/admin/autopilot') ?>"><?= $bell['more'] ? 'A dalších ' . (int) $bell['more'] . ' – ' : '' ?>Vše, co je potřeba (<?= (int) $bell['all'] ?>)</a></p>
        </div>
      </details>
      <?php endif ?>
      <?php if ($obor === '' && is_admin() && function_exists('help_for_path')): ?><a href="<?= url('/admin/napoveda') ?>"><?= icon('chat') ?><span>Nápověda</span></a><?php endif ?>
      <?php if (!$accountantOnly): ?><a href="<?= url('/') ?>"><?= icon('home') ?><span>Zobrazit web</span></a><?php endif ?>
      <?php if ($u): ?><a class="admin-top-user" href="<?= url('/muj-ucet') ?>" title="Můj účet"><?= icon('user') ?><span><?= e($u['name']) ?><small><?= e(user_badge($u)) ?></small></span></a>
      <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost admin-logout" type="submit" title="Odhlásit"><?= icon('logout') ?><span>Odhlásit</span></button></form><?php endif ?>
    </nav>
    <?php if (!$accountant): ?><button class="app-set app-search" type="button" popovertarget="app-hledat" aria-label="Hledat na webu" title="Hledat na webu"><?= icon('search') ?></button><?php endif ?>
    <button class="app-set" type="button" popovertarget="app-nastaveni" aria-label="Nastavení" title="Nastavení"><?= icon('gear') ?></button>
  </div>
</header>
<?php else: ?>
<header class="site-header">
  <div class="wrap header-row">
    <?= page_back_button(url('/'), $backUp) ?>
    <a class="brand" href="<?= url('/') ?>" aria-label="<?= e(site('name')) ?> – úvodní stránka">
      <?php if (site_logo_used() !== ''): ?><img class="brand-logo" src="<?= url('/logo') ?>?v=<?= e(substr(site_logo_used(), 0, 8)) ?>" alt="">
      <?php else: ?>      <svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg><?php endif ?>
      <span class="brand-text"><strong><?= e(site('title')) ?></strong><small><?= e(trim(($obor !== '' ? mb_strtoupper(mb_substr(OBORY[$obor]['one'], 0, 1)) . mb_substr(OBORY[$obor]['one'], 1) : 'SVJ') . (site('accent') !== '' ? ' · ' . site('accent') : ''))) ?></small></span>
    </a>
    <a class="search-quick" href="<?= url('/hledat') ?>" aria-label="Hledat na webu" title="Hledat na webu"><?= icon('search') ?></a>
    <button class="app-set app-search" type="button" popovertarget="app-hledat" aria-label="Hledat na webu" title="Hledat na webu"><?= icon('search') ?></button>
    <button class="app-set" type="button" popovertarget="app-nastaveni" aria-label="Nastavení" title="Nastavení"><?= icon('gear') ?></button>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="hlavni-menu"><?= icon('menu') ?><span>Menu</span></button>
    <nav class="site-nav" id="hlavni-menu" aria-label="Hlavní menu">
      <ul>
        <?php if ($u): /* Přihlášený obyvatel: Úvod a čtyři skupiny (resident_nav_groups), „Můj byt“ první; na počítači rozbalovací nabídky, v telefonu nadpisy. */
          $navCount = fn(string $href): int => $residentN[$href] ?? 0; ?>
          <?php if (isset($nav['/'])): ?><li><a href="<?= url('/') ?>"<?= $active('/') ? ' aria-current="page"' : '' ?>><?= $nav['/'] ?></a></li><?php endif ?>
          <?php foreach (resident_nav_groups($nav + $more) as $group => $items):
            $groupActive = (bool) array_filter(array_keys($items), $active) || ($group === 'Dům' && str_starts_with($path, '/terminy'));
            $groupCount = array_sum(array_map($navCount, array_keys($items))); ?>
            <?php if (count($items) === 1): $href = array_key_first($items); /* jediná položka: rovnou odkaz, ne nabídka s jedním řádkem */ ?>
              <li><a href="<?= url($href) ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>><?= $items[$href] ?><?= $navCount($href) ? ' <span class="nav-count">' . $navCount($href) . '</span>' : '' ?></a></li>
            <?php else: ?>
              <li class="nav-more nav-group"><details<?= $groupActive ? ' class="is-active"' : '' ?>><summary><?= $group ?><?= $groupCount ? ' <span class="nav-count" title="Čeká na Vás">' . $groupCount . '</span>' : '' ?></summary>
                <ul><?php foreach ($items as $href => $label): $hint = resident_nav_hint($href, $u); ?><li><a href="<?= url($href) ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>><?= $hint !== '' ? '<span class="nav-label">' . $label . '</span><small class="nav-hint">' . $hint . '</small>' : $label ?><?= $navCount($href) ? ' <span class="nav-count">' . $navCount($href) . '</span>' : '' ?></a></li><?php endforeach ?></ul>
              </details></li>
            <?php endif ?>
          <?php endforeach ?>
        <?php else: ?>
          <?php foreach ($nav as $href => $label): ?>
            <li><a href="<?= url($href) ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>><?= $label ?></a></li>
          <?php endforeach ?>
        <?php endif ?>
      </ul>
      <div class="nav-user">
        <a class="search-link" href="<?= url('/hledat') ?>" title="Hledat na webu"><?= icon('search') ?><span>Hledat</span></a>
        <?php if ($u): ?>
          <?php if (in_array($u['role'], ['admin', 'kontrola'], true)): ?><a class="btn btn-small" href="<?= url('/admin') ?>">Administrace</a><?php elseif ($accountant): ?><a class="btn btn-small" href="<?= url('/admin') ?>"><?= 'Účetnictví' ?></a><?php endif ?>
          <a class="user-link" href="<?= url('/muj-ucet') ?>" aria-label="Můj účet" title="Můj účet"><?= icon('user') ?><span class="user-id"><strong><?= e($u['name']) ?></strong><small><?= e(user_badge($u)) ?></small></span></a>
          <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Odhlásit</button></form>
        <?php else: ?>
          <a class="btn btn-small" href="<?= url('/prihlaseni') ?>"><?= icon('lock') ?> <?= !empty($GLOBALS['DEMO']) ? 'Vstoupit do ukázky' : 'Přihlásit se' ?></a>
        <?php endif ?>
      </div>
    </nav>
  </div>
</header>
<?php endif ?>
<?php if (festive_on() && !$inAdmin): ?><?php if (festive_lights_on()): ?><div class="festive-lights" aria-hidden="true"><?php for ($fi = 0; $fi < 40; $fi++): ?><i></i><?php endfor ?></div><?php endif ?><?= festive_snow_html() ?><?php endif ?>

<?php $tour = function_exists('demo_tour_now') ? demo_tour_now($path) : null; ?>
<?php if ($tour): [$tourN, $tourHere] = $tour; $tourStep = DEMO_TOUR[$tourN]; /* průvodce shromážděním místo lišty ukázky */ ?>
<div class="tour-bar" role="region" aria-label="Průvodce shromážděním" translate="no"<?= $tourHere ? ' data-tour="' . $tourN . '"' : '' ?>><div class="wrap">
  <div class="tour-text"><p class="tour-steps" role="img" aria-label="Krok <?= $tourN ?> ze <?= count(DEMO_TOUR) ?>"><?php foreach (array_keys(DEMO_TOUR) as $tn): ?><i<?= $tn <= $tourN ? ' class="is-done"' : '' ?>></i><?php endforeach ?></p>
    <strong><?= $tourHere ? $tourN . '. ' . e($tourStep[3]) : 'Shromáždění jste si zatím odložili.' ?></strong></div>
  <div class="tour-actions"><?php if (!$tourHere): ?><a class="btn btn-small" href="<?= e(demo_tour_link($tourN)) ?>">Zpět ke kroku <?= $tourN ?></a><?php elseif ($tourStep[4] !== ''): ?><a class="btn btn-small" href="<?= e(demo_tour_link($tourN + 1)) ?>"><?= e($tourStep[4]) ?></a><?php elseif (shop_shown()): ?><a class="btn btn-small" href="<?= e(platform_url('/registrace' . (preg_match('/^\d{8}$/', (string) ($_SESSION['demo_house']['ico'] ?? '')) ? '?ico=' . $_SESSION['demo_house']['ico'] : ''))) ?>">Založit vlastní web</a><?php endif ?>
    <a class="tour-end" href="<?= url('/ukazka/konec') ?>"><?= $tourHere && $tourStep[4] === '' ? 'Rozhlédnout se' : 'Ukončit' ?></a></div>
</div></div>
<?php elseif (!empty($GLOBALS['DEMO'])): ?>
<div class="demo-bar" translate="no"><div class="wrap">
  <span class="demo-intro"><?php if (!empty($_SESSION['partner'])): ?><a class="demo-back" href="<?= e(platform_url('/partner/')) ?>"><?= icon('arrow') ?> Zpět do partnerského portálu</a><?php else: ?><a class="demo-back" href="<?= e(platform_url($obor !== '' ? OBORY[$obor]['path'] : '/')) ?>"><?= icon('arrow') ?> Zpět na <?= e(pset('service_name')) ?></a><?php endif ?> <span><strong>Ukázkový web.</strong> Vše si proklikejte, změny se neukládají.</span></span>
  <?php if (!empty($_SESSION['demo_house'])): ?><span class="demo-house">Ukázka nese název Vašeho domu. Lidé, dokumenty a čísla jsou smyšlené. <a href="<?= url('/vstup') ?>?dum=0">Vrátit ukázkový název</a></span><?php endif ?>
  <span class="demo-actions">
    <?php $demoAs = !$u ? 'host' : ($u['role'] === 'admin' ? 'admin' : (($u['kind'] ?? '') === 'tenant' ? 'tenant' : 'resident')); ?>
    <form method="post" action="<?= url('/demo-prihlaseni') ?>" class="demo-as"><?= csrf_field() ?><label for="demo-as">Dívat se jako</label>
      <select id="demo-as" name="jako" data-autosubmit><?php foreach ($obor !== '' ? ['host' => 'návštěvník', 'resident' => 'člen', 'admin' => OBORY[$obor]['head']] : ['host' => 'návštěvník', 'resident' => 'vlastník', 'tenant' => 'nájemník', 'admin' => 'správce (výbor)'] as $k => $l): ?><option value="<?= $k ?>"<?= $demoAs === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select>
      <noscript><button class="btn btn-small btn-ghost" type="submit">Přepnout</button></noscript></form>
    <?php $demoIco = preg_match('/^\d{8}$/', (string) ($_SESSION['demo_house']['ico'] ?? '')) ? '?ico=' . $_SESSION['demo_house']['ico'] : ''; ?>
    <?php if ($obor !== ''): ?><a class="btn btn-small btn-accent" href="<?= e(platform_url('/registrace?druh=' . $obor)) ?>">Založit vlastní web</a><?php elseif (shop_shown()): ?><?php if ($demoAs !== 'admin'): /* Obyvatel nebo návštěvník web nezakládá – pošle výboru připravenou zprávu s odkazem (12/2026). */ ?><a class="btn btn-small btn-ghost" href="<?= e(platform_url('/registrace/pro-vybor' . $demoIco)) ?>">Poslat výboru</a><?php endif ?>
    <a class="btn btn-small btn-accent" href="<?= e(platform_url('/registrace' . $demoIco)) ?>">Založit vlastní web</a><?php endif ?></span>
</div></div>
<?php endif ?>
<?php if ($inAdmin):
    // Oblasti administrace podle práce výboru (ADMIN_AREAS); rozbalená je jen oblast, ve které správce je.
    $adminAreas = [];
    foreach (ADMIN_AREAS as $ak => [$aLabel, $aIcon, $aHrefs]) {
        $adminAreas[$ak] = [$aLabel, $aIcon, $aHrefs];
    }
    if ($obor !== '') {
        $adminAreas = obor_admin_areas($obor);
    }
    foreach (array_keys($adminNav) as $navHref) {   // položka z modulu, která v oblastech chybí
        $ak = $obor !== '' ? '' : admin_area_of((string) $navHref);
        if ($ak !== '' && !in_array($navHref, $adminAreas[$ak][2], true)) {
            $adminAreas[$ak][2][] = $navHref;
        }
    }
    $adminActive = fn(string $href) => admin_nav_active($href, $path);
    // Související stránky jsou v menu jedna položka; na stránce se jejich části ukážou jako záložky nahoře (12/2026 – menu bylo příliš dlouhé).
    $adminHubs = ADMIN_HUBS;
    $hubOf = [];
    foreach ($adminHubs as $hi => [$hLabel, $hMembers]) {
        $avail = array_values(array_filter($hMembers, fn($h) => isset($adminNav[$h])));
        $adminHubs[$hi][1] = $avail;
        foreach ($avail as $h) {
            $hubOf[$h] = $hi;
        }
    }
    $hubActive = fn(string $href) => isset($hubOf[$href]) && count($adminHubs[$hubOf[$href]][1]) > 1
        ? (bool) array_filter($adminHubs[$hubOf[$href]][1], $adminActive) : $adminActive($href);
    // Funkce mimo edici: v menu šedá se zámkem (název edice v nápovědě myši), na zkoušku malý štítek.
    $navTag = function (string $href) use ($planAdmin): string {
        $pk = $planAdmin[$href] ?? (function_exists('plan_feature_for') ? plan_feature_for($href) : null);
        if (!$pk || obor_live() || !isset(PLAN_FEATURES[$pk]) || ($ps = plan_state($pk)) === 'on') {
            return '';
        }
        return $ps === 'trial' ? ' <span class="plan-tag">zkouška</span>'
            : ' <span class="plan-lock" title="V edici ' . e(EDITIONS[PLAN_FEATURES[$pk][0]]) . '">' . icon('lock') . '<span class="sr-only">edice ' . e(EDITIONS[PLAN_FEATURES[$pk][0]]) . '</span></span>';
    };
    $hubTag = function (string $href) use ($hubOf, $adminHubs, $navTag): string {
        $members = isset($hubOf[$href]) ? $adminHubs[$hubOf[$href]][1] : [$href];
        $tags = array_map($navTag, $members);
        return in_array('', $tags, true) ? '' : $tags[0];   // zámek jen když není dostupná žádná část
    };
    // Čísla v menu: kolik věcí na stránce čeká (app/ext/ceka_lib.php). Co je potřeba má celý seznam, proto stejné číslo jako Přehled.
    $adminN = ceka_for_menu((array) ($bell['menu'] ?? []), array_keys($adminNav)) + ['/admin/autopilot' => (int) ($bell['count'] ?? 0)];
    $areaN = fn(string $ak): int => array_sum(array_map(fn($h) => $adminN[$h] ?? 0, $ak === 'prehled' ? ['/admin/autopilot'] : $adminAreas[$ak][2] ?? []));
    $hubN = fn(string $href): int => array_sum(array_map(fn($h) => $adminN[$h] ?? 0, isset($hubOf[$href]) ? $adminHubs[$hubOf[$href]][1] : [$href]));
    $adminCurrent = 'Přehled';
    $areaCurrent = 'prehled';
    foreach ($adminNav as $href => $label) {
        if ($href !== '/admin' && $adminActive($href)) {
            $adminCurrent = isset($hubOf[$href]) && count($adminHubs[$hubOf[$href]][1]) > 1 ? $adminHubs[$hubOf[$href]][0] : $label;
            $areaCurrent = ($obor !== '' ? (string) array_key_first(array_filter($adminAreas, fn($a) => in_array($href, $a[2], true))) : admin_area_of((string) $href)) ?: 'prehled';
        }
    }
    $areaFirst = function (string $ak) use ($adminAreas, $adminNav): string {   // první dostupná stránka oblasti (spodní lišta, drobečková navigace)
        foreach ($adminAreas[$ak][2] ?? [] as $h) {
            if (isset($adminNav[$h])) {
                return $h;
            }
        }
        return '/admin';
    };
?>
<?php $demoSimple = function_exists('demo_simple') && demo_simple(); ?>
<div class="admin-shell">
<nav class="admin-nav" aria-label="Administrace">
  <div class="admin-menu" id="admin-menu">
    <?php if ($demoSimple): ?>
    <ul class="demo-menu"><?php foreach (array_intersect_key(DEMO_MENU, $adminNav) as $href => $label): ?><li><a href="<?= url($href) ?>"<?= $hubActive($href) ? ' aria-current="page"' : '' ?>><?= e($label) ?><?= ceka_badge($href === '/admin' ? (int) ($bell['count'] ?? 0) : $hubN($href)) ?></a></li><?php endforeach ?></ul>
    <p class="demo-menu-all"><a href="<?= url('/ukazka/vse') ?>">Zobrazit všechny funkce</a></p>
    <?php else: ?>
    <?php if (function_exists('demo_visitor') && demo_visitor()): ?><p class="demo-menu-all"><a href="<?= url('/ukazka/zaklad') ?>">Zobrazit jen základ</a></p><?php endif ?>
    <?php if (!$accountant): ?><form class="admin-find" method="get" action="<?= url('/hledat') ?>" role="search"><label class="sr-only" for="admin-find">Najít v administraci</label><input type="search" id="admin-find" name="q" placeholder="Najít v administraci…" title="Klávesa / skočí do hledání" autocomplete="off" data-admin-find></form><?php endif ?>
    <?php foreach ($adminAreas as $ak => [$aLabel, $aIcon, $hrefs]): $items = array_diff_key(array_intersect_key($adminNav, array_flip($hrefs)), array_flip(ADMIN_MENU_HIDDEN)); if (!$items) { continue; } ?>
      <details class="admin-group admin-area admin-area-<?= e($ak) ?>" open data-area="<?= e($ak) ?>" data-area-href="<?= e(url($areaFirst($ak))) ?>"<?= $ak === $areaCurrent ? ' data-area-current' : '' ?>><summary class="admin-label"><?= icon($aIcon) ?><span><?= e($aLabel) ?></span><?= ceka_badge($areaN($ak)) ?></summary>
        <ul><?php foreach ($hrefs as $href): if (!isset($items[$href])) { continue; } $isHub = isset($hubOf[$href]) && count($adminHubs[$hubOf[$href]][1]) > 1;
          if ($isHub && $adminHubs[$hubOf[$href]][1][0] !== $href) { continue; }   // část skupiny – v menu ji zastupuje první dostupná část ?>
          <?php $findWords = implode(' ', array_map(fn($m) => ($adminNav[$m] ?? '') . ' ' . (ADMIN_SEARCH_WORDS[$m] ?? ''), $isHub ? $adminHubs[$hubOf[$href]][1] : [$href])); $tag = $hubTag($href); ?>
          <li data-find="<?= e($findWords) ?>"><a href="<?= url($href) ?>"<?= $hubActive($href) ? ' aria-current="page"' : '' ?><?= str_contains($tag, 'plan-lock') ? ' class="is-locked"' : '' ?>><?= e($isHub ? $adminHubs[$hubOf[$href]][0] : $items[$href]) ?><?= ceka_badge($isHub ? $hubN($href) : ($adminN[$href] ?? 0)) ?><?php if (!$isHub && isset($adminBeta[$href])): ?> <span class="plan-tag tag-beta">Beta</span><?php endif ?><?= $tag ?></a></li><?php endforeach ?>
</ul>
      </details>
    <?php endforeach ?>
    <?php endif ?>
  </div>
</nav>
<?php endif ?>

<main id="obsah">
  <?php if (is_admin() && function_exists('start_active_step') && $path !== '/admin/start' && ($stStep = start_active_step($path))): ?>
  <div class="st-bar" role="region" aria-label="Spuštění webu"><div class="wrap st-bar-in">
    <span><strong>Spuštění webu</strong> · krok <?= $stStep['index'] ?> z <?= count(START_PHASES) ?>: <?= e($stStep['title']) ?>
      <?= $stStep['done'] ? '<span class="st-bar-ok">✓ ' . e($stStep['summary'] !== '' ? $stStep['summary'] : 'hotovo') . '</span>' : '' ?></span>
    <a class="btn btn-small" href="<?= url('/admin/start') ?>?z=<?= e($stStep['key']) ?>#krok-<?= e($stStep['key']) ?>"><?= $stStep['done'] ? 'Hotovo, pokračovat' : 'Zpět na spuštění webu' ?></a>
  </div></div>
  <?php endif ?>
  <?php if ($inAdmin && $path !== '/admin' && str_starts_with($path, '/admin')): ?>
  <?php /* Drobečková navigace: oblast › položka menu – ať je vidět, kde správce je, i když stránka má jiný nadpis. */ ?>
  <div class="wrap"><nav class="admin-crumbs" aria-label="Kde jste"><a href="<?= url($areaFirst($areaCurrent)) ?>"><?= e($adminAreas[$areaCurrent][0]) ?></a><span aria-hidden="true">›</span><span aria-current="location"><?= e($adminCurrent) ?></span></nav></div>
  <?php endif ?>
  <?php if ($inAdmin && ($tabHub = array_values(array_filter($adminHubs ?? [], fn($hb) => count($hb[1]) > 1 && array_filter($hb[1], $adminActive)))[0] ?? null)): ?>
  <?php /* Záložky skupiny z menu. Název skupiny už nad nimi není (opakoval drobečkovou navigaci, záložku i nadpis) – nese ho jen popisek navigace pro čtečky. */ ?>
  <div class="wrap"><nav class="admin-tabs" aria-label="<?= e($tabHub[0]) ?>"><?php foreach ($tabHub[1] as $th): ?><a href="<?= url($th) ?>"<?= $adminActive($th) ? ' aria-current="page"' : '' ?>><?= e($adminNav[$th]) ?><?= ceka_badge($adminN[$th] ?? 0) ?><?php if (isset($adminBeta[$th])): ?> <span class="plan-tag tag-beta">Beta</span><?php endif ?><?= $navTag($th) ?></a><?php endforeach ?></nav></div>
  <?php endif ?>
  <?php if (!empty($GLOBALS['PLAN_READONLY']) && is_admin()): $ro = PLAN_FEATURES[$GLOBALS['PLAN_READONLY']]; ?><div class="wrap"><div class="flash flash-info" translate="no">Zkouška funkce „<?= e($ro[1]) ?>“ skončila. Vše, co v ní je, zůstává uložené a viditelné, ale nejde nic přidat ani změnit.<?= shop_link(url('/admin/predplatne') . '#edice', 'Přejít na edici ' . EDITIONS[$ro[0]], ' ') ?></div></div><?php endif ?>
  <?php if (is_admin() && plan_managed() && ($pt = plan_tenant()) && ($pt['delete_at'] ?? '') !== '' && $path !== '/admin/predplatne'): ?><div class="wrap"><div class="flash flash-error" translate="no">Tento web bude <strong>smazán <?= cz_date($pt['delete_at']) ?></strong> na žádost správce webu.<?php if (shop_shown()): ?> <a href="<?= url('/admin/predplatne') ?>#zrusit">Zobrazit nebo vzít žádost zpět</a><?php else: /* v aplikaci se stránka Předplatné neukazuje */ ?><form method="post" action="<?= url('/admin/predplatne/zrusit-web') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-small" type="submit">Vzít žádost zpět – web nemazat</button></form><?php endif ?></div></div><?php endif ?>
  <?php if ($inAdmin && is_audit()): ?><div class="wrap"><div class="flash flash-info audit-note">Jste v administraci jako <strong>kontrolní komise</strong> – vidíte vše, ale nic nezměníte. Tlačítka pro úpravy nefungují; změny dělá výbor.</div></div><?php endif ?>
  <?php if (is_admin() && !empty($_SESSION['prep'])): ?><div class="wrap"><div class="flash flash-info" translate="no"><strong>Připravujete web za výbor.</strong> Návštěvníci zatím vidí „Web se připravuje“. Až budete hotovi, pošlete výboru odkaz v konzoli → Příprava webů (Hotovo – poslat odkaz).</div></div>
  <?php elseif (is_admin() && letter_unclaimed()): if ($path !== '/prevzeti'): ?><div class="wrap"><div class="flash flash-info" translate="no"><strong>Web Vašeho domu je založený.</strong> Zatím ho vidíte jen Vy. Aby Vám zůstal, uložte si k němu přístup. <a class="btn btn-small" href="<?= url('/prevzeti') ?>">Uložit přístup</a></div></div><?php endif ?>
  <?php elseif (is_admin() && setting('verify_pending') !== '' && $path !== '/admin/start' && !str_starts_with($path, '/pozvanka/')): $founderNote = founder_notice_html(); if ($founderNote !== ''): ?><div class="wrap"><div class="flash flash-info" translate="no"><?= $founderNote ?></div></div><?php else: ?><div class="wrap"><div class="flash flash-info" translate="no"><strong>Potvrďte e-mail.</strong> Dokud nekliknete na odkaz z e-mailu, který jsme poslali na <?= e(explode('|', setting('verify_pending') . '|')[1]) ?>, web vidíte jen Vy – návštěvníci uvidí „Web se připravuje“.
    <form method="post" action="<?= url('/overit-email/znovu') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Poslat odkaz znovu</button></form></div></div><?php endif; endif ?>
  <?php if ($billingNote !== ''): ?><div class="wrap"><div class="flash flash-info bill-note" translate="no"><?= e($billingNote) ?> <a href="<?= url('/admin/predplatne') ?>">Zobrazit platební údaje</a></div></div><?php endif ?>
  <?php if ($flash): ?>
    <div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status" data-flash><?= e($flash['msg']) ?><?php if (!empty($flash['link']) && !shop_blocked(strtok((string) $flash['link'][0], '#?'))): ?> <a href="<?= url($flash['link'][0]) ?>"><?= e($flash['link'][1]) ?></a><?php endif ?></div></div>
  <?php endif ?>
  <?= !$nosigFetch && function_exists('passkey_offer_html') ? passkey_offer_html($path) : '' ?>
  <?php if ($oldInput = old_input_take()): ?><div hidden translate="no" data-old-input="<?= e(json_encode($oldInput, JSON_UNESCAPED_UNICODE)) ?>" data-msg="<?= e(trim(t('Vrátili jsme do formuláře, co jste napsali.', $jsLang))) ?>" data-msg-files="<?= e(trim(t('Přílohy je potřeba vybrat znovu.', $jsLang))) ?>"></div><?php endif ?>
  <?php
  // Nápověda k této stránce: malé „?“ vpravo vedle nadpisu stránky (page_help_attach), ne pruh nad obsahem.
  ob_start();
  if ($obor === '' && $inAdmin && is_admin() && function_exists('help_for_path') && !str_starts_with($path, '/admin/napoveda')) { require __DIR__ . '/_page_help.php'; }
  if ($obor === '' && !$inAdmin && user() && function_exists('help_for_resident')) { require __DIR__ . '/_resident_help.php'; }
  // Administrace na telefonu: šipka u nadpisu otevře ostatní stránky téže oblasti (místo záložek, které ujížděly doprava).
  $areaPages = $inAdmin && !$demoSimple ? array_values(array_filter($adminAreas[$areaCurrent][2], fn($h) => isset($adminNav[$h]) && !in_array($h, ADMIN_MENU_HIDDEN, true))) : [];
  $pick = count($areaPages) > 1 && str_contains($content, 'page-head') ? '<button class="app-pick" type="button" popovertarget="app-oblast" aria-label="Další stránky: ' . e($adminAreas[$areaCurrent][0]) . '">' . icon('chevron')
      . ceka_badge($areaN($areaCurrent) - array_sum(array_map(fn($h) => $adminActive($h) ? ($adminN[$h] ?? 0) : 0, $areaPages)), 'app-n') . '</button>' : '';
  [$content, $pageCreate] = $inAdmin ? page_create($content) : [$content, is_admin() ? app_create_here($path, $adminNav) : []];
  if ($inAdmin && $obor === '') { $content = feature_tip_attach($content, $path); }
  echo page_help_attach(chips_sheet($content), $pick . trim((string) ob_get_clean()));
  ?>
</main>
<?php if ($inAdmin): ?></div><?php endif ?>

<footer class="site-footer">
  <div class="wrap footer-grid">
    <div>
      <strong class="footer-title"><?= e(site('full')) ?></strong>
      <?php $fAddr = setting('address'); $fIco = setting('ico'); $fAcc = setting('account'); ?>
      <?php if ($fAddr !== '' || $fIco !== '' || $fAcc !== ''): ?><p><?= e($fAddr) ?><?= $fAddr !== '' && ($fIco !== '' || $fAcc !== '') ? '<br>' : '' ?><?= $fIco !== '' ? 'IČ ' . e($fIco) : '' ?><?= $fIco !== '' && $fAcc !== '' ? ' · ' : '' ?><?= $fAcc !== '' ? 'účet ' . e($fAcc) : '' ?></p><?php endif ?>
      <?php if (function_exists('partner_brand') && ($pb = partner_brand())): ?>
      <p class="partner-brand" translate="no"><?php if ($pb['logo'] !== ''): ?><img src="<?= e($pb['logo']) ?>" alt="" class="partner-brand-logo"><?php endif ?>
        <span>Dům spravuje <strong><?= $pb['web'] !== '' ? '<a href="' . e($pb['web']) . '" rel="noopener" target="_blank">' . e($pb['name']) . '</a>' : e($pb['name']) ?></strong><?= $pb['phone'] !== '' ? '<br><a href="' . e(tel_href($pb['phone'])) . '">' . e($pb['phone']) . '</a>' : '' ?><?= $pb['email'] !== '' ? ($pb['phone'] !== '' ? ' · ' : '<br>') . '<a href="mailto:' . e($pb['email']) . '">' . e($pb['email']) . '</a>' : '' ?></span></p>
      <?php endif ?>
    </div>
    <nav class="footer-cols footer-cols-2" aria-label="Patička">
      <?php if (!$accountantOnly): ?><div><h2 class="footer-head">Na webu</h2><ul>
        <?php if (feature_on('aktuality')): ?><li><a href="<?= url('/aktuality') ?>">Aktuality</a></li><?php endif ?>
        <?php if (feature_on('dokumenty')): ?><li><a href="<?= url('/dokumenty') ?>">Dokumenty</a></li><?php endif ?>
        <?php if (feature_on('kontakty')): ?><li><a href="<?= url('/kontakty') ?>">Kontakty</a></li><?php endif ?>
        <?php if ($u): ?><li><a href="<?= url('/hlaseni') ?>#moje">Moje hlášení chyb webu</a></li><?php endif ?></ul></div><?php endif ?>
      <div><h2 class="footer-head">Informace</h2><ul>
        <?php if (app_store_links()): ?><li><a href="<?= url('/telefon') ?>">Aplikace do telefonu</a></li><?php endif ?>
        <li><a href="<?= $obor !== '' && !obor_live() ? e(platform_url('/ochrana-udaju')) : url('/ochrana-udaju') ?>">Ochrana osobních údajů</a></li>
        <li><a href="<?= url('/hlaseni') ?>?z=<?= e(rawurlencode(report_back($GLOBALS['PATH'] ?? '/'))) ?>" data-report-open>Chyba nebo nápad k webu</a></li>
        <?php if (setting('webmaster_email')): ?><li><a href="mailto:<?= e(setting('webmaster_email')) ?>">Napsat správci webu</a></li><?php endif ?>
        <?php if (app_shell() !== ''): ?><li><a href="<?= APP_CHANGE_HOUSE ?>">Změnit dům v aplikaci</a></li>
        <?php elseif (plan_managed() && plan_edition() === 'free'): ?><li class="powered"><?php if ($obor === ''): ?>Web pro SVJ zdarma: <a href="<?= e(platform_url()) ?>"><?= e(pset('service_name')) ?></a><?php else: ?>Web zdarma: <a href="<?= e(platform_url(OBORY[$obor]['path'])) ?>"><?= e(pset('service_name')) ?></a><?php endif ?></li>
        <?php elseif (plan_managed() && setting('powered_hide') !== '1'): ?><li class="powered">Web <?= $obor === '' ? 'domu ' : '' ?>běží na službě <a href="<?= e(platform_url()) ?>"><?= e(pset('service_name')) ?></a></li><?php endif ?></ul></div>
    </nav>
  </div>
  <div class="wrap footer-bottom"><?= theme_switch(plan_has('sablony'), $u && empty($GLOBALS['DEMO'])) ?>
    <?php if (plan_has('jazyky') && page_translatable()): ?><span class="lang-switch" role="group" aria-label="Jazyk" translate="no"><span class="switch-label" aria-hidden="true">Jazyk</span><?php foreach (LANGS as $code => $langName): ?><a href="<?= url('/jazyk/' . $code) ?>" lang="<?= $code ?>" hreflang="<?= $code ?>"<?= current_lang() === $code ? ' aria-current="true"' : '' ?>><?= strtoupper($code) ?></a><?php endforeach ?></span><?php endif ?>
  </div>
</footer>
<?php require __DIR__ . '/_app_nav.php'; ?>
<?php require __DIR__ . '/reports/_widget.php'; ?>
<?php if (function_exists('assistant_widget_on') && assistant_widget_on()) { require __DIR__ . '/_assistant_widget.php'; } ?>
</body>
</html>
