<?php /* A5 list s QR kódem k vyvěšení na místě. $t, $link, $qr (SVG). Tiskne se z prohlížeče (layout_bare). */ ?>
<div class="cin-print-bar no-print"><button class="btn" type="button" data-print>Vytisknout</button> <a class="btn btn-ghost" href="<?= url('/admin/cinnosti/' . (int) $t['id']) ?>">Zpět</a>
  <span class="muted">Tiskněte na A5 (nebo A4 – list se vytiskne na horní polovinu).</span></div>
<main class="cin-sheet">
  <p class="cin-sheet-house"><?= e(site('name')) ?></p>
  <h1><?= e($t['title']) ?></h1>
  <?php if ($t['place'] !== ''): ?><p class="cin-sheet-place"><?= e($t['place']) ?></p><?php endif ?>
  <p class="cin-sheet-when"><?= e(cin_schedule_label($t)) ?></p>
  <div class="cin-sheet-qr"><?= $qr ?></div>
  <ol class="cin-sheet-steps">
    <li>Po skončení práce načtěte QR kód fotoaparátem telefonu.</li>
    <li>Zadejte PIN své firmy, případně poznámku nebo fotku.</li>
    <li>Klepněte na <strong>Hotovo</strong>.</li>
  </ol>
  <p class="cin-sheet-note">Pro pracovníky firmy <?= e($t['supplier'] ?? '') ?>. Prosíme nesundávat.</p>
</main>
<script src="<?= asset('app.js') ?>" defer></script>
