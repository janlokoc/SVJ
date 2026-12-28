<?php /* Pojistná částka a růst cen staveb (návrh #61, edice Standard). $values = uložené hodnoty pasportu. */
$insOk = !function_exists('plan_has') || plan_has('smlouvy');
$gap = $insOk ? pasport_insurance_gap($values) : null;
$insAmount = (string) ($values['pojistna_castka'] ?? ''); $insYear = (string) ($values['pojistna_rok'] ?? ''); ?>
<?php if (!$insOk): ?>
  <p class="hint no-print">V edici Standard web spočítá, o kolik pojistná částka zaostala za cenami staveb, a připraví dotaz pojišťovně.<?= function_exists('shop_link') ? shop_link(url('/admin/predplatne') . '#edice', 'Předplatné', ' ') : '' ?></p>
<?php elseif ($gap): $insQuery = pasport_insurer_query($values, $gap); ?>
  <div class="callout" id="pojistna-castka-dnes">
    <p><strong><?= e(pasport_gap_text($gap)) ?></strong></p>
    <p>Je-li částka při škodě nižší než hodnota domu, pojišťovna může plnění ve stejném poměru snížit (§ 2854 občanského zákoníku). Některé smlouvy to vylučují nebo částku zvyšují samy.</p>
    <p class="hint">Orientační přepočet, ne ocenění domu. Index cen stavebních děl pro budovy se třemi a více byty, <?= e(PASPORT_INDEX_NOW[1]) ?>, <a href="<?= e(PASPORT_INDEX_URL) ?>" rel="noopener" target="_blank">Český statistický úřad</a>.</p>
    <details class="no-print"><summary>Dotaz pojišťovně</summary>
      <label class="sr-only" for="pas-dotaz">Text dotazu pojišťovně</label>
      <textarea id="pas-dotaz" rows="14" readonly><?= e($insQuery) ?></textarea>
      <p class="actions"><button class="btn btn-small" type="button" data-copy="<?= e($insQuery) ?>">Zkopírovat text</button></p>
    </details>
  </div>
<?php elseif ($insAmount !== '' && pasport_money($insAmount) === null): ?>
  <p class="hint no-print">Z pojistné částky se nepodařilo přečíst číslo. Zapište jen částku za dům, například 231 000 000 Kč, a web spočítá, zda ještě odpovídá cenám staveb.</p>
<?php elseif ($insAmount !== '' && $insYear === ''): ?>
  <p class="hint no-print">Doplňte rok a web spočítá, o kolik od té doby vzrostly ceny staveb.</p>
<?php elseif ($insAmount !== '' && (int) $insYear < array_key_first(PASPORT_INDEX)): ?>
  <p class="hint no-print">Ceny staveb web srovnává od roku <?= array_key_first(PASPORT_INDEX) ?>. Starší pojistnou částku nechte přepočítat pojišťovnou.</p>
<?php endif ?>
