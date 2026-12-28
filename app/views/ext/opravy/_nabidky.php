<?php /* Výběr dodavatele u opravy: text poptávky, oslovené firmy s nabídkami, porovnání a výběr. $r, $id, $offers (opr_offers), $choice (opr_choice), $p (postup, opr_postup_data: přečtené nabídky a srovnání). */
$oprEdit = opr_offers_editable($r) && !is_audit();
$oprMoney = fn($v) => (float) $v > 0 ? modf_money((float) $v, fmod((float) $v, 1.0) ? 2 : 0) : '';
$oprChosen = null;
$oprReads = $p['reads'] ?? [];
$oprFlags = opr_offer_flags($offers, $oprReads);
$oprWait = array_filter($p['docs'] ?? [], fn($d) => $d['state'] !== 'hotovo');
$oprCompare = $p['compare'] ?? null;
foreach ($offers as $oprO) { if ($oprO['chosen']) { $oprChosen = $oprO; } } ?>
<section class="card opr-vyber" id="vyber" aria-labelledby="opr-vyber-h">
  <h2 id="opr-vyber-h">Výběr dodavatele</h2>
  <p>Zapište firmy, které jste oslovili, a jejich nabídky. Web nabídky porovná, vybranou firmu a cenu převezme do opravy a připraví záznam o výběru k tisku – třeba jako podklad pro shromáždění nebo kontrolní komisi.</p>
  <?php if (!opr_offers_editable($r)): ?><p class="hint">Oprava už není ve stavu „Poptávka“, výběr dodavatele je proto jen ke čtení a k tisku.</p><?php endif ?>

  <h3>1. Text poptávky pro firmy</h3>
  <?php if ($oprEdit): ?>
  <form method="post" class="form" action="<?= url('/admin/opravy/' . $id . '/poptavka') ?>">
    <?= csrf_field() ?>
    <label>Co firmám napíšete <textarea name="inquiry" rows="6" maxlength="5000" placeholder="Stačí pár poznámek – co opravit, do kdy, co má nabídka obsahovat."><?= e($choice['inquiry']) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=inquiry]'; $aiTasks = ['inquiry', 'polish']; $aiContext = opr_inquiry_context($r); $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
    <p class="hint">Text si zkopírujte do e-mailu firmám – web ho sám nikam neposílá. Uložený text se vytiskne v záznamu o výběru.</p>
    <div class="actions"><button class="btn btn-small" type="submit">Uložit text poptávky</button></div>
  </form>
  <?php elseif ($choice['inquiry'] !== ''): ?><p><?= nl2br(e($choice['inquiry'])) ?></p>
  <?php else: ?><p class="muted">Text poptávky není zapsaný.</p><?php endif ?>

  <h3>2. Oslovené firmy a porovnání nabídek</h3>
  <?php if ($oprEdit): ?>
    <?php if ($oprWait): ?><p class="callout">Nabídky, které čekají na Vaši kontrolu: <?= count($oprWait) ?>. <a href="<?= url('/admin/opravy/' . $id . '/nabidky') ?>">Zkontrolovat a uložit</a></p><?php endif ?>
    <?php $oprNote = ai_budget_note('AI z nahraných nabídek opíše cenu, termín, záruku a co v ceně není.'); echo $oprNote ?>
    <?php if ($oprNote === '' && rzd_on()): ?>
    <form method="post" enctype="multipart/form-data" class="form" action="<?= url('/admin/opravy/' . $id . '/nabidky/nahrat') ?>">
      <?= csrf_field() ?>
      <label>Máte nabídky v souboru? Nahrajte je všechny najednou <input type="file" name="doc[]" multiple required accept=".<?= implode(',.', array_keys(RZD_TYPES)) ?>"></label>
      <p class="hint">AI (Claude od Anthropic) z nich opíše cenu, termín, záruku a co v ceně není. Vy údaje zkontrolujete a uložíte.<?= shop_shown() ? ' Platí se z kreditu služeb podle počtu stran.' : '' ?></p>
      <div class="actions"><button class="btn btn-small" type="submit">Nahrát a přečíst</button></div>
    </form>
    <?php endif ?>
  <?php endif ?>
  <?php if (!$offers): ?><p class="muted">Zatím tu není žádná oslovená firma.<?= $oprEdit ? ' Přidejte aspoň dvě až tři, ať je co porovnat.' : '' ?></p>
  <?php else: ?>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>Firma</th><th>Osloveno</th><th>Cena bez DPH</th><th>Termín dokončení</th><th>Záruka</th><th>Nabídka</th><?php if ($oprEdit): ?><th class="t-actions">Akce</th><?php endif ?></tr></thead>
    <tbody>
    <?php foreach ($offers as $o): ?>
      <tr>
        <td data-label="Firma"><strong><?= e($o['supplier']) ?></strong><?= $o['chosen'] ? ' <span class="tag tag-ok">vybraná firma</span>' : '' ?><?= $o['note'] !== '' ? '<br><small class="muted">' . nl2br(e($o['note'])) . '</small>' : '' ?></td>
        <td data-label="Osloveno"><?= $o['asked_on'] !== '' ? e(cz_date($o['asked_on'])) : '–' ?></td>
        <td data-label="Cena bez DPH"><?= (float) $o['price'] > 0 ? e($oprMoney($o['price'])) : '<span class="muted">nabídka zatím nepřišla</span>' ?><?= $o['cheapest'] ? ' <span class="tag tag-ok">nejnižší cena</span>' : '' ?><?php if (isset($oprFlags[(int) $o['id']])): ?><br><small class="muted"><?= e(implode('; ', $oprFlags[(int) $o['id']])) ?></small><?php endif ?></td>
        <td data-label="Termín dokončení"><?= $o['deadline'] !== '' ? e(cz_date($o['deadline'])) : '–' ?><?= $o['fastest'] ? ' <span class="tag tag-lock">nejkratší termín</span>' : '' ?></td>
        <td data-label="Záruka"><?= (int) $o['warranty_months'] ? (int) $o['warranty_months'] . ' měs.' : '–' ?></td>
        <td data-label="Nabídka"><?php if ($o['file']): ?><a href="<?= url('/admin/opravy/soubor/' . (int) $o['file']['id']) ?>" target="_blank" rel="noopener"><?= e($o['file']['original_name']) ?></a><?php else: ?>–<?php endif ?></td>
        <?php if ($oprEdit): ?><td class="t-actions" data-label="Akce"><a href="<?= url('/admin/opravy/' . $id . '/nabidka/' . (int) $o['id']) ?>">upravit</a>
          <form method="post" action="<?= url('/admin/opravy/' . $id . '/nabidka/' . (int) $o['id'] . '/smazat') ?>" class="inline-form" data-confirm="Smazat firmu <?= e($o['supplier']) ?> ze seznamu oslovených i s nahranou nabídkou?"><?= csrf_field() ?><button class="link-danger" type="submit">smazat</button></form></td><?php endif ?>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </div>
  <p class="hint">Ceny jsou bez DPH, jak je firmy uvádějí v nabídkách. „Nejnižší cena“ a „nejkratší termín“ se vyznačí, jakmile mají údaj aspoň dvě firmy.</p>
  <?php endif ?>
  <?php if ($oprEdit): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/opravy/' . $id . '/nabidka/nova') ?>">+ Přidat oslovenou firmu</a></p><?php endif ?>

  <?php if ($oprCompare || ($oprEdit && count($oprReads) > 1)): ?>
  <div id="srovnani">
  <h3>Obsahují nabídky totéž?</h3>
  <?php if ($oprCompare): $oprCols = array_filter($offers, fn($o) => isset($oprCompare['rows'][0]['values'][(int) $o['id']])); ?>
  <?php if ($oprCompare['stale']): ?><p class="is-neg">Nabídky se od srovnání změnily. Srovnejte je znovu.</p><?php endif ?>
  <div class="table-wrap">
  <table class="table opr-srovnani" data-no-tools>
    <thead><tr><th>Práce nebo dodávka</th><?php foreach ($oprCols as $o): ?><th><?= e($o['supplier']) ?></th><?php endforeach ?></tr></thead>
    <tbody><?php foreach ($oprCompare['rows'] as $row): ?><tr><td data-label="Práce nebo dodávka"><?= e($row['item']) ?></td><?php foreach ($oprCols as $o): $v = $row['values'][(int) $o['id']]; ?><td data-label="<?= e($o['supplier']) ?>"><span class="tag <?= ['ano' => 'tag-ok', 'ne' => 'tag-late', 'neuvedeno' => 'tag-warn'][$v] ?>"><?= OPR_READ_VALUE[$v] ?></span></td><?php endforeach ?></tr><?php endforeach ?></tbody>
  </table>
  </div>
  <?php if (array_filter($oprCols, fn($o) => !empty($oprCompare['questions'][(int) $o['id']]))): ?>
  <h4>Na co se firem zeptat</h4>
  <dl class="opr-otazky"><?php foreach ($oprCols as $o): if (!empty($oprCompare['questions'][(int) $o['id']])): ?><dt><?= e($o['supplier']) ?></dt><dd><ul><?php foreach ($oprCompare['questions'][(int) $o['id']] as $t): ?><li><?= e($t) ?></li><?php endforeach ?></ul></dd><?php endif; endforeach ?></dl>
  <?php endif ?>
  <p class="hint">Srovnání připravila AI z přečtených nabídek a může se mýlit. Firmu nedoporučuje, rozhodnutí je na Vás.</p>
  <?php else: ?><p>AI srovná, co která nabídka obsahuje, a navrhne, na co se firem zeptat.</p><?php endif ?>
  <?php if ($oprEdit && rzd_on() && $oprNote === '' && count($oprReads) > 1): ?><form method="post" action="<?= url('/admin/opravy/' . $id . '/srovnat') ?>"><?= csrf_field() ?><div class="actions"><button class="btn btn-small<?= $oprCompare && !$oprCompare['stale'] ? ' btn-ghost' : '' ?>" type="submit"><?= $oprCompare ? 'Srovnat znovu' : 'Srovnat rozsah nabídek' ?></button></div></form><?php endif ?>
  </div>
  <?php endif ?>

  <h3>3. Výběr a záznam</h3>
  <?php if ($choice['chosen_at'] !== ''): ?>
  <p>Vybraná firma: <strong><?= e($choice['supplier']) ?></strong><?= (float) $choice['price'] > 0 ? ' za ' . e($oprMoney($choice['price'])) . ' bez DPH' : '' ?> · vybráno <?= e(cz_date(substr((string) $choice['chosen_at'], 0, 10))) ?><?= $choice['chosen_by_name'] !== '' ? ', ' . e($choice['chosen_by_name']) : '' ?>.</p>
  <?php if ($choice['reason'] !== ''): ?><p>Důvod výběru: <?= nl2br(e($choice['reason'])) ?></p><?php endif ?>
  <?php elseif ($offers && !$oprEdit): ?><p class="muted">Dodavatel nebyl vybrán z nabídek.</p><?php endif ?>
  <?php if ($oprEdit && $offers): ?>
  <form method="post" class="form" action="<?= url('/admin/opravy/' . $id . '/vyber') ?>">
    <?= csrf_field() ?>
    <label><?= $oprChosen ? 'Změnit vybranou firmu' : 'Firma, které zakázku zadáte' ?> <select name="offer_id" required>
      <?php foreach ($offers as $o): ?><option value="<?= (int) $o['id'] ?>"<?= ($oprChosen ? $o['chosen'] : $o['cheapest']) ? ' selected' : '' ?>><?= e($o['supplier'] . ((float) $o['price'] > 0 ? ' – ' . $oprMoney($o['price']) . ' bez DPH' : ' – bez ceny') . ($o['cheapest'] ? ' (nejnižší cena)' : '') . ($o['fastest'] ? ' (nejkratší termín)' : '')) ?></option><?php endforeach ?>
    </select></label>
    <label>Důvod výběru <textarea name="reason" rows="3" maxlength="2000" placeholder="Např. nejnižší cena při stejné záruce; dobrá zkušenost z minulé opravy."><?= e($choice['reason']) ?></textarea></label>
    <p class="hint">Tlačítko převezme firmu a cenu z nabídky do opravy (pole Dodavatel a Odhad ceny). Stav opravy nemění – „Objednáno“ nastavíte sami, až firmu objednáte. Pokud firma účtuje DPH, upravte pak odhad na částku, kterou bude fakturovat.</p>
    <div class="actions"><button class="btn btn-small" type="submit">Vybrat dodavatele</button></div>
  </form>
  <?php endif ?>
  <?php if ($offers): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/opravy/' . $id . '/vyber') ?>">Záznam o výběru dodavatele (k tisku)</a></p><?php endif ?>
</section>
