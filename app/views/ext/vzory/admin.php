<?php /* Administrace domu: vzory dokumentů předvyplněné údaji domu (návrh 38). $slug ('' = přehled), $v, $prefill */
$val = fn(string $n) => '<span data-vz="' . e($n) . '" data-vz-empty="……………………"></span>'; ?>
<div class="wrap page">
<?php if ($slug === ''): ?>
  <p class="crumbs no-print"><a href="<?= url('/admin/tisk') ?>">← Tisk a nástěnka</a></p>
  <header class="page-head"><h1>Vzory dokumentů</h1>
  <p class="lead">Dokumenty ke shromáždění k tisku, předvyplněné údaji Vašeho domu. Vyplníte a vytisknete, uložíte jako PDF nebo stáhnete ve Wordu. Na webu se nic neukládá.</p></header>
  <div class="mgr-grid">
    <?php foreach (VZORY as $k => [$vName, $vLead]): ?>
    <a class="card card-link" href="<?= url('/admin/vzory/' . $k) ?>"><h2 class="h3"><?= e($vName) ?></h2><p><?= e($vLead) ?></p></a>
    <?php endforeach ?>
  </div>
  <p class="hint">Pozvánku, prezenci, plné moci, per rollam i zápis umí web i sám v části <a href="<?= url('/admin/shromazdeni') ?>">Shromáždění</a> – vzory jsou pro případ, kdy chcete jen papír.</p>
<?php else: [$vName, $vLead, $vFields, $vNote, $vApp] = $v; ?>
  <p class="no-print"><a href="<?= url('/admin/vzory') ?>">← Všechny vzory</a></p>
  <section class="vzor" data-vzor>
    <div class="no-print">
      <h1><?= e($vName) ?></h1>
      <p class="lead"><?= e($vLead) ?></p>
    </div>
    <div class="vzor-grid">
      <form class="card vzor-form no-print" autocomplete="off" method="post" action="<?= url('/admin/vzory/' . $slug . '/word') ?>"><?= csrf_field() ?>
        <p class="hint">Název, adresu a IČO jsme vyplnili z nastavení webu. Nic se neukládá, ani když si dokument stáhnete ve Wordu.</p>
        <?php foreach ($vFields as [$fn, $fl, $ft, $fd, $fh]): $fd = $prefill[$fn] ?? $fd; ?>
          <label><?= e($fl) ?>
            <?php if ($ft === 'textarea'): ?><textarea name="<?= e($fn) ?>" rows="5"><?= e($fd) ?></textarea>
            <?php else: ?><input type="<?= e($ft) ?>" name="<?= e($fn) ?>" value="<?= e($fd) ?>"<?= $ft === 'number' ? ' min="1" max="200"' : '' ?>><?php endif ?>
            <?php if ($fh !== ''): ?><small class="hint"><?= e($fh) ?></small><?php endif ?>
          </label>
        <?php endforeach ?>
        <p class="actions"><button class="btn" type="button" data-print>Vytisknout nebo uložit jako PDF</button> <button class="btn btn-ghost" type="submit">Stáhnout ve Wordu</button></p>
      </form>
      <article class="vzor-doc print-doc" aria-label="Náhled dokumentu">
        <?php require __DIR__ . '/doc_' . str_replace('-', '_', $slug) . '.php'; ?>
      </article>
    </div>
    <div class="vzor-note no-print">
      <h2 class="h3">Na co si dát pozor</h2>
      <p><?= e($vNote) ?></p>
      <p class="muted">Ověřeno podle znění občanského zákoníku k <?= cz_date(VZORY_VERIFIED) ?>. Vzor není právní rada.</p>
      <div class="card card-soft"><p><strong>Bez papíru:</strong> <?= e($vApp) ?></p>
        <p class="actions"><a class="btn btn-ghost" href="<?= url('/admin/shromazdeni') ?>">Otevřít Shromáždění</a></p></div>
    </div>
  </section>
<?php endif ?>
</div>
