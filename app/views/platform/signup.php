<div class="wrap page narrow">
  <h1>Založení webu</h1>
  <ol class="signup-steps" aria-label="Postup">
    <?php $i = 0; foreach ($steps as $href => $label): $i++; ?>
      <li<?= $i === $step ? ' aria-current="step"' : '' ?> class="<?= $i < $step ? 'is-done' : '' ?>"><?php if ($i < $step): ?><a href="<?= url($href) ?>"><?= $i ?>. <?= e($label) ?></a><?php else: ?><?= $i ?>. <?= e($label) ?><?php endif ?></li>
    <?php endforeach ?>
  </ol>
  <?php if (!empty($_SESSION['spartner']['name'])): ?><div class="flash flash-ok">Web zakládáte přes odkaz správcovské firmy <strong><?= e($_SESSION['spartner']['name']) ?></strong>. V posledním kroku můžete potvrdit, že bude Váš dům na webu spravovat.</div><?php endif ?>
  <?php if ($refNote = referral_note()): ?><div class="flash flash-ok"><?= $refNote ?> Sleva se připíše k webu hned při založení, základní web je i tak zdarma.</div><?php endif ?>
  <div class="flash flash-info signup-edition" role="status"><?php if ($edition !== ''): ?>Zakládáte web s edicí <strong><?= e(EDITIONS[$edition]) ?></strong> – prvních <?= PLAN_TRIAL_DAYS ?> dní na zkoušku zdarma. Potom se web sám vrátí do edice Zdarma, pokud edici neobjednáte; nic se neplatí automaticky. <a href="?edice=free">Založit jen zdarma</a><?php else: ?>Zakládáte web v edici <strong>Zdarma</strong>. <a href="?edice=standard">Vyzkoušet Standard</a> nebo <a href="?edice=premium">Premium</a> na <?= PLAN_TRIAL_DAYS ?> dní zdarma.<?php endif ?></div>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <?php if ($step === 1): ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <h2 class="h-small">Najděte své SVJ</h2>
    <?php $aresUrl = url('/registrace/ares'); $aresMain = true; require __DIR__ . '/_ares.php'; ?>
    <label>Název společenství <input type="text" name="name" id="signup-name" data-ares-field="site_name" value="<?= e($s['name']) ?>" required minlength="3" maxlength="120" placeholder="SVJ Zahradní 12"></label>
    <div class="form-row">
      <label>Adresa domu (nepovinné) <input type="text" name="address" data-ares-field="address" value="<?= e($s['address']) ?>" maxlength="200" placeholder="Zahradní 12, Brno"></label>
      <label>IČO <input type="text" name="ico" data-ares-field="ico" value="<?= e($s['ico'] ?? '') ?>" inputmode="numeric" pattern="\d{8}" maxlength="8" placeholder="12345678"></label>
    </div>
    <p class="hint">S IČO Vám web připravíme celý – výbor z rejstříku, jednotky a podíly z katastru. Bez IČO si web založíte sami.</p>
    <input type="hidden" name="full" data-ares-field="name" value="<?= e($s['full'] ?? '') ?>">
    <div class="actions"><button class="btn btn-big" type="submit">Pokračovat na účet správce</button></div>
  </form>
  <?php else: $canPrep = ($s['ico'] ?? '') !== ''; $isSam = !$canPrep || ($s['mode'] ?? '') === 'sam'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <p>Web <strong><?= e($s['name']) ?></strong><?= ($s['ico'] ?? '') !== '' ? ' (IČO ' . e($s['ico']) . ')' : '' ?>. Kdo ho bude spravovat?</p>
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
    <?php if ($canPrep): ?><h2 class="signup-fork-title">Jak chcete začít?</h2><?php endif ?>
    <div class="signup-fork<?= $canPrep ? '' : ' signup-fork-one' ?>">
    <?php if ($canPrep): ?>
    <div class="signup-path signup-path-main">
      <p class="signup-path-tag">Doporučujeme</p>
      <h3>Připravíme web za Vás</h3>
      <p>Do 1 pracovního dne doplníme výbor, jednotky s vlastníky a podíly z katastru a stanovy. Pak Vám pošleme odkaz, kterým web převezmete. Nic nevyplňujete.</p>
      <label>Adresa Vašeho dosavadního webu (nepovinné) <input type="text" name="old_web" value="<?= e($s['old_web'] ?? '') ?>" maxlength="300" inputmode="url" placeholder="např. www.svj-zahradni.cz" autocomplete="off">
        <small class="muted">Chcete převést dokumenty? Stáhneme je a uložíme jako „jen pro přihlášené“, abyste je zkontrolovali (s převodem do 3 pracovních dnů).</small></label>
      <div class="actions"><button class="btn btn-big" type="submit" name="mode" value="priprava"><?= $edition !== '' ? 'Připravte nám web s edicí ' . e(EDITIONS[$edition]) : 'Připravte nám web' ?></button></div>
    </div>
    <?php endif ?>
    <div class="signup-path">
      <?php if ($canPrep): ?><p class="signup-path-tag signup-path-tag-alt">Hned teď</p><?php endif ?>
      <h3><?= $canPrep ? 'Založím web sám' : 'Založit web' ?></h3>
      <p>Zvolíte heslo a web vznikne za minutu. Jednotky z katastru a dokumenty doplníte v administraci, provede Vás kontrolní seznam.</p>
      <label>Heslo (alespoň 10 znaků) <input type="password" name="password" minlength="10" autocomplete="new-password"<?= $canPrep ? '' : ' required' ?>></label>
      <div class="actions"><button class="btn<?= $canPrep ? '' : ' btn-big' ?>" type="submit" name="mode" value="sam"><?= $edition !== '' ? 'Založit web a zkoušet ' . e(EDITIONS[$edition]) : 'Založit web zdarma' ?></button></div>
    </div>
    </div>
    <p class="signup-back"><a href="<?= url('/registrace') ?>">← Zpět na výběr SVJ</a></p>
  </form>
  <?php endif ?>
  <?php $lf = $_SESSION['lead_form'] ?? []; $demoT = demo_tenant(); ?>
  <div class="signup-help">
    <h2 class="signup-fork-title">Ještě si nejste jistí?</h2>
    <nav class="signup-tiles" aria-label="Další možnosti">
      <?php if ($demoT): ?><a class="signup-tile signup-help-demo" href="<?= e(tenant_url($demoT, '/vstup')) ?>"><strong>Vyzkoušet ukázku</strong><span>Prohlédněte si ukázkový dům jako výbor – bez účtu, nic se neukládá.</span></a><?php endif ?>
      <a class="signup-tile" href="#ozveme-se"><strong>Ozveme se Vám</strong><span>Nechte nám kontakt, projdeme web spolu a založíme ho s Vámi.</span></a>
      <?php if (empty($_SESSION['stop_told'])): ?><a class="signup-tile" href="#proc"><strong>Teď ne</strong><span>Řekněte nám jedním klepnutím proč – pomůže nám to.</span></a><?php endif ?>
    </nav>
    <section class="card signup-help-box signup-panel<?= $lf ? ' is-open' : '' ?>" id="ozveme-se" aria-label="Ozveme se Vám">
      <h3>Ozveme se Vám</h3>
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
