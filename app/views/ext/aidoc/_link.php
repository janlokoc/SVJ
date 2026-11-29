<?php /* Odkaz „Vyplnit z dokumentu“ ve formuláři dokumentu (AI blok F). $doc = upravovaný dokument. */ ?>
<?php if (!empty($doc['id']) && function_exists('aidoc_on') && aidoc_on() && aidoc_eligible($doc)): $aidocRes = aidoc_result($doc); ?>
  <p class="aidoc-link"><a class="btn btn-small btn-ghost" href="<?= url('/admin/dokumenty/' . (int) $doc['id'] . '/z-dokumentu') ?>"><?= $aidocRes && $aidocRes['status'] === 'ok' && $aidocRes['decision'] === '' ? 'AI navrhuje údaje – zobrazit návrh' : 'Vyplnit z dokumentu' ?></a>
    <span class="hint">Název, kategorii, datum a shrnutí navrhne AI z textu dokumentu; u revize, smlouvy nebo faktury i termíny a částky.</span></p>
<?php endif ?>
