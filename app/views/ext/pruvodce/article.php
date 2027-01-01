<?php /* Web služby: jeden článek průvodce. $slug, $a (PRUVODCE); $a[5] = věta, ze kterého předpisu jsou paragrafy bez označení (výchozí občanský zákoník). */
[$aTitle, $aDesc, $aDate, $aSources, $aRelated] = $a;
$aObor = pruvodce_obor($slug); [$listPath, $listName] = pruvodce_seznam($aObor);
$aLaw = $a[5] ?? 'Paragrafy bez dalšího označení jsou z občanského zákoníku (zákon č. 89/2012 Sb.).';
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $aTitle, 'description' => $aDesc, 'inLanguage' => 'cs',
    'datePublished' => $aDate, 'dateModified' => $aDate, 'url' => platform_url('/pruvodce/' . $slug), 'author' => ['@type' => 'Organization', 'name' => pset('service_name'), 'url' => platform_url('/')],
    'mainEntityOfPage' => platform_url('/pruvodce/' . $slug), 'publisher' => ['@type' => 'Organization', 'name' => pset('service_name')],
    'image' => platform_url('/assets/pruvodce/' . $slug . '.jpg'), 'citation' => array_map(fn($s) => $s[1], $aSources)];
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => $listName, 'item' => platform_url($listPath)],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $aTitle, 'item' => platform_url('/pruvodce/' . $slug)]]];
?>
<nav class="wrap area-crumbs" aria-label="Kde jste"><a href="<?= url($listPath) ?>"><?= e($listName) ?></a><span aria-hidden="true">›</span><span aria-current="page"><?= e($aTitle) ?></span></nav>
<article class="guide-article">
<header class="wrap narrow guide-head ds-pruh">
  <h1><?= e($aTitle) ?></h1>
  <p class="lead"><?= e($aDesc) ?></p>
</header>
<div class="wrap lp-section narrow guide-body">
  <?php $foto = pruvodce_foto($slug); if ($foto): ?>
  <figure class="guide-foto"><img src="<?= e(asset($foto['src'])) ?>" alt="<?= e($foto['alt']) ?>" width="<?= $foto['width'] ?>" height="<?= $foto['height'] ?>" fetchpriority="high"></figure>
  <?php endif ?>
  <p class="muted">Ověřeno k <?= cz_date($aDate) ?> podle znění zákona uvedeného dole. <?= e($aLaw) ?></p>
  <?php if ($vzorWord = vzor_word_for_article($slug)): ?><p class="actions"><a class="btn btn-ghost" href="<?= url($vzorWord[0]) ?>">Vzor ve Wordu: <?= e(mb_strtolower(mb_substr($vzorWord[1], 0, 1)) . mb_substr($vzorWord[1], 1)) ?></a></p><?php endif ?>
  <?php require __DIR__ . '/' . $slug . '.php'; ?>
  <aside class="card card-soft guide-sources">
    <h2 class="h3">Zdroje</h2>
    <ul><?php foreach ($aSources as [$sl, $su]): ?><li><a href="<?= e($su) ?>" rel="noopener" target="_blank"><?= e($sl) ?></a></li><?php endforeach ?></ul>
    <p class="muted">Obecné vysvětlení, ne právní rada. Vždy platí i stanovy <?= $aObor === '' ? 'Vašeho společenství' : 'Vaší organizace' ?>.</p>
  </aside>
  <?php if ($aSouvisi = pruvodce_souvisi($slug)): ?>
  <h2 class="h3">Mohlo by se Vám hodit</h2>
  <ul><?php foreach ($aSouvisi as $dalsi): ?><li><a href="<?= url('/pruvodce/' . $dalsi) ?>"><?= e(PRUVODCE[$dalsi][0]) ?></a></li><?php endforeach ?></ul>
  <?php endif ?>
  <?php if ($aRelated): ?><p class="actions"><?php foreach ($aRelated as [$rl, $ru]): ?><a class="btn btn-ghost" href="<?= url($ru) ?>"><?= e($rl) ?></a> <?php endforeach ?></p><?php endif ?>
  <p><a href="<?= url($listPath) . ($aObor !== '' ? '#clanky' : '') ?>">← Další články</a></p>
</div>
</article>
