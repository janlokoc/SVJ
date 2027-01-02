<?php /* Sdílení elektřiny: nahrání CSV z portálu EDC, byty, měsíce. $months = sdi_months(), $ym = zobrazený měsíc, $rows = sdi_by_unit($ym). */
$places = array_filter($eans, fn($e) => $e['kind'] === 'O');
$free = count(array_filter($places, fn($e) => $e['unit_id'] === SDI_NO_UNIT));
$price = sdi_price();
$name = fn(int $id) => $id === SDI_COMMON ? 'Společné prostory' : ($units[$id] ?? 'Bez bytu'); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/odecty') ?>">← Odečty měřidel</a></p>
  <header class="page-head"><h1>Sdílení elektřiny</h1>
    <p class="lead">Kolik elektřiny ze střechy dostal který byt. Obyvatelé svá čísla najdou v Odečtech měřidel.</p>
    <p><?= help_link('sdileni-elektriny') ?></p></header>

  <form method="post" action="<?= url('/admin/odecty/sdileni') ?>" enctype="multipart/form-data" class="card form" id="nahrat">
    <h2>Nahrát data z portálu EDC</h2>
    <?= csrf_field() ?>
    <p>V <a href="https://www.edc-cr.cz/portal/" target="_blank" rel="noopener">portálu EDC</a> otevřete Správa dat → Zobrazení a export dat, zvolte svou skupinu sdílení a celý měsíc a klepněte na Export.</p>
    <label>Soubor CSV <input type="file" name="soubor" accept=".csv,text/csv,text/comma-separated-values,application/csv,application/vnd.ms-excel,text/plain" required></label>
    <button class="btn" type="submit">Nahrát soubor</button>
    <p class="hint">Čtení jsme připravili podle veřejných popisů, na skutečném souboru z portálu ho zatím nikdo nezkoušel. Když ho web nepřečte, řekne to a nic neuloží. Čtvrthodinová data neukládáme, jen součet za měsíc.</p>
  </form>

  <?php if ($places): ?>
  <form method="post" action="<?= url('/admin/odecty/sdileni/mista') ?>" class="card form" id="mista">
    <h2>Byty a úspora</h2>
    <?= csrf_field() ?>
    <?php if ($free): ?><p class="note">Zatím bez bytu: <?= $free ?>. Číslo odběrného místa (EAN) má každý na faktuře za elektřinu.</p><?php endif ?>
    <details<?= $free ? ' open' : '' ?>><summary>Odběrná místa (<?= count($places) ?>)</summary>
    <table class="table" data-no-tools><thead><tr><th>Číslo EAN</th><th>Byt</th></tr></thead><tbody>
      <?php foreach ($places as $e): ?><tr>
        <td data-label="Číslo EAN"><?= e($e['ean']) ?></td>
        <td data-label="Byt"><select name="unit[<?= e($e['ean']) ?>]" aria-label="Byt pro <?= e($e['ean']) ?>">
          <option value="<?= SDI_NO_UNIT ?>">vyberte</option><option value="<?= SDI_COMMON ?>"<?= $e['unit_id'] === SDI_COMMON ? ' selected' : '' ?>>Společné prostory</option>
          <?php foreach ($units as $id => $u): ?><option value="<?= (int) $id ?>"<?= $e['unit_id'] === (int) $id ? ' selected' : '' ?>><?= e($u) ?></option><?php endforeach ?></select></td>
      </tr><?php endforeach ?>
    </tbody></table></details>
    <label>Kolik Kč ušetří jedna sdílená kWh (nepovinné) <input type="text" name="price" inputmode="decimal" value="<?= $price > 0 ? e(number_format($price, 2, ',', '')) : '' ?>" placeholder="např. 5,20"></label>
    <p class="hint">Cena, kterou by byt za kWh zaplatil svému dodavateli, po odečtení toho, co za ni platí domu. Z ní web odhadne úsporu. Když pole necháte prázdné, úspora se neukáže.</p>
    <button class="btn" type="submit">Uložit odběrná místa</button>
  </form>
  <?php endif ?>

  <?php if ($months): ?>
  <section class="card" aria-labelledby="sdi-m">
    <h2 id="sdi-m">Měsíce</h2>
    <table class="table" data-no-tools><thead><tr><th>Měsíc</th><th>Dodala výrobna</th><th>Z toho sdíleno</th><th>Dostala odběrná místa</th><th>Stav</th><th></th></tr></thead><tbody>
      <?php foreach ($months as $m => $x): ?><tr>
        <td data-label="Měsíc"><a href="<?= url('/admin/odecty/sdileni?mesic=' . $m) ?>#byty"><strong><?= e(month_label($m)) ?></strong></a><?php if (!$x['full']): ?> <small class="muted">jen <?= cz_plural($x['days'], 'den', 'dny', 'dní') ?></small><?php endif ?></td>
        <td data-label="Dodala výrobna"><?= $x['made'] === null ? '–' : sdi_kwh($x['made']) ?></td>
        <td data-label="Z toho sdíleno"><?= $x['plants'] ? sdi_kwh($x['out']) : '–' ?></td>
        <td data-label="Dostala odběrná místa"><?= sdi_kwh($x['in']) ?></td>
        <td data-label="Stav"><?= $x['sits'] ? 'součty sedí' : ($x['plants'] ? '<strong>součty nesedí</strong>' : '<strong>chybí výrobna</strong>') ?><?= $x['sits'] ? '' : ($x['visible'] ? ', potvrzeno' : ', obyvatelé nevidí') ?></td>
        <td class="t-actions"><?php if (!$x['visible']): ?><form method="post" action="<?= url('/admin/odecty/sdileni/mesic') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="mesic" value="<?= e($m) ?>"><button class="link" name="action" value="show" type="submit">Přesto ukázat</button></form><?php endif ?>
          <form method="post" action="<?= url('/admin/odecty/sdileni/mesic') ?>" class="inline-form" data-confirm="Smazat data za <?= e(month_label($m)) ?>?"><?= csrf_field() ?><input type="hidden" name="mesic" value="<?= e($m) ?>"><button class="link-danger" name="action" value="delete" type="submit">Smazat měsíc</button></form></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php if (array_filter($months, fn($x) => !$x['visible'])): ?><p class="hint">Co z výrobny odešlo, musí odběrná místa dostat. Když to nesedí, stáhněte v portálu znovu celou skupinu sdílení, i s výrobnou.</p><?php endif ?>
  </section>
  <section class="card" aria-labelledby="byty">
    <h2 id="byty">Byty: <?= e(month_label($ym)) ?></h2>
    <?php $sum = array_sum(array_column($rows, 'shared')); ?>
    <table class="table" data-no-filters><thead><tr><th>Byt</th><th>Ze střechy</th><th>Podíl z rozdělené</th><th>Pokrylo spotřebu</th><?php if ($price > 0): ?><th>Odhad úspory</th><?php endif ?></tr></thead><tbody>
      <?php foreach ($rows as $id => $r): ?><tr>
        <td data-label="Byt"><strong><?= e($name((int) $id)) ?></strong></td>
        <td data-label="Ze střechy"><?= sdi_kwh($r['shared']) ?></td>
        <td data-label="Podíl z rozdělené"><?= $sum ? round($r['shared'] / $sum * 100) . ' %' : '–' ?></td>
        <td data-label="Pokrylo spotřebu"><?= $r['measured'] ? round($r['shared'] / $r['measured'] * 100) . ' %' : '–' ?></td>
        <?php if ($price > 0): ?><td data-label="Odhad úspory"><?= sdi_kc($r['shared']) ?></td><?php endif ?>
      </tr><?php endforeach ?>
    </tbody></table>
  </section>
  <?php endif ?>
</div>
