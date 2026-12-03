<?php
/* Panel v přehledu Dokumentů (AI blok F): hromadná analýza dříve nahraných dokumentů a návrhy ke schválení. */
if (!function_exists('aidoc_on') || !aidoc_on()) {
    return;
}
$aidocFix = aidoc_core_fix_open();
$aidocPending = aidoc_pending_count();
$aidocOpen = aidoc_open_suggestions();
if (!$aidocPending && !$aidocOpen && !$aidocFix && !aidoc_error_rows(1)) {
    return;
}
$aidocLeft = aidoc_quota_left();
?>
<section class="card aidoc-panel" id="ai-navrhy">
  <h2 class="h-small">Údaje z dokumentů pomocí AI</h2>
  <?php if ($aidocFix): ?>
  <div class="flash flash-info aidoc-fix"><p><strong>Omluva a oprava:</strong> web dřív poznal „Stanovy“ i podle zmínky v textu (např. „viz stanovy“ v zápisu) a navrhl tak špatný název. Tyto dokumenty ho mají dosud (<?= count($aidocFix) ?>): 
    <?php foreach (array_slice($aidocFix, 0, 12) as $i => $fx): ?><?= $i ? ', ' : '' ?><a href="<?= url('/admin/dokumenty/' . (int) $fx['id']) ?>"><?= e($fx['original_name'] ?: $fx['title']) ?></a><?php endforeach ?><?= count($aidocFix) > 12 ? ' …' : '' ?>.
    Analyzujte je znovu (tlačítko níže) a návrhy názvů použijte, nebo název opravte ručně u dokumentu.</p></div>
  <?php endif ?>
  <?php if ($aidocPending && !is_audit()): ?>
    <form method="post" action="<?= url('/admin/dokumenty/analyzovat') ?>" class="aidoc-batch"><?= csrf_field() ?>
      <button class="btn btn-small" type="submit">Analyzovat dosud nezpracované dokumenty (<?= $aidocPending ?>)</button>
      <span class="hint"><?php if (aif_demo()): ?>Na ukázkovém webu se AI nevolá a z limitu se nic nečerpá – návrhy vzniknou jen z textu dokumentů. <?php endif ?>Každý dokument s textem spotřebuje 1 použití AI, tedy nejvýše <?= $aidocPending ?> z měsíčního limitu<?= $aidocLeft !== null ? ' (zbývá ' . $aidocLeft . ')' : '' ?>; skeny bez textu nic nestojí. Jedno klepnutí zpracuje <?= AIDOC_BATCH ?> dokumentů, při vyčerpání limitu se zastaví a příště pokračuje. Nic se nepřepíše samo – dostanete návrhy ke schválení.</span>
    </form>
  <?php endif ?>
  <?php $aidocErr = aidoc_error_rows(); if ($aidocErr): ?>
    <details class="aidoc-errors"><summary>Dokumenty, které se nepodařilo zpracovat (<?= count($aidocErr) ?>)</summary>
      <ul class="aidoc-list"><?php foreach ($aidocErr as $er): ?><li><a href="<?= url('/admin/dokumenty/' . (int) $er['id']) ?>"><strong><?= e($er['title']) ?></strong></a> – <?= e($er['error'] !== '' ? $er['error'] : 'chyba') ?>
        <?php if (!is_audit()): ?><form method="post" action="<?= url('/admin/dokumenty/analyzovat-znovu') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= (int) $er['id'] ?>"><button class="btn btn-small btn-ghost" type="submit">Zkusit znovu</button></form><?php endif ?></li><?php endforeach ?></ul>
    </details>
  <?php endif ?>
  <?php if ($aidocOpen): ?>
    <?php if (count($aidocOpen) > 1 && !is_audit()): ?>
    <form method="post" action="<?= url('/admin/dokumenty/navrhy-vse') ?>" class="aidoc-all" data-confirm="Použít všechny návrhy (<?= count($aidocOpen) ?><?= count($aidocOpen) >= 20 ? ' a další' : '' ?>)? Změní se název, kategorie a datum dokumentů; revize, smlouvy a faktury se hromadně nezakládají."><?= csrf_field() ?>
      <button class="btn btn-small" type="submit">Použít všechny návrhy</button> <span class="hint">Název, kategorie a datum; Základní dokument jen na volné místo. Návrh, který se Vám nelíbí, nejdřív zahoďte.</span></form>
    <?php endif ?>
    <ul class="aidoc-list">
    <?php foreach ($aidocOpen as $o): $line = aidoc_summary_line(aidoc_clean($o['data'])); ?>
      <li><a href="<?= url('/admin/dokumenty/' . (int) $o['id'] . '/z-dokumentu') ?>"><strong><?= e($o['title']) ?></strong></a> – AI navrhuje: <?= e($line !== '' ? $line : 'bez změn údajů') ?>
        <?php if (!is_audit()): ?><form method="post" action="<?= url('/admin/dokumenty/navrhy') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= (int) $o['id'] ?>">
          <button class="btn btn-small" type="submit" name="do" value="apply">Použít</button><button class="btn btn-small btn-ghost" type="submit" name="do" value="dismiss">Zahodit</button></form><?php endif ?>
        <a class="more" href="<?= url('/admin/dokumenty/' . (int) $o['id'] . '/z-dokumentu') ?>">Podrobnosti</a></li>
    <?php endforeach ?>
    </ul>
  <?php endif ?>
</section>
