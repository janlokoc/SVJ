<?php
/** Verze souboru v úpravě dokumentu (app/ext/docver_lib.php). @var array $doc */
$dvInfo = docver_info($doc);
$dvList = docver_list((int) $doc['id']);
?>
<section class="card form docver" id="verze">
  <h2>Soubor a verze</h2>
  <p><strong>Aktuální verze:</strong> <?php if ($doc['filename']): ?><a href="<?= url('/soubor/' . $doc['id']) ?>"><?= e($doc['original_name'] ?: 'otevřít') ?></a> <small class="muted"><?= e(file_size((int) $doc['size'])) ?></small><?php else: ?>soubor je zatím jen na starém webu<?php endif ?><br>
    <small class="muted">Nahráno <?= e(cz_datetime($dvInfo['uploaded_at'])) ?><?= $dvInfo['uploaded_by'] !== '' ? ' · ' . e($dvInfo['uploaded_by']) : '' ?><?= $dvInfo['note'] !== '' ? ' · ' . e($dvInfo['note']) : '' ?></small></p>
  <form method="post" action="<?= url('/admin/dokumenty/' . $doc['id'] . '/verze') ?>" enctype="multipart/form-data" class="docver-new">
    <?= csrf_field() ?>
    <label>Nahrát novou verzi
      <input type="file" name="file" accept=".<?= implode(',.', ALLOWED_EXT) ?>" required></label>
    <label>Co se změnilo (nepovinné) <input type="text" name="note" maxlength="500" placeholder="Např. doplněn článek 5 podle usnesení shromáždění"></label>
    <p class="hint">Nová verze nahradí aktuální soubor – obyvatelé, hledání i odkazy z aktualit uvidí hned ji. Předchozí soubor zůstane níže v historii. Starší verze zabírají místo v úložišti; nepotřebné můžete smazat.</p>
    <div class="actions"><button class="btn" type="submit">Nahrát novou verzi</button></div>
  </form>
  <h3>Historie verzí</h3>
  <?php if (!$dvList): ?><p class="empty">Zatím žádné starší verze.</p><?php else: ?>
  <table class="table docver-table">
    <thead><tr><th>Soubor</th><th>Nahráno</th><th>Kdo</th><th>Poznámka</th><th></th></tr></thead>
    <tbody><?php foreach ($dvList as $v): ?>
      <tr><td data-label="Soubor"><a href="<?= url('/soubor/' . $doc['id'] . '/verze/' . $v['id']) ?>"><?= e($v['original_name'] ?: 'soubor') ?></a> <small class="muted"><?= e(file_size((int) $v['size'])) ?></small></td>
        <td data-label="Nahráno"><?= e(cz_datetime($v['uploaded_at'])) ?><br><small class="muted">platila do <?= e(cz_datetime($v['archived_at'])) ?></small></td>
        <td data-label="Kdo"><?= e($v['uploaded_by']) ?></td>
        <td data-label="Poznámka"><?= e($v['note']) ?></td>
        <td class="t-actions"><a href="<?= url('/soubor/' . $doc['id'] . '/verze/' . $v['id'] . '?stahnout') ?>">Stáhnout</a>
          <form method="post" action="<?= url('/admin/dokumenty/' . $doc['id'] . '/verze/' . $v['id'] . '/smazat') ?>" data-confirm="Smazat starší verzi „<?= e($v['original_name']) ?>“? Nejde to vrátit."><?= csrf_field() ?><button class="link-danger" type="submit">Smazat verzi</button></form></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
  <form method="post" action="<?= url('/admin/dokumenty/' . $doc['id'] . '/verze/obyvatele') ?>" class="docver-show">
    <?= csrf_field() ?><input type="hidden" name="show_old" value="<?= $dvInfo['show_old'] ? '0' : '1' ?>">
    <p class="hint"><?= $dvInfo['show_old'] ? 'Starší verze vidí i obyvatelé, kteří smějí dokument otevřít.' : 'Obyvatelé vidí jen aktuální verzi. Starší verze vidí správci webu a kontrolní komise.' ?>
      <button class="btn btn-small btn-ghost" type="submit"><?= $dvInfo['show_old'] ? 'Starší verze jen pro správce' : 'Ukázat starší verze obyvatelům' ?></button></p>
  </form>
</section>
