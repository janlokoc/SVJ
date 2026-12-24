<div class="wrap page narrow">
  <h1>Založení webu</h1>
  <ol class="signup-steps" aria-label="Postup">
    <?php $i = 0; foreach ($steps as $href => $label): $i++; ?>
      <li<?= $i === $step ? ' aria-current="step"' : '' ?> class="<?= $i < $step ? 'is-done' : '' ?>"><?php if ($i < $step): ?><a href="<?= url($href) ?>"><?= $i ?>. <?= e($label) ?></a><?php else: ?><?= $i ?>. <?= e($label) ?><?php endif ?></li>
    <?php endforeach ?>
  </ol>
  <?php if (!empty($_SESSION['spartner']['name'])): ?><div class="flash flash-ok">Web zakládáte přes odkaz správcovské firmy <strong><?= e($_SESSION['spartner']['name']) ?></strong>. V posledním kroku můžete potvrdit, že bude Váš dům na webu spravovat.</div><?php endif ?>
  <?php if ($refNote = referral_note()): ?><div class="flash flash-ok"><?= $refNote ?> Sleva se připíše k webu hned při založení, základní web je i tak zdarma.</div><?php endif ?>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <?php if ($step === 1): $manualOpen = !empty($errors); ?>
  <?php /* Krok 1 (12/2026): najít SVJ a klepnout na něj – formulář se odešle sám (assets/app.js, data-ares-submit).
     Ruční vyplnění jen pro SVJ, které v rejstříku není (panel #rucne). */ ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <h2 class="h-small">Najděte své SVJ</h2>
    <?php $aresUrl = url('/registrace/ares') . '?z=k1'; $aresMain = true; $aresSubmit = true; require __DIR__ . '/_ares.php'; ?>
    <p class="signup-manual-link"><a href="#rucne" data-k1="rucne">Moje SVJ v rejstříku není</a></p>
    <div class="signup-panel signup-manual<?= $manualOpen ? ' is-open' : '' ?>" id="rucne" data-ares-manual>
      <label>Název společenství <input type="text" name="name" id="signup-name" data-ares-field="site_name" value="<?= e($s['name']) ?>" required minlength="3" maxlength="120" placeholder="SVJ Zahradní 12"></label>
      <div class="form-row">
        <label>Adresa domu (nepovinné) <input type="text" name="address" data-ares-field="address" value="<?= e($s['address']) ?>" maxlength="200" placeholder="Zahradní 12, Brno"></label>
        <label>IČO (nepovinné) <input type="text" name="ico" data-ares-field="ico" value="<?= e($s['ico'] ?? '') ?>" inputmode="numeric" pattern="\d{8}" maxlength="8" placeholder="12345678"></label>
      </div>
      <p class="hint">Bez IČO si web založíte sami; připravit ho za Vás umíme jen s IČO (výbor z rejstříku, jednotky z katastru).</p>
      <input type="hidden" name="full" data-ares-field="name" value="<?= e($s['full'] ?? '') ?>">
      <div class="actions"><button class="btn btn-big" type="submit">Pokračovat na účet správce</button></div>
    </div>
  </form>
  <?php else: $canPrep = ($s['ico'] ?? '') !== ''; ?>
  <?php /* Krok 2 (12/2026): jedna hlavní akce „Založit web hned“ (rychlejší, doporučená); „Raději ho připravte za mě“ je vedlejší.
     S IČO odešle žádost o přípravu (mode=priprava), bez IČO otevře kontaktní formulář (#ozveme-se) – obojí znamená „uděláme to za Vás“. */ ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <p>Web <strong><?= e($s['name']) ?></strong><?= ($s['ico'] ?? '') !== '' ? ' (IČO ' . e($s['ico']) . ')' : '' ?>. <a href="<?= url('/registrace') ?>">Jiné SVJ</a></p>
    <?php if (!empty($officers)): ?>
      <div class="ares-officers"><p class="h-small">Jste ve výboru? Podle veřejného rejstříku:</p>
        <?php foreach ($officers as $o): ?><button type="button" class="asst-chip" data-fill-target="#signup-person" data-fill-value="<?= e($o['name']) ?>"><?= e($o['name']) ?> <small>· <?= e($o['function'] ?: $o['body']) ?></small></button><?php endforeach ?>
        <p class="hint">Klepnutím doplníte své jméno a na webu dostanete i funkci.</p></div>
    <?php endif ?>
    <label>Jméno a příjmení <input type="text" name="person" id="signup-person" value="<?= e($s['person']) ?>" required minlength="3" maxlength="120" autocomplete="name" autofocus></label>
    <div class="form-row">
      <label>E-mail <input type="email" name="email" value="<?= e($s['email']) ?>" required autocomplete="username"></label>
      <label>Telefon (nepovinné) <input type="tel" name="phone" value="<?= e($s['phone'] ?? '') ?>" maxlength="30" autocomplete="tel"></label>
    </div>
    <label>Adresa webu <span class="slug-row"><?php if (platform_main_paths()): ?><span><?= e(platform_main_domain()) ?>/</span><?php endif ?><input type="text" name="slug" data-slug-fixed="<?= e(platform_main_domain()) ?>" id="signup-slug" value="<?= e($s['slug']) ?>" pattern="[a-z0-9][a-z0-9\-]{1,38}" maxlength="39" required
      data-slug-check="<?= url('/registrace/adresa') ?>" data-slug-status="#slug-status" autocomplete="off"><?php if (!platform_main_paths()): ?><span>.<?= e(platform_main_domain()) ?></span><?php endif ?></span></label>
    <p class="hint" id="slug-status" role="status">Navrhli jsme ji podle názvu; můžete ji změnit. Malá písmena bez diakritiky, číslice a pomlčka; později už změnit nejde.</p>
    <p class="hint">Další správce i obyvatele pak přidáte v administraci, vzhled webu změníte v Nastavení → Vzhled webu.</p>
    <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
    <?php if (!empty($_SESSION['spartner']['name'])): ?><label class="check"><input type="checkbox" name="partner_ok" value="1"> <span>Souhlasíme, aby web domu spravovala firma <strong><?= e($_SESSION['spartner']['name']) ?></strong> <small>Její pracovníci budou mít přístup do administrace webu (včetně údajů o vlastnících) a budou se starat o hlášení, oznámení a termíny. Přístup jí výbor může kdykoli odebrat v administraci (Správce domu).</small></span></label><?php endif ?>
    <label class="check"><input type="checkbox" name="agree" required> <span>Souhlasím s <a href="<?= url('/podminky') ?>" target="_blank" rel="noopener">obchodními podmínkami</a> a se <a href="<?= url('/zpracovani-udaju') ?>" target="_blank" rel="noopener">smlouvou o zpracování osobních údajů</a> a beru na vědomí <a href="<?= url('/ochrana-udaju') ?>" target="_blank" rel="noopener">zásady ochrany osobních údajů</a> <small>Web běží v edici Zdarma bez časového omezení a nic neplatíte. Placenou edici si můžete objednat později v administraci.</small></span></label>
    <label>Heslo (alespoň 10 znaků) <input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
    <div class="signup-go">
      <button class="btn btn-big" type="submit" name="mode" value="sam">Založit web hned</button>
      <p class="hint">Doporučujeme, je to rychlejší: web vznikne za minutu a hned se přihlásíte. Jednotky z katastru a dokumenty doplníte v administraci, provede Vás kontrolní seznam.</p>
    </div>
    <div class="signup-alt">
      <?php if ($canPrep): ?>
        <button class="btn btn-ghost" type="submit" name="mode" value="priprava" formnovalidate>Raději ho připravte za mě</button>
        <p class="hint">Heslo nevyplňujte. Do 1 pracovního dne doplníme výbor, jednotky s vlastníky a podíly z katastru a stanovy a pošleme Vám odkaz, kterým web převezmete. Obsah starého webu si pak převedete sami s AI asistentem; za Vás ho převádíme v edicích Standard a Premium.</p>
      <?php else: ?>
        <a class="btn btn-ghost" href="#ozveme-se">Raději ho připravte za mě</a>
        <p class="hint">Bez IČO web automaticky nepřipravíme – nechte nám kontakt a založíme ho s Vámi.</p>
      <?php endif ?>
    </div>
  </form>
  <?php endif ?>
  <?php $lf = $_SESSION['lead_form'] ?? []; ?>
  <div class="signup-help">
    <p class="signup-later muted" data-k1-url="<?= url('/registrace/krok1') ?>">Nejste ve výboru? <a href="<?= url('/registrace/pro-vybor') . ($step === 1 ? '?z=k1' : '') ?>">Pošlete mu odkaz na ukázku</a><?php if (empty($_SESSION['stop_told'])): ?> · <a href="#proc"<?= $step === 1 ? ' data-k1="ted-ne"' : '' ?>>Teď ne</a><?php endif ?></p>
    <?php if ($lf || ($step === 2 && ($s['ico'] ?? '') === '')): /* „Raději ho připravte za mě“ bez IČO: kontakt do Obchodu */ ?>
    <section class="card signup-help-box signup-panel<?= $lf ? ' is-open' : '' ?>" id="ozveme-se" aria-label="Připravíme web s Vámi">
      <h3>Připravíme web s Vámi</h3>
      <form method="post" action="<?= url('/registrace/kontakt') ?>" class="form">
        <?= csrf_field() ?>
        <p class="muted">Projdeme s Vámi, co web domu umí, a založíme ho spolu. Stačí e-mail nebo telefon.</p>
        <div class="form-row">
          <label>Jméno (nepovinné) <input type="text" name="lead_name" value="<?= e($lf['name'] ?? '') ?>" maxlength="80" autocomplete="name"></label>
          <label>E-mail nebo telefon <input type="text" name="lead_contact" value="<?= e($lf['contact'] ?? '') ?>" maxlength="120" required autocomplete="email"></label>
        </div>
        <label>Dům nebo SVJ (nepovinné) <input type="text" name="lead_house" value="<?= e($lf['house'] ?? '') ?>" maxlength="120" placeholder="např. SVJ Zahradní 12, Brno"></label>
        <label>Na co se chcete zeptat (nepovinné) <textarea name="lead_note" rows="2" maxlength="500"><?= e($lf['note'] ?? '') ?></textarea></label>
        <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
        <p class="hint">Kontakt použijeme jen k tomu, abychom se Vám ozvali (<a href="<?= url('/ochrana-udaju') ?>" target="_blank" rel="noopener">ochrana osobních údajů</a>).</p>
        <div class="actions"><button class="btn" type="submit">Ozvěte se mi</button></div>
      </form>
    </section>
    <?php endif ?>
    <?php if (empty($_SESSION['stop_told'])): ?>
    <section class="card signup-help-box signup-stop signup-panel" id="proc" aria-label="Proč teď nepokračujete">
      <h3>Proč teď nepokračujete?</h3>
      <form method="post" action="<?= url('/registrace/proc') ?>" class="form">
        <?= csrf_field() ?>
        <label>Pár slov navíc (nepovinné, anonymně) <input type="text" name="proc_text" maxlength="300"></label>
        <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
        <div class="actions"><?php foreach (SIGNUP_STOP_REASONS as $k => $label): ?><button class="btn btn-ghost btn-small" type="submit" name="proc" value="<?= $k ?>"><?= e($label) ?></button><?php endforeach ?></div>
      </form>
    </section>
    <?php endif ?>
  </div>
</div>
