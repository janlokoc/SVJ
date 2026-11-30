<?php
/* Nápověda na stránkách pro obyvatele (layout.php): co tu najdete, veřejné návody a cesta k podpoře webu. */
$rh = help_for_resident($path);
if (!$rh) {
    return;
}
$rhErr = !empty($GLOBALS['PAGE_HAD_ERROR']) || (($flash['type'] ?? '') === 'error');
?>
<div class="wrap"><details class="page-help<?= $rhErr ? ' page-help-err' : '' ?>"<?= $rhErr ? ' open' : '' ?>>
  <summary><?= icon('doc') ?> <?= $rhErr ? 'Nepovedlo se? Nápověda k této stránce' : 'Nápověda k této stránce' ?></summary>
  <div class="page-help-body">
    <p><?= e($rh['text']) ?></p>
    <?php if ($rh['articles']): ?><ul class="page-help-list"><?php foreach ($rh['articles'] as $slug): ?><li><a href="<?= url('/napoveda/' . $slug) ?>"><?= e(HELP[$slug][0]) ?></a> – <?= e(HELP[$slug][1]) ?></li><?php endforeach ?></ul><?php endif ?>
    <p class="muted">Něco nefunguje? <a href="<?= url('/hlaseni') ?>?z=<?= e(rawurlencode(report_back($path))) ?>" data-report-open>Napište podpoře webu</a>. Na dům, platby nebo opravy se ptejte výboru.</p>
  </div>
</details></div>
