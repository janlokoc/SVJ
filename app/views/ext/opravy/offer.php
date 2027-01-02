<?php /* Oslovená firma a její nabídka k opravě. $r (oprava), $o, $offerId, $errors, $suppliers, $file (příloha s nabídkou nebo null). */
$money = fn($v) => (float) $v ? str_replace('.', ',', (string) round((float) $v, 2)) : ''; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/opravy/' . (int) $r['id'] . '#vyber') ?>">← <?= e($r['title']) ?></a></p>
  <h1><?= $offerId ? 'Nabídka firmy' : 'Přidat oslovenou firmu' ?></h1>
  <p class="lead">Firmu můžete zapsat hned při oslovení a cenu, termín a soubor s nabídkou doplnit, až nabídka přijde.</p>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <form method="post" enctype="multipart/form-data" class="card form" action="<?= url('/admin/opravy/' . (int) $r['id'] . '/nabidka/' . ($offerId ?: 'nova')) ?>">
    <?= csrf_field() ?>
    <div class="form-row">
      <?php if ($suppliers): ?><label>Firma z evidence dodavatelů <select name="supplier_id"><option value="0">– jiná (vyplňte vedle) –</option><?php foreach ($suppliers as $sid => $sname): ?><option value="<?= (int) $sid ?>"<?= (int) $o['supplier_id'] === (int) $sid ? ' selected' : '' ?>><?= e($sname) ?></option><?php endforeach ?></select></label><?php endif ?>
      <label><?= $suppliers ? 'nebo název jiné firmy' : 'Název firmy' ?> <input type="text" name="supplier_name" value="<?= e($o['supplier_name']) ?>" maxlength="191"></label>
    </div>
    <div class="form-row">
      <label>Osloveno dne <input type="date" name="asked_on" value="<?= e($o['asked_on']) ?>"></label>
      <label>Cena bez DPH (Kč) <input type="text" name="price" inputmode="decimal" value="<?= e($money($o['price'])) ?>"></label>
    </div>
    <div class="form-row">
      <label>Termín dokončení <input type="date" name="deadline" value="<?= e($o['deadline']) ?>"></label>
      <label>Záruka (měsíce) <input type="text" name="warranty_months" inputmode="numeric" maxlength="3" value="<?= (int) $o['warranty_months'] ?: '' ?>"></label>
    </div>
    <p class="hint">Cenu a termín nechte prázdné, dokud nabídka nepřišla. Podle ceny bez DPH a termínu dokončení web nabídky porovná.</p>
    <label>Soubor s nabídkou <input type="file" name="file" accept=".<?= implode(',.', ALLOWED_EXT) ?>"></label>
    <?php if ($file): ?><p class="hint">Nahraná nabídka: <a href="<?= url('/admin/opravy/soubor/' . (int) $file['id']) ?>" target="_blank" rel="noopener"><?= e($file['original_name']) ?></a>. Nový soubor ji nahradí.</p>
    <?php else: ?><p class="hint">Soubor se uloží mezi přílohy opravy; vidí ho jen správci webu a kontrolní komise.</p><?php endif ?>
    <label>Poznámka <textarea name="note" rows="3" maxlength="2000" placeholder="Např. co nabídka neobsahuje, platební podmínky, dojem z prohlídky."><?= e($o['note']) ?></textarea></label>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit nabídku</button><a class="btn btn-ghost" href="<?= url('/admin/opravy/' . (int) $r['id'] . '#vyber') ?>">Zpět na opravu</a></div>
  </form>
</div>
