<?php /* Podklady pro návrh na vydání platebního rozkazu (návrh #50, krok 2). $c (vym_case), $p (vym_package) */
$m = fn(float $v) => e(account_money($v));
$owners = vym_owners((int) $c['unit']['id']); ?>
<div class="wrap page print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/platby/vymahani/' . (int) $c['unit']['id']) ?>">← Zpět na případ</a> <button class="btn btn-small" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
  <h1>Podklady pro návrh na vydání platebního rozkazu</h1>
  <p class="no-print hint">Souhrn údajů z webu pro advokáta nebo pro podání návrhu soudu. Zkontrolujte ho proti účetnictví; přiložte prohlášení vlastníka nebo výpis z katastru, stanovy a zápis ze shromáždění s usnesením o zálohách. Nejde o právní radu.</p>

  <h2>Věřitel a dlužník</h2>
  <table class="table"><tbody>
    <tr><th>Věřitel</th><td><?= e(site('full')) ?><?= setting('ico') !== '' ? ', IČO ' . e(setting('ico')) : '' ?><?= setting('address') !== '' ? ', ' . e(setting('address')) : '' ?></td></tr>
    <tr><th>Jednotka</th><td><?= e(unit_name($c['unit'])) ?><?= $c['vs'] !== '' ? ' · variabilní symbol ' . e($c['vs']) : '' ?></td></tr>
    <tr><th>Vlastníci podle evidence webu</th><td><?= $owners ? e(implode(', ', array_column($owners, 'name'))) : '<em>v evidenci webu nejsou – doplňte podle katastru</em>' ?></td></tr>
    <tr><th>Jistina po splatnosti</th><td><strong><?= $m($p['principal']) ?></strong> <small class="muted">(součet neuhrazených částek po splatnosti podle nahraného účetnictví; bez úroků z prodlení)</small></td></tr>
  </tbody></table>

  <h2>Usnesení shromáždění o zálohách a příspěvcích</h2>
  <?php if ($p['resolutions']): ?><ul><?php foreach ($p['resolutions'] as $r): ?><li><?= e(cz_date($r['date'])) ?><?= $r['event'] !== '' ? ' – ' . e($r['event']) : '' ?>: <?= e($r['title']) ?></li><?php endforeach ?></ul>
  <?php else: ?><p><em>Na webu není přijaté usnesení o výši záloh nebo příspěvků. Přiložte zápis ze shromáždění, které výši schválilo.</em></p><?php endif ?>

  <h2>Neuhrazené pohledávky</h2>
  <?php if ($p['receivables']): ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>Splatnost</th><th>Doklad</th><th>Popis</th><th class="num">Částka</th><th class="num">Uhrazeno</th><th class="num">Zbývá</th></tr></thead><tbody>
    <?php foreach ($p['receivables'] as $r): ?><tr><td data-label="Splatnost"><?= e(cz_date($r['due_date'] !== '' ? $r['due_date'] : $r['doc_date'])) ?></td><td data-label="Doklad"><?= e($r['number']) ?></td><td data-label="Popis"><?= e($r['text']) ?></td>
      <td data-label="Částka" class="num"><?= $m((float) $r['amount']) ?></td><td data-label="Uhrazeno" class="num"><?= $m((float) $r['paid']) ?></td><td data-label="Zbývá" class="num"><?= $m((float) $r['open']) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <?php else: ?><p><em>V nahraném účetnictví nejsou neuhrazené pohledávky. Nahrajte stav z účetnictví v Platby na jednotku.</em></p><?php endif ?>

  <h2>Přijaté platby od nejstarší neuhrazené splatnosti</h2>
  <?php if ($p['payments']): ?><ul><?php foreach ($p['payments'] as $r): ?><li><?= e(cz_date($r['doc_date'])) ?> – <?= $m((float) $r['amount']) ?><?= $r['text'] !== '' ? ' (' . e($r['text']) . ')' : '' ?></li><?php endforeach ?></ul>
  <?php else: ?><p><em>Žádné platby v nahraném účetnictví.</em></p><?php endif ?>

  <h2>Upomínky a kroky výboru</h2>
  <ul>
    <?php foreach ($p['reminders'] as $r): ?><li><?= e(cz_datetime($r['at'])) ?> – upomínka e-mailem na <?= e($r['to_addr']) ?><?= $r['ok'] ? '' : ' (nedoručeno)' ?></li><?php endforeach ?>
    <?php foreach ($p['events'] as $ev): ?><li><?= e(cz_date($ev['at'])) ?> – <?= e(VYM_KINDS[$ev['kind']] ?? $ev['kind']) ?><?= $ev['note'] !== '' ? ': ' . e($ev['note']) : '' ?></li><?php endforeach ?>
    <?php if (!$p['reminders'] && !$p['events']): ?><li><em>Žádná upomínka ani výzva nejsou zaznamenané.</em></li><?php endif ?>
  </ul>
  <p class="hint">Záznam e-mailů web uchovává <?= defined('SENTLOG_KEEP_DAYS') ? (int) SENTLOG_KEEP_DAYS : 400 ?> dní. Výzvu před podáním návrhu (§ 142a občanského soudního řádu) doložte podacím lístkem. Úroky z prodlení a náklady řízení vyčíslí advokát; promlčení dílčích částek s ním proberte. Nejde o právní radu.</p>
  <p class="muted">Sestaveno <?= e(cz_date(date('Y-m-d'))) ?> z údajů webu <?= e(site('name')) ?>.</p>
</div>
