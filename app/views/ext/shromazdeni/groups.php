<?php /* Skupiny hlasovacích karet podle podílů. $groups (card_groups), $back (adresa zpět), $errors */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url($back) ?>">← Shromáždění</a></p>
  <header class="page-head"><h1>Hlasovací karty po skupinách</h1>
    <p class="lead">Jednotky se stejným spoluvlastnickým podílem mají kartu stejné barvy a písmena. Při hlasování skrutátor spočítá zvednuté karty každé barvy a web je přepočítá podle podílů. <?= help_link('shromazdeni', 'Jak se hlasuje kartami') ?></p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if (!$groups): ?><p class="empty">Nejdřív založte jednotky s podíly v sekci <a href="<?= url('/admin/jednotky') ?>">Jednotky</a>.</p><?php else: ?>
  <form method="post" class="card form"><?= csrf_field() ?><input type="hidden" name="do" value="save">
    <div class="table-wrap"><table class="table card-groups" data-no-tools>
      <thead><tr><th>Karta</th><th>Název</th><th>Barva</th><th>Podíl</th><th>Jednotky</th></tr></thead>
      <tbody><?php foreach ($groups as $id => $g): ?>
        <tr><td data-label="Karta"><?= card_badge($g['label'], $g['color'], 'card-badge-big') ?></td>
          <td data-label="Název"><label><span class="sr-only">Název skupiny</span><input type="text" name="label[<?= (int) $id ?>]" value="<?= e($g['label']) ?>" maxlength="20" required class="input-short"></label></td>
          <td data-label="Barva"><label><span class="sr-only">Barva karty</span><select name="color[<?= (int) $id ?>]"><?php foreach (CARD_COLORS as $hex => $name): ?><option value="<?= $hex ?>"<?= $g['color'] === $hex ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select></label></td>
          <td data-label="Podíl"><?= e($g['share'] !== '' ? $g['share'] : 'bez podílu') ?><br><small class="muted"><?= percent_cz($g['pct']) ?> hlasů na kartu</small></td>
          <td data-label="Jednotky"><?= count($g['units']) ?>: <small><?= e(implode(', ', array_map('unit_name', array_slice($g['units'], 0, 12)))) ?><?= count($g['units']) > 12 ? ' …' : '' ?></small></td></tr>
      <?php endforeach ?></tbody>
    </table></div>
    <div class="actions"><button class="btn" type="submit">Uložit názvy a barvy</button></div>
  </form>
  <form method="post" class="inline-form" data-confirm="Navrhnout skupiny znovu podle podílů? Vlastní názvy a barvy se ztratí."><?= csrf_field() ?><button class="btn btn-small btn-ghost" name="do" value="reset" type="submit">Navrhnout skupiny znovu podle podílů</button></form>
  <p class="hint">Karty vytisknete v Podkladech k tisku u shromáždění – na každé kartě je jednotka, písmeno a barva skupiny. Tiskněte na barevný papír, nebo barevně na bílý. Když se podíly jednotek změní, web novým podílům skupinu doplní sám.</p>
  <?php endif ?>
</div>
