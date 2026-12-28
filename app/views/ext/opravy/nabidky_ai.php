<?php /* Nabídky přečtené pomocí AI ke kontrole. $r, $docs (nepotvrzené), $drafts, $offers. */
$ro = is_audit() || !opr_offers_editable($r);
$base = '/admin/opravy/' . (int) $r['id'];
$num = fn($v) => (float) $v ? str_replace('.', ',', (string) round((float) $v, 2)) : '';
$link = fn(array $d) => $d['filename'] ? '<a href="' . url('/admin/opravy/soubor/' . (int) $d['file_id']) . '" target="_blank" rel="noopener">' . e($d['original_name']) . '</a>' : e((string) $d['original_name']);
$wait = count(array_filter($docs, fn($d) => $d['state'] === 'ceka')); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url($base . '#vyber') ?>">← <?= e($r['title']) ?></a></p>
  <header class="page-head"><h1>Přečtené nabídky</h1>
    <p class="lead">AI údaje opsala z dokumentů. Porovnejte je s nabídkou a uložte, co sedí.</p><?= help_link('velka-oprava') ?></header>
  <?php if ($wait && !$ro): ?><form method="post" class="callout"><?= csrf_field() ?><input type="hidden" name="action" value="read">
    <p>Ještě nepřečtené nabídky: <?= $wait ?>.</p><div class="actions"><button class="btn btn-small" type="submit">Pokračovat ve čtení</button></div></form><?php endif ?>
  <?php if ($drafts): ?>
  <form method="post" class="opr-navrhy"><?= csrf_field() ?><input type="hidden" name="action" value="save">
    <?php foreach ($drafts as $docId => $f): $d = array_column($docs, null, 'id')[$docId]; $n = 'o[' . $docId . ']'; ?>
    <fieldset class="card form"<?= $ro ? ' disabled' : '' ?>>
      <legend class="sr-only"><?= e($f['supplier_name'] ?: $d['original_name']) ?></legend>
      <label class="check"><input type="checkbox" name="<?= $n ?>[take]" value="1" checked> <span><strong>Uložit nabídku</strong> <small>ze souboru <?= $link($d) ?></small></span></label>
      <?php foreach ($f['warn'] as $w): ?><p class="is-neg"><?= e($w) ?></p><?php endforeach ?>
      <?php if ($d['data']['note'] !== ''): ?><p class="hint">Poznámka AI: <?= e($d['data']['note']) ?></p><?php endif ?>
      <?php if ($offers): ?><label>Patří k firmě <select name="<?= $n ?>[offer_id]"><option value="0">nová firma v seznamu</option><?php foreach ($offers as $o): ?><option value="<?= (int) $o['id'] ?>"<?= $f['offer_id'] === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['supplier']) ?></option><?php endforeach ?></select></label><?php endif ?>
      <label>Název firmy <input type="text" name="<?= $n ?>[supplier_name]" maxlength="191" value="<?= e($f['supplier_name']) ?>"></label>
      <div class="form-row">
        <label>Cena bez DPH (Kč) <input type="text" name="<?= $n ?>[price]" inputmode="decimal" value="<?= e($num($f['price'])) ?>"></label>
        <label>Termín dokončení <input type="date" name="<?= $n ?>[deadline]" value="<?= e($f['deadline']) ?>"></label>
        <label>Záruka (měsíce) <input type="text" name="<?= $n ?>[warranty_months]" inputmode="numeric" maxlength="3" value="<?= $f['warranty_months'] ?: '' ?>"></label>
      </div>
      <label>Poznámka <textarea name="<?= $n ?>[note]" rows="4" maxlength="2000"><?= e($f['note']) ?></textarea></label>
      <?php if ($d['data']['items'] || $d['data']['includes']): ?><details><summary>Co je v ceně</summary>
        <?php if ($d['data']['includes']): ?><p><?= e(implode(', ', $d['data']['includes'])) ?></p><?php endif ?>
        <?php if ($d['data']['items']): ?><dl class="opr-polozky"><?php foreach ($d['data']['items'] as $it): ?><div><dt><?= e($it['name'] !== '' ? $it['name'] : 'Bez názvu') ?></dt><dd><?= modf_money($it['amount']) ?></dd></div><?php endforeach ?></dl><?php endif ?></details><?php endif ?>
    </fieldset>
    <?php endforeach ?>
    <?php if (!$ro): ?><div class="actions"><button class="btn btn-big" type="submit">Uložit vybrané nabídky</button></div><?php endif ?>
  </form>
  <?php endif ?>
  <section class="card" aria-labelledby="opr-dok-h">
    <h2 id="opr-dok-h">Nahrané soubory</h2>
    <ul class="plain-list">
      <?php foreach ($docs as $d): ?><li><?= $link($d) ?> <small class="muted"><?= ['ceka' => 'čeká na přečtení', 'chyba' => 'nepřečteno', 'navrh' => 'přečteno'][$d['state']] ?? '' ?></small><?php if ($d['note'] !== ''): ?><br><small class="is-neg"><?= e($d['note']) ?></small><?php endif ?>
        <?php if (!$ro): ?><br><?php if ($d['state'] !== 'ceka' && rzd_on()): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="again"><input type="hidden" name="doc" value="<?= (int) $d['id'] ?>"><button class="link-btn" type="submit">přečíst znovu</button></form> <?php endif ?>
        <form method="post" class="inline-form" data-confirm="Smazat nabídku „<?= e((string) $d['original_name']) ?>“?"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="doc" value="<?= (int) $d['id'] ?>"><button class="link-danger" type="submit">smazat</button></form><?php endif ?></li><?php endforeach ?>
    </ul>
  </section>
</div>
