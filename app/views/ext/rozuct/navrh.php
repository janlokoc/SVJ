<?php /* Návrh z nahraných dokumentů: co AI vypsala a kam to web přiřadil. $s, $c, $units, $docs, $m. */
$ro = $s['published_at'] !== '';
$base = '/admin/vyuctovani/' . $s['id'] . '/vypocet';
$all = rzu_columns($c);
$wait = count(array_filter($docs, fn($d) => $d['state'] === 'ceka'));
$link = fn(array $d) => $d['filename'] !== '' ? '<a href="' . url($base . '/doklad/' . $d['id']) . '" target="_blank" rel="noopener">' . e($d['original_name']) . '</a>' : e($d['original_name']); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url($base) ?>">← Výpočet vyúčtování</a></p>
  <header class="page-head"><h1>Podklady z dokumentů</h1>
    <p class="lead">AI z dokumentů opsala čísla a web je přiřadil ke službám a jednotkám. Porovnejte je s dokumenty a vložte, co sedí.</p>
    <?= help_link('vypocet-vyuctovani') ?></header>
  <?php if ($wait && !$ro): ?><form method="post" class="callout"><?= csrf_field() ?><input type="hidden" name="action" value="read">
    <p>Ještě nepřečtené dokumenty: <?= $wait ?>.</p><div class="actions"><button class="btn btn-small" type="submit">Pokračovat ve čtení</button></div></form><?php endif ?>

  <?php if ($m['costs'] || $m['cols']): ?>
  <form method="post" class="rzd-form"><?= csrf_field() ?><input type="hidden" name="action" value="apply">
  <?php if ($m['costs']): ?>
  <section class="card" aria-labelledby="rzd-n-h">
    <h2 id="rzd-n-h">Náklady domu</h2>
    <p class="hint">Doklady u stejné služby se sečtou a součet přepíše její náklad ve výpočtu.</p>
    <table class="table" data-no-tools><thead><tr><th>Položka</th><th>Částka</th><th>Patří ke službě</th></tr></thead><tbody>
      <?php foreach ($m['costs'] as $k => $x): $w = rzd_warnings($s, $docs[$x['doc']], $docs); ?><tr>
        <td data-label="Položka"><strong><?= e($x['name'] !== '' ? $x['name'] : 'Bez názvu') ?></strong><br><small class="muted"><?= $link($docs[$x['doc']]) ?></small><?php foreach ($w as $t): ?><br><small class="is-neg"><?= e($t) ?></small><?php endforeach ?></td>
        <td data-label="Částka"><?= modf_money($x['amount'], 2) ?></td>
        <td data-label="Patří ke službě"><select name="cost[<?= e($k) ?>]" aria-label="Služba pro položku <?= e($x['name']) ?>"<?= $ro ? ' disabled' : '' ?>><option value="0">nezapočítat</option><?php foreach ($c['services'] as $sid => $o): ?><option value="<?= $sid ?>"<?= $x['service'] === $sid ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach ?></select></td>
      </tr><?php endforeach ?>
    </tbody></table>
  </section>
  <?php endif ?>
  <?php if ($m['cols']): ?>
  <section class="card" aria-labelledby="rzd-j-h">
    <h2 id="rzd-j-h">Údaje jednotek</h2>
    <div class="rzd-list">
    <?php foreach ($m['cols'] as $k => $x): [$name, $unit] = $all[$x['key']]; $need = count(rzu_column_units($c, $x['key'], $units)); ?>
      <div class="rzd-item">
        <label class="check"><input type="checkbox" name="col[]" value="<?= e($k) ?>"<?= $x['on'] ? ' checked' : '' ?><?= $ro || !$x['values'] ? ' disabled' : '' ?>> <span><strong><?= e($name) ?></strong>
          <small class="muted"><?= count($x['values']) ?> z <?= $need ?> jednotek, součet <?= e(rzu_qty((float) array_sum($x['values']))) ?> <?= e($unit) ?></small></span></label>
        <p class="hint"><?= $link($docs[$x['doc']]) ?><?= $x['done'] ? ' · už je ve výpočtu' : '' ?></p>
        <?php foreach ($x['warn'] as $t): ?><p class="is-neg"><?= e($t) ?></p><?php endforeach ?>
        <?php if ($x['over']): ?><p class="is-neg">Přepíše jiné hodnoty, které už máte zapsané: <?= e(implode(', ', array_map(fn($id) => unit_name($units[$id]), array_slice($x['over'], 0, 12)))) ?><?= count($x['over']) > 12 ? ' a další' : '' ?>.</p><?php endif ?>
        <details><summary>Hodnoty po jednotkách</summary><dl class="rzd-vals"><?php foreach ($units as $id => $un): if (isset($x['values'][$id])): ?><div><dt><?= e(unit_name($un)) ?></dt><dd><?= e(rzu_qty((float) $x['values'][$id])) ?></dd></div><?php endif; endforeach ?></dl></details>
      </div>
    <?php endforeach ?>
    </div>
  </section>
  <?php endif ?>
  <?php if (!$ro): ?><div class="actions"><button class="btn" type="submit">Vložit vybrané do výpočtu</button></div><?php endif ?>
  </form>
  <?php endif ?>

  <section class="card" aria-labelledby="rzd-d-h">
    <h2 id="rzd-d-h">Nahrané dokumenty</h2>
    <p class="hint">Zůstanou uložené u vyúčtování jako doklad pro vlastníky, kteří si vyžádají doložení nákladů. Vidí je jen správci.</p>
    <table class="table" data-no-tools><thead><tr><th>Dokument</th><th>Co v něm je</th><th></th></tr></thead><tbody>
      <?php foreach ($docs as $id => $d): ?><tr>
        <td data-label="Dokument"><?= $link($d) ?></td>
        <td data-label="Co v něm je"><?= $d['state'] === 'ceka' ? 'Čeká na přečtení' : ($d['state'] === 'chyba' ? 'Nepřečteno' : e(RZD_KINDS[$d['data']['kind'] ?? 'jine'])) ?>
          <?php if ($d['note'] !== ''): ?><br><small class="is-neg"><?= e($d['note']) ?></small><?php endif ?>
          <?php if (($d['data']['note'] ?? '') !== ''): ?><br><small class="muted">Poznámka AI: <?= e($d['data']['note']) ?></small><?php endif ?>
          <?php if (!empty($m['unknown'][$id])): ?><br><small class="is-neg">Tyto jednotky v domě neznáme: <?= e(implode(', ', array_slice($m['unknown'][$id], 0, 12))) ?><?= count($m['unknown'][$id]) > 12 ? ' a další' : '' ?>.</small><?php endif ?></td>
        <td class="t-actions"><?php if (!$ro): ?><?php if ($d['state'] !== 'ceka' && $d['filename'] !== '' && rzd_on()): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="again"><input type="hidden" name="doc" value="<?= $id ?>"><button class="link-btn" type="submit">Přečíst znovu</button></form> <?php endif ?>
          <form method="post" class="inline-form" data-confirm="Smazat dokument „<?= e($d['original_name']) ?>“?"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="doc" value="<?= $id ?>"><button class="link-danger" type="submit">Smazat</button></form><?php endif ?></td>
      </tr><?php endforeach ?>
    </tbody></table>
  </section>
</div>
