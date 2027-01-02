<?php /* Vyplnění jednoho sloupce podkladů. $s, $c, $key, $col, $rows, $bad, $in, $months. */
$kind = str_starts_with($key, 'odecet-') ? substr($key, 7) : '';
$adv = str_starts_with($key, 'zaloha-');
$ro = $s['published_at'] !== '';
$value = fn(int $id) => $in !== null ? (string) ($in[$id] ?? '') : (($v = rzu_cell($c, $key, $id)) === null ? '' : str_replace('.', ',', (string) $v));
$hints = ['plocha' => 'Plocha bytu z prohlášení vlastníka, bez balkonu a sklepa.', 'teplo-plocha' => 'Vyplňte jen tehdy, když se liší od podlahové plochy (přepočet podle přílohy č. 1 vyhlášky č. 269/2015 Sb.). Jinak nechte prázdné.',
    'osoby' => 'Počítá se, kdo v bytě žil déle než 2 měsíce z období. Když se počet měnil, zapište průměr, například 2,5. Prázdný byt má 0.',
    'odecet-sv' => 'Spotřeba za celé období, ne stav vodoměru. Nulovou spotřebu zapište jako 0.', 'odecet-tv' => 'Spotřeba za celé období, ne stav vodoměru. Nulovou spotřebu zapište jako 0.',
    'odecet-teplo' => 'Přepočtené dílky nebo GJ z měřidel za celé období. Přepočet na polohu bytu dodá firma, která odečítá.']; ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/vyuctovani/' . $s['id'] . '/vypocet') ?>#podklady">← Výpočet vyúčtování</a></p>
  <header class="page-head"><h1><?= e($col[0]) ?></h1>
    <p class="lead"><?= e($hints[$key] ?? ($adv ? 'Kolik jednotka na zálohách za období skutečně zaplatila.' : 'Opište částky z rozúčtování, které dodala odečtová firma. Kdo nic neplatí, má 0.')) ?></p></header>
  <?php $errors = $bad ? ['Opravte označené hodnoty. Zapište jen číslo, například 53,2.'] : []; require __DIR__ . '/../../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <?php if (!$ro): ?><div class="form-row">
      <label>Stejná hodnota do prázdných (<?= e($col[1]) ?>) <input type="text" name="same" inputmode="decimal" value="<?= e(post('same')) ?>"<?= in_array(0, $bad, true) ? ' aria-invalid="true"' : '' ?>></label>
    </div>
    <?php if ($adv): ?><label class="check"><input type="checkbox" name="monthly" value="1"<?= post('monthly') === '1' ? ' checked' : '' ?>> Zapisuji měsíční zálohu (web ji vynásobí <?= $months ?> měsíci)</label><?php endif ?><?php endif ?>
    <table class="table rzu-fill">
      <thead><tr><th>Jednotka</th><th><?= e($col[1]) ?></th><?php if ($kind !== '' && $kind !== 'sv'): ?><th>Bez odečtu</th><?php endif ?></tr></thead>
      <tbody>
      <?php foreach ($rows as $id => $un): ?><tr>
        <td data-label="Jednotka"><strong><?= e(unit_name($un)) ?></strong></td>
        <td data-label="<?= e($col[1]) ?>"><input type="text" inputmode="decimal" name="v[<?= $id ?>]" value="<?= e($value($id)) ?>" aria-label="<?= e($col[0] . ', jednotka ' . unit_name($un)) ?>"<?= in_array($id, $bad, true) ? ' aria-invalid="true"' : '' ?><?= $ro ? ' readonly' : '' ?>></td>
        <?php if ($kind !== '' && $kind !== 'sv'): ?><td data-label="Bez odečtu"><input type="checkbox" name="nr[<?= $id ?>]" value="1" aria-label="Jednotka <?= e(unit_name($un)) ?> neumožnila odečet"<?= ($in !== null ? !empty($_POST['nr'][$id]) : !empty($c['units'][$id]['nr'][$kind])) ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>></td><?php endif ?>
      </tr><?php endforeach ?>
      </tbody>
    </table>
    <?php if ($kind !== '' && $kind !== 'sv'): ?><p class="hint">„Bez odečtu“ zaškrtněte jen u bytu, který odečet přes opakované upozornění neumožnil. Zaplatí trojnásobek průměru ostatních na 1 m² (příloha č. 2 vyhlášky č. 269/2015 Sb.).</p><?php endif ?>
    <?php if (!$ro): ?><div class="actions"><button class="btn" type="submit" name="next" value="1">Uložit a pokračovat</button> <button class="btn btn-ghost" type="submit">Uložit hodnoty</button></div><?php endif ?>
  </form>
</div>
