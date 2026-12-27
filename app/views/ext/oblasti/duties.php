<?php /* Web služby: Povinnosti a lhůty výboru. Oddíly z úvodní stránky (návrh 40) na vlastní stránce (12/2026). $open, $demo */ ?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Povinnosti a lhůty výboru SVJ</h1>
  <p class="lead">Co musí výbor během roku stihnout, podle jakého předpisu a co z toho za něj udělá web domu.</p>
</section>
<?php include __DIR__ . '/../../platform/_duties.php'; ?>
<section class="lpx-section">
  <div class="wrap">
    <div class="actions lp-final">
      <?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?>
      <?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?>
    </div>
    <p class="muted">Podrobný výklad jednotlivých povinností je v <a href="<?= url('/pruvodce') ?>">průvodci pro výbory SVJ</a>.</p>
  </div>
</section>
