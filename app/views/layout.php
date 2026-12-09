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
$chatUnread = $u && isset($more['/zpravy']) ? (int) val('SELECT COUNT(*) FROM messages WHERE to_id = ? AND read_at IS NULL', [$u['id']]) : 0;
$caseUnread = $u && isset($more['/byt']) && function_exists('unitcase_unread') ? unitcase_unread($u) : 0;   // Závady v bytě (nájemník ↔ vlastník)
$active = fn(string $href) => $href === '/' ? $path === '/' : str_starts_with($path, $href);
$adminNav = ADMIN_NAV_BASE;
if (!reports_central()) {
    $adminNav['/admin/hlaseni'] = 'Hlášení';
}
$adminNav = array_diff_key($adminNav, array_flip($hiddenPaths));
$billing = $GLOBALS['BILLING'] ?? ['mode' => 'free', 'until' => '', 'days' => 0];
if ($billing['mode'] !== 'free') {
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
$billingNote = !is_admin() || $path === '/admin/predplatne' ? '' : match (true) {
    $billing['mode'] === 'grace' => 'Předplatné edice ' . EDITIONS[$billing['edition']] . ' skončilo. Bez platby web brzy přejde na edici Zdarma.',
    $billing['mode'] === 'trial' && $billing['days'] <= 7 => 'Edice ' . (EDITIONS[$billing['edition']] ?? 'Standard') . ' na zkoušku končí ' . cz_date($billing['until']) . ', potom web poběží v edici Zdarma.',
    $billing['mode'] === 'paid' && $billing['days'] <= 14 => 'Předplatné edice ' . EDITIONS[$billing['edition']] . ' končí ' . cz_date($billing['until']) . '.',
    default => '',
};
$inAdmin = str_starts_with($path, '/admin') && can_view_admin();
// Hláška se zobrazí jen na skutečné stránce; požadavek prohlížeče na neexistující soubor (např. /favicon.ico) ji nesmí spotřebovat.
$flash = http_response_code() >= 400 && http_response_code() !== 422 ? null : flash();
?>
<!doctype html>
<html lang="<?= e(page_translatable() ? current_lang() : 'cs') ?>" data-look="<?= e(site_look_used()) ?>" data-style="<?= e(site_style_used()) ?>"<?= theme_attr() ?><?= festive_on() ? ' data-festive="1"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(!empty($title) ? $title . ' · ' . site('name') : trim(site('name') . ' ' . site('accent'))) ?></title>
<meta name="description" content="<?= e($GLOBALS['PAGE_META']['description'] ?? site('full') . ' – aktuality, dokumenty a kontakty.') ?>">
<?= page_meta_html((array) ($GLOBALS['PAGE_META'] ?? [])) ?>
<?= favicon_links() ?>
<link rel="manifest" href="<?= url('/manifest.webmanifest') ?>">
<link rel="apple-touch-icon" href="<?= url('/apple-touch-icon.png') ?>?v=<?= e(substr(md5(site_look_used() . site_logo_used()), 0, 8)) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e(mb_substr(site('title'), 0, 14)) ?>">
<meta name="theme-color" content="<?= e(LOOK_COLORS[site_look_used()]) ?>">
<link rel="stylesheet" href="<?= asset('style.css') ?>"><?= print_source_link($path) ?>
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<?php $jsLang = page_translatable() ? current_lang() : 'cs'; /* texty, které doplňuje až skript (assets/app.js), v jazyce stránky */ ?>
<body<?= $inAdmin ? ' class="in-admin"' : '' ?> data-sending="<?= e(trim(t('Odesílám…', $jsLang))) ?>" data-offline-msg="<?= e(trim(t('Nejste připojeni k internetu. Co jste napsali, zůstává ve formuláři – odešlete to, až se připojení vrátí.', $jsLang))) ?>" data-offline-bar="<?= e(trim(t('Bez připojení k internetu – zobrazená stránka nemusí být aktuální.', $jsLang))) ?>" data-copied="<?= e(trim(t('Zkopírováno', $jsLang))) ?>" data-copy-select="<?= e(trim(t('Označeno – zkopírujte', $jsLang))) ?>" data-pw-show="<?= e(trim(t('Zobrazit heslo', $jsLang))) ?>" data-pw-hide="<?= e(trim(t('Skrýt heslo', $jsLang))) ?>" data-to-top="<?= e(trim(t('Nahoru', $jsLang))) ?>">
<?= staging_bar() ?>
<?= support_bar() ?>
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="<?= url('/') ?>" aria-label="<?= e(site('name')) ?> – úvodní stránka">
      <?php if (site_logo_used() !== ''): ?><img class="brand-logo" src="<?= url('/logo') ?>?v=<?= e(substr(site_logo_used(), 0, 8)) ?>" alt="">
      <?php else: ?>      <svg class="brand-mark" viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg><?php endif ?>
      <span class="brand-text"><strong><?= e(site('title')) ?></strong><small><?= e(trim('SVJ' . (site('accent') !== '' ? ' · ' . site('accent') : ''))) ?></small></span>
    </a>
    <a class="search-quick" href="<?= url('/hledat') ?>" aria-label="Hledat na webu" title="Hledat na webu"><?= icon('search') ?></a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="hlavni-menu"><?= icon('menu') ?><span>Menu</span></button>
    <nav class="site-nav" id="hlavni-menu" aria-label="Hlavní menu">
      <ul>
        <?php foreach ($nav as $href => $label): ?>
          <li><a href="<?= url($href) ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>><?= $label ?></a></li>
        <?php endforeach ?>
        <?php if ($more): $moreActive = (bool) array_filter(array_keys($more), $active) || str_starts_with($path, '/terminy'); ?>
          <li class="nav-more"><details<?= $moreActive ? ' class="is-active"' : '' ?>><summary>Pro obyvatele<?= $chatUnread + $caseUnread ? ' <span class="nav-count" title="Nepřečtené zprávy">' . ($chatUnread + $caseUnread) . '</span>' : '' ?></summary>
            <ul><?php foreach ($more as $href => $label): ?><li><a href="<?= url($href) ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>><?= $label ?><?= $href === '/zpravy' && $chatUnread ? ' <span class="nav-count">' . $chatUnread . '</span>' : '' ?><?= $href === '/byt' && $caseUnread ? ' <span class="nav-count">' . $caseUnread . '</span>' : '' ?></a></li><?php endforeach ?></ul>
          </details></li>
        <?php endif ?>
      </ul>
      <div class="nav-user">
        <a class="search-link" href="<?= url('/hledat') ?>" title="Hledat na webu"><?= icon('search') ?><span>Hledat</span></a>
        <?php if ($u): ?>
          <?php if (in_array($u['role'], ['admin', 'kontrola'], true)): ?><a class="btn btn-small" href="<?= url('/admin') ?>">Administrace</a><?php endif ?>
          <a class="user-link" href="<?= url('/muj-ucet') ?>" aria-label="Můj účet" title="Můj účet"><?= icon('user') ?><span class="user-id"><strong><?= e($u['name']) ?></strong><small><?= e(user_badge($u)) ?></small></span></a>
          <form method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Odhlásit</button></form>
        <?php else: ?>
          <a class="btn btn-small" href="<?= url('/prihlaseni') ?>"><?= icon('lock') ?> <?= !empty($GLOBALS['DEMO']) ? 'Vstoupit do ukázky' : 'Přihlásit se' ?></a>
        <?php endif ?>
      </div>
    </nav>
  </div>
</header>
<?php if (festive_on()): ?><?php if (festive_lights_on()): ?><div class="festive-lights" aria-hidden="true"><?php for ($fi = 0; $fi < 40; $fi++): ?><i></i><?php endfor ?></div><?php endif ?><?= festive_snow_html() ?><?php endif ?>

<?php if (!empty($GLOBALS['DEMO'])): ?>
<div class="demo-bar" translate="no"><div class="wrap">
  <span class="demo-intro"><?php if (!empty($_SESSION['partner'])): ?><a class="demo-back" href="<?= e(platform_url('/partner/')) ?>"><?= icon('arrow') ?> Zpět do partnerského portálu</a><?php else: ?><a class="demo-back" href="<?= e(platform_url('/')) ?>"><?= icon('arrow') ?> Zpět na <?= e(pset('service_name')) ?></a><?php endif ?> <span><strong>Ukázkový web.</strong> Vše si proklikejte, změny se neukládají.</span></span>
  <span class="demo-actions">Dívat se jako
    <form method="post" action="<?= url('/demo-prihlaseni') ?>"><?= csrf_field() ?><input type="hidden" name="jako" value="host"><button class="btn btn-small<?= !$u ? '' : ' btn-ghost' ?>" type="submit">návštěvník</button></form>
    <form method="post" action="<?= url('/demo-prihlaseni') ?>"><?= csrf_field() ?><input type="hidden" name="jako" value="resident"><button class="btn btn-small<?= $u && $u['role'] !== 'admin' ? '' : ' btn-ghost' ?>" type="submit">obyvatel</button></form>
    <form method="post" action="<?= url('/demo-prihlaseni') ?>"><?= csrf_field() ?><input type="hidden" name="jako" value="admin"><button class="btn btn-small<?= $u && $u['role'] === 'admin' ? '' : ' btn-ghost' ?>" type="submit">správce (výbor)</button></form>
    <a class="btn btn-small btn-accent" href="<?= e(platform_url('/registrace')) ?>">Založit vlastní web</a></span>
  <span class="demo-actions demo-editions">Edice
    <?php $de = plan_edition(); foreach (EDITIONS as $ek => $en): ?><form method="post" action="<?= url('/demo-edice') ?>"><?= csrf_field() ?><input type="hidden" name="edice" value="<?= $ek ?>"><button class="btn btn-small<?= $de === $ek ? '' : ' btn-ghost' ?>" type="submit"<?= $de === $ek ? ' aria-pressed="true"' : '' ?>><?= e($en) ?></button></form><?php endforeach ?></span>
</div></div>
<?php endif ?>
<?php if ($inAdmin):
    // Položky administrace seskupené podle toho, k čemu slouží; skupina bez dostupných položek se nezobrazí.
    $adminGroups = ['Obsah webu' => ['/admin/aktuality', '/admin/dokumenty', '/admin/kontakty', '/admin/shromazdeni', '/admin/terminy', '/admin/vyveska'],
        'Komunikace' => ['/admin/zpravy', '/admin/hlasovani', '/admin/ankety', '/admin/zavady'],
        'Dům a lidé' => ['/admin/jednotky', '/admin/uzivatele', '/admin/platby', '/admin/insolvence', '/admin/klice'],
        'Provoz domu' => ['/admin/autopilot', '/admin/prehled-spravy', '/admin/ukoly', '/admin/odecty', '/admin/revize', '/admin/dodavatele', '/admin/rezervace'],
        'Správa webu' => ['/admin/pruvodce', '/admin/napoveda', '/admin/nastaveni', '/admin/zaznamy', '/admin/zaloha', '/admin/predplatne', '/admin/spravce-domu', '/admin/hlaseni']];
    foreach ((array) ($GLOBALS['EXT_ADMIN_NAV'] ?? []) as $extHref => [, $extGroup]) {
        if (isset($adminGroups[$extGroup]) && !in_array($extHref, $adminGroups[$extGroup], true)) {
            $adminGroups[$extGroup][] = $extHref;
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
    $navTag = function (string $href) use ($planAdmin): string {
        $pk = $planAdmin[$href] ?? (function_exists('plan_feature_for') ? plan_feature_for($href) : null);
        if (!$pk || !isset(PLAN_FEATURES[$pk]) || ($ps = plan_state($pk)) === 'on') {
            return '';
        }
        return ' <span class="plan-tag">' . ($ps === 'trial' ? 'zkouška' : e(EDITIONS[PLAN_FEATURES[$pk][0]])) . '</span>';
    };
    $hubTag = function (string $href) use ($hubOf, $adminHubs, $navTag): string {
        $members = isset($hubOf[$href]) ? $adminHubs[$hubOf[$href]][1] : [$href];
        $tags = array_map($navTag, $members);
        return in_array('', $tags, true) ? '' : $tags[0];   // štítek edice jen když není dostupná žádná část
    };
    $adminCurrent = 'Přehled';
    foreach ($adminNav as $href => $label) {
        if ($href !== '/admin' && $adminActive($href)) {
            $adminCurrent = $label;
        }
    }
?>
<div class="admin-shell">
<nav class="admin-nav" aria-label="Administrace">
  <button class="admin-toggle" type="button" aria-expanded="false" aria-controls="admin-menu"><?= icon('menu') ?><span>Administrace · <?= e($adminCurrent) ?></span></button>
  <div class="admin-menu" id="admin-menu">
    <form class="admin-find" method="get" action="<?= url('/hledat') ?>" role="search"><label class="sr-only" for="admin-find">Najít v administraci</label><input type="search" id="admin-find" name="q" placeholder="Najít v administraci…" autocomplete="off" data-admin-find></form>
    <?php if (isset($adminNav['/admin'])): ?><a class="admin-home" href="<?= url('/admin') ?>"<?= $adminActive('/admin') ? ' aria-current="page"' : '' ?>>Přehled</a><?php endif ?>
    <?php foreach ($adminGroups as $group => $hrefs): $items = array_intersect_key($adminNav, array_flip($hrefs)); if (!$items) { continue; } ?>
      <div class="admin-group"><span class="admin-label"><?= e($group) ?></span>
        <ul><?php foreach ($hrefs as $href): if (!isset($items[$href])) { continue; } $isHub = isset($hubOf[$href]) && count($adminHubs[$hubOf[$href]][1]) > 1;
          if ($isHub && $adminHubs[$hubOf[$href]][1][0] !== $href) { continue; }   // část skupiny – v menu ji zastupuje první dostupná část ?>
          <?php $findWords = implode(' ', array_map(fn($m) => ($adminNav[$m] ?? '') . ' ' . (ADMIN_SEARCH_WORDS[$m] ?? ''), $isHub ? $adminHubs[$hubOf[$href]][1] : [$href])); ?>
          <li data-find="<?= e($findWords) ?>"><a href="<?= url($href) ?>"<?= $hubActive($href) ? ' aria-current="page"' : '' ?>><?= e($isHub ? $adminHubs[$hubOf[$href]][0] : $items[$href]) ?><?php if (!$isHub && isset($adminBeta[$href])): ?> <span class="plan-tag tag-beta">Beta</span><?php endif ?><?= $hubTag($href) ?></a></li><?php endforeach ?></ul>
      </div>
    <?php endforeach ?>
    <?php if (plan_managed()): ?>
      <?php $planned = planned_features(); $plannedOpen = str_starts_with($path, '/admin/predplatne/funkce/'); ?>
      <?php if ($planned): ?><details class="admin-group admin-planned"<?= $plannedOpen ? ' open' : '' ?>><summary class="admin-label">Připravujeme (<?= count($planned) ?>)</summary>
        <ul><?php foreach ($planned as $pk => $pf): $ph = '/admin/predplatne/funkce/' . $pk; ?><li><a href="<?= url($ph) ?>"<?= $path === $ph ? ' aria-current="page"' : '' ?> title="<?= e($pf[2]) ?>"><?= e($pf[3]) ?></a></li><?php endforeach ?></ul>
      </details><?php endif ?>
    <?php endif ?>
  </div>
</nav>
<?php endif ?>

<main id="obsah">
  <?php if (is_admin() && function_exists('start_active_step') && $path !== '/admin/start' && ($stStep = start_active_step())): $stSum = start_summary(); ?>
  <div class="st-bar" role="region" aria-label="Spuštění webu"><div class="wrap st-bar-in">
    <span><strong>Spuštění webu</strong> · krok <?= $stSum['index'] ?> z <?= $stSum['total'] ?>: <?= e($stStep['title']) ?>
      <?= $stStep['done'] ? '<span class="st-bar-ok">✓ ' . e($stStep['summary'] !== '' ? $stStep['summary'] : 'hotovo') . '</span>' : '' ?></span>
    <a class="btn btn-small" href="<?= url('/admin/start') ?>?z=<?= e($stStep['key']) ?>#krok-<?= e($stStep['key']) ?>"><?= $stStep['done'] ? 'Hotovo, pokračovat' : 'Zpět na spuštění webu' ?></a>
  </div></div>
  <?php endif ?>
  <?php if ($inAdmin && ($tabHub = array_values(array_filter($adminHubs ?? [], fn($hb) => count($hb[1]) > 1 && array_filter($hb[1], $adminActive)))[0] ?? null)): ?>
  <?php /* Název skupiny z menu nad záložkami: položka menu „E-maily“ otevře stránku s jiným nadpisem – ať je vidět, kde správce je. */ ?>
  <div class="wrap"><p class="admin-hub-name"><?= e($tabHub[0]) ?></p><nav class="admin-tabs" aria-label="<?= e($tabHub[0]) ?>"><?php foreach ($tabHub[1] as $th): ?><a href="<?= url($th) ?>"<?= $adminActive($th) ? ' aria-current="page"' : '' ?>><?= e($adminNav[$th]) ?><?php if (isset($adminBeta[$th])): ?> <span class="plan-tag tag-beta">Beta</span><?php endif ?><?= $navTag($th) ?></a><?php endforeach ?></nav></div>
  <?php endif ?>
  <?php if (!empty($GLOBALS['PLAN_READONLY']) && is_admin()): $ro = PLAN_FEATURES[$GLOBALS['PLAN_READONLY']]; ?><div class="wrap"><div class="flash flash-info" translate="no">Zkouška funkce „<?= e($ro[1]) ?>“ skončila. Vše, co v ní je, zůstává uložené a viditelné, ale nejde nic přidat ani změnit. <a href="<?= url('/admin/predplatne') ?>#edice">Přejít na edici <?= e(EDITIONS[$ro[0]]) ?></a></div></div><?php endif ?>
  <?php if (is_admin() && plan_managed() && ($pt = plan_tenant()) && ($pt['delete_at'] ?? '') !== '' && $path !== '/admin/predplatne'): ?><div class="wrap"><div class="flash flash-error" translate="no">Tento web bude <strong>smazán <?= cz_date($pt['delete_at']) ?></strong> na žádost správce webu. <a href="<?= url('/admin/predplatne') ?>#zrusit">Zobrazit nebo vzít žádost zpět</a></div></div><?php endif ?>
  <?php if ($inAdmin && is_audit()): ?><div class="wrap"><div class="flash flash-info audit-note">Jste v administraci jako <strong>kontrolní komise</strong> – vidíte vše, ale nic nezměníte. Tlačítka pro úpravy nefungují; změny dělá výbor.</div></div><?php endif ?>
  <?php if (is_admin() && !empty($_SESSION['prep'])): ?><div class="wrap"><div class="flash flash-info" translate="no"><strong>Připravujete web za výbor.</strong> Návštěvníci zatím vidí „Web se připravuje“. Až budete hotovi, pošlete výboru odkaz v konzoli → Příprava webů (Hotovo – poslat odkaz).</div></div>
  <?php elseif (is_admin() && setting('verify_pending') !== '' && $path !== '/admin/start'): ?><div class="wrap"><div class="flash flash-info" translate="no"><strong>Potvrďte e-mail.</strong> Dokud nekliknete na odkaz z e-mailu, který jsme poslali na <?= e(explode('|', setting('verify_pending') . '|')[1]) ?>, web vidíte jen Vy – návštěvníci uvidí „Web se připravuje“.
    <form method="post" action="<?= url('/overit-email/znovu') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Poslat odkaz znovu</button></form></div></div><?php endif ?>
  <?php if ($billingNote !== ''): ?><div class="wrap"><div class="flash flash-info bill-note" translate="no"><?= e($billingNote) ?> <a href="<?= url('/admin/predplatne') ?>">Zobrazit platební údaje</a></div></div><?php endif ?>
  <?php if ($flash): ?>
    <div class="wrap"><div class="flash flash-<?= e($flash['type']) ?>" role="status" data-flash><?= e($flash['msg']) ?><?php if (!empty($flash['link'])): ?> <a href="<?= url($flash['link'][0]) ?>"><?= e($flash['link'][1]) ?></a><?php endif ?></div></div>
  <?php endif ?>
  <?= function_exists('passkey_offer_html') ? passkey_offer_html($path) : '' ?>
  <?php if ($oldInput = old_input_take()): ?><div hidden translate="no" data-old-input="<?= e(json_encode($oldInput, JSON_UNESCAPED_UNICODE)) ?>" data-msg="<?= e(trim(t('Vrátili jsme do formuláře, co jste napsali.', $jsLang))) ?>" data-msg-files="<?= e(trim(t('Přílohy je potřeba vybrat znovu.', $jsLang))) ?>"></div><?php endif ?>
  <?php if ($inAdmin && is_admin() && function_exists('help_for_path') && !str_starts_with($path, '/admin/napoveda')) { require __DIR__ . '/_page_help.php'; } ?>
  <?php if (!$inAdmin && user() && function_exists('help_for_resident')) { require __DIR__ . '/_resident_help.php'; } ?>
  <?= $content ?>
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
      <div><h2 class="footer-head">Na webu</h2><ul>
        <?php if (feature_on('aktuality')): ?><li><a href="<?= url('/aktuality') ?>">Aktuality</a></li><?php endif ?>
        <?php if (feature_on('dokumenty')): ?><li><a href="<?= url('/dokumenty') ?>">Dokumenty</a></li><?php endif ?>
        <?php if (feature_on('kontakty')): ?><li><a href="<?= url('/kontakty') ?>">Kontakty</a></li><?php endif ?>
        <?php if ($u): ?><li><a href="<?= url('/hlaseni') ?>#moje">Moje hlášení chyb webu</a></li><?php endif ?></ul></div>
      <div><h2 class="footer-head">Informace</h2><ul>
        <li><a href="<?= url('/ochrana-udaju') ?>">Ochrana osobních údajů</a></li>
        <li><a href="<?= url('/hlaseni') ?>?z=<?= e(rawurlencode(report_back($GLOBALS['PATH'] ?? '/'))) ?>" data-report-open>Nahlásit problém nebo nápad</a></li>
        <?php if (setting('webmaster_email')): ?><li><a href="mailto:<?= e(setting('webmaster_email')) ?>">Napsat správci webu</a></li><?php endif ?>
        <?php if (plan_managed() && plan_edition() === 'free'): ?><li class="powered">Web běží zdarma na <a href="<?= e(platform_url()) ?>"><?= e(pset('service_name')) ?></a></li><?php endif ?></ul></div>
    </nav>
  </div>
  <div class="wrap footer-bottom"><?= theme_switch() ?>
    <?php if (plan_has('jazyky') && page_translatable()): ?><span class="lang-switch" role="group" aria-label="Jazyk" translate="no"><span class="switch-label" aria-hidden="true">Jazyk</span><?php foreach (LANGS as $code => $langName): ?><a href="<?= url('/jazyk/' . $code) ?>" lang="<?= $code ?>" hreflang="<?= $code ?>"<?= current_lang() === $code ? ' aria-current="true"' : '' ?>><?= strtoupper($code) ?></a><?php endforeach ?></span><?php endif ?>
  </div>
</footer>
<?php require __DIR__ . '/reports/_widget.php'; ?>
<?php if (function_exists('assistant_widget_on') && assistant_widget_on()) { require __DIR__ . '/_assistant_widget.php'; } ?>
</body>
</html>
