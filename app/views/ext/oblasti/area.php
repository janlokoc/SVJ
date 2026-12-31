<?php /* Web služby: stránka jedné oblasti (SERVICE_AREAS). $slug, $area, $items (z katalogu), $demo */
[, $aTitle, , $aLead, $aShot, $aShotAlt] = $area;
$shot = is_file(__DIR__ . '/../../../../assets/help/' . $aShot);
$open = pset('signup_open') === '1';
$byEd = ['free' => 0, 'standard' => 0, 'premium' => 0];
foreach ($items as $it) { $byEd[$it['edition']]++; }
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Funkce', 'item' => platform_url('/funkce')],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $aTitle, 'item' => platform_url('/funkce/' . $slug)]]];
?>
<nav class="wrap area-crumbs" aria-label="Kde jste"><a href="<?= url('/funkce') ?>">Funkce</a><span aria-hidden="true">›</span><span aria-current="page"><?= e($aTitle) ?></span></nav>
<section class="area-hero ds-pruh">
  <?php /* Video postupu místo snímku: Rozhodování = shromáždění (12/2026), Technická správa = závada od nahlášení po vyřešení. */
  $areaVideo = ['rozhodovani' => 'shromazdeni', 'technicka-sprava' => 'zavada'][$slug] ?? '';
  $areaVideo = $areaVideo !== '' && promo_video_ready($areaVideo) ? $areaVideo : ''; ?>
  <div class="wrap<?= $shot || $areaVideo !== '' ? ' area-hero-grid' : '' ?>">
    <div class="area-hero-text">
      <h1><?= e($aTitle) ?></h1>
      <p class="lpx-lead"><?= e($aLead) ?></p>
      <?php if ($slug === 'rozhodovani' && ($freePolls = pset_int('lim_free_polls', 0, 10000000)) > 0): /* reklama vede sem: limit edice Zdarma místo počtu funkcí */ ?>
      <p class="area-free"><strong>V edici Zdarma <?= $freePolls ?> shromáždění nebo hlasování ročně.</strong> <a href="<?= url('/cenik') ?>">Ceník</a></p>
      <?php else: ?>
      <p class="muted"><?= count($items) ?> funkcí · <?= $byEd['free'] ?> ve všech edicích včetně Zdarma<?= $byEd['standard'] ? ', ' . $byEd['standard'] . ' od edice Standard' : '' ?><?= $byEd['premium'] ? ', ' . $byEd['premium'] . ' v edici Premium' : '' ?></p>
      <?php endif ?>
      <?php if ($open) { require __DIR__ . '/../../platform/_hledani.php'; } ?>
      <?php if ($demo): /* ukázka jedním klepnutím, stejně jako na úvodu */ ?><p class="actions" data-try-hide><a class="btn btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>?jako=vybor" rel="nofollow">Vyzkoušet bez registrace</a></p><?php endif ?>
    </div>
    <?php if ($areaVideo !== ''): ?>
    <?php $videoName = $areaVideo; include __DIR__ . '/../../platform/_video.php'; ?>
    <?php elseif ($shot): ?>
    <figure class="lpx-browser"><div class="lpx-bar" aria-hidden="true"><i></i><i></i><i></i></div><img src="<?= asset('help/' . $aShot) ?>" alt="<?= e($aShotAlt) ?>" loading="eager"><figcaption class="sr-only"><?= e($aShotAlt) ?> (snímek ze skutečné aplikace)</figcaption></figure>
    <?php endif ?>
  </div>
</section>
<section class="lpx-section">
  <div class="wrap">
    <h2>Co v této části web umí</h2>
    <div class="cat-grid">
      <?php foreach ($items as $it): ?>
        <article class="cat-card" id="funkce-<?= e($it['key']) ?>">
          <header><h3 class="h4"><?= e($it['name']) ?></h3><span class="cat-ed cat-ed-<?= e($it['edition']) ?>"><?= e($it['edition_label']) ?></span></header>
          <p class="cat-problem"><strong>Bez webu:</strong> <?= e($it['problem']) ?></p>
          <p class="cat-gain"><strong>S webem:</strong> <?= e($it['gain']) ?></p>
          <?php if (($cm = catalog_more($it)) && $cm[0] !== '/funkce/' . $slug): ?><p class="cat-more"><a href="<?= url($cm[0]) ?>"><?= e($cm[1]) ?></a></p><?php endif ?>
        </article>
      <?php endforeach ?>
    </div>
  </div>
</section>
<section class="lpx-section">
  <div class="wrap">
    <h2>Další oblasti</h2>
    <ul class="area-links">
      <?php foreach (SERVICE_AREAS as $os => $oa): if ($os === $slug) { continue; } ?>
        <li><a href="<?= url('/funkce/' . $os) ?>"><?= icon(ADMIN_AREAS[$oa[0]][1]) ?><span><strong><?= e($oa[1]) ?></strong><small><?= e(mb_strimwidth($oa[3], 0, 110, '…')) ?></small></span></a></li>
      <?php endforeach ?>
    </ul>
    <p class="actions"><a class="btn btn-ghost" href="<?= url('/cenik') ?>">Ceník a srovnání edic</a></p>
  </div>
</section>
