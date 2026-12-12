<?php /* Revize → Z katalogu. $catalog, $have */
$groups = []; $hidden = []; $profil = profil_get();
foreach ($catalog as $k => $c) {
    if (profil_catalog_applies($k, $c, $profil) === 'ne' && !in_array(mb_strtolower($c[1]), $have, true)) {
        $hidden[$c[0]][] = $c[1];   // dům to podle profilu nemá a revize v evidenci není
        continue;
    }
    $groups[$c[0]][$k] = $c;
}
// Celá skrytá skupina se uvede názvem skupiny, jednotlivě skrytá položka svým názvem.
$hiddenNames = [];
foreach ($hidden as $g => $titles) {
    $hiddenNames = array_merge($hiddenNames, isset($groups[$g]) ? $titles : [$g]);
} ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/revize') ?>">← Revize a údržba</a></p>
  <header class="page-head"><h1>Revize z katalogu</h1>
    <p class="lead">Zaškrtněte, co v domě máte. Revize se založí se zákonnou lhůtou a web bude 30 dní předem připomínat termín. Když víte, kdy byla revize naposledy, doplňte datum – příští termín se dopočítá.</p></header>
  <form method="post" action="<?= url('/admin/revize/katalog') ?>" class="card form"><?= csrf_field() ?>
    <?php foreach ($groups as $g => $items): ?>
    <fieldset><legend><?= e($g) ?></legend>
      <?php foreach ($items as $k => [, $title, $months, $rule]): $exists = in_array(mb_strtolower($title), $have, true); ?>
      <div class="form-row">
        <label class="check"><input type="checkbox" name="k[]" value="<?= e($k) ?>"<?= $exists ? ' disabled checked' : '' ?>> <span><?= e($title) ?> <small class="muted">každých <?= $months >= 12 && $months % 12 === 0 ? ($months / 12) . ' ' . ($months / 12 === 1 ? 'rok' : ($months / 12 < 5 ? 'roky' : 'let')) : $months . ' měsíce' ?> · <?= e($rule) ?><?= $exists ? ' · už v evidenci' : '' ?></small></span></label>
        <?php if (!$exists): ?><label>Naposledy <input type="date" name="last[<?= e($k) ?>]" max="<?= date('Y-m-d') ?>"></label><?php endif ?>
      </div>
      <?php endforeach ?>
    </fieldset>
    <?php endforeach ?>
    <p class="hint"><?= $hidden ? 'Podle profilu domu se Vás netýká a není tu vidět: ' . e(implode(', ', $hiddenNames)) . '. ' : (profil_filled() ? '' : 'Katalog ukazuje všechna zařízení. ') ?><a href="<?= url('/admin/revize/profil-domu') ?>"><?= profil_filled() ? 'Upravit profil domu' : 'Vyplnit profil domu, ať vidíte jen to, co se Vás týká' ?></a></p>
    <p class="hint">Lhůty podle přehledu MMR „Revize a kontroly vybraných technických zařízení v bytových domech“ (<a href="<?= e(REVIZE_CATALOG_SOURCE) ?>" target="_blank" rel="noopener noreferrer">PDF</a>, ověřeno <?= e(REVIZE_CATALOG_CHECKED) ?>). Jde o výchozí lhůty – projekt, výrobce nebo stanovy mohou určit kratší; u každé revize ji můžete upravit. Provozní prohlídky výtahu (po 2 týdnech) zajišťuje servisní firma a v katalogu nejsou.</p>
    <p><button class="btn" type="submit">Přidat vybrané revize</button></p>
  </form>
</div>
