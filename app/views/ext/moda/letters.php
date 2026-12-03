<?php /* Pozvánky do schránek: jedna stránka A4 na jednotku. $letters (moda_letters()), $all, $p (moda_poster()), $hasJoin, $contact, $trial, $features */ $trial = !empty($trial); $q = $trial ? '&zkouska=1' : ''; ?>
<div class="wrap page poster-page">
<div class="card board-print-tools no-print">
  <p class="actions"><a class="btn btn-small btn-ghost" href="<?= url('/admin/tisk') ?>">← Tiskové sestavy</a> <button class="btn btn-small" type="button" data-print>Vytisknout (<?= count($letters) ?>)</button>
    <a class="btn btn-small btn-ghost" href="<?= url('/admin/plakat/schranky' . ($all ? ($trial ? '?zkouska=1' : '') : '?vse=1' . $q)) ?>"><?= $all ? 'Jen jednotky bez účtu na webu' : 'Pro všechny jednotky' ?></a></p>
  <p class="lead">Pozvánka na web do schránky každé jednotky<?= $all ? '' : ', ke které zatím nikdo nemá účet' ?>: <?= count($letters) ?> <?= count($letters) === 1 ? 'stránka' : (count($letters) >= 2 && count($letters) <= 4 ? 'stránky' : 'stránek') ?> A4.
    <?= $hasJoin ? 'QR kód vede na přihlášení s už vybranou jednotkou.' : '' ?></p>
  <?php if (!$hasJoin): ?><p class="flash flash-info">Aby se sousedé mohli zaregistrovat sami, zapněte <a href="<?= url('/admin/uzivatele/zadosti') ?>">odkaz pro přiřazení k jednotce</a> – QR kód v pozvánce pak povede rovnou na přihlášení k jejich jednotce. Bez něj vede jen na web a účet zakládá výbor.</p><?php endif ?>
  <p class="hint">Tiskněte na A4 na výšku, záhlaví a zápatí prohlížeče vypněte. Chcete menší lístky? V dialogu tisku zvolte „2 stránky na list“.</p>
</div>
<?php if (!$letters): ?><p class="empty no-print">Všechny jednotky už mají na webu účet – pozvánku není komu poslat. Pro všechny jednotky ji vytisknete tlačítkem nahoře.</p><?php endif ?>
<?php foreach ($letters as $l): ?>
<?php
  $qr = $l['qr']; $unitLabel = $l['label']; $unitOwner = $l['owner']; $feedback ??= moda_feedback();
  $steps = $hasJoin ? ['Naskenujte QR kód fotoaparátem telefonu – jednotka ' . $l['label'] . ' už bude vybraná.', 'Vyplňte jméno a e-mail.', 'Výbor žádost ověří a na e-mail Vám přijde pozvánka k nastavení hesla.'] : $p['steps'];
  $offline = 'Nemáte internet? Nic se pro Vás nemění – důležité informace budou dál na nástěnce v domě a výbor Vám je na požádání dá i na papíře.';
  require __DIR__ . '/_trial.php'; ?>
<?php endforeach ?>
</div>
