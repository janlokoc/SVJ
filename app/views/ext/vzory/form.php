<?php /* Web služby: jeden vzor – formulář vlevo, dokument k tisku vpravo. $slug, $v (VZORY), $open */
[$vName, $vLead, $vFields, $vNote, $vApp] = $v;
$GLOBALS['PLATFORM_JSONLD'][] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Vzory dokumentů', 'item' => platform_url('/vzory')],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $vName, 'item' => platform_url('/vzory/' . $slug)]]];
$val = fn(string $n) => '<span data-vz="' . e($n) . '" data-vz-empty="……………………"></span>';
?>
<nav class="wrap area-crumbs no-print" aria-label="Kde jste"><a href="<?= url('/vzory') ?>">Vzory dokumentů</a><span aria-hidden="true">›</span><span aria-current="page"><?= e($vName) ?></span></nav>
<section class="wrap lp-section vzor" data-vzor>
  <div class="no-print">
    <h1><?= e($vName) ?></h1>
    <p class="lead"><?= e($vLead) ?></p>
  </div>
  <div class="vzor-grid">
    <form class="card vzor-form no-print" autocomplete="off">
      <p class="hint">Údaje zůstávají jen ve Vašem prohlížeči, k nám se neodesílají.</p>
      <?php foreach ($vFields as [$fn, $fl, $ft, $fd, $fh]): ?>
        <label><?= e($fl) ?>
          <?php if ($ft === 'textarea'): ?><textarea name="<?= e($fn) ?>" rows="5"><?= e($fd) ?></textarea>
          <?php else: ?><input type="<?= e($ft) ?>" name="<?= e($fn) ?>" value="<?= e($fd) ?>"<?= $ft === 'number' ? ' min="1" max="200"' : '' ?>><?php endif ?>
          <?php if ($fh !== ''): ?><small class="hint"><?= e($fh) ?></small><?php endif ?>
        </label>
      <?php endforeach ?>
      <p class="actions"><button class="btn" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
    </form>
    <article class="vzor-doc print-doc" aria-label="Náhled dokumentu">
      <?php require __DIR__ . '/doc_' . str_replace('-', '_', $slug) . '.php'; ?>
    </article>
  </div>
  <div class="vzor-note no-print">
    <h2 class="h3">Na co si dát pozor</h2>
    <p><?= e($vNote) ?></p>
    <p class="muted">Ověřeno podle znění občanského zákoníku k <?= cz_date(VZORY_VERIFIED) ?>:
      <?php foreach (VZORY_SOURCES as $i => [$sl, $su]): ?><?= $i ? ' · ' : '' ?><a href="<?= e($su) ?>" rel="noopener" target="_blank"><?= e($sl) ?></a><?php endforeach ?>. Vzor není právní rada.</p>
    <div class="card card-soft"><p><strong>Jednodušeji na webu domu:</strong> <?= e($vApp) ?></p>
      <p class="actions"><?php if ($open): ?><a class="btn" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?> <a class="btn btn-ghost" href="<?= url('/funkce/rozhodovani') ?>">Shromáždění a rozhodování</a></p></div>
    <p class="muted">Už web domu u nás máte? Stejný vzor s předvyplněným názvem, adresou a IČO Vašeho společenství najdete po <a href="<?= url('/prihlaseni') ?>">přihlášení</a> v administraci: Rozhodování → Vzory dokumentů.</p>
    <p><a href="<?= url('/vzory') ?>">← Další vzory</a></p>
  </div>
</section>
