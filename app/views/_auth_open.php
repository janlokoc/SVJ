<?php
/* Přihlašovací obrazovka (12/2026): barevná plocha se šikmou hranou, logo, nadpis a sloupec s formulářem. Společné pro weby domů,
   web služby, partnerský portál i konzoli. Otevírá .auth-pane, zavírá ho _auth_close.php.
   $auth = ['title', 'lead' => '', 'flip' => false (opačný sklon: odkaz e-mailem, zapomenuté heslo), 'still' => false (bez úvodu, např. po chybě)] */
$authLayout = $GLOBALS['LAYOUT'] ?? 'layout';
$authHouse = $authLayout === 'layout';
$authName = $authHouse ? site('title') : (string) pset('service_name');
$authFlash = flash();   // zpráva patří do sloupce s formulářem, ne nad barevnou plochu (layout ji pak už nevypíše)
$authStill = !empty($auth['still']) || $authFlash;
?>
<link rel="stylesheet" href="<?= e(asset('ds-login.css')) ?>">
<div class="auth-stage<?= !empty($auth['flip']) ? ' is-flip' : '' ?>"<?= $authStill ? ' data-still' : '' ?>>
  <script src="<?= e(asset('login.js')) ?>"></script>
  <span class="auth-l auth-l1" aria-hidden="true"></span><span class="auth-l auth-l2" aria-hidden="true"></span><span class="auth-l auth-l3" aria-hidden="true"></span>
  <a class="auth-brand" href="<?= $authHouse ? url('/') : e(platform_url('/')) ?>" translate="no">
    <?php if ($authHouse && site_logo_used() !== ''): ?><img src="<?= url('/logo') ?>?v=<?= e(substr(site_logo_used(), 0, 8)) ?>" alt="">
    <?php else: ?><svg viewBox="0 0 44 32" aria-hidden="true"><rect x="1" y="9" width="9" height="22" rx="1.5"/><rect x="12" y="3" width="9" height="28" rx="1.5"/><rect x="23" y="9" width="9" height="22" rx="1.5"/><rect x="34" y="3" width="9" height="28" rx="1.5"/></svg><?php endif ?>
    <strong><?= e($authName !== '' ? $authName : 'Platforma SVJ') ?></strong></a>
  <div class="auth-head"><h1><?= e($auth['title']) ?></h1><?php if (($auth['lead'] ?? '') !== ''): ?><p><?= e($auth['lead']) ?></p><?php endif ?></div>
  <div class="auth-pane auth-card">
    <?php if ($authFlash): ?><div class="flash flash-<?= e($authFlash['type']) ?>" role="status"><?= e($authFlash['msg']) ?><?php if (!empty($authFlash['link'])): ?> <a href="<?= url($authFlash['link'][0]) ?>"><?= e($authFlash['link'][1]) ?></a><?php endif ?></div><?php endif ?>
