<?php /* Vlastník uvede zmocněnce k hlasování mimo zasedání. $poll, $un, $grant (řádek proxy_grants, nebo null) */
$grantAction = url('/hlasovani/' . $poll['id'] . '/zmocneni'); ?>
<?php if (!$grant): ?>
<details class="grant-owner" id="zmocneni-<?= $un['id'] ?>"><summary>Nemůžete hlasovat? Zmocněte někoho</summary>
  <form method="post" action="<?= $grantAction ?>" class="form"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>">
    <label>Kdo za Vás bude hlasovat <input type="text" name="proxy_name" maxlength="190" required></label>
    <button class="btn btn-small" type="submit">Připravit plnou moc</button>
    <p class="hint">Plnou moc Vám web vyplní. Vytisknete ji, podepíšete a nahrajete. Zmocněnec může hlasovat, až ji výbor potvrdí.</p>
  </form>
</details>
<?php else: ?>
<div class="grant-owner" id="zmocneni-<?= $un['id'] ?>">
  <h3>Plná moc</h3>
  <p><span>Zmocněnec:</span> <strong translate="no"><?= e($grant['proxy_name']) ?></strong></p>
  <?php if ($grant['status'] === 'ok'): ?><p><span class="status status-done">Potvrzeno výborem</span> <?= $grant['user_id'] ? 'Zmocněnec může hlasovat ze svého účtu.' : 'Zmocněnec hlasuje na papírovém lístku.' ?></p>
  <?php elseif ($grant['file'] !== ''): ?><p><span class="status status-new">Čeká na potvrzení výborem</span></p>
  <?php else: ?><p>Plnou moc vytiskněte, podepište a nahrajte.</p><?php endif ?>
  <p><a class="more" href="<?= url('/hlasovani/' . $poll['id'] . '/plna-moc?jednotka=' . $un['id']) ?>">Vytisknout plnou moc <?= icon('arrow') ?></a><?php if ($grant['file'] !== ''): ?>
    <br><a href="<?= url('/hlasovani/' . $poll['id'] . '/plna-moc/soubor?jednotka=' . $un['id']) ?>" target="_blank" rel="noopener">Zobrazit nahranou plnou moc</a><?php endif ?></p>
  <?php if ($grant['status'] !== 'ok'): ?>
  <form method="post" enctype="multipart/form-data" action="<?= $grantAction ?>" class="form"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>"><input type="hidden" name="do" value="file">
    <label>Podepsaná plná moc (PDF nebo fotografie) <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required></label>
    <button class="btn btn-small" type="submit">Nahrát plnou moc</button></form>
  <?php endif ?>
  <form method="post" action="<?= $grantAction ?>" data-confirm="Zrušit plnou moc?"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>"><button class="btn btn-small btn-ghost" name="do" value="cancel" type="submit">Zrušit plnou moc</button></form>
  <p class="hint">Dokud zmocněnec neodhlasuje, můžete hlasovat i sami.</p>
</div>
<?php endif ?>
