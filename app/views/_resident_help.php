<?php
/* Nápověda na stránkách pro obyvatele (layout.php): co tu najdete, veřejné návody a cesta k podpoře webu. Malé „?“ u nadpisu (page_help_attach). */
$rh = help_for_resident($path);
if (!$rh) {
    return;
}
$rhErr = !empty($GLOBALS['PAGE_HAD_ERROR']) || (($flash['type'] ?? '') === 'error');
?>
<details class="page-help<?= $rhErr ? ' page-help-err' : '' ?>">
  <summary title="Nápověda k této stránce"><span class="page-help-q" aria-hidden="true">?</span><?= $rhErr ? '<span class="page-help-err-text">Nepovedlo se?</span>' : '' ?><span class="sr-only">Nápověda k této stránce</span></summary>
  <div class="page-help-body">
    <p><?= e($rh['text']) ?></p>
    <?php if ($rh['articles']): ?><ul class="page-help-list"><?php foreach ($rh['articles'] as $slug): ?><li><a href="<?= url('/napoveda/' . $slug) ?>"><?= e(HELP[$slug][0]) ?></a> – <?= e(HELP[$slug][1]) ?></li><?php endforeach ?></ul><?php endif ?>
    <p class="muted">Něco nefunguje? <a href="<?= url('/hlaseni') ?>?z=<?= e(rawurlencode(report_back($path))) ?>" data-report-open>Napište podpoře webu</a>. Na dům, platby nebo opravy se ptejte výboru.</p>
  </div>
</details>
