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
    <?php $aresUrl = url('/registrace/ares'); require __DIR__ . '/_ares.php'; ?>
    <label>Název společenství <input type="text" name="name" id="signup-name" data-ares-field="site_name" value="<?= e($s['name']) ?>" required minlength="3" maxlength="120" placeholder="SVJ Zahradní 12" autofocus></label>
    <label>Adresa webu <span class="slug-row"><?php if (platform_main_paths()): ?><span><?= e(platform_main_domain()) ?>/</span><?php endif ?><input type="text" name="slug" data-slug-fixed="<?= e(platform_main_domain()) ?>" aria-describedby="slug-fixed-note" id="signup-slug" value="<?= e($s['slug']) ?>" pattern="[a-z0-9][a-z0-9\-]{1,38}" maxlength="39" required placeholder="zahradni"
      data-slug-from="#signup-name" data-slug-check="<?= url('/registrace/adresa') ?>" data-slug-status="#slug-status" autocomplete="off"><?php if (!platform_main_paths()): ?><span>.<?= e(platform_main_domain()) ?></span><?php endif ?></span></label>
    <p class="hint" id="slug-status" role="status">Doplňte jen název – část <?= e(platform_main_paths() ? platform_main_domain() . '/' : '.' . platform_main_domain()) ?> je pevná. Malá písmena bez diakritiky, číslice a pomlčka; adresu později nejde změnit.</p>
    <div class="form-row">
      <label>Adresa domu (nepovinné) <input type="text" name="address" data-ares-field="address" value="<?= e($s['address']) ?>" maxlength="200" placeholder="Zahradní 12, Brno"></label>
      <label>IČO (nepovinné) <input type="text" name="ico" data-ares-field="ico" value="<?= e($s['ico'] ?? '') ?>" inputmode="numeric" pattern="\d{8}" maxlength="8" placeholder="12345678"></label>
    </div>
    <input type="hidden" name="full" data-ares-field="name" value="<?= e($s['full'] ?? '') ?>">
    <div class="actions"><button class="btn btn-big" type="submit">Pokračovat na účet správce</button></div>
  </form>
  <?php else: $trial = 0; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <p>Poslední krok: účet správce webu <strong><?= e(tenant_address($s['slug'])) ?></strong>. Další správce i obyvatele pak přidáte v administraci, vzhled webu změníte v Nastavení → Vzhled webu.</p>
    <?php if (!empty($officers)): ?>
      <div class="ares-officers"><p class="h-small">Jste ve výboru? Podle veřejného rejstříku:</p>
        <?php foreach ($officers as $o): ?><button type="button" class="asst-chip" data-fill-target="#signup-person" data-fill-value="<?= e($o['name']) ?>"><?= e($o['name']) ?> <small>· <?= e($o['function'] ?: $o['body']) ?></small></button><?php endforeach ?>
        <p class="hint">Klepnutím doplníte své jméno a na webu dostanete i funkci. Ostatní členy výboru pozvete po založení v Uživatelé → Výbor z rejstříku.</p></div>
    <?php endif ?>
    <label>Jméno a příjmení <input type="text" name="person" id="signup-person" value="<?= e($s['person']) ?>" required minlength="3" maxlength="120" autocomplete="name" autofocus></label>
    <label>E-mail <input type="email" name="email" value="<?= e($s['email']) ?>" required autocomplete="username"></label>
    <label>Heslo (alespoň 10 znaků) <input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
    <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
    <?php if (!empty($_SESSION['spartner']['name'])): ?><label class="check"><input type="checkbox" name="partner_ok" value="1"> <span>Souhlasíme, aby web domu spravovala firma <strong><?= e($_SESSION['spartner']['name']) ?></strong> <small>Její pracovníci budou mít přístup do administrace webu (včetně údajů o vlastnících) a budou se starat o hlášení, oznámení a termíny. Přístup jí výbor může kdykoli odebrat v administraci (Správce domu).</small></span></label><?php endif ?>
    <label class="check"><input type="checkbox" name="agree" required> <span>Souhlasím s <a href="<?= url('/podminky') ?>" target="_blank" rel="noopener">obchodními podmínkami</a> a se <a href="<?= url('/zpracovani-udaju') ?>" target="_blank" rel="noopener">smlouvou o zpracování osobních údajů</a> a beru na vědomí <a href="<?= url('/ochrana-udaju') ?>" target="_blank" rel="noopener">zásady ochrany osobních údajů</a> <small>Web běží v edici Zdarma bez časového omezení a nic neplatíte. Placenou edici si můžete objednat později v administraci.</small></span></label>
    <p class="signup-address">Web vznikne na adrese <strong><?= e(tenant_address($s['slug'])) ?></strong>. Adresu později nejde změnit – <a href="<?= url('/registrace') ?>">upravit ji můžete teď</a>.</p>
    <div class="actions"><button class="btn btn-big" type="submit"><?= $edition !== '' ? 'Založit web a zkoušet ' . e(EDITIONS[$edition]) : 'Založit web zdarma' ?></button><a class="btn btn-ghost" href="<?= url('/registrace') ?>">Zpět</a></div>
  </form>
  <?php endif ?>
  <?php $lf = $_SESSION['lead_form'] ?? []; $demoT = demo_tenant(); ?>
  <div class="signup-help">
    <?php if ($demoT): ?><p class="signup-help-demo">Chcete si to nejdřív vyzkoušet? <a href="<?= e(tenant_url($demoT, '/vstup')) ?>">Prohlédněte si ukázkový dům jako výbor</a> – bez účtu, nic se neukládá.</p><?php endif ?>
    <details class="card signup-help-box" id="ozveme-se"<?= $lf ? ' open' : '' ?>>
      <summary><strong>Nechcete to zakládat sami? Ozveme se Vám.</strong></summary>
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
    </details>
    <?php if (empty($_SESSION['stop_told'])): ?>
    <details class="signup-help-box signup-stop">
      <summary>Nechcete teď pokračovat? Řekněte nám proč</summary>
      <form method="post" action="<?= url('/registrace/proc') ?>" class="form">
        <?= csrf_field() ?>
        <label>Pár slov navíc (nepovinné, anonymně) <input type="text" name="proc_text" maxlength="300"></label>
        <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
        <div class="actions"><?php foreach (SIGNUP_STOP_REASONS as $k => $label): ?><button class="btn btn-ghost btn-small" type="submit" name="proc" value="<?= $k ?>"><?= e($label) ?></button><?php endforeach ?></div>
      </form>
    </details>
    <?php endif ?>
  </div>
</div>
