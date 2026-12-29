<?php /* Hlas zmocněnce u jednoho návrhu, za každou zastoupenou jednotku zvlášť. $m, $base, $grantUnits, $grantVotes */ ?>
<?php foreach ($grantUnits as $gu): $gv = $grantVotes[(int) $m['id']][(int) $gu['id']] ?? null; ?>
  <form method="post" action="<?= url($base) ?>" class="hybrid-choices grant-vote">
    <?= csrf_field() ?><input type="hidden" name="do" value="grant-vote"><input type="hidden" name="motion_id" value="<?= $m['id'] ?>"><input type="hidden" name="grant_unit" value="<?= $gu['id'] ?>">
    <p><strong>V zastoupení, jednotka <?= e(unit_name($gu)) ?></strong></p>
    <div class="actions"><?php foreach (['yes' => 'Pro', 'no' => 'Proti', 'abstain' => 'Zdržuji se'] as $k => $label): ?>
      <button class="btn<?= $gv === $k ? '' : ' btn-ghost' ?>" type="submit" name="choice" value="<?= $k ?>"<?= $gv === $k ? ' aria-pressed="true"' : '' ?>><?= e($label) ?><?= $gv === $k ? ' ✓' : '' ?></button>
    <?php endforeach ?></div>
    <p class="hint"><?= $gv ? 'Hlas za jednotku je zaznamenaný. Do konce hlasování ho můžete změnit.' : 'Když nic nezvolíte, jednotka se počítá jako „zdržel se“.' ?></p>
  </form>
<?php endforeach ?>
