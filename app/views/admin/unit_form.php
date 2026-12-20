<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/jednotky') ?>">← Jednotky</a></p>
  <h1><?= e($title) ?></h1>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <div class="form-row">
      <label>Vchod <select name="entrance"><?php foreach (entrances() as $en): ?><option value="<?= e($en) ?>"<?= $unit['entrance'] === $en ? ' selected' : '' ?>><?= $en === '' ? '—' : e(unit_prefix() . ' ' . $en) ?></option><?php endforeach ?></select></label>
      <label>Číslo jednotky <input type="text" name="number" value="<?= e($unit['number']) ?>" maxlength="10" required></label>
      <label>Patro <input type="text" name="floor" value="<?= e($unit['floor']) ?>" maxlength="10"></label>
      <label>Druh <select name="kind"><option value="">nezadáno</option><?php foreach (UNIT_KINDS as $kk => $kl): ?><option value="<?= $kk ?>"<?= ($unit['kind'] ?? '') === $kk ? ' selected' : '' ?>><?= e($kl) ?></option><?php endforeach ?></select></label>
    </div>
    <div class="form-row form-row-top">
      <label>Spoluvlastnický podíl <input type="text" name="share" value="<?= e($unit['share']) ?>" placeholder="Např. 652/100000"><?php if (share_percent_cz((string) $unit['share']) !== ''): ?> <small><?= e(share_percent_cz((string) $unit['share'])) ?></small><?php endif ?></label>
      <label>Plocha (m²) <input type="text" name="area" inputmode="decimal" value="<?= e(is_numeric($unit['area'] ?? null) ? str_replace('.', ',', (string) (float) $unit['area']) : (string) ($unit['area'] ?? '')) ?>" maxlength="10" placeholder="Např. 54,3"></label>
    </div>
    <p class="hint">Podlahová plocha jednotky (nepovinné). Vlastník ji vidí ve svém účtu a předvyplní se mu do inzerátu; měnit ji může jen výbor.</p>
    <label>Vlastník dle evidence <input type="text" name="owner_note" value="<?= e($unit['owner_note']) ?>" placeholder="Např. Novákovi (SJM)"></label>
    <p class="hint">Jméno vlastníka podle katastru nebo evidence SVJ. Vyplňte i tehdy, když vlastník účet na webu nemá.</p>
    <fieldset class="unit-invite">
      <legend>Vlastník na webu</legend>
      <div class="form-row">
        <label>Jméno a příjmení <input type="text" name="invite_name" value="<?= e($invite['name'] ?? '') ?>" autocomplete="off" placeholder="Např. Petr Novák"></label>
        <label>E-mail <input type="email" name="invite_email" value="<?= e($invite['email'] ?? '') ?>" autocomplete="off" placeholder="adresa pro pozvánku"></label>
      </div>
      <p class="hint">Vyplníte-li e-mail, web vlastníkovi po uložení jednotky založí účet, přiřadí ho k této jednotce a pošle pozvánku, kde si sám zvolí heslo. Když už účet s tímto e-mailem na webu je, jen se k jednotce přiřadí. Nechte prázdné, pokud vlastník účet nechce.</p>
    </fieldset>
    <label>Adresa pro doručování <textarea name="owner_contact" rows="3" placeholder="Jméno a adresa každého vlastníka na samostatném řádku"><?= e($unit['owner_contact']) ?></textarea></label>
    <p class="hint">Jméno a adresa vlastníků podle katastru (doplní je import z katastru). Vidí je jen správci webu; slouží pro seznam členů a doručování.</p>
    <label>Poznámka <input type="text" name="note" value="<?= e($unit['note']) ?>"></label>
    <fieldset>
      <legend>Účty přiřazené k jednotce (vlastníci, spoluvlastníci, nájemníci)</legend>
      <?php if (!$users): ?><p class="hint">Zatím nejsou žádné účty.</p><?php else: ?>
      <label>Hledat uživatele <input type="search" data-filter="#user-pick" placeholder="Jméno nebo e-mail…"></label>
      <div class="pick" id="user-pick">
        <?php foreach ($users as $x): ?>
          <label class="check"><input type="checkbox" name="users[]" value="<?= $x['id'] ?>"<?= in_array((int) $x['id'], $userIds, true) ? ' checked' : '' ?>>
            <span><?= e($x['name']) ?> <small><?= e($x['email']) ?> · <?= mb_strtolower(KINDS[$x['kind']]) ?><?= $x['active'] ? '' : ' · vypnutý' ?></small></span></label>
        <?php endforeach ?>
      </div>
      <?php endif ?>
    </fieldset>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit jednotku</button><a class="btn btn-ghost" href="<?= url('/admin/jednotky') ?>">Zrušit</a></div>
  </form>
  <?php if (!empty($unit['id'])): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/jednotky/' . (int) $unit['id'] . '/potvrzeni-dluhy') ?>">Potvrzení o dluzích (prodej jednotky)</a> <small class="muted">podle § 1186 občanského zákoníku, k tisku a podpisu výborem</small></p><?php endif ?>
  <?php if (!empty($unit['id'])) { foreach ((array) ($GLOBALS['EXT_UNIT_PANELS'] ?? []) as $extPanel) { echo $extPanel((int) $unit['id']); } } /* moduly: např. historie oprav */ ?>
</div>
