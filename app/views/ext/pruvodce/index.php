<?php /* Web služby: Průvodce pro výbory – seznam článků (PRUVODCE). */
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Průvodce pro výbory SVJ', 'itemListElement' => array_values(array_map(
    fn($ps, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => PRUVODCE[$ps][0], 'url' => platform_url('/pruvodce/' . $ps)], pruvodce_poradi(), array_keys(pruvodce_poradi())))];
?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Průvodce pro výbory SVJ</h1>
  <p class="lead">Srozumitelně o tom, co výbor musí a jak na to: shromáždění, hlasování a další povinnosti. Každý článek odkazuje na znění zákona a říká, k jakému dni jsme ho ověřili.</p>
</section>
<section class="lpx-section">
  <div class="wrap">
    <?php $lichy = (count(pruvodce_poradi()) - count(PRUVODCE_HLAVNI)) % 2 === 1; ?>
    <ul class="area-links guide-list<?= $lichy ? ' guide-lichy' : '' ?>">
      <?php foreach (pruvodce_poradi() as $ps): $pa = PRUVODCE[$ps]; $hlavni = in_array($ps, PRUVODCE_HLAVNI, true); $fotoSeznam = pruvodce_foto($ps); ?>
      <li<?= $hlavni ? ' class="guide-main"' : '' ?>><a href="<?= url('/pruvodce/' . $ps) ?>"><?php if ($fotoSeznam): ?><img class="<?= $hlavni ? 'guide-main-foto' : 'guide-thumb' ?>" src="<?= e(asset($fotoSeznam['src'])) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= icon('doc') ?><?php endif ?><span><strong><?= e($pa[0]) ?></strong><small><?= e($pa[1]) ?></small></span></a></li>
      <?php endforeach ?>
    </ul>
    <p class="muted">Články jsou obecné vysvětlení, ne právní rada. Vždy platí i stanovy Vašeho společenství. Vzory dokumentů (pozvánka, plná moc, prezenční listina, lístek per rollam, zápis) máte v administraci webu domu, i v edici Zdarma. <a href="<?= url('/registrace') ?>">Založit web zdarma</a></p>
    <p class="muted">Nejste SVJ? Podívejte se na stránku pro <?php $oborLinks = array_map(fn($o) => '<a href="' . url($o['path']) . '">' . e($o['for']) . '</a>', array_values(OBORY)); $oborLast = array_pop($oborLinks); echo implode(', ', $oborLinks) . ' nebo ' . $oborLast; ?>.</p>
  </div>
</section>
