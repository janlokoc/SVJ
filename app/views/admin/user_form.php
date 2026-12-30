<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/uzivatele') ?>">← Uživatelé</a></p>
  <h1><?= e($title) ?></h1>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <label>Jméno a příjmení <input type="text" name="name" value="<?= e($u['name']) ?>" required></label>
    <label>E-mail (přihlašovací jméno) <input type="email" name="email" value="<?= e($u['email']) ?>" required></label>
    <label>Telefon <input type="tel" name="phone" value="<?= e($u['phone']) ?>" placeholder="+420 777 123 456"></label>
    <?php /* „Kdo to je“ (12/2026): jedna volba; role, vztah k domu a funkce se z ní dopočítají (user_who_fields). */
      $inBody = in_array($who, ['board', 'chair', 'kk', 'acct'], true);
      $fixed = in_array($who, WHO_FIXED, true);
      $autoRole = $fixed ? WHO_ACCESS[$who] : ($access !== '' ? $access : WHO_ACCESS[$who]);
      $posOptions = WHO_POSITIONS[$who];
      $moreOpen = !$u['active'] || !$u['email_notify'] || ($u['position'] ?? '') !== $posOptions[0] && in_array($u['position'] ?? '', $posOptions, true)
        || ($u['id'] && (string) $u['role'] !== WHO_ACCESS[$who]); ?>
    <?php if (isset($_GET['byt'])): /* z hlasování nebo po spuštění webu: správce bez bytu u účtu */ ?><div class="callout">Přiřazení bytu: zvolte, kdo jste (například Člen výboru), zaškrtněte <strong>Vlastní byt v domě</strong>, vyberte jednotku a uložte.</div><?php endif ?>
    <fieldset class="who-pick" data-who>
      <legend>Kdo to je</legend>
      <?php foreach (WHO as $k => $label): if ($k === 'acct' && $who !== 'acct' && !accountant_offered()) { continue; } ?>
        <label class="check"><input type="radio" name="who" value="<?= $k ?>"<?= $who === $k ? ' checked' : '' ?> data-access="<?= WHO_ACCESS[$k] ?>">
          <span><strong><?= e($label) ?></strong> <small><?= e(WHO_HINTS[$k]) ?></small></span></label>
      <?php endforeach ?>
      <p class="hint who-summary" data-who-summary data-acct="jen účetnictví">Přístup do administrace: <strong><?= e($autoRole === 'ucetni' ? 'jen účetnictví' : mb_strtolower(ACCESS[$autoRole])) ?></strong><span data-who-more<?= $who === 'acct' ? ' hidden' : '' ?>><?= ( $u['id'] ? ' – změníte v Další možnosti.' : ' – podle volby; změníte v Další možnosti.') ?></span></p>
    </fieldset>
    <label class="check" data-who-only="board chair kk acct"<?= $inBody ? '' : ' hidden' ?>><input type="checkbox" name="owns" value="1" data-owns<?= $unitIds ? ' checked' : '' ?>> Vlastní byt v domě</label>
    <fieldset data-who-units<?= $who === 'admin' || ($inBody && !$unitIds) ? ' hidden' : '' ?>>
      <legend>Byt (jednotka)</legend>
      <?php if (!$units): ?><p class="hint">Zatím nejsou založené žádné jednotky. Přidáte je v sekci <a href="<?= url('/admin/jednotky') ?>">Jednotky</a>.</p><?php else: ?>
      <label>Hledat jednotku <input type="search" data-filter="#unit-pick" placeholder="Např. 12A/2"></label>
      <div class="pick" id="unit-pick">
        <?php foreach ($units as $un): ?>
          <label class="check"><input type="checkbox" name="units[]" value="<?= $un['id'] ?>"<?= in_array((int) $un['id'], $unitIds, true) ? ' checked' : '' ?>>
            <span><?= e(unit_name($un)) ?><?php if ($un['owner_note']): ?> <small><?= e($un['owner_note']) ?></small><?php endif ?></span></label>
        <?php endforeach ?>
      </div>
      <?php endif ?>
    </fieldset>
    <details class="form-more"<?= $moreOpen ? ' open' : '' ?>>
      <summary>Další možnosti</summary>
      <label>Přesný název funkce
        <select name="position" data-who-position><?php foreach (POSITIONS as $k => $label): if (!in_array($k, array_merge(...array_values(WHO_POSITIONS)), true)) { continue; } ?>
          <option value="<?= $k ?>" data-for="<?= e(implode(' ', array_keys(array_filter(WHO_POSITIONS, fn($ps) => in_array($k, $ps, true))))) ?>" data-default="<?= e(implode(' ', array_keys(array_filter(WHO_POSITIONS, fn($ps) => $ps[0] === $k)))) ?>"<?= ($u['position'] ?? '') === $k ? ' selected' : '' ?><?= in_array($k, $posOptions, true) ? '' : ' hidden disabled' ?>><?= $k === '' ? 'bez funkce' : e($label) ?></option><?php endforeach ?></select>
      </label>
      <p class="hint">Funkce je vidět u jména na webu (Kontakty, zprávy, diskuze). Výbor a kontrolní komise se na stránce Kontakty sestaví z ní.</p>
      <label>Přístup do administrace
        <select name="access" data-who-access><?php if (!$u['id']): ?><option value=""<?= $access === '' ? ' selected' : '' ?>>Podle volby Kdo to je</option><?php endif ?>
          <?php foreach (ACCESS as $k => $label): ?><option value="<?= $k ?>"<?= $access === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
      </label>
      <p class="hint">Bez administrace: vidí neveřejné dokumenty, diskuzi a hlášení závad. Jen pro čtení: projde administraci, ale nic nezmění (kontrolní komise). Spravuje web: upravuje obsah a účty. Správce webu bez bytu spravuje web vždy, účetní vidí vždy jen účetnictví.</p>
      <label class="check"><input type="checkbox" name="email_notify"<?= $u['email_notify'] ? ' checked' : '' ?>> Posílat důležité zprávy výboru e-mailem</label>
      <p class="hint">Zprávy určené vlastníkům (například pozvánky na shromáždění) se nájemníkům neposílají.</p>
      <label class="check"><input type="checkbox" name="active"<?= $u['active'] ? ' checked' : '' ?>> Účet je aktivní (může se přihlásit)</label>
    </details>
    <?php if (!$u['id']): ?><p class="hint">Po uložení dostane uživatel e-mail s odkazem, kde si sám zvolí heslo – tím zároveň potvrdí, že e-mail je jeho. Web hesla nevymýšlí a Vy nic nepředáváte.</p><?php endif ?>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit uživatele</button><a class="btn btn-ghost" href="<?= url('/admin/uzivatele') ?>">Zrušit</a></div>
  </form>
  <?php if ($u['id'] && (int) $u['id'] !== (int) user()['id']): ?>
  <form method="post" action="<?= url('/admin/uzivatele/' . $u['id'] . '/smazat') ?>" class="card form" data-confirm="Opravdu smazat účet „<?= e($u['name']) ?>“?">
    <h2>Smazat účet</h2>
    <?= csrf_field() ?>
    <p>Účet se smaže natrvalo. Příspěvky v diskuzi, hlášené závady a odevzdané hlasy zůstanou, jen bez jména. Kdo se má jen dočasně nepřihlašovat, tomu stačí vypnout „Účet je aktivní“.</p>
    <button class="btn btn-accent" type="submit">Smazat uživatele</button>
  </form>
  <?php elseif ($u['id']): ?><p class="hint">Vlastní účet smazat nejde. Může to udělat jiný správce webu.</p>
  <?php endif ?>
  <?php if (!empty($u['id']) && !is_audit()): ?><p class="hint">Žádá tento člověk o přístup ke svým údajům (GDPR) a sám se nepřihlásí? <a href="<?= url('/admin/uzivatele/' . $u['id'] . '/udaje.json') ?>" download>Stáhnout jeho údaje</a>. Soukromé zprávy a odpovědi v anonymních anketách v souboru nejsou, ty výbor nevidí. Všechno si stáhne sám ve svém účtu, kde si účet může také zrušit.</p><?php endif ?>
</div>
