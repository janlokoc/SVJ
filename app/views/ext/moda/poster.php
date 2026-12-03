<?php /* Plakát do vchodu (A4 k tisku): $p (moda_poster()), $hasJoin, $withJoin, $trial (varianta „Zkoušíme nový web“), $features */ $trial = !empty($trial); ?>
<div class="wrap page poster-page">
<div class="poster-tools no-print">
  <a class="btn btn-small btn-ghost" href="<?= url('/admin') ?>">← Administrace</a>
  <button class="btn btn-small" type="button" data-print>Vytisknout</button>
  <a class="btn btn-small btn-ghost" href="<?= url('/admin/plakat/schranky' . ($trial ? '?zkouska=1' : '')) ?>">Pozvánky do schránek (pro každou jednotku)</a>
  <a class="btn btn-small btn-ghost" href="<?= url('/admin/plakat' . ($trial ? '' : '?zkouska=1')) ?>"><?= $trial ? 'Běžný plakát (bez „zkoušíme“)' : 'Varianta „Zkoušíme nový web“' ?></a>
  <a class="btn btn-small btn-ghost" href="<?= url('/admin/vyveska/tisk') ?>">Vývěska k tisku na nástěnku</a>
  <?php if ($hasJoin): ?>
    <a class="btn btn-small btn-ghost" href="<?= url('/admin/plakat?odkaz=' . ($withJoin ? '0' : '1') . ($trial ? '&zkouska=1' : '')) ?>"><?= $withJoin ? 'QR kód jen s adresou webu' : 'QR kód s odkazem pro přihlášení k jednotce' ?></a>
  <?php else: ?>
    <span class="hint">Chcete, aby se obyvatelé k jednotce přihlásili sami? Zapněte <a href="<?= url('/admin/uzivatele/zadosti') ?>">odkaz pro přiřazení k jednotce</a> a QR kód na plakátu povede rovnou na něj.</span>
  <?php endif ?>
  <span class="hint">Tiskněte na A4 na výšku; v dialogu tisku vypněte záhlaví a zápatí prohlížeče.</span>
</div>
<article class="poster<?= $trial ? ' is-trial' : '' ?>">
  <p class="poster-eyebrow"><?= $trial ? 'Zkoušíme nový web našeho domu' : 'Web našeho domu' ?></p>
  <h1 class="poster-title"><?= e($p['name']) ?></h1>
  <?php if ($p['address'] !== ''): ?><p class="poster-address"><?= e($p['address']) ?></p><?php endif ?>
  <div class="poster-qr"><?= $p['qr'] ?></div>
  <p class="poster-web"><?= e($p['web']) ?></p>
  <?php if ($trial): ?>
  <p class="poster-lead">Výbor zkouší nový web domu. Pro obyvatele je zdarma – zaregistrujte se, vyzkoušejte ho a řekněte nám, co se Vám líbí a co chybí.</p>
  <?php if ($features): ?><h2 class="poster-h">Co na webu najdete</h2><ul class="poster-features"><?php foreach ($features as $f): ?><li><?= e($f) ?></li><?php endforeach ?></ul><?php endif ?>
  <?php else: ?>
  <p class="poster-lead">Aktuality od výboru, dokumenty, hlášení závad, hlasování a termíny – na jednom místě, i v mobilu.</p>
  <?php endif ?>
  <h2 class="poster-h"><?= $p['join'] ? 'Jak se zaregistrovat' : 'Jak získat účet' ?></h2>
  <ol class="poster-steps">
    <?php foreach ($p['steps'] as $step): ?><li><?= e($step) ?></li><?php endforeach ?>
  </ol>
  <?php if ($p['contact'] !== ''): ?><p class="poster-contact"><?= $trial ? 'Názory a dotazy' : 'Dotazy' ?>: <?= e($p['contact']) ?></p><?php endif ?>
  <p class="poster-foot">Výbor <?= e($p['title']) ?> · vyvěšeno <?= cz_date(date('Y-m-d')) ?></p>
</article>
</div>
