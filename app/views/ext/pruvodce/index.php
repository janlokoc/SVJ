<?php /* Web služby: Průvodce pro výbory – seznam článků (PRUVODCE). */
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Průvodce pro výbory SVJ', 'itemListElement' => array_values(array_map(
    fn($ps, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => PRUVODCE[$ps][0], 'url' => platform_url('/pruvodce/' . $ps)], array_keys(PRUVODCE), range(0, count(PRUVODCE) - 1)))];
?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Průvodce pro výbory SVJ</h1>
  <p class="lead">Srozumitelně o tom, co výbor musí a jak na to: shromáždění, hlasování a další povinnosti. Každý článek odkazuje na znění zákona a říká, k jakému dni jsme ho ověřili.</p>
</section>
<section class="lpx-section">
  <div class="wrap">
    <ul class="area-links">
      <?php foreach (PRUVODCE as $ps => $pa): ?><li><a href="<?= url('/pruvodce/' . $ps) ?>"><?php $fotoSeznam = pruvodce_foto($ps); ?><?php if ($fotoSeznam): ?><img class="guide-thumb" src="<?= e(asset($fotoSeznam['src'])) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= icon('doc') ?><?php endif ?><span><strong><?= e($pa[0]) ?></strong><small><?= e($pa[1]) ?></small></span></a></li><?php endforeach ?>
    </ul>
    <p class="muted">Články jsou obecné vysvětlení, ne právní rada. Vždy platí i stanovy Vašeho společenství. Vzory dokumentů (pozvánka, plná moc, prezenční listina, lístek per rollam, zápis) máte v administraci webu domu, i v edici Zdarma. <a href="<?= url('/registrace') ?>">Založit web zdarma</a></p>
  </div>
</section>
