<?php
/* Veřejný ceník: služby podle spotřeby (z předplaceného kreditu) a opakované doplňky – ceny bez DPH. Funkce, kterou provozovatel ještě nespustil (vypnutá i v betě) nebo k ní nemá přístupy ke službě, má štítek „připravujeme“. */
$crRows = credit_price_list();
$crIncluded = [['insolvence', 'Hlídání insolvencí vlastníků', 'Standard i Premium'], ['shromazdeni-online', 'Shromáždění online', 'všechny edice (plně online i hybridně), v rámci limitu shromáždění a hlasování za rok'], ['sso', 'Přihlášení přes Google', 'všechny edice']];
// Veřejně jen „spuštěno“, nebo „připravujeme“: beta (zkouška u vybraných domů Premium) se navenek neprezentuje jako hotová funkce.
$crTag = fn(string $key) => beta_stage($key) === 'on' && beta_ready($key) ? '' : ' <span class="tag">zvažujeme</span>';
// Co ještě neběží a má vlastní položku v oddílu „Zvažujeme“ (planned_features), se v tabulce neopakuje (12/2026 – dřív
// tu bylo např. přihlášení přes Google podruhé). V tabulce zůstává jen to, co lze opravdu objednat.
$crPlanned = [];
foreach (planned_features(true) as $pk => $pf) {
    foreach (PLANNED_BETA[$pk] ?? [] as $b) {
        $crPlanned[$b] = true;
    }
}
// Výjimka: dopisy poštou, ty provozovatel chce mezi službami z kreditu ukazovat už teď (29. 12. 2026), se štítkem.
$crRows = array_values(array_filter($crRows, fn($r) => $r['key'] === 'dopisy' || !isset($crPlanned[$r['key']])));
$crIncluded = array_values(array_filter($crIncluded, fn($r) => !isset($crPlanned[$r[0]])));
?>
  <h3 class="lp-sub" id="sluzby">Služby z kreditu a doplňky<?= bez_dph(' <small class="vat-tag">ceny bez DPH</small>') ?></h3>
  <p class="hint">Služby placené podle spotřeby se strhávají z předplaceného <strong>kreditu služeb</strong> – dobijete ho v administraci od <?= money_czk(CREDIT_TOPUP_MIN) ?> zálohovou fakturou s QR kódem a platí <?= credit_setting('credit_valid_months') ?> měsíců. Nevyčerpaný zůstatek při zrušení služby vrátíme.</p>
  <table class="table price-table">
    <thead><tr><th>Služba</th><th class="t-actions">Cena<?= bez_dph() ?></th></tr></thead>
    <tbody>
    <?php foreach ($crRows as $r): ?>
      <tr><td data-label="Služba"><strong><?= e($r['name']) ?></strong><?= $crTag($r['key']) ?><br><small class="muted"><?= e($r['desc']) ?> </small></td>
        <td class="t-actions" data-label="Cena<?= bez_dph() ?>"><strong><?= e(credit_money((int) $r['h'])) ?></strong><br><small class="muted"><?= e($r['unit']) ?></small></td></tr>
    <?php endforeach ?>
    <?php foreach ($crIncluded as [$key, $name, $where]): ?>
      <tr><td data-label="Služba"><strong><?= e($name) ?></strong><?= $crTag($key) ?></td><td class="t-actions" data-label="Cena">v ceně – <?= e($where) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
