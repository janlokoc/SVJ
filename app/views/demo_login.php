<?php $obor = function_exists('obor') ? obor() : ''; $u = user(); $now = !$u ? 'host' : ($u['role'] === 'admin' ? 'admin' : (($u['kind'] ?? '') === 'tenant' ? 'tenant' : 'resident')); ?>
<div class="wrap page">
  <?php if ($obor !== ''): ?><header class="page-head"><h1>Ukázka webu: <?= e(OBORY[$obor]['one']) ?></h1><p class="lead">Vše je smyšlené a nic se neukládá. Účet ani heslo nepotřebujete.</p></header>
  <?php elseif (function_exists('demo_tour_events') && demo_tour_events()): ?><header class="page-head"><h1>Podívejte se, jak proběhne shromáždění</h1><p class="lead">Od pozvánky po hotový zápis, na smyšleném domě. Nic nevyplňujete a nic se neukládá.</p></header>
  <?php else: ?><header class="page-head"><h1>Ukázka webu společenství</h1><p class="lead">Vše je smyšlené a nic se neukládá – není potřeba účet ani heslo. Ukázka běží v edici Premium, takže vidíte všechny funkce<?= shop_link(platform_url('/cenik'), 'ceníku', '; co je v které edici, najdete v ') ?>.</p></header><?php endif ?>
  <?php if ($obor === '' && function_exists('demo_tour_events') && demo_tour_events()): require __DIR__ . '/ext/ukazka/vstup.php'; else: ?>
  <h2 id="svj" class="demo-svj-h">Za koho se chcete podívat?</h2>
  <p class="muted">Mezi pohledy můžete kdykoli přepnout v liště nahoře.</p>
  <div class="demo-roles">
    <?php foreach ($obor !== '' ? obor_roles($obor) : [
        'host' => ['Návštěvník bez účtu', 'Co uvidí kdokoli, kdo web otevře: úvodní stránka, veřejné aktuality a dokumenty, kontakty na výbor a havarijní čísla. Neveřejné věci zůstanou skryté.', 'Prohlédnout jako návštěvník'],
        'resident' => ['Vlastník bytu', 'Co vidí vlastník po přihlášení: hlasování, ankety, hlášení závad, platby a vyúčtování jednotky, termíny, zprávy a dokumenty pro obyvatele i jen pro vlastníky.', 'Vstoupit jako vlastník'],
        'tenant' => ['Nájemník', 'Co vidí nájemník: hlášení závad, termíny, zprávy a dokumenty pro obyvatele. Výsledky hlasování vidí, hlasovat nemůže; aktuality a dokumenty jen pro vlastníky neuvidí.', 'Vstoupit jako nájemník'],
        'admin' => ['Přihlášený správce (výbor)', 'Celá administrace: obsah webu, uživatelé a jednotky, hromadné e-maily, hlasování, revize, úkoly, nastavení vzhledu a průvodce nastavením.', 'Vstoupit jako správce'],
    ] as $role => [$title, $desc, $btn]): ?>
    <form method="post" action="<?= url('/demo-prihlaseni') ?>" class="card<?= $now === $role ? ' is-current' : '' ?>"><?= csrf_field() ?><input type="hidden" name="jako" value="<?= $role ?>">
      <h2><?= e($title) ?><?= $now === $role ? ' <span class="tag">teď</span>' : '' ?></h2><p class="muted"><?= e($desc) ?></p>
      <button class="btn btn-big<?= $role === 'resident' ? '' : ' btn-ghost' ?>" type="submit"><?= e($btn) ?></button></form>
    <?php endforeach ?>
  </div>
  <?php endif ?>
  <p class="hint">V ukázce se změny neukládají.<?php if ($obor !== ''): ?> <a href="<?= e(platform_url(OBORY[$obor]['path'])) ?>">Zpět na stránku pro <?= e(OBORY[$obor]['for']) ?></a><?php elseif (shop_shown()): ?> Vlastní web si založíte zdarma: <a href="<?= e(platform_url('/registrace')) ?>">Založit web</a>. <a href="<?= e(platform_url('/')) ?>">← Zpět na úvodní stránku <?= e(pset('service_name')) ?></a><?php endif ?></p>
</div>
