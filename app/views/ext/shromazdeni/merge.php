<?php /* Sloučení jednotek pro hlasování. $voters (hlavní jednotky se sloučenými), $units (all_units), $map (unit_merge_map), $suggest, $locked, $errors */
$primaries = array_flip(array_values($map)); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/shromazdeni') ?>">← Shromáždění</a></p>
  <header class="page-head"><h1>Sloučení jednotek pro hlasování</h1>
    <p class="lead">Když jeden vlastník má byt a k němu třeba garáž, může mít na shromáždění jeden řádek v prezenci, jeden hlas, jednu kartu a jeden hlasovací lístek. Podíly obou jednotek se sečtou. Nastavení platí pro všechna shromáždění; už uzavřená hlasování se nemění.</p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($locked): ?><p class="callout">Právě probíhá shromáždění (prezence je zapsaná a hlasování neuzavřené). Sloučení můžete změnit, až všechny návrhy uzavřete.</p><?php endif ?>

  <section class="card">
    <h2>Sloučené jednotky</h2>
    <?php if (!$voters): ?><p class="empty">Zatím žádné. Každá jednotka hlasuje sama.</p><?php else: ?>
    <div class="table-wrap"><table class="table" data-no-tools>
      <thead><tr><th>Na shromáždění</th><th>Vlastník</th><th>Podíl celkem</th><th></th></tr></thead>
      <tbody><?php foreach ($voters as $v): ?>
        <tr><td data-label="Na shromáždění"><strong><?= e(voter_name($v)) ?></strong></td><td data-label="Vlastník"><?= e((string) $v['owner_note']) ?></td>
          <td data-label="Podíl celkem"><?= e($v['share']) ?><br><small class="muted"><?= e(implode(' + ', array_merge([(string) $v['share_own']], array_map(fn($m) => (string) $m['share'], $v['merged'])))) ?></small></td>
          <td><?php foreach ($v['merged'] as $m): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="unit_id" value="<?= (int) $m['id'] ?>"><button class="btn btn-small btn-ghost" type="submit"<?= $locked ? ' disabled' : '' ?>>Oddělit <?= e(unit_name($m)) ?></button></form><?php endforeach ?></td></tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php endif ?>
  </section>

  <?php if ($suggest): ?>
  <section class="card">
    <h2>Návrhy podle vlastníků z katastru</h2>
    <p class="hint">Jednotky, u kterých je zapsaný stejný vlastník. Zkontrolujte, že jde opravdu o tutéž osobu nebo tytéž manžele (SJM).</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="suggest">
      <ul class="onb-list"><?php foreach ($suggest as $sg): ?>
        <li><label class="check"><input type="checkbox" name="pick[]" value="<?= (int) $sg['primary']['id'] ?>"> <span><strong><?= e(unit_name($sg['primary'])) ?></strong> + <?= e(implode(', ', array_map('unit_name', $sg['units']))) ?> <small class="muted">· <?= e((string) $sg['primary']['owner_note']) ?></small></span></label></li>
      <?php endforeach ?></ul>
      <div class="actions"><button class="btn" type="submit"<?= $locked ? ' disabled' : '' ?>>Sloučit vybrané</button></div>
    </form>
  </section>
  <?php endif ?>

  <section class="card">
    <h2>Sloučit ručně</h2>
    <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="add">
      <div class="form-row">
        <label>Jednotka (např. garáž) <select name="unit_id" required><option value="">Vyberte…</option><?php foreach ($units as $u): if (isset($primaries[(int) $u['id']])) { continue; } ?><option value="<?= (int) $u['id'] ?>"><?= e(unit_name($u) . (($u['kind'] ?? '') !== '' ? ' · ' . explode(' (', UNIT_KINDS[$u['kind']] ?? $u['kind'])[0] : '') . ($u['owner_note'] !== '' ? ' · ' . mb_substr((string) $u['owner_note'], 0, 40) : '')) ?></option><?php endforeach ?></select></label>
        <label>hlasuje spolu s jednotkou <select name="primary_id" required><option value="">Vyberte…</option><?php foreach ($units as $u): if (isset($map[(int) $u['id']])) { continue; } ?><option value="<?= (int) $u['id'] ?>"><?= e(unit_name($u) . (($u['kind'] ?? '') !== '' ? ' · ' . explode(' (', UNIT_KINDS[$u['kind']] ?? $u['kind'])[0] : '') . ($u['owner_note'] !== '' ? ' · ' . mb_substr((string) $u['owner_note'], 0, 40) : '')) ?></option><?php endforeach ?></select></label>
      </div>
      <div class="actions"><button class="btn" type="submit"<?= $locked ? ' disabled' : '' ?>>Sloučit jednotky</button></div>
    </form>
    <p class="hint">Sloučit jde jen jednotky téhož vlastníka – hlasuje jedna osoba (nebo manželé) za obě. Kdo se k webu přihlašuje účtem u kterékoli z nich, hlasuje online a mobilem za obě najednou.</p>
  </section>
</div>
