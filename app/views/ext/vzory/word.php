<?php /* Web služby: jeden vzor ke stažení. $slug, $v (VZORY_WORD) */
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Vzory', 'item' => platform_url('/vzory')],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $v['name'], 'item' => platform_url('/vzory/' . $slug)]]];
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'DigitalDocument', 'name' => $v['name'], 'description' => PLATFORM_SEO_PAGES['/vzory/' . $slug][1], 'inLanguage' => 'cs', 'isAccessibleForFree' => true,
    'dateModified' => VZORY_WORD_VERIFIED, 'url' => platform_url('/vzory/' . $slug), 'encodingFormat' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'publisher' => ['@type' => 'Organization', 'name' => pset('service_name'), 'url' => platform_url('/')]];
$download = '<p class="actions"><a class="btn btn-big" href="' . e(asset('vzory/' . $v['file'])) . '" download="' . e($v['file']) . '">Stáhnout ve Wordu</a></p>';
?>
<nav class="wrap area-crumbs" aria-label="Kde jste"><a href="<?= url('/vzory') ?>">Vzory</a><span aria-hidden="true">›</span><span aria-current="page"><?= e($v['name']) ?></span></nav>
<article class="guide-article">
<header class="wrap narrow guide-head ds-pruh">
  <h1><?= e($v['name']) ?></h1>
  <p class="lead"><?= e($v['lead']) ?></p>
</header>
<div class="wrap lp-section narrow guide-body">
  <?= $download ?>
  <p class="muted">Zdarma a bez registrace. Co je v [závorkách], doplňte nebo smažte.</p>
  <aside class="card vzor-web">
    <h2 class="h3">S webem domu ho máte předvyplněný</h2>
    <p><?= e($v['web']) ?></p>
    <p class="actions"><a class="btn" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php if (!empty($demo)): ?> <a class="btn btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>?jako=vybor" rel="nofollow">Vyzkoušet v ukázce</a><?php endif ?></p>
  </aside>
  <h2>Jak vzor vypadá</h2>
  <div class="vzor-doc vzor-nahled">
<?= vzor_word_html($v['blocks']) ?>
  </div>
  <?= $download ?>
  <h2>Na co si dát pozor</h2>
  <ul><?php foreach ($v['tips'] as $t): ?><li><?= vzor_word_inline($t) ?></li><?php endforeach ?></ul>
  <p>Postup krok za krokem je v článku <a href="<?= url('/pruvodce/' . $v['article']) ?>"><?= e(PRUVODCE[$v['article']][0]) ?></a>.</p>
  <aside class="card card-soft guide-sources">
    <h2 class="h3">Zdroje</h2>
    <ul><?php foreach ($v['src'] as $k): ?><li><a href="<?= e(PRUVODCE_SRC[$k][1]) ?>" rel="noopener" target="_blank"><?= e(PRUVODCE_SRC[$k][0]) ?></a></li><?php endforeach ?></ul>
    <p class="muted">Ověřeno k <?= cz_date(VZORY_WORD_VERIFIED) ?>. <?= $v['src'] === ['oz'] ? 'Všechny paragrafy jsou z občanského zákoníku. ' : '' ?>Vzor není právní rada, vždy platí i stanovy Vašeho společenství.</p>
  </aside>
  <p><a href="<?= url('/vzory') ?>">← Další vzory</a></p>
</div>
</article>
