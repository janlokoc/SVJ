<?php /* Web služby: Proč my. Jen tvrzení, která jdou ověřit na webu služby; u každého odkaz, kde si je návštěvník ověří. $reasons, $open, $demo */ ?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Proč <?= e(pset('service_name')) ?></h1>
  <p class="lead">Žádné reference na objednávku ani velká slova. Jen důvody, které si můžete sami ověřit dřív, než cokoli zaplatíte.</p>
</section>
<section class="lpx-section">
  <div class="wrap">
    <div class="mgr-grid why-grid">
      <?php foreach ($reasons as [$h, $t, $href, $label]): ?>
      <div class="card"><h2 class="h3"><?= e($h) ?></h2>
        <p><?= e($t) ?></p>
        <p class="why-proof">Ověřte si: <a href="<?= e($href) ?>"><?= e($label) ?></a></p></div>
      <?php endforeach ?>
    </div>
    <div class="actions lp-final">
      <?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?>
      <?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?>
    </div>
    <p class="muted">Chybí Vám tu něco, co potřebujete vědět před rozhodnutím? <a href="<?= url('/registrace') ?>#ozveme-se">Napište nám</a>, odpovíme.</p>
  </div>
</section>
