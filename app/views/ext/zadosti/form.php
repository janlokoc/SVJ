<?php /* Nová žádost: $type, $fields (zadost_fields), $units, $error. */
$t = ZADOST_TYPES[$type];
$needsUnit = zadost_needs_unit($type); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/zadosti') ?>">← Žádosti</a></p>
  <header class="page-head"><h1><?= e($t[0]) ?></h1><p class="lead"><?= e($t[4]) ?></p></header>
  <form method="post" action="<?= url('/zadosti/nova/' . $type) ?>" class="card form" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <?php $errors = $error !== '' ? [$error] : []; require __DIR__ . '/../../_errors.php'; ?>
    <?php if ($type === 'telefon'): /* obě cesty zapisují totéž číslo u účtu (users.phone): Můj účet hned, žádost až po schválení (zadost_apply) */ ?>
    <p class="note">Telefon si můžete změnit i sami na stránce <a href="<?= url('/muj-ucet') ?>">Můj účet</a> – tam se uloží hned. Touto žádostí se stejné číslo u Vašeho účtu změní až po schválení výborem, který se tak o změně výslovně dozví.</p>
    <?php endif ?>
    <?php if ($needsUnit || ($type !== 'telefon' && $units)): ?>
      <?php if (count($units) > 1 || (!$needsUnit && $units)): ?>
      <label>Jednotka <select name="unit_id"><?php if (!$needsUnit): ?><option value="0">Netýká se jednotky</option><?php endif ?><?php foreach ($units as $id => $name): ?><option value="<?= (int) $id ?>"<?= (int) post('unit_id') === (int) $id ? ' selected' : '' ?> translate="no"><?= e($name) ?></option><?php endforeach ?></select></label>
      <?php elseif ($units): ?><input type="hidden" name="unit_id" value="<?= (int) array_key_first($units) ?>"><p>Jednotka <strong translate="no"><?= e(reset($units)) ?></strong></p><?php endif ?>
    <?php endif ?>
    <?php foreach ($fields as $k => [$label, $kind, $req, $hint]): $val = e(post($k)); $r = $req ? ' required' : ''; ?>
      <label><?= e($label) ?><?= $req ? '' : ' <small class="muted">(nepovinné)</small>' ?>
        <?php if ($kind === 'textarea'): ?><textarea name="<?= $k ?>" rows="4" maxlength="<?= ZADOST_MAX ?>"<?= $r ?>><?= $val ?></textarea>
        <?php elseif ($kind === 'number'): ?><input type="number" name="<?= $k ?>" min="0" max="50" value="<?= $val ?>"<?= $r ?>>
        <?php elseif ($kind === 'date'): ?><input type="date" name="<?= $k ?>" value="<?= $val !== '' ? $val : ($req ? date('Y-m-d') : '') ?>"<?= $r ?>>
        <?php elseif ($kind === 'money'): ?><input type="text" inputmode="decimal" name="<?= $k ?>" value="<?= $val ?>"<?= $r ?>>
        <?php elseif ($kind === 'select' && $k === 'kind'): ?><select name="kind"><?php foreach (ZADOST_RENTAL_KINDS as $rk => $rt): ?><option value="<?= $rk ?>"<?= post('kind') === $rk ? ' selected' : '' ?>><?= e($rt) ?></option><?php endforeach ?></select>
        <?php elseif ($kind === 'tel'): ?><input type="tel" name="<?= $k ?>" value="<?= $val ?>" autocomplete="tel"<?= $r ?>>
        <?php else: ?><input type="text" name="<?= $k ?>" maxlength="200" value="<?= $val ?>"<?= $r ?>><?php endif ?>
        <?php if ($hint !== ''): ?><small class="muted"><?= e($hint) ?></small><?php endif ?></label>
    <?php endforeach ?>
    <?php if (in_array($type, ['dokumenty', 'obecny', 'podnajem', 'zaloha', 'domovni-rad', 'nabijecka'], true)): ?>
    <label>Přílohy<?= $type === 'dokumenty' ? '' : ' <small class="muted">(nepovinné)</small>' ?> <input type="file" name="files[]" multiple accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" data-shrink<?= $type === 'dokumenty' ? ' required' : '' ?>>
      <small class="muted">Nejvýše 4 soubory (PDF, JPG, PNG).</small></label>
    <?php endif ?>
    <div class="actions"><button class="btn" type="submit">Odeslat žádost</button></div>
    <p class="hint"><?= $t[3] ? 'Po schválení výborem se změna sama zapíše do evidence domu.' : 'Žádost uvidí jen výbor a správce domu.' ?></p>
  </form>
</div>
