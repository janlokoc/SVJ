<?php /* Plné moci pro výbor: $scope (event|poll), $ref, $refId, $rows (unit_id => name, grant), $units, $files, $voted, $accounts, $action, $fileUrl, $open */ ?>
<section class="grant-board" id="plne-moci">
  <h2>Plné moci</h2>
  <p class="hint">Zkontrolujte podepsanou plnou moc a vyberte účet zmocněnce. Potom bude za jednotku hlasovat sám ze svého účtu<?= $scope === 'event' ? ': v sále mobilem, a když se shromáždění koná i online, také na dálku' : '' ?>.
    Kdo účet nemá, <?= $scope === 'event' ? 'hlasuje v sále kartou a potvrzovat tu nic nemusíte' : 'podepíše papírový lístek' ?>. Ověřte, že stanovy zastoupení nevylučují. <?= help_link('hlasovani-v-zastoupeni', 'Jak hlasuje zmocněnec') ?></p>
  <?php foreach ($rows as $unitId => $r): $g = $r['grant']; $ok = $g && $g['status'] === 'ok'; $un = $units[$unitId]; $pick = $ok ? (int) $g['user_id'] : grant_match_account($r['name']); ?>
    <div class="card grant-row" id="pm<?= $unitId ?>">
      <p><strong><?= e($scope === 'event' ? voter_name($un) : unit_name($un)) ?></strong> <span class="muted"><?= e($un['owner_note']) ?></span><br>
        Zmocněnec: <strong><?= $r['name'] !== '' ? e($r['name']) : 'jméno chybí' ?></strong> ·
        <?php if (isset($files[$unitId])): ?><a href="<?= url($fileUrl($unitId)) ?>" target="_blank" rel="noopener">zobrazit plnou moc</a><?php else: ?><span class="muted">plná moc na webu není</span><?php endif ?></p>
      <?php if ($ok): ?>
        <p><span class="status status-done">Potvrzeno</span> <?= $g['user_id'] ? 'Hlasuje z účtu ' . e((string) $g['account_name']) . ($g['account_active'] ? '' : ' (účet je vypnutý)') : 'Hlasuje na papírovém lístku' ?>.
          <small class="muted"><?= cz_datetime($g['confirmed_at']) ?><?= $g['confirmed_name'] ? ' · ' . e($g['confirmed_name']) : '' ?></small></p>
        <?php if (isset($voted[$unitId])): ?><p class="muted">Za jednotku už je odhlasováno.</p>
        <?php elseif ($open): ?><form method="post" action="<?= url($action) ?>" class="inline-form" data-confirm="Zrušit potvrzení? Zmocněnec už za jednotku ze svého účtu nebude moci hlasovat."><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $unitId ?>"><button class="btn btn-small btn-ghost" name="do" value="revoke" type="submit">Zrušit plnou moc</button></form><?php endif ?>
      <?php elseif (isset($voted[$unitId])): ?><p class="muted">Za jednotku už je odhlasováno.</p>
      <?php elseif ($open): ?>
        <form method="post" action="<?= url($action) ?>" class="form"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $unitId ?>">
          <div class="form-row">
            <label>Jméno podle plné moci <input type="text" name="proxy_name" value="<?= e($r['name']) ?>" maxlength="190" required></label>
            <label>Účet zmocněnce <select name="user_id"<?= $scope === 'event' ? ' required' : '' ?>><option value=""><?= $scope === 'event' ? '– vyberte účet –' : 'nemá účet, hlasuje na papíře' ?></option><?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>"<?= $pick === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?> (<?= e($a['email']) ?>)</option><?php endforeach ?></select></label>
          </div>
          <label class="check"><input type="checkbox" name="checked" value="1" required> <span>Viděl(a) jsem podepsanou plnou moc a zní na toto jméno</span></label>
          <button class="btn btn-small" name="do" value="confirm" type="submit">Potvrdit plnou moc</button>
        </form>
      <?php endif ?>
    </div>
  <?php endforeach ?>
  <?php if (!$rows): ?><p class="muted">Zatím nikdo zmocněnce neuvedl.</p><?php endif ?>
  <?php $rest = array_diff_key($units, $rows, $voted); if ($open && $rest): ?>
  <details class="card"><summary>Zapsat plnou moc, kterou jste dostali na papíře</summary>
    <form method="post" action="<?= url($action) ?>" class="form"><?= csrf_field() ?>
      <label>Jednotka <select name="unit_id" required><option value="">– vyberte –</option><?php foreach ($rest as $un): ?><option value="<?= $un['id'] ?>"><?= e($scope === 'event' ? voter_name($un) : unit_name($un)) ?> · <?= e($un['owner_note']) ?></option><?php endforeach ?></select></label>
      <div class="form-row">
        <label>Jméno podle plné moci <input type="text" name="proxy_name" maxlength="190" required></label>
        <label>Účet zmocněnce <select name="user_id"<?= $scope === 'event' ? ' required' : '' ?>><option value=""><?= $scope === 'event' ? '– vyberte účet –' : 'nemá účet, hlasuje na papíře' ?></option><?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['email']) ?>)</option><?php endforeach ?></select></label>
      </div>
      <label class="check"><input type="checkbox" name="checked" value="1" required> <span>Viděl(a) jsem podepsanou plnou moc a zní na toto jméno</span></label>
      <button class="btn btn-small" name="do" value="confirm" type="submit">Potvrdit plnou moc</button>
    </form>
  </details>
  <?php endif ?>
</section>
