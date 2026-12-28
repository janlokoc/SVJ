<?php /* Předávací protokol k tisku. $r, $s (opr_steps), $defects, $choice. */
$blank = '...............................................';
$firm = opr_supplier_label($r);
$price = $choice['chosen_at'] !== '' ? (float) $choice['price'] : 0.0; ?>
<div class="wrap page print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/opravy/' . (int) $r['id'] . '#postup') ?>">← Zpět na opravu</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <p class="no-print hint">Vytiskněte ho před prohlídkou a vady dopište rukou. Podepsaný protokol nahrajte do příloh opravy.</p>
  <h1>Protokol o předání a převzetí díla</h1>
  <p><strong>Objednatel:</strong> <?= e(site('full')) ?><br>
    <strong>Zhotovitel:</strong> <?= $firm !== '' ? e($firm) : $blank ?><br>
    <strong>Dílo:</strong> <?= e($r['title']) ?><br>
    <?php if ($r['ordered_on'] !== ''): ?><strong>Objednáno:</strong> <?= e(cz_date($r['ordered_on'])) ?><br><?php endif ?>
    <?php if ($price > 0): ?><strong>Sjednaná cena:</strong> <?= e(modf_money($price)) ?> bez DPH<br><?php endif ?>
    <strong>Den převzetí:</strong> <?= $s['handover_on'] !== '' ? e(cz_date($s['handover_on'])) : $blank ?><br>
    <strong>Záruka:</strong> <?= $s['warranty_until'] !== '' ? 'do ' . e(cz_date($s['warranty_until'])) : 'podle smlouvy, do ' . $blank ?></p>
  <p>Objednatel dílo přebírá: <strong>☐ bez výhrad &nbsp; ☐ s výhradami</strong> (vady níže)</p>
  <h2>Vady a nedodělky</h2>
  <div class="table-wrap"><table class="table print-table" data-no-tools>
    <thead><tr><th>Vada</th><th>Odstranit do</th></tr></thead><tbody>
    <?php foreach ($defects as $d): ?><tr><td data-label="Vada"><?= e($d['text']) ?></td><td data-label="Odstranit do"><?= $d['done_on'] !== '' ? 'odstraněno ' . e(cz_date($d['done_on'])) : ($d['due_on'] !== '' ? e(cz_date($d['due_on'])) : '–') ?></td></tr><?php endforeach ?>
    <?php for ($i = count($defects); $i < 6; $i++): ?><tr class="opr-prazdny"><td data-label="Vada">&nbsp;</td><td data-label="Odstranit do">&nbsp;</td></tr><?php endfor ?>
    </tbody></table></div>
  <p>Zhotovitel předal: ☐ revizní zprávy &nbsp; ☐ záruční listy &nbsp; ☐ návody k údržbě &nbsp; ☐ fotodokumentaci &nbsp; ☐ klíče</p>
  <div class="sign-row"><div><?= $blank ?><br>za objednatele</div><div><?= $blank ?><br>za zhotovitele</div></div>
</div>
