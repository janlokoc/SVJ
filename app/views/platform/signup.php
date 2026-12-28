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
  <?php /* Krok 1: najít dům, uvidět jeho náhled a potvrdit ho. Stejné hledání a náhled jako na úvodní stránce (data-try v assets/app.js);
     z=k1 = počítá se jako krok 1. Text z formuláře dole na úvodu (?dum=…) se rovnou hledá. Ruční vyplnění jen pro SVJ, které v rejstříku není (panel #rucne). */ ?>
  <section class="card form signup-find">
    <h2 class="h-small">Najděte svůj dům</h2>
    <p class="signup-free">Zdarma, bez platební karty, hotovo za pár minut. Nejdřív uvidíte náhled, nic se tím nezakládá.</p>
    <form class="uv-try" method="get" action="<?= url('/registrace') ?>" data-try="<?= url('/registrace/nahled') ?>?z=k1" data-try-search="<?= url('/registrace/ares') ?>?z=k1"<?= ($find ?? '') !== '' ? ' data-try-now' : '' ?>>
      <label for="try-q">Ulice a obec, nebo IČO</label>
      <div class="uv-try-row">
        <input type="search" id="try-q" name="dum" maxlength="120" value="<?= e($find ?? '') ?>" placeholder="např. Zahradní 12, Brno" autocomplete="off" enterkeyhint="search" data-try-q<?= ($find ?? '') === '' && !$manualOpen ? ' data-try-focus' : '' ?>>
        <button class="uv-btn" type="submit" data-try-go>Najít dům</button>
      </div>
      <p class="uv-tiny" data-try-status role="status" aria-live="polite">Název, sídlo a výbor načteme z veřejného rejstříku.</p>
      <ul class="ares-results" data-try-results hidden></ul>
    </form>
    <?php $previewCta = 'Ano, založit web'; require __DIR__ . '/_house_preview.php'; ?>
    <p class="signup-manual-link"><a href="#rucne" data-k1="rucne">Moje SVJ v rejstříku není</a></p>
    <form method="post" class="signup-panel signup-manual<?= $manualOpen ? ' is-open' : '' ?>" id="rucne">
      <?= csrf_field() ?>
      <label>Název společenství <input type="text" name="name" id="signup-name" value="<?= e($s['name']) ?>" required minlength="3" maxlength="120" placeholder="SVJ Zahradní 12"></label>
      <div class="form-row">
        <label>Adresa domu (nepovinné) <input type="text" name="address" value="<?= e($s['address']) ?>" maxlength="200" placeholder="Zahradní 12, Brno"></label>
        <label>IČO (nepovinné) <input type="text" name="ico" value="<?= e($s['ico'] ?? '') ?>" inputmode="numeric" pattern="\d{8}" maxlength="8" placeholder="12345678"></label>
      </div>
      <p class="hint">Bez IČO si web založíte sami; připravit ho za Vás umíme jen s IČO (výbor z rejstříku, jednotky z katastru).</p>
      <div class="actions"><button class="btn btn-big" type="submit">Pokračovat na účet správce</button></div>
    </form>
  </section>
  <?php else: $canPrep = ($s['ico'] ?? '') !== ''; ?>
  <?php /* Krok 2 (12/2026): jedna hlavní akce „Založit web hned“ (rychlejší, doporučená); „Raději ho připravte za mě“ je vedlejší.
     S IČO odešle žádost o přípravu (mode=priprava), bez IČO otevře kontaktní formulář (#ozveme-se) – obojí znamená „uděláme to za Vás“. */ ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <p>Web <strong><?= e($s['name']) ?></strong><?= ($s['ico'] ?? '') !== '' ? ' (IČO ' . e($s['ico']) . ')' : '' ?>. <span data-keep-link><a href="<?= url('/registrace') ?>">Jiný dům</a></span></p>
    <?php if (!empty($officers)): ?>
      <div class="ares-officers"><p class="h-small">Jste ve výboru? Podle veřejného rejstříku:</p>
        <?php foreach ($officers as $o): ?><button type="button" class="asst-chip" data-fill-target="#signup-person" data-fill-value="<?= e($o['name']) ?>"><?= e($o['name']) ?> <small>· <?= e($o['function'] ?: $o['body']) ?></small></button><?php endforeach ?>
        <p class="hint">Klepnutím doplníte své jméno a na webu dostanete i funkci.</p></div>
    <?php endif ?>
    <label>Jméno a příjmení <input type="text" name="person" id="signup-person" value="<?= e($s['person']) ?>" required minlength="3" maxlength="120" autocomplete="name" autofocus></label>
    <label>E-mail <input type="email" name="email" value="<?= e($s['email']) ?>" required autocomplete="username"></label>
    <label>Heslo (alespoň 10 znaků) <input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
    <?php /* Adresa je navržená podle názvu a stačí ji potvrdit; pole se ukáže po „Změnit“, po chybě, nebo když ho prohlížeč odmítne (app.js, invalid). */ ?>
    <p class="signup-slug">Adresa webu: <strong><?= e(tenant_address((string) $s['slug'])) ?></strong> · <a href="#adresa-webu">Změnit</a></p>
    <div class="signup-panel<?= !empty($errors) ? ' is-open' : '' ?>" id="adresa-webu">
    <label>Adresa webu <span class="slug-row"><?php if (platform_main_paths()): ?><span><?= e(platform_main_domain()) ?>/</span><?php endif ?><input type="text" name="slug" data-slug-fixed="<?= e(platform_main_domain()) ?>" id="signup-slug" value="<?= e($s['slug']) ?>" pattern="[a-z0-9][a-z0-9\-]{1,38}" maxlength="39"
      data-slug-check="<?= url('/registrace/adresa') ?>" data-slug-status="#slug-status" autocomplete="off"><?php if (!platform_main_paths()): ?><span>.<?= e(platform_main_domain()) ?></span><?php endif ?></span></label>
    <p class="hint" id="slug-status" role="status">Malá písmena bez diakritiky, číslice a pomlčka; později už změnit nejde.</p>
    </div>
    <p class="hint">Další správce i obyvatele pak přidáte v administraci, vzhled webu změníte v Nastavení → Vzhled webu.</p>
    <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
    <?php if (!empty($_SESSION['spartner']['name'])): ?><label class="check"><input type="checkbox" name="partner_ok" value="1"> <span>Souhlasíme, aby web domu spravovala firma <strong><?= e($_SESSION['spartner']['name']) ?></strong> <small>Její pracovníci budou mít přístup do administrace webu (včetně údajů o vlastnících) a budou se starat o hlášení, oznámení a termíny. Přístup jí výbor může kdykoli odebrat v administraci (Správce domu).</small></span></label><?php endif ?>
    <label class="check"><input type="checkbox" name="agree" required> <span>Souhlasím s <a href="<?= url('/podminky') ?>" target="_blank" rel="noopener">obchodními podmínkami</a> a se <a href="<?= url('/zpracovani-udaju') ?>" target="_blank" rel="noopener">smlouvou o zpracování osobních údajů</a> a beru na vědomí <a href="<?= url('/ochrana-udaju') ?>" target="_blank" rel="noopener">zásady ochrany osobních údajů</a> <small><?= signup_from_app() ? 'Web je zdarma bez časového omezení a nic neplatíte.' : 'Web běží v edici Zdarma bez časového omezení a nic neplatíte. Placenou edici si můžete objednat později v administraci.' ?></small></span></label>
    <div class="signup-go">
      <button class="btn btn-big" type="submit" name="mode" value="sam">Založit web hned</button>
      <p class="hint">Doporučujeme, je to rychlejší: web vznikne za minutu a hned se přihlásíte. Jednotky z katastru a dokumenty doplníte v administraci, provede Vás kontrolní seznam.</p>
    </div>
    <div class="signup-alt">
      <?php if ($canPrep): ?>
        <button class="btn btn-ghost" type="submit" name="mode" value="priprava" formnovalidate>Raději ho připravte za mě</button>
        <p class="hint">Heslo nevyplňujte. Do 1 pracovního dne doplníme výbor, jednotky s vlastníky a podíly z katastru a stanovy a pošleme Vám odkaz, kterým web převezmete. Obsah starého webu si pak převedete sami s AI asistentem<?php if (!signup_from_app()): ?>; za Vás ho převádíme v edicích Standard a Premium<?php endif ?>.</p>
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
