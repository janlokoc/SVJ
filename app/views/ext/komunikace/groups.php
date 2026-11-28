<?php
/** @var array $groups @var array $group @var array $errors @var array $units @var array $owners (jednotka => [jména vlastníků]) */
$byEntrance = [];
foreach ($units as $un) {
    $byEntrance[$un['entrance']][] = $un;
}
$selected = array_flip(array_map('intval', $group['units']));
?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/zpravy') ?>">← Zprávy e-mailem</a></p>
  <header class="page-head"><h1>Skupiny příjemců</h1>
    <p class="lead">Pojmenujte jednotky, kterým často píšete zvlášť – třeba garáže, sklepy nebo byty se stoupačkou, kde se bude měnit potrubí. Skupinu pak vyberete u zprávy e-mailem v nabídce „Část domu“. Vchody, patra a výbor nabízí zpráva sama, ty zakládat nemusíte.</p></header>

  <?php if ($groups): ?>
  <table class="table">
    <thead><tr><th>Skupina</th><th>Jednotky</th><th>Lidé s účtem</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($groups as $g): ?>
      <tr<?= (int) $group['id'] === (int) $g['id'] ? ' class="is-current"' : '' ?>>
        <td data-label="Skupina"><strong><?= e($g['name']) ?></strong></td>
        <td data-label="Jednotky"><?= count($g['units']) ?></td>
        <td data-label="Lidé s účtem"><?= (int) $g['count'] ?></td>
        <td><a class="btn btn-small btn-ghost" href="<?= url('/admin/skupiny-prijemcu/' . $g['id']) ?>#skupina">Upravit</a></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php else: ?><p class="empty">Zatím nemáte žádnou vlastní skupinu.</p><?php endif ?>

  <form method="post" action="<?= url('/admin/skupiny-prijemcu' . ($group['id'] ? '/' . $group['id'] : '')) ?>" class="card form" id="skupina">
    <?= csrf_field() ?>
    <h2><?= $group['id'] ? 'Upravit skupinu' : 'Nová skupina' ?></h2>
    <?php require __DIR__ . '/../../_errors.php'; ?>
    <label>Název skupiny <input type="text" name="name" value="<?= e($group['name']) ?>" maxlength="60" placeholder="např. Garáže" required></label>
    <?php if (!$units): ?>
      <p class="empty">Dům zatím nemá žádné jednotky. Založte je v části <a href="<?= url('/admin/jednotky') ?>">Jednotky</a>.</p>
    <?php else: ?>
    <fieldset class="rcpt-units" data-rcpt-units>
      <legend>Jednotky ve skupině</legend>
      <?php $rcKinds = rcpt_kinds(); ?>
      <p class="rcpt-quick"><span class="muted">Rychle vybrat:</span>
        <?php foreach ($rcKinds as $rk => $rl): ?><button type="button" class="btn btn-small btn-ghost" data-rcpt-select="kind:<?= e($rk) ?>"><?= e($rl) ?></button> <?php endforeach ?>
        <?php if (count($byEntrance) > 1): foreach (array_keys($byEntrance) as $en): if ($en === '') { continue; } ?><button type="button" class="btn btn-small btn-ghost" data-rcpt-select="entrance:<?= e($en) ?>">Vchod <?= e($en) ?></button> <?php endforeach; endif ?>
        <button type="button" class="btn btn-small btn-ghost" data-rcpt-select="none">Zrušit výběr</button></p>
      <?php foreach ($byEntrance as $en => $list): ?>
        <div class="rcpt-units-block">
          <?php if (count($byEntrance) > 1): ?><p class="h-small"><?= $en !== '' ? 'Vchod ' . e($en) : 'Bez vchodu' ?></p><?php endif ?>
          <div class="rcpt-units-grid">
          <?php foreach ($list as $un): $own = $owners[(int) $un['id']] ?? []; ?>
            <label class="check"><input type="checkbox" name="units[]" value="<?= (int) $un['id'] ?>" data-kind="<?= e((string) ($un['kind'] ?? '')) ?>" data-entrance="<?= e((string) $un['entrance']) ?>"<?= isset($selected[(int) $un['id']]) ? ' checked' : '' ?>>
              <span><?= e(unit_name($un)) ?><?= ($un['kind'] ?? '') !== '' ? ' <span class="tag tag-kind-' . e($un['kind']) . '">' . e(mb_strtolower(explode(' (', UNIT_KINDS[$un['kind']] ?? '')[0])) . '</span>' : '' ?><?php $rcSub = array_filter([$un['floor'] !== '' ? rcpt_floor_label((string) $un['floor']) : '', implode(', ', $own)]); ?><?= $rcSub ? '<br><small class="muted">' . e(implode(' · ', $rcSub)) . '</small>' : '' ?></span></label>
          <?php endforeach ?>
          </div>
        </div>
      <?php endforeach ?>
    </fieldset>
    <p class="hint">Zpráva skupině dojde lidem s účtem na webu, kteří jsou k zaškrtnutým jednotkám přiřazení – podle volby u zprávy jen vlastníkům, nebo i nájemníkům.</p>
    <?php endif ?>
    <div class="actions">
      <button class="btn" type="submit" name="action" value="save"><?= $group['id'] ? 'Uložit změny' : 'Založit skupinu' ?></button>
      <?php if ($group['id']): ?><a class="btn btn-ghost" href="<?= url('/admin/skupiny-prijemcu') ?>">Zrušit úpravy</a><?php endif ?>
    </div>
  </form>
  <?php if ($group['id']): ?>
  <form method="post" action="<?= url('/admin/skupiny-prijemcu/' . $group['id']) ?>" data-confirm="Smazat skupinu „<?= e($group['name']) ?>“? Už odeslané zprávy zůstanou v historii."><?= csrf_field() ?>
    <button class="link-danger" type="submit" name="action" value="delete">Smazat skupinu</button></form>
  <?php endif ?>
</div>
