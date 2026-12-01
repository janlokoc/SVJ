<?php /* Pole formuláře opravy: $r. */ ?>
<label>Oprava <input type="text" name="title" value="<?= e($r['title']) ?>" required maxlength="191" placeholder="Např. Výměna střešní krytiny"></label>
<div class="form-row">
  <label>Rok <input type="number" name="year" value="<?= (int) $r['year'] ?>" min="<?= (int) date('Y') - 30 ?>" max="<?= (int) date('Y') + 50 ?>" required></label>
  <label>Odhad nákladů (Kč) <input type="text" name="cost" inputmode="decimal" value="<?= e($r['cost'] === '' ? '' : (string) (int) $r['cost']) ?>" required></label>
</div>
<div class="form-row">
  <label>Priorita <select name="priority"><?php foreach (MODF_PRIORITY as $k => $label): ?><option value="<?= $k ?>"<?= (int) $r['priority'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
  <label>Stav <select name="status"><?php foreach (MODF_REPAIR_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $r['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
</div>
<?php $fund = $r['funding'] ?? 'fund'; ?>
<fieldset class="modf-funding"><legend>Financování</legend>
  <div class="form-row">
    <label>Zdroj <select name="funding"><?php foreach (MODF_FUNDING as $k => $label): ?><option value="<?= $k ?>"<?= $fund === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    <label>Výše úvěru (Kč) <input type="text" name="loan_amount" inputmode="decimal" value="<?= (int) ($r['loan_amount'] ?? 0) ?: '' ?>"></label>
  </div>
  <div class="form-row">
    <label>Splácení (let) <input type="number" name="loan_years" min="1" max="40" value="<?= (int) ($r['loan_years'] ?? 0) ?: '' ?>"></label>
    <label>Úrok (% ročně, jen úvěr) <input type="text" name="loan_rate" inputmode="decimal" value="<?= (float) ($r['loan_rate'] ?? 0) ? e(str_replace('.', ',', (string) $r['loan_rate'])) : '' ?>"></label>
  </div>
  <p class="hint">Při úvěru se z fondu v roce opravy platí jen část bez úvěru a splátky pak každý rok – výhled fondu je započte. Bezúročný úvěr z programu Nová zelená úsporám má úrok 0 %.</p>
</fieldset>
<label>Poznámka <textarea name="note" rows="2" maxlength="2000"><?= e($r['note']) ?></textarea></label>
