<?php /* Plakát do vchodu (A4 k tisku): $p (moda_poster()), $hasJoin, $withJoin, $trial (varianta „Zkoušíme nový web“), $features */ $trial = !empty($trial); ?>
<div class="wrap page poster-page">
<header class="page-head no-print"><h1>Plakát do vchodu</h1></header>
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
<?php $qr = $p['qr']; $steps = $p['steps']; $feedback = moda_feedback(); require __DIR__ . '/_trial.php'; ?>
</div>
