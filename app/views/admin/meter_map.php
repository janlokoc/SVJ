<?php /* Měřidla: $meters = meter_list(), $units = [id => název], $unmatched = řádky bez rozpoznané jednotky. */
$unitSelect = function (string $name, int $sel = 0, bool $required = true) use ($units): string {
    $o = '<select name="' . e($name) . '"' . ($required ? ' required' : '') . '><option value="">– vyberte jednotku –</option>';
    foreach ($units as $id => $n) {
        $o .= '<option value="' . (int) $id . '"' . ($sel === (int) $id ? ' selected' : '') . '>' . e($n) . '</option>';
    }
    return $o . '</select>';
};
$kindSelect = function (string $sel = '') : string {
    $o = '<select name="kind" required>';
    foreach (READING_KINDS as $k => $l) {
        $o .= '<option value="' . e($k) . '"' . ($sel === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $o . '</select>';
}; ?>
<div class="wrap page">
  <p><a href="<?= url('/admin/odecty') ?>">← Odečty měřidel</a> · <a href="<?= url('/admin/odecty/dalkove') ?>">Dálkové odečty a import</a></p>
  <header class="page-head"><h1>Měřidla</h1>
    <p class="lead">Které měřidlo (podle výrobního čísla) patří ke které jednotce. Odečty z importu a od odečtové firmy se přiřazují podle označení jednotky v datech; když chybí, podle tohoto přiřazení, jinak podle posledního odečtu téhož měřidla.</p></header>

  <?php if ($unmatched): ?>
  <section class="card card-alert" id="neprirazene" aria-labelledby="um-h">
    <h2 id="um-h">Odečty bez jednotky (<?= count($unmatched) ?>)</h2>
    <p>U těchto řádků web nepoznal jednotku – typicky nové nebo vyměněné měřidlo, které v datech nemá označení bytu. Vyberte jednotku: odečet se uloží a měřidlo se k jednotce přiřadí, takže jeho další odečty už se přiřadí samy.</p>
    <div class="table-wrap"><table class="table" data-no-tools>
      <thead><tr><th>Měřidlo</th><th>Druh</th><th>Stav</th><th>Datum</th><th>V datech</th><th>Přiřadit k jednotce</th></tr></thead>
      <tbody>
      <?php foreach ($unmatched as $r): ?>
        <tr>
          <td data-label="Měřidlo"><?= $r['meter_no'] !== '' ? e($r['meter_no']) : '<span class="muted">bez čísla</span>' ?></td>
          <td data-label="Druh"><?= e(READING_KINDS[$r['kind']] ?? $r['kind']) ?></td>
          <td data-label="Stav"><?= e(str_replace('.', ',', (string) (float) $r['amount'])) ?></td>
          <td data-label="Datum"><?= cz_date($r['read_date']) ?></td>
          <td data-label="V datech"><?= $r['unit_label'] !== '' ? '„' . e($r['unit_label']) . '“' : '<span class="muted">bez jednotky</span>' ?> <small class="muted"><?= $r['source'] === 'api' ? 'příjem dat' : 'import' ?></small></td>
          <td data-label="Přiřadit k jednotce">
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="match"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="meter_no" value="<?= e($r['meter_no']) ?>">
              <?= $unitSelect('unit_id') ?> <button class="btn btn-small" type="submit">Přiřadit</button></form>
            <form method="post" class="inline-form" data-confirm="Zahodit tento odečet? Neuloží se."><?= csrf_field() ?><input type="hidden" name="do" value="dismiss"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="link" type="submit">Zahodit</button></form>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  </section>
  <?php endif ?>

  <section aria-labelledby="mm-h">
    <h2 id="mm-h">Měřidla v domě (<?= count($meters) ?>)</h2>
    <?php if (!$meters): ?><p class="empty">Zatím žádné měřidlo s výrobním číslem. Objeví se po prvním importu nebo příjmu dat; můžete ho přidat i ručně níže.</p><?php else: ?>
    <table class="table">
      <thead><tr><th>Měřidlo</th><th>Druh</th><th>Jednotka</th><th>Poslední odečet</th><th>Odečtů</th><th>Změnit</th></tr></thead>
      <tbody>
      <?php foreach ($meters as $m): ?>
        <tr>
          <td data-label="Měřidlo"><strong><?= e($m['meter_no']) ?></strong><?= $m['note'] !== '' ? '<br><small class="muted">' . e($m['note']) . '</small>' : '' ?></td>
          <td data-label="Druh"><?= e(READING_KINDS[$m['kind']] ?? $m['kind']) ?></td>
          <td data-label="Jednotka"><?= e($units[$m['unit_id']] ?? '–') ?> <?= $m['fixed'] ? '<span class="tag">přiřazeno ručně</span>' : '<small class="muted">podle odečtů</small>' ?>
            <?= $m['mismatch'] ? '<br><small class="is-bad">Starší odečty jsou u jiné jednotky – přeřaďte je „od data“.</small>' : '' ?></td>
          <td data-label="Poslední odečet"><?= $m['last_date'] !== '' ? cz_date($m['last_date']) . ' · ' . e(str_replace('.', ',', (string) $m['last_amount'])) : '–' ?></td>
          <td data-label="Odečtů"><?= (int) $m['count'] ?></td>
          <td data-label="Změnit">
            <details class="details-action"><summary>Přeřadit</summary>
              <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="assign"><input type="hidden" name="meter_no" value="<?= e($m['meter_no']) ?>"><input type="hidden" name="kind" value="<?= e($m['kind']) ?>">
                <label>Jednotka <?= $unitSelect('unit_id', $m['unit_id']) ?></label>
                <label>Přeřadit i odečty od (nepovinné) <input type="date" name="from"></label>
                <p class="hint">Bez data se přeřadí jen další odečty. S datem se k nové jednotce přesunou i odečty od toho dne (oprava chybného přiřazení nebo přestěhované měřidlo).</p>
                <label>Poznámka <input type="text" name="note" value="<?= e($m['note']) ?>" maxlength="200" placeholder="např. vyměněno 3/2026"></label>
                <button class="btn btn-small" type="submit">Uložit přeřazení</button></form>
              <?php if ($m['fixed']): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="unassign"><input type="hidden" name="meter_no" value="<?= e($m['meter_no']) ?>"><button class="link" type="submit">Zrušit ruční přiřazení</button></form><?php endif ?>
            </details>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php endif ?>
  </section>

  <section class="card" aria-labelledby="madd-h">
    <h2 id="madd-h">Přidat měřidlo</h2>
    <p class="muted">Např. po výměně vodoměru: zapište nové výrobní číslo k jednotce předem a odečty od odečtové firmy se přiřadí správně, i když v nich jednotka chybí.</p>
    <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="assign">
      <div class="form-row"><label>Výrobní číslo měřidla <input type="text" name="meter_no" required maxlength="50"></label><label>Druh <?= $kindSelect('sv') ?></label><label>Jednotka <?= $unitSelect('unit_id') ?></label></div>
      <label>Poznámka (nepovinné) <input type="text" name="note" maxlength="200"></label>
      <button class="btn" type="submit">Přidat měřidlo</button></form>
  </section>
</div>
