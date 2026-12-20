<?php
/*
 * Nápověda k obrazovce administrace (layout.php): k čemu obrazovka je (katalog funkcí), návody k ní a podpora.
 * Od 12/2026 malé tlačítko „?“ vpravo vedle nadpisu stránky (page_help_attach) – obsah neodsouvá, nápověda se
 * otevře přes stránku. Při chybě je tlačítko zvýrazněné s textem „Nepovedlo se?“ (odkaz na návod je i u chyby).
 */
$ph = help_for_path($path);
if (!$ph['feature'] && !$ph['articles']) {
    return;
}
$phErr = !empty($GLOBALS['PAGE_HAD_ERROR']) || (($flash['type'] ?? '') === 'error');
?>
<details class="page-help<?= $phErr ? ' page-help-err' : '' ?>">
  <summary title="Nápověda k této stránce"><span class="page-help-q" aria-hidden="true">?</span><?= $phErr ? '<span class="page-help-err-text">Nepovedlo se?</span>' : '' ?><span class="sr-only">Nápověda k této stránce</span></summary>
  <div class="page-help-body">
    <?php if ($ph['feature']): ?><p><strong><?= e($ph['feature']['name']) ?>:</strong> <?= e($ph['feature']['gain']) ?></p><?php endif ?>
    <?php if ($ph['articles']): ?><ul class="page-help-list"><?php foreach ($ph['articles'] as $slug): ?><li><a href="<?= url('/admin/napoveda/' . $slug) ?>"><?= e(HELP[$slug][0]) ?></a> – <?= e(HELP[$slug][1]) ?></li><?php endforeach ?></ul><?php endif ?>
    <p class="muted">Pořád něco nejde? <a href="<?= url('/hlaseni') ?>?z=<?= e(rawurlencode(report_back($path))) ?>" data-report-open>Napište podpoře webu</a> – odpovíme a obrazovku raději upravíme, než abychom k ní psali další návod. <a href="<?= url('/admin/napoveda') ?>">Všechny návody</a></p>
  </div>
</details>
