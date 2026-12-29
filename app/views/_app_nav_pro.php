<?php
/**
 * Navigace konzole provozovatele a partnerského portálu na telefonu a tabletu – stejná jako ve webu domu (_app_nav.php; rozhodnutí
 * provozovatele 24. 12. 2026). Styly ds-app.css, chování app.js. Na počítači je skrytá, platí levé menu.
 * $pro: areas = [klíč => [název, ikona, [[adresa, název, číslo], …], číslo oblasti]], dock = [klíč => [název, adresa]],
 *       create = [[adresa, název, popis, ikona], …] (tlačítko +; $pageCreate = co se přidává na otevřené stránce),
 *       current = klíč oblasti, page = adresa stránky, account = [jméno, popis], links = [[adresa, název, popis, ikona], …].
 */
$proRow = fn(string $href, string $label, string $sub, string $icon, bool $on = false, int $n = 0) => '<a class="app-row" href="' . e($href) . '"' . ($on ? ' aria-current="page"' : '') . '>' . ($icon !== '' ? '<span class="app-ico">' . icon($icon) . '</span>' : '')
    . '<span class="app-text"><strong>' . e($label) . '</strong>' . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</span>' . ceka_badge($n, 'app-n') . '</a>';
$proRest = array_diff_key($pro['areas'], $pro['dock']); ?>
<nav class="app-bar" aria-label="Hlavní navigace">
  <?php foreach ($pro['dock'] as $ak => [$dLabel, $dHref]): if ($ak === array_key_last($pro['dock'])): ?>
  <button class="app-plus" type="button" popovertarget="app-novy" aria-label="Vytvořit"><?= icon('plus') ?></button>
  <?php endif ?>
  <a href="<?= url($dHref) ?>"<?= $ak === $pro['current'] ? ' aria-current="page"' : '' ?>><?= icon($pro['areas'][$ak][1]) ?><span><?= e($dLabel) ?></span><?= ceka_badge($pro['areas'][$ak][3], 'app-n') ?></a>
  <?php endforeach ?>
  <button type="button" popovertarget="app-vse"<?= isset($proRest[$pro['current']]) ? ' aria-current="true"' : '' ?>><?= icon('grid') ?><span>Vše</span><?= ceka_badge(array_sum(array_column($proRest, 3)), 'app-n') ?></button>
</nav>

<div class="app-sheet" id="app-novy" popover aria-label="Vytvořit">
  <h2>Vytvořit</h2>
  <?php if ($pageCreate ?? []): ?>
  <h3>Na této stránce</h3>
  <div class="app-list app-here"><?php foreach ($pageCreate as [$h, $l]): ?><a class="app-row" href="<?= $h ?>"><span class="app-ico"><?= icon('plus') ?></span><span class="app-text"><strong><?= $l ?></strong></span></a><?php endforeach ?></div>
  <h3>Další</h3>
  <?php endif ?>
  <div class="app-list"><?php foreach ($pro['create'] as [$h, $l, $s, $i]): if (in_array(url($h), array_column($pageCreate ?? [], 0), true)) { continue; } ?><?= $proRow(str_starts_with($h, $pro['page'] . '#') ? strstr($h, '#') : url($h), $l, $s, $i) ?><?php endforeach ?></div>
</div>

<div class="app-sheet" id="app-vse" popover aria-label="Vše">
  <h2>Vše</h2>
  <?php foreach ($pro['areas'] as [$aLabel, , $aItems]): ?>
  <section class="app-group"><h3><?= e($aLabel) ?></h3><div class="app-list app-list-2"><?php foreach ($aItems as [$h, $l, $n]): ?><a class="app-link" href="<?= url($h) ?>"<?= $h === $pro['page'] ? ' aria-current="page"' : '' ?>><span><?= e($l) ?></span><?= ceka_badge($n, 'app-n') ?></a><?php endforeach ?></div></section>
  <?php endforeach ?>
</div>

<?php [$oLabel, , $oItems] = $pro['areas'][$pro['current']]; if (count($oItems) > 1): ?>
<div class="app-sheet" id="app-oblast" popover aria-label="<?= e($oLabel) ?>">
  <h2><?= e($oLabel) ?></h2>
  <div class="app-list"><?php foreach ($oItems as [$h, $l, $n]): ?><?= $proRow(url($h), $l, '', '', $h === $pro['page'], $n) ?><?php endforeach ?></div>
</div>
<?php endif ?>

<?php $proFind = $pro['find'] ?? null; /* [adresa hledání v obsahu, název, příklad] – konzole hledá i domy */ ?>
<div class="app-sheet" id="app-hledat" popover aria-label="<?= $proFind ? e($proFind[1]) : 'Najít stránku' ?>">
  <h2><?= $proFind ? e($proFind[1]) : 'Najít stránku' ?></h2>
  <?php if ($proFind): ?><form class="app-find" role="search" method="get" action="<?= url($proFind[0]) ?>"><input type="search" name="hledat" placeholder="<?= e($proFind[2]) ?>" aria-label="<?= e($proFind[1]) ?>" autocomplete="off" maxlength="100" enterkeyhint="search" data-app-find="stranky"></form>
  <?php else: ?><div class="app-find" role="search"><input type="search" placeholder="Např. faktury" aria-label="Najít stránku" autocomplete="off" enterkeyhint="go" data-app-find></div><?php endif ?>
  <div data-app-hits hidden><h3>Přejít na</h3><div class="app-list"></div></div>
</div>

<div class="app-sheet" id="app-nastaveni" popover aria-label="Nastavení">
  <h2>Nastavení</h2>
  <div class="app-list">
    <?= $proRow(url('/ucet'), $pro['account'][0], $pro['account'][1], 'user') ?>
    <?php foreach ($pro['links'] as [$h, $l, $s, $i]): ?><?= $proRow($h, $l, $s, $i) ?><?php endforeach ?>
    <?= app_change_house_row() ?>
  </div>
  <div data-theme-menu><?= theme_panel() ?></div>
  <form class="app-list" method="post" action="<?= url('/odhlaseni') ?>"><?= csrf_field() ?><button class="app-row" type="submit"><span class="app-ico"><?= icon('logout') ?></span><span class="app-text"><strong>Odhlásit se</strong></span></button></form>
</div>
