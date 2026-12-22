<?php /* Záznam o výběru dodavatele k tisku. $r (oprava), $offers (opr_offers), $choice (opr_choice). */
$money = fn($v) => (float) $v > 0 ? modf_money((float) $v, fmod((float) $v, 1.0) ? 2 : 0) : '';
$names = fn(string $flag) => implode(', ', array_map(fn($o) => $o['supplier'], array_filter($offers, fn($o) => $o[$flag])));
$chosen = null;
foreach ($offers as $o) { if ($o['chosen']) { $chosen = $o; } } ?>
<div class="wrap page print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/opravy/' . (int) $r['id'] . '#vyber') ?>">← Zpět na opravu</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <p class="no-print hint">V dialogu tisku lze záznam uložit i jako PDF – to pak můžete nahrát do Dokumentů nebo přiložit k termínu shromáždění jako podklad.</p>
  <h1>Záznam o výběru dodavatele</h1>
  <p><?= e(site('full')) ?></p>
  <p><strong>Oprava:</strong> <?= e($r['title']) ?><?php if ((string) $r['description'] !== ''): ?><br><?= nl2br(e((string) $r['description'])) ?><?php endif ?></p>
  <?php if ($choice['inquiry'] !== ''): ?>
  <h2>Text poptávky</h2>
  <p><?= nl2br(e($choice['inquiry'])) ?></p>
  <?php endif ?>
  <h2>Oslovené firmy a nabídky</h2>
  <?php if (!$offers): ?><p>K opravě nejsou zapsané žádné oslovené firmy.</p><?php else: ?>
  <div class="table-wrap">
  <table class="table print-table">
    <thead><tr><th>Firma</th><th>Osloveno</th><th>Cena bez DPH</th><th>Termín dokončení</th><th>Záruka</th><th>Poznámka</th></tr></thead>
    <tbody>
    <?php foreach ($offers as $o): ?>
      <tr>
        <td data-label="Firma"><strong><?= e($o['supplier']) ?></strong><?= $o['chosen'] ? ' – vybraná firma' : '' ?></td>
        <td data-label="Osloveno"><?= $o['asked_on'] !== '' ? e(cz_date($o['asked_on'])) : '–' ?></td>
        <td data-label="Cena bez DPH"><?= (float) $o['price'] > 0 ? e($money($o['price'])) : 'nabídku nepodala' ?><?= $o['cheapest'] ? ' – nejnižší cena' : '' ?></td>
        <td data-label="Termín dokončení"><?= $o['deadline'] !== '' ? e(cz_date($o['deadline'])) : '–' ?><?= $o['fastest'] ? ' – nejkratší termín' : '' ?></td>
        <td data-label="Záruka"><?= (int) $o['warranty_months'] ? (int) $o['warranty_months'] . ' měs.' : '–' ?></td>
        <td data-label="Poznámka"><?= $o['note'] !== '' ? nl2br(e($o['note'])) : '–' ?><?= $o['file'] ? ' (nabídka: ' . e($o['file']['original_name']) . ')' : '' ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </div>
  <p>Osloveno firem: <strong><?= count($offers) ?></strong>, s cenou: <strong><?= count(array_filter($offers, fn($o) => (float) $o['price'] > 0)) ?></strong>. Ceny jsou bez DPH.<?= $names('cheapest') !== '' ? '<br>Nejnižší cena: ' . e($names('cheapest')) : '' ?><?= $names('fastest') !== '' ? '<br>Nejkratší termín: ' . e($names('fastest')) : '' ?></p>
  <?php endif ?>
  <h2>Výběr</h2>
  <?php if ($choice['chosen_at'] !== ''): ?>
  <p><strong>Vybraná firma:</strong> <?= e($choice['supplier']) ?><?= (float) $choice['price'] > 0 ? ' · cena ' . e($money($choice['price'])) . ' bez DPH' : '' ?><?= $chosen && (int) $chosen['warranty_months'] ? ' · záruka ' . (int) $chosen['warranty_months'] . ' měs.' : '' ?><br>
    <strong>Důvod výběru:</strong> <?= $choice['reason'] !== '' ? nl2br(e($choice['reason'])) : 'neuveden' ?><br>
    <strong>Vybráno dne:</strong> <?= e(cz_date(substr((string) $choice['chosen_at'], 0, 10))) ?><?= $choice['chosen_by_name'] !== '' ? ' · <strong>vybral(a):</strong> ' . e($choice['chosen_by_name']) : '' ?></p>
  <?php else: ?><p>Dodavatel zatím nebyl vybrán.</p><?php endif ?>
  <div class="sign-row"><div>...............................................<br>za výbor</div><div>...............................................<br>za výbor</div></div>
</div>
