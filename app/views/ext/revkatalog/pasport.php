<?php /* Pasport domu. $values = pasport_get(), $progress = [vyplněno, celkem], $units = počet jednotek. */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/revize') ?>">← Revize a údržba</a></p>
  <header class="page-head"><h1>Pasport domu</h1>
    <p class="lead">Základní technické údaje o domě na jednom místě. Hodí se při předání agendy novému výboru, pro projektanta, pojišťovnu i banku. Vyplňte, co víte; nic není povinné.</p>
    <p class="no-print"><?= function_exists('help_link') ? help_link('profil-a-pasport-domu') : '' ?></p></header>
  <p class="hint no-print">Vyplněno <?= (int) $progress[0] ?> z <?= (int) $progress[1] ?> údajů. Dům má <?= (int) $units ?> jednotek (z evidence jednotek). Pasport vytisknete nebo uložíte jako PDF přes tisk v prohlížeči.</p>
  <form method="post" class="card form pasport">
    <?= csrf_field() ?>
    <?php foreach (PASPORT_FIELDS as $section => $fields): ?>
    <fieldset><legend><?= e($section) ?></legend>
      <?php foreach ($fields as $k => [$label, $type, $hint]): $v = $values[$k] ?? ''; $id = 'pas-' . $k; ?>
      <div class="field"><label for="<?= e($id) ?>"><?= e($label) ?></label>
        <?php if ($type === 'area'): ?><textarea id="<?= e($id) ?>" name="p[<?= e($k) ?>]" rows="5" maxlength="4000"><?= e($v) ?></textarea>
        <?php elseif ($type === 'date'): ?><input id="<?= e($id) ?>" type="date" name="p[<?= e($k) ?>]" value="<?= e($v) ?>">
        <?php elseif ($type === 'year'): ?><input id="<?= e($id) ?>" type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" name="p[<?= e($k) ?>]" value="<?= e($v) ?>" class="input-short">
        <?php elseif ($type === 'num'): ?><input id="<?= e($id) ?>" type="text" inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" name="p[<?= e($k) ?>]" value="<?= e($v) ?>" class="input-short">
        <?php else: ?><input id="<?= e($id) ?>" type="text" maxlength="200" name="p[<?= e($k) ?>]" value="<?= e($v) ?>"><?php endif ?>
        <?php if ($hint !== ''): ?><small class="muted no-print"><?= e($hint) ?></small><?php endif ?></div>
      <?php if ($type === 'area'): /* volný text – AI ho umí uhladit; do tisku pasportu nepatří */ ?><div class="no-print">
        <?php $aiTarget = 'textarea[name="p[' . $k . ']"]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
      </div><?php endif ?>
      <?php if ($k === 'pojistna_rok') require __DIR__ . '/_pojistna_castka.php'; ?>
      <?php endforeach ?>
    </fieldset>
    <?php endforeach ?>
    <p class="no-print"><button class="btn" type="submit">Uložit pasport</button></p>
  </form>
</div>
