<div class="wrap page narrow">
  <header class="page-head"><h1>Nastavení webu</h1><p class="lead"><a href="<?= url('/admin/data-domu') ?>">Export všech dat domu a smlouva o zpracování osobních údajů</a> · <a href="<?= url('/admin/plakat') ?>">Plakát do vchodu</a></p></header>
  <?php
  // Rozcestník: části nastavení v pořadí, v jakém jsou na stránce (kotva => [název, co v ní je]). Názvy odpovídají nadpisům částí.
  $settingsIndex = (plan_managed() ? ['uloziste' => ['Úložiště dokumentů', 'Kolik místa zabírají dokumenty a přílohy a jak ho uvolnit.']] : []) + [
      'nazev' => ['Název společenství', 'Jak se dům jmenuje na webu, v e-mailech a v patičce.'],
      'vzhled' => ['Vzhled webu', 'Šablona, barvy, styl, logo a jazyk webu.'],
      'menu' => ['Menu – co se na webu zobrazuje', 'Které části webu obyvatelé a výbor uvidí.'],
      'jednotky' => ['Značení jednotek', 'Číslo před označením jednotky a vchody domu.'],
      'udaje' => ['Údaje o domě a texty webu', 'Adresa webu a domu, IČ, číslo účtu, úvodní texty, havarijní servis a e-mail správce webu.'],
      'emaily' => ['Rozesílání e-mailů', 'Odesílatel, adresa pro odpovědi a evidence otevření zpráv.'],
      'pozvanky' => ['Pozvánky členů domácnosti', 'Kdo smí zvát další členy domácnosti, kolik účtů na jednotku a platnost pozvánky.'],
      'shromazdeni' => ['Shromáždění', 'Usnášeníschopnost a negativní hlasování v sále.'],
  ] + (ai_configured() ? ['ai' => ['Umělá inteligence', 'Zapnutí AI, co smí používat obyvatelé, model a měsíční limit.']] : []) + [
      'gdpr' => ['Ochrana osobních údajů', 'Text stránky Ochrana osobních údajů.'],
  ] + (array) ($GLOBALS['EXT_SETTINGS_INDEX'] ?? []);   // části modulů (app/ext/*_lib.php)
  ?>
  <nav class="card settings-index" aria-labelledby="settings-index-h">
    <h2 id="settings-index-h">Co chcete nastavit</h2>
    <label class="settings-find" data-settings-find hidden>Najít v nastavení <input type="search" autocomplete="off" placeholder="např. logo, účet, pozvánky"></label>
    <ul>
      <?php foreach ($settingsIndex as $sid => [$sTitle, $sDesc]): ?><li><a href="#<?= e($sid) ?>"><?= e($sTitle) ?></a> <span><?= e($sDesc) ?></span></li>
      <?php endforeach ?>
    </ul>
    <p class="hint" data-settings-none hidden>Nic takového v nastavení není. Zkuste jiné slovo, nebo hledané pole smažte.</p>
    <p class="hint">Tlačítko Uložit nastavení najdete na konci každé části. Uloží změny ve všech částech od názvu společenství po ochranu osobních údajů a stránka se vrátí tam, kde jste byli.</p>
  </nav>
  <?php if (plan_managed()): $stUsed = plan_used('storage'); $stLimit = plan_limit('storage'); $stPct = $stLimit ? min(100, (int) round(100 * $stUsed / $stLimit)) : 0;
    $stFiles = (int) val('SELECT COUNT(*) FROM documents WHERE filename IS NOT NULL') + (int) val('SELECT COUNT(*) FROM ticket_files'); $hasBilling = ($GLOBALS['BILLING']['mode'] ?? 'free') !== 'free'; ?>
  <section class="card storage-card<?= $stLimit && $stPct >= 100 ? ' is-full' : ($stLimit && $stPct >= 80 ? ' is-near' : '') ?>" id="uloziste">
    <h2>Úložiště dokumentů</h2>
    <p>Využito <strong><?= number_format($stUsed, 0, ',', "\u{a0}") ?> MB<?= $stLimit ? ' z ' . number_format($stLimit, 0, ',', "\u{a0}") . ' MB' : '' ?></strong><?= $stLimit ? ' (' . $stPct . ' %)' : ' – bez omezení' ?> · <?= $stFiles ?> <?= $stFiles === 1 ? 'soubor' : ($stFiles >= 2 && $stFiles <= 4 ? 'soubory' : 'souborů') ?> (dokumenty a přílohy závad).</p>
    <?php if ($stLimit): ?><progress class="bar bar-wide" value="<?= min($stUsed, $stLimit) ?>" max="<?= $stLimit ?>"></progress><?php endif ?>
    <?php if ($stLimit && $stPct >= 100): ?><p><strong>Úložiště je plné.</strong> Další soubory nepůjdou nahrát, dokud neuvolníte místo nebo úložiště nezvětšíte. Web běží dál a nic se nemaže.</p>
    <?php elseif ($stLimit && $stPct >= 80): ?><p><strong>Místo dochází.</strong> Zbývá <?= max(0, $stLimit - $stUsed) ?> MB.</p><?php endif ?>
    <?php if ($stLimit && $hasBilling): ?><p class="actions"><a class="btn<?= $stPct >= 80 ? '' : ' btn-small btn-ghost' ?>" href="<?= url('/admin/predplatne') ?>#uloziste">Přikoupit úložiště navíc</a>
      <?php if (plan_edition() !== 'premium'): ?><a class="btn btn-small btn-ghost" href="<?= url('/admin/predplatne') ?>#edice">Vyšší edice s větším úložištěm</a><?php endif ?></p><?php endif ?>
    <?php if ($stExternal = (int) val('SELECT COUNT(*) FROM documents WHERE filename IS NULL AND external_url IS NOT NULL')): ?><p class="callout"><strong>Starý web zatím nerušte.</strong> <?= $stExternal ?> dokumentů je pořád jen odkazem na soubory na starém webu (proto se do úložiště nepočítají). Stáhněte je sem na <a href="<?= url('/admin') ?>">přehledu administrace</a> (Převod souborů ze starého webu), nebo nám napište a stáhneme je za Vás.</p><?php endif ?>
    <p class="actions"><a class="btn btn-small btn-ghost" href="<?= url('/admin/uvolnit-misto') ?>">Uvolnit místo</a></p>
    <p class="hint">Místo uvolníte promazáním starých příloh závad, zpráv a rozeslaných e-mailů (tlačítko výše) nebo smazáním nepotřebných souborů v <a href="<?= url('/admin/dokumenty') ?>">Dokumentech</a>. Fotografie u závad se před nahráním samy zmenšují.</p>
  </section>
  <?php endif ?>
  <?php
  // Každá sekce má vlastní tlačítko Uložit (uloží celý formulář); po uložení se stránka vrátí k té sekci
  // (settings_return_path() → #kotva; hlášení o uložení i chybu tam přesune assets/app.js).
  $saved = (string) ($_SESSION['settings_saved'] ?? '');
  unset($_SESSION['settings_saved']);
  $saveBtn = fn(string $id) => '<div class="actions section-save"><button class="btn" type="submit" name="sekce" value="' . $id . '">Uložit nastavení</button>'
      . ($saved === $id ? ' <span class="saved-note">Uloženo</span>' : '') . '</div>';
  ?>
  <form method="post" enctype="multipart/form-data" class="card form">
    <?= csrf_field() ?>
    <fieldset id="nazev">
      <legend>Název společenství</legend>
      <label>Název společenství (v e-mailech a v záhlaví prohlížeče) <input type="text" name="site_name" value="<?= e(site('name')) ?>" required></label>
      <div class="form-row">
        <label>Krátký název na web <input type="text" name="site_title" value="<?= e(site('title')) ?>" required></label>
        <label>Doplněk názvu (nepovinné) <input type="text" name="site_accent" value="<?= e(site('accent')) ?>"></label>
      </div>
      <label>Celý název (patička, plná moc) <input type="text" name="site_full" value="<?= e(site('full')) ?>"></label>
      <label>Řádek nad názvem na úvodní stránce <input type="text" name="site_tagline" value="<?= e(site('tagline')) ?>"></label>
      <?= $saveBtn('nazev') ?>
    </fieldset>
    <fieldset id="vzhled">
      <legend>Vzhled webu</legend>
      <p class="h-small">Šablona</p>
      <?php if (plan_managed() && !plan_has('sablony')): ?><p class="callout">V edici <?= e(EDITIONS[plan_edition()]) ?> má web jeden pevný vzhled: šablonu Klasická a barvy Les, bez vlastního loga. Další šablony, barvy a logo jsou součástí edice Standard – <a href="<?= url('/admin/predplatne') ?>#funkce"><?= plan_state('sablony') === 'available' ? 'vyzkoušejte je na ' . PLAN_TRIAL_DAYS . ' dní zdarma' : 'zkouška už skončila, přejděte na Standard' ?></a>.</p><?php endif ?>
      <?php $plusOk = !plan_managed() || plan_has('vzhledy-plus'); if (!$plusOk && plan_has('sablony')): ?><p class="callout">Šablony a barvy se štítkem Premium patří do edice Premium – <a href="<?= url('/admin/predplatne') ?>#funkce"><?= plan_state('vzhledy-plus') === 'available' ? 'vyzkoušejte je na ' . PLAN_TRIAL_DAYS . ' dní zdarma' : 'přejděte na Premium' ?></a>. Bez zkoušky nebo Premium je vybrat nejde – nic se samo nezapne ani nezaplatí.</p><?php endif ?>
      <?php if ($plusOk === false && (in_array(site('style'), PREMIUM_STYLES, true) || in_array(site('look'), PREMIUM_LOOKS, true))): ?><p class="hint">Web teď používá šablonu <?= e(explode(' – ', STYLES[site_style_used()])[0]) ?> a barvy <?= e(explode(' – ', LOOKS[site_look_used()])[0]) ?>.</p><?php endif ?>
      <div class="look-cards" role="radiogroup" aria-label="Šablona webu">
        <?php foreach (STYLES as $style => $label): $look = isset(LOOKS[site('look')]) ? site('look') : 'les'; $miniName = site('title'); ?>
          <label class="look-card"><input type="radio" name="site_style" value="<?= $style ?>"<?= site_style_used() === $style ? ' checked' : '' ?><?= !$plusOk && in_array($style, PREMIUM_STYLES, true) ? ' disabled' : '' ?>><?php require __DIR__ . '/../platform/_mini.php'; ?><span><?= e($label) ?><?= !$plusOk && in_array($style, PREMIUM_STYLES, true) ? ' <span class="plan-tag">Premium</span>' : '' ?></span></label>
        <?php endforeach ?>
      </div>
      <p class="h-small">Barvy</p>
      <div class="look-picker" role="radiogroup" aria-label="Barvy webu">
        <?php foreach (LOOKS as $k => $label): ?>
          <label class="look look-<?= $k ?>"><input type="radio" name="site_look" value="<?= $k ?>"<?= site_look_used() === $k ? ' checked' : '' ?><?= !$plusOk && in_array($k, PREMIUM_LOOKS, true) ? ' disabled' : '' ?>><span class="look-swatch" aria-hidden="true"><i></i><i></i><i></i></span><span><?= e($label) ?></span><?= plan_managed() && !plan_has('sablony') && $k !== 'les' ? '<span class="plan-tag look-tag">' . (in_array($k, PREMIUM_LOOKS, true) ? 'Premium' : 'Standard') . '</span>' : (!$plusOk && in_array($k, PREMIUM_LOOKS, true) ? '<span class="plan-tag look-tag">Premium</span>' : '') ?></label>
        <?php endforeach ?>
      </div>
      <p class="h-small">Styl</p>
      <label class="check"><input type="checkbox" name="site_glass" value="1"<?= setting('site_glass') === '1' ? ' checked' : '' ?>> Glassy – průsvitné karty nad jemně barevným pozadím</label>
      <label class="check"><input type="checkbox" name="site_festive" value="1"<?= setting('site_festive') === '1' ? ' checked' : '' ?>> Vánoční vzhled – řetěz světýlek pod hlavičkou a jemný sníh, jen od 1. 12. do 6. 1.</label>
      <p class="hint">Mimo toto období se nic neukazuje. Každý návštěvník si ozdoby může vypnout v patičce webu (Vánoce / Bez ozdob); kdo má v zařízení omezené animace, sníh nepadá.</p>
      <p class="hint">Výchozí styl pro všechny. Každý si ho může u sebe přepnout v patičce webu (Klasický / Glassy). Kdo má v zařízení zapnuté omezení průhlednosti, nebo jeho prohlížeč průsvitnost neumí, uvidí klasický styl.</p>
      <?php if (plan_managed() && !plan_has('sablony')): ?><p class="hint">Vlastní logo je součástí edice Standard.</p><?php else: ?>
      <label>Logo (PNG nebo JPG do 1 MB, nepovinné) <input type="file" name="logo" accept=".png,.jpg,.jpeg"></label>
      <?php if (setting('logo') !== ''): ?><p class="logo-current"><img src="<?= url('/logo') ?>?v=<?= e(substr(setting('logo'), 0, 8)) ?>" alt="Současné logo"> <label class="check"><input type="checkbox" name="logo_remove"> Odebrat logo</label></p><?php endif ?>
      <p class="hint">Logo nahradí znak domečků vlevo nahoře. Nejlépe vypadá čtvercový nebo široký obrázek s průhledným pozadím.</p><?php endif ?>
      <label>Jazyk webu <select name="site_lang"><?php foreach (LANGS as $k => $label): ?><option value="<?= $k ?>"<?= site('lang') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <p class="hint">Výchozí jazyk pro návštěvníky. Každý si může jazyk přepnout sám v patičce webu. Administrace zůstává česky.</p>
      <?= $saveBtn('vzhled') ?>
    </fieldset>
    <fieldset id="menu">
      <legend>Menu – co se na webu zobrazuje</legend>
      <?php foreach (FEATURES as $k => $f): $noAi = $k === 'asistent' && !ai_available();   // asistent bez AI nefunguje: volba se nenabízí (a uložená hodnota se nemění) ?>
        <label class="check"><input type="checkbox" name="features[]" value="<?= $k ?>"<?= feature_on($k) ? ' checked' : '' ?><?= $noAi ? ' disabled' : '' ?>> <?= $noAi ? '<span>' . e($f[0]) . ' <small>Nejde zapnout: ' . e(ai_off_reason()) . '</small></span>' : e($f[0]) ?></label>
        <?php if ($noAi && feature_on($k)): ?><input type="hidden" name="features[]" value="<?= $k ?>"><?php endif ?>
      <?php endforeach ?>
      <?php foreach ((array) ($GLOBALS['EXT_MENU'] ?? []) as $k => $f): ?><label class="check"><input type="checkbox" name="ext_menu[]" value="<?= e($k) ?>"<?= ($f[1])() ? ' checked' : '' ?>> <?= e($f[0]) ?></label><?php endforeach ?>
      <p class="hint">Odškrtnutá část zmizí z menu obyvatelům i z administrace a nepůjde otevřít ani přímou adresou. Její data zůstanou uložená a po opětovném zaškrtnutí se vrátí.</p>
      <?= $saveBtn('menu') ?>
    </fieldset>
    <fieldset id="jednotky">
      <legend>Značení jednotek</legend>
      <div class="form-row">
        <label>Číslo před označením jednotky <input type="text" name="site_unit_prefix" value="<?= e(site('unit_prefix')) ?>" maxlength="10"></label>
        <label>Vchody (oddělené čárkou) <input type="text" name="site_entrances" value="<?= e(site('entrances')) ?>"></label>
      </div>
      <p class="hint">Jednotka se zobrazuje jako číslo + vchod / číslo jednotky, například <?= e(unit_prefix()) ?>A/5.</p>
      <?= $saveBtn('jednotky') ?>
    </fieldset>
    <fieldset id="udaje">
      <legend>Údaje o domě a texty webu</legend>
      <label>Adresa webu <input type="url" name="site_url" value="<?= e(setting('site_url')) ?>" placeholder="https://www.vase-domena.cz"></label>
      <p class="hint">Používá se pro odkazy v e-mailech a pozvánkách. Po přestěhování webu na jinou adresu ji zde změňte.</p>
      <label>Úvodní text na hlavní stránce <textarea name="intro" rows="4"><?= e(setting('intro')) ?></textarea></label>
      <?php $aiTarget = 'textarea[name=intro]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/_ai.php'; ?>
      <label>Adresa domu <input type="text" name="address" value="<?= e(setting('address')) ?>"></label>
      <div class="form-row">
        <label>IČ <input type="text" name="ico" value="<?= e(setting('ico')) ?>"></label>
        <label>Číslo účtu <input type="text" name="account" value="<?= e(setting('account')) ?>"></label>
      </div>
      <label>Pravidla havarijního servisu (stránka Kontakty) <textarea name="emergency_note" rows="5"><?= e(setting('emergency_note')) ?></textarea></label>
      <?php $aiTarget = 'textarea[name=emergency_note]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/_ai.php'; ?>
      <label>Úvodní text diskuze <textarea name="forum_note" rows="3"><?= e(setting('forum_note')) ?></textarea></label>
      <?php $aiTarget = 'textarea[name=forum_note]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/_ai.php'; ?>
      <label>E-mail správce webu (zobrazí se v patičce, nepovinné) <input type="email" name="webmaster_email" value="<?= e(setting('webmaster_email')) ?>"></label>
      <?php if (plan_managed() && plan_edition() !== 'free'): ?><label class="check"><input type="checkbox" name="powered_hide" value="1"<?= setting('powered_hide') === '1' ? ' checked' : '' ?>> Nezobrazovat v patičce odkaz „Web domu běží na službě <?= e(pset('service_name')) ?>“</label><?php endif ?>
      <?= $saveBtn('udaje') ?>
    </fieldset>
    <fieldset id="emaily">
      <legend>Rozesílání e-mailů</legend>
      <div class="form-row">
        <label>Adresa odesílatele <input type="email" name="mail_from" value="<?= e(setting('mail_from')) ?>" placeholder="vybor@vase-domena.cz"></label>
        <label>Jméno odesílatele <input type="text" name="mail_from_name" value="<?= e(setting('mail_from_name', site('name'))) ?>"></label>
        <label>Odpovědi na e-maily posílat na (nepovinné) <input type="email" name="mail_reply_to" value="<?= e(setting('mail_reply_to')) ?>" placeholder="vybor@…"></label>
        <p class="hint">Když obyvatel na e-mail z webu odpoví, odpověď dostane tato adresa (třeba společná schránka výboru). Nevyplněno = adresa odesílatele.</p>
      </div>
      <p class="hint">Použijte adresu na doméně webu (zřídíte ji u poskytovatele hostingu). Zprávy odeslané „z“ adresy u Seznamu, Centra nebo Gmailu většinou skončí ve spamu. Na tuto adresu také přijdou odpovědi.</p>
      <label class="check"><input type="checkbox" name="mail_tracking"<?= setting_on('mail_tracking') ? ' checked' : '' ?>> <span>Evidovat, kdo zprávu otevřel a kdo klikl na odkaz <small>Příjemci jsou o tom informováni v patičce každé zprávy.</small></span></label>
      <?= $saveBtn('emaily') ?>
    </fieldset>
    <fieldset id="pozvanky">
      <legend>Pozvánky členů domácnosti</legend>
      <label class="check"><input type="checkbox" name="invite_enabled"<?= setting_on('invite_enabled') ? ' checked' : '' ?>> Vlastníci mohou sami pozvat manžela, manželku nebo spoluvlastníka</label>
      <label class="check"><input type="checkbox" name="invite_by_tenants"<?= setting_on('invite_by_tenants', false) ? ' checked' : '' ?>> <span>Zvát mohou i nájemníci <small>Člověk pozvaný nájemníkem je vždy veden jako nájemník.</small></span></label>
      <div class="form-row">
        <label>Pozvaný vlastníkem je veden jako
          <select name="invite_kind"><?php foreach (KINDS as $k => $label): ?><option value="<?= $k ?>"<?= setting('invite_kind', 'owner') === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select>
        </label>
        <label>Nejvíc účtů na jednotku <input type="number" name="invite_max" min="1" max="20" value="<?= setting_int('invite_max', 6, 1, 20) ?>"></label>
        <label>Platnost pozvánky (dní) <input type="number" name="invite_days" min="1" max="90" value="<?= setting_int('invite_days', 14, 1, 90) ?>"></label>
      </div>
      <p class="hint">Vlastníci dostávají e-maily určené vlastníkům a mohou potvrzovat účast na shromáždění. U jednotlivého účtu to změníte v sekci Uživatelé.</p>
      <?= $saveBtn('pozvanky') ?>
    </fieldset>
    <fieldset id="shromazdeni">
      <legend>Shromáždění</legend>
      <label>Usnášeníschopnost: je potřeba více než (% všech hlasů) <input type="number" name="quorum_percent" min="50" max="99" value="<?= setting_int('quorum_percent', 50, 50, 99) ?>"></label>
      <p class="hint">Zákon: přítomni vlastníci s většinou všech hlasů (více než 50 %, § 1206 odst. 2 OZ). Stanovy mohou hranici zvýšit, snížit ne.</p>
      <p class="h-small">Hlasování v sále</p>
      <label class="check"><input type="checkbox" name="meeting_negative" value="1"<?= setting('meeting_negative') === '1' ? ' checked' : '' ?>> Negativní hlasování: kdo se v sále nepřihlásí jako proti nebo zdržel se, hlasuje pro</label>
      <label>Článek stanov, který negativní hlasování připouští <input type="text" name="meeting_negative_ref" value="<?= e(setting('meeting_negative_ref')) ?>" maxlength="200" placeholder="např. čl. VII odst. 5 stanov"></label>
      <p class="hint">Bez výslovné úpravy ve stanovách nelze z mlčení dovozovat hlas pro (NS 26 Cdo 3777/2019, 26 Cdo 3787/2022) – pak se hlasuje aktivně: u každé přítomné jednotky se zapíše pro, proti, nebo zdržel se; kdo nehlasoval, počítá se jako zdržel se. Online se vždy hlasuje aktivně.</p>
      <?= $saveBtn('shromazdeni') ?>
    </fieldset>
    <?php if (ai_configured()): $aiLim = ai_settings()['limit']; $aiUsedN = ai_used(); $aiCred = ai_credits(); ?>
    <fieldset id="ai">
      <legend>Umělá inteligence</legend>
      <p class="hint">AI pomáhá výboru psát texty, odpovídá obyvatelům podle dokumentů domu, překládá aktuality a čte nahrané dokumenty. Text potřebný pro danou funkci se odesílá ke zpracování společnosti Anthropic; nepoužívá se k trénování AI. <a href="<?= url('/ochrana-udaju') ?>">Ochrana osobních údajů</a></p>
      <label class="check"><input type="checkbox" name="ai_enabled"<?= setting_on('ai_enabled', true) ? ' checked' : '' ?>> <span><strong>Používat AI na tomto webu</strong> <small>Po vypnutí se žádná AI funkce nezobrazí ani nespustí a nic se nikam neodesílá.</small></span></label>
      <div class="ai-subs">
        <label class="check"><input type="checkbox" name="ai_residents"<?= setting_on('ai_residents', true) ? ' checked' : '' ?>> <span>Pomocník i pro obyvatele <small>U hlášení závad, diskuse a zpráv výboru si obyvatel nechá text uhladit nebo zkrátit (nejvýše <?= AI_RESIDENT_DAILY ?>× denně).</small></span></label>
        <label class="check"><input type="checkbox" name="ai_house_context"<?= setting_on('ai_house_context', true) ? ' checked' : '' ?>> <span>Pomocník zná údaje o domě <small>Název, adresu, funkce ve výboru a pravidla hlasování ze stanov – texty pak sedí na Váš dům. <a href="<?= url('/admin/ai-pravidla') ?>">Pravidla pro AI</a></small></span></label>
        <label class="check"><input type="checkbox" name="ai_assistant_data"<?= setting_on('ai_assistant_data', true) ? ' checked' : '' ?>> <span>Asistent odpovídá i z údajů tazatele <small>Na otázku „kolik jsem spotřeboval“ nebo „jak je na tom moje hlášení“ použije jen údaje jeho jednotky – nikdy údaje sousedů.</small></span></label>
        <?php if (plan_has('jazyky')): ?><label class="check"><input type="checkbox" name="ai_translate"<?= setting_on('ai_translate', true) ? ' checked' : '' ?>> <span>Překládat aktuality a termíny do jazykových verzí <small>Jednou při uložení; překlad jde opravit. <a href="<?= url('/admin/preklady') ?>">Překlady</a></small></span></label><?php endif ?>
        <label class="check"><input type="checkbox" name="ai_docread"<?= setting_on('ai_docread', true) ? ' checked' : '' ?>> <span>Číst nahrané dokumenty <small>Na klepnutí navrhne název, kategorii, termín revize nebo údaje faktury; nic nepřepíše samo.</small></span></label>
      </div>
      <?php if (platform_enabled()): ?>
      <label>Kolik smí obyvatelé měsíčně použít z kreditu na AI (Kč) <input type="number" name="ai_resident_cap" min="0" max="100000" value="<?= ai_resident_cap_kc() ?>">
        <small>Asistent pro obyvatele a úprava jejich textů. Tento měsíc <?= e(number_format(ai_resident_spent_h() / 100, 2, ',', "\u{a0}")) ?>&nbsp;Kč. Po vyčerpání (nebo při 0) asistent odpovídá bez AI – úryvky z dokumentů domu, zdarma.</small></label>
      <?php endif ?>
      <?php if (platform_enabled()): $aiCur = ai_settings()['model']; ?>
      <div class="ai-models" id="ai-model">
        <p><strong>Který model AI používat</strong> – liší se kvalitou textu a cenou. Každé použití AI se platí z kreditu služeb podle zvoleného modelu; platíte jen to, co opravdu použijete.</p>
        <div class="table-wrap"><table class="table ai-model-table" data-no-tools>
          <thead><tr><th>Model</th><th>Na co se hodí</th><th>Čeština</th><th>Rychlost</th><th>Běžné použití*</th></tr></thead>
          <tbody><?php foreach (AI_MODELS as $mid => [$mname, , , , $mcmp]): ?>
            <tr><td data-label="Model"><label class="check"><input type="radio" name="ai_model" value="<?= e($mid) ?>"<?= $aiCur === $mid ? ' checked' : '' ?>> <span><strong><?= e($mname) ?></strong></span></label></td>
              <td data-label="Na co se hodí"><?= e($mcmp['use']) ?></td><td data-label="Čeština"><?= e($mcmp['czech']) ?></td><td data-label="Rychlost"><?= e($mcmp['speed']) ?></td>
              <td data-label="Běžné použití">asi <?= e(str_replace('.', ',', (string) round(ai_model_use_czk($mid), 2))) ?> Kč</td></tr>
          <?php endforeach ?></tbody>
        </table></div>
        <p class="hint">* Orientačně za jedno běžné použití (krátké oznámení nebo úprava textu) z kreditu služeb, bez DPH. Dlouhý zápis ze shromáždění stojí zhruba 5–10× víc.  Nevíte-li, zvolte Vyvážený – model můžete kdykoli změnit.</p>
      </div>
      <?php endif ?>
      <p class="ai-usage">Tento měsíc: <strong><?= $aiUsedN ?><?= $aiLim ? ' z ' . $aiLim : '' ?></strong> použití<?= $aiCred ? ' · kredit služeb: <strong>' . $aiCred . '&nbsp;Kč</strong>' : '' ?><?= platform_enabled() ? ' · <a href="' . url('/admin/predplatne#ai-kredity') . '">Dobít kredit služeb</a>' : '' ?> · <a href="<?= url('/admin/ai-spotreba') ?>">Spotřeba AI</a></p>
      <?= $saveBtn('ai') ?>
    </fieldset>
    <?php endif ?>
    <fieldset id="gdpr">
      <legend>Ochrana osobních údajů</legend>
      <label>Text stránky „Ochrana osobních údajů“ <textarea name="privacy_text" rows="12"><?= e(privacy_text()) ?></textarea></label>
      <p class="hint">Předvyplněný text je návrh odpovídající tomu, co web skutečně ukládá. Než ho zveřejníte obyvatelům, nechte ho projít výborem; nadpisy začínají dvěma křížky (## ).</p>
      <?= $saveBtn('gdpr') ?>
    </fieldset>
  </form>
  <?php foreach ((array) ($GLOBALS['EXT_SETTINGS'] ?? []) as $extSettings) { require $extSettings; }   // sekce modulů s vlastním formulářem (app/ext/*_lib.php: $GLOBALS['EXT_SETTINGS'][] = šablona) ?>
</div>
