<?php /* Web služby: vzory dokumentů ke stažení ve Wordu (VZORY_WORD). */
$items = array_merge(array_map(fn($s, $v) => ['/vzory/' . $s, $v['name'], $v['lead']], array_keys(VZORY_WORD), VZORY_WORD), [[VZORY_WORD_SPOTREBA['path'], VZORY_WORD_SPOTREBA['name'], VZORY_WORD_SPOTREBA['lead']]]);
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Vzory dokumentů pro SVJ', 'itemListElement' => array_map(
    fn($it, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $it[1], 'url' => platform_url($it[0])], $items, array_keys($items))];
?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Vzory dokumentů pro SVJ</h1>
  <p class="lead">Stáhněte si je ve Wordu, zdarma a bez registrace. U každého je napsáno, na co si dát podle zákona pozor.</p>
</section>
<section class="lpx-section">
  <div class="wrap">
    <ul class="area-links">
      <?php foreach ($items as [$path, $name, $lead]): ?><li><a href="<?= url($path) ?>"><?= icon('doc') ?><span><strong><?= e($name) ?></strong><small><?= e($lead) ?></small></span></a></li><?php endforeach ?>
    </ul>
    <p class="muted">Vzory nejsou právní rada. Vždy platí i stanovy Vašeho společenství. Paragrafy jsme ověřili k <?= cz_date(VZORY_WORD_VERIFIED) ?>, u oznámení o spotřebě k <?= cz_date(PRUVODCE['vzor-oznameni-o-informaci-o-spotrebe'][2]) ?>.</p>
    <p><strong>S webem domu je máte předvyplněné.</strong> Týká se to všech kromě oznámení o spotřebě. <a href="<?= url('/registrace') ?>">Založit web zdarma</a></p>
  </div>
</section>
