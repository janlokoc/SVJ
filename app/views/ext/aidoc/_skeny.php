<?php
/* Čtení skenů v prohlížeči (app/ext/skeny_lib.php, assets/skeny.js). $scanOnly = id jednoho dokumentu, jinak všechny. */
$scanOnly = (int) ($scanOnly ?? 0);
if (!is_admin() || !($scanOnly ? scan_queue($scanOnly) : scan_pending_count())) {
    return;
}
?>
<section class="card scan-card" id="skeny" hidden data-scan data-ai="<?= function_exists('obor') && obor() !== '' ? 0 : 1 ?>" data-scan-only="<?= $scanOnly ?>" data-csrf="<?= e(csrf_token()) ?>" data-pages="<?= SCAN_PAGES ?>"
  data-queue="<?= url('/admin/dokumenty/skeny') . ($scanOnly ? '?dokument=' . $scanOnly : '') ?>" data-save="<?= url('/admin/dokumenty/ID/text-skenu') ?>" data-file="<?= url('/soubor/ID') ?>"
  data-lib="<?= e(json_encode(array_map(fn($f) => asset('vendor/cteni-skenu/' . $f), ['tess' => 'tesseract.js', 'worker' => 'tesseract-worker.js', 'core' => 'tesseract-core.js', 'pdf' => 'pdfjs.js', 'pdfWorker' => 'pdfjs-worker.js']), JSON_UNESCAPED_SLASHES)) ?>"
  data-lang="<?= e(dirname(strtok(asset('vendor/cteni-skenu/tesseract.js'), '?'))) ?>">
  <div class="scan-text"><h2 class="h-small"><?= $scanOnly ? 'Tento dokument je sken' : 'Hledání ve skenech' ?></h2>
    <p data-scan-status role="status"></p></div>
  <progress class="bar" max="100" value="0" hidden aria-label="Průběh čtení"></progress>
  <p class="scan-actions"><button class="btn btn-small" type="button" data-scan-start>Přečíst</button>
    <button class="btn btn-small btn-ghost" type="button" data-scan-stop hidden>Zastavit</button> <?= function_exists('help_link') ? help_link('hledani-ve-skenech') : '' ?></p>
</section>
<script src="<?= asset('skeny.js') ?>" defer></script>
