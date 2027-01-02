<?php /* Můj účet: jmenovka na zvonku a schránce. $u, $units, $prefs */ ?>
<section class="household" id="zvonek">
  <h2>Jmenovka na zvonku a schránce</h2>
  <div class="card form">
    <p>Rozhodněte, co má výbor napsat na Váš zvonek a poštovní schránku. Bez Vašeho souhlasu tam jméno být nemusí.</p>
    <?php foreach ($units as $un): $p = $prefs[(int) $un['id']] ?? null; $ch = $p['choice'] ?? ''; ?>
      <form method="post" action="<?= url('/muj-ucet/zvonek') ?>" class="form zvonek-form"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= (int) $un['id'] ?>">
        <p><strong>Jednotka <?= e(unit_name($un)) ?></strong><?= $p ? ' <small class="muted">· zvoleno ' . cz_date(substr($p['updated_at'], 0, 10)) . '</small>' : ' <span class="tag">zatím nezvoleno</span>' ?></p>
        <?php foreach (STITKY_PREFS as $k => $label): ?>
          <label class="check"><input type="radio" name="choice" value="<?= $k ?>"<?= $ch === $k ? ' checked' : '' ?> required> <span><?= e($label) ?><?= $k === 'name' && ($u['kind'] ?? '') !== 'tenant' && trim((string) $un['owner_note']) !== '' ? ' <small>(' . e(trim((string) $un['owner_note'])) . ')</small>' : '' ?></span></label>
        <?php endforeach ?>
        <label>Vlastní text (jen u volby „Vlastní text“) <input type="text" name="text" maxlength="60" value="<?= e((string) ($p['text'] ?? '')) ?>" placeholder="např. Novákovi"></label>
        <div class="actions"><button class="btn btn-small" type="submit">Uložit jmenovku</button></div>
      </form>
    <?php endforeach ?>
    <p class="hint">Jmenovky tiskne výbor; po změně chvíli trvá, než ji vymění.</p>
  </div>
</section>
