<?php /* Konzole → Provoz → Nastavení služby. Části v záložkách, každá s vlastním formulářem a tlačítkem Uložit
 * (app/console_settings_lib.php); ceny a edice jsou na samostatné stránce Ceník a edice (app/views/platform/pricing_settings.php). */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Nastavení služby</h1>
  <p class="lead">Údaje provozovatele, platby a faktury, e-maily, AI, napojení a právní texty služby <a href="<?= e(platform_url()) ?>"><?= e(platform_domain()) ?></a>. Ceny, edice a jejich limity jsou v <a href="<?= url('/cenik-edice') ?>">Ceník a edice</a>.</p></header>
  <?= console_set_tabs('nastaveni', $openPart ?? '') ?>
  <?php $todo = launch_checklist(); if ($todo): ?>
  <details class="card launch-list" id="spusteni">
    <summary><strong>Před spuštěním zbývá doplnit (<?= count($todo) ?>)</strong> <small class="muted">– zobrazit seznam</small></summary>
    <ol><?php foreach ($todo as [$what, $why, $anchor]): ?><li><a href="#<?= $anchor ?>"><strong><?= e($what) ?></strong></a> – <?= e($why) ?></li><?php endforeach ?></ol>
    <p class="hint">Kliknutím otevřete příslušnou část nastavení; každá část se ukládá zvlášť svým tlačítkem Uložit. Služba běží i bez těchto údajů, ale zákazníkům by chyběly.</p>
  </details>
  <?php endif ?>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <?= console_set_form_open('sluzba') ?>
    <label>Název služby <input type="text" name="service_name" value="<?= e($v['service_name']) ?>" required></label>
    <label class="check"><input type="checkbox" name="signup_open"<?= $v['signup_open'] === '1' ? ' checked' : '' ?>> <span>Registrace je otevřená <small>Kdokoli si může z úvodní stránky sám založit web společenství. Po vypnutí zakládáte weby jen Vy.</small></span></label>
    <label>Nejvýš nových webů za 24 hodin ze všech adres dohromady (0 = bez stropu) <input type="number" name="signup_daily_cap" value="<?= e($v['signup_daily_cap']) ?>" min="0" max="100000" required></label>
    <p class="hint">Ochrana před hromadným zakládáním webů. Z jedné IP adresy vzniknou nejvýš tři weby denně vždy; tento strop zastaví i útok, který adresy střídá. Po dosažení web další registrace odmítá a pošle Vám e-mail.</p>
    <label class="check"><input type="checkbox" name="demo_auto"<?= $v['demo_auto'] === '1' ? ' checked' : '' ?>> <span>Ukázkový web <small>Na adrese <?= e(tenant_address('demo')) ?> běží smyšlené společenství jen pro čtení a úvodní stránka na něj odkazuje. Pokud neexistuje, založí se sám. Po vypnutí ho můžete smazat v seznamu Weby domů.</small></span></label>
    <label>Ukázkový web obnovit s čerstvými daty každých (dní; 0 = neobnovovat) <input type="number" name="demo_refresh_days" value="<?= e($v['demo_refresh_days']) ?>" min="0" max="365" required></label>
    <p class="hint">Při obnově se ukázka smaže a založí znovu; všechny termíny, ankety, zprávy a lhůty se počítají ode dne obnovy, takže vždy vypadá jako živý web.</p>
    <label>Placená edice běží po splatnosti ještě (dní) <input type="number" name="grace_days" value="<?= e($v['grace_days']) ?>" min="0" max="365" required></label>
    <p class="hint">Potom web přejde na edici Zdarma. Nic se nemaže ani nepozastavuje.</p>
    <label>Nepoužívaný web v edici Zdarma smazat po (dní od posledního přihlášení) <input type="number" name="delete_days" value="<?= e($v['delete_days']) ?>" min="0" max="3650" required></label>
    <p class="hint">Kontaktní osobě přijde upozornění 14 dní a 3 dny před smazáním a potvrzení po něm; bez prokazatelně odeslaného upozornění se nic nemaže a přihlášení lhůtu vynuluje. 0 = nemazat. Všechna upozornění najdete v části Záznamy.</p>
  <?= console_set_form_close('sluzba') ?>
  <?= console_set_form_open('provozovatel') ?>
    <p class="hint">Zobrazuje se v patičce úvodní stránky, u obchodních podmínek a jako dodavatel na fakturách.</p>
    <label>Název nebo jméno <input type="text" name="op_name" value="<?= e($v['op_name']) ?>" placeholder="Weby pro domy s.r.o. / Jan Novák"></label>
    <label>Sídlo <input type="text" name="op_address" value="<?= e($v['op_address']) ?>" placeholder="Ulice 1, 602 00 Brno"></label>
    <div class="form-row">
      <label>IČO <input type="text" name="op_ico" value="<?= e($v['op_ico']) ?>"></label>
      <label>DIČ (u plátce DPH povinné) <input type="text" name="op_dic" value="<?= e($v['op_dic']) ?>"></label>
      <label>Telefon <input type="text" name="op_phone" value="<?= e($v['op_phone']) ?>"></label>
    </div>
    <label>Zápis v rejstříku <input type="text" name="op_register" value="<?= e($v['op_register']) ?>" placeholder="Zapsáno u Krajského soudu v Brně, oddíl C, vložka 12345"></label>
    <p class="hint">Podnikatel bez zápisu v obchodním rejstříku uvede „Fyzická osoba zapsaná v živnostenském rejstříku“ (§ 435 občanského zákoníku). Neplátce DPH nechá DIČ prázdné; u fyzické osoby může obsahovat rodné číslo.</p>
    <label>Kde jsou data uložena (zobrazí se v častých otázkách) <input type="text" name="hosting_note" value="<?= e($v['hosting_note']) ?>" placeholder="Servery v České republice, denní zálohy na druhé místo v EU."></label>
  <?= console_set_form_close('provozovatel') ?>
  <?= console_set_form_open('platby') ?>
    <label>Číslo účtu pro platby <input type="text" name="account" value="<?= e($v['account']) ?>" placeholder="123456789/0800 nebo IBAN"></label>
    <p class="hint">Z čísla účtu se vytváří QR platba. Dokud není vyplněné, vidí správci společenství jen informaci, že platební údaje dostanou e-mailem.</p>
    <label>Název příjemce (nepovinné) <input type="text" name="recipient" value="<?= e($v['recipient']) ?>" maxlength="35"></label>
  <?= console_set_form_close('platby') ?>
  <?= console_set_form_open('faktury') ?>
    <label class="check"><input type="checkbox" name="vat_payer"<?= $v['vat_payer'] === '1' ? ' checked' : '' ?>> <span>Provozovatel je plátce DPH <small>Zaškrtněte jen jako plátce: faktury pak budou daňové doklady s DIČ a k cenám z Ceníku a edic se daň připočte. Neplátce nechá prázdné, ceny jsou konečné.</small></span></label>
    <div class="form-row">
      <label>Sazba DPH (%) <input type="number" name="vat_rate" value="<?= e($v['vat_rate']) ?>" min="0" max="100" required></label>
      <label>Splatnost zálohové faktury (dní) <input type="number" name="invoice_due_days" value="<?= e($v['invoice_due_days']) ?>" min="0" max="90" required></label>
    </div>
    <label>Poznámka na faktuře <input type="text" name="invoice_note" value="<?= e($v['invoice_note']) ?>"></label>
    <p class="hint">Faktura se vystaví sama, jakmile v části Platby a faktury potvrdíte přijetí platby; datem plnění je den přijetí platby. Zálohová faktura před platbou není daňovým dokladem. <?php $vs = vat_split(edition_price('standard'), (int) $v['vat_rate']) ?><?= $v['vat_payer'] === '1' ? 'Při ceně ' . money_czk(edition_price('standard')) . ' zákazník zaplatí ' . money_czk2($vs['total']) . ' (z toho DPH ' . money_czk2($vs['vat']) . ').' : 'Neplátce nechává poznámku „Dodavatel není plátcem DPH.“' ?> Podobu dokladů si nechte potvrdit účetní.</p>
  <?= console_set_form_close('faktury') ?>
  <?= console_set_form_open('kontakt') ?>
    <div class="form-row">
      <label>Kontaktní e-mail (zobrazuje se na webu) <input type="email" name="contact_email" value="<?= e($v['contact_email']) ?>"></label>
      <label>Odesílatel e-mailů služby <input type="email" name="mail_from" value="<?= e($v['mail_from']) ?>"></label>
    </div>
    <label>E-mail o hlášeních (na kontaktní e-mail) <select name="reports_mail"><?php foreach (REPORTS_MAIL as $k => $label): ?><option value="<?= $k ?>"<?= ($v['reports_mail'] ?? 'stale') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    <p class="hint">Hlášení vyřizuje agent čtyřikrát denně a ozve se jen tehdy, když je potřeba Vaše rozhodnutí. Pojistka pošle e-mail, když nějaké hlášení zůstane 24 hodin bez odpovědi.</p>
    <p class="hint">Z adresy odesílatele chodí potvrzení registrace, připomenutí konce zkušební doby a potvrzení plateb. Bez ní se tyto e-maily neposílají. Nově založené weby ji dostanou jako výchozího odesílatele.</p>
    <?php $mq = mailq_status(); ?>
    <p class="hint" id="fronta-emailu"><strong>Odesílání e-mailů (všechny weby):</strong> za poslední hodinu <?= $mq['sent'] ?> z limitu <?= $mq['limits']['hour'] ?> (hromadné zprávy nejvýš <?= $mq['limits']['bulk'] ?> za hodinu).
      <?= $mq['pending'] ? 'Ve frontě čeká <strong>' . $mq['pending'] . '</strong>' . ($mq['bulk'] ? ' (hromadných ' . $mq['bulk'] . ')' : '') . ', nejstarší od ' . e(cz_datetime($mq['oldest'])) . '. Odcházejí postupně při návštěvách webů.' : 'Fronta je prázdná.' ?>
      <?= $mq['failed'] ? ' Za posledních 24 hodin se nepodařilo odeslat ' . $mq['failed'] . ' zpráv.' : '' ?> Limity: <code>'mail' =&gt; ['per_hour' =&gt; 800, 'bulk_per_hour' =&gt; 200]</code> v storage/config.php.</p>
    <p class="hint">Odpovědi lidí na upozornění k hlášením a závadám: <a href="#odpovedi-emailem">Odpovědi e-mailem</a> (níže).</p>
  <?= console_set_form_close('kontakt') ?>
  <?php if (function_exists('inbound_status')) { $s = inbound_status(); ?><div class="set-part" data-group="emaily"><?php require __DIR__ . '/../ext/inbound/console.php'; ?></div><?php } ?>
  <section class="card set-part" data-group="ai" id="ai">
    <h2>AI pomocník a AI asistent</h2>
    <?php $aiLib = function_exists('ai_sdk_ready') && ai_sdk_ready(); $aiKey = function_exists('ai_settings') && ai_settings()['key'] !== ''; ?>
    <ul class="ai-status">
      <li class="<?= $aiLib ? 'is-ok' : 'is-debt' ?>"><?= $aiLib ? '✓' : '✗' ?> Knihovna Anthropic na serveru<?= $aiLib ? '' : ' – chybí: ve složce webu spusťte <code>composer install</code>' ?></li>
      <li class="<?= $aiKey ? 'is-ok' : 'is-debt' ?>"><?= $aiKey ? '✓' : '✗' ?> Klíč API v <code>storage/config.php</code><?= $aiKey ? '' : ' – chybí (postup níže)' ?></li>
    </ul>
    <details<?= $aiLib && $aiKey ? '' : ' open' ?>><summary>Jak AI zapnout</summary>
      <ol>
        <li>Na <a href="https://platform.claude.com" target="_blank" rel="noopener noreferrer">platform.claude.com</a> si založte účet pro vývojáře (Claude Console), v části Billing nabijte kredit a v části API keys vytvořte klíč. <strong>Předplatné aplikace Claude (Pro, Max, Team) k tomu použít nejde</strong> – API je samostatná služba placená podle spotřeby.</li>
        <li>Ve složce webu spusťte <code>composer install</code> (stáhne oficiální knihovnu; na Macu nejdřív <code>brew install composer</code>).</li>
        <li>Do <code>storage/config.php</code> přidejte řádek <code>'ai' =&gt; ['api_key' =&gt; 'sk-ant-…'],</code> – klíč nikam jinam nevkládejte a neposílejte.</li>
        <li>Klikněte níže na <strong>Vyzkoušet spojení</strong>. Pak AI pomocník funguje na všech webech (správce ho může vypnout) a AI asistent na webech v edici Premium.</li>
      </ol></details>
    <p class="hint">Spotřebu platíte Vy z kreditu v Claude Console; společenství platí AI podle spotřeby ze svého kreditu služeb (v ceně edice žádná použití nejsou). Anthropic účtuje <strong>tokeny</strong> (množství textu), web je u každého volání zapisuje.</p>
    <?php $ov = function_exists('ai_cost_overview') ? ai_cost_overview() : [0, 0, 0, 0.0, []]; [$ovUses, $ovIn, $ovOut, $ovCzk, $ovRows] = $ov; $creditUnit = 1.0; $priced = ai_token_price('ai_price_in') + ai_token_price('ai_price_out') > 0; ?>
    <div class="ai-costs" id="ai-naklady">
      <p class="h-small">Náklady na AI tento měsíc</p>
      <?php if (!$ovUses && !$ovIn): ?><p class="muted">Zatím žádné použití AI.</p><?php else: ?>
        <p>Všechny weby: <strong><?= $ovUses ?></strong> použití · <?= number_format($ovIn, 0, ',', "\u{a0}") ?> vstupních a <?= number_format($ovOut, 0, ',', "\u{a0}") ?> výstupních tokenů<?= $priced ? ' · <strong>≈ ' . ai_czk($ovCzk) . '</strong>' . ($ovUses ? ' (průměr ' . str_replace('.', ',', (string) round($ovCzk / $ovUses, 2)) . ' Kč za použití)' : '') : '' ?>.</p>
        <?php if ($priced && $ovUses && $creditUnit > 0): $avg = $ovCzk / $ovUses; ?>
          <p class="<?= $avg > $creditUnit ? 'is-debt' : 'is-ok' ?>"><strong><?= $avg > $creditUnit ? 'Pozor: jedno použití AI Vás stojí víc, než za kolik prodáváte kredity' : 'Kredity pokrývají náklady' ?></strong> – průměr <?= str_replace('.', ',', (string) round($avg, 2)) ?> Kč proti <?= str_replace('.', ',', (string) round($creditUnit, 2)) ?> Kč za použití v kreditech.</p>
        <?php elseif (!$priced): ?><p class="hint">Zadejte ceny tokenů v <a href="<?= url('/cenik-edice#ai-ceny') ?>">Ceník a edice → Ceny AI</a> a uvidíte náklady v korunách.</p><?php endif ?>
        <table class="table"><thead><tr><th>Dům</th><th>Použití</th><th>Tokeny (vstup / výstup)</th><th>Náklad</th></tr></thead><tbody>
          <?php foreach (array_slice($ovRows, 0, 20, true) as [$name, $uses, $in, $out, $czk]): ?><tr><td data-label="Dům"><?= e($name) ?></td><td data-label="Použití"><?= $uses ?></td><td data-label="Tokeny"><?= number_format($in, 0, ',', "\u{a0}") ?> / <?= number_format($out, 0, ',', "\u{a0}") ?></td><td data-label="Náklad"><?= $priced ? '≈ ' . ai_czk($czk) : '–' ?></td></tr><?php endforeach ?>
        </tbody></table>
      <?php endif ?>
    </div>
    <?php $aiTest = $_SESSION['ai_test'] ?? null; unset($_SESSION['ai_test']); ?>
    <div id="ai-test" class="ai-test">
      <?php if ($aiTest): ?><p class="flash <?= $aiTest['ok'] ? 'flash-ok' : 'flash-error' ?>" role="status" data-scroll-into-view><?= e($aiTest['text']) ?></p><?php endif ?>
      <p class="actions"><button class="btn btn-ghost" type="submit" form="ai-test-form"<?= $aiLib && $aiKey ? '' : ' disabled aria-describedby="ai-test-why"' ?>>Vyzkoušet spojení s Claude</button></p>
      <?php if (!$aiLib || !$aiKey): ?><p class="hint" id="ai-test-why">Zkoušku spojení jde spustit, až budou oba body výše splněné (✓): <?= !$aiLib ? 'chybí knihovna' : '' ?><?= !$aiLib && !$aiKey ? ' a ' : '' ?><?= !$aiKey ? 'chybí klíč v storage/config.php' : '' ?>.</p><?php endif ?>
    </div>
  </section>
  <?= console_set_form_open('ai-pojistky') ?>
    <?php if (ai_paused()): ?><p class="flash flash-error">AI je teď vypnutá na všech webech.</p><?php endif ?>
    <label class="check"><input type="checkbox" name="ai_off" value="1"<?= $v['ai_off'] === '1' ? ' checked' : '' ?>> <span>Vypnout AI všude <small>Hned po uložení se AI přestane volat na webech domů i v partnerském portálu. Texty jde psát dál ručně, kredit domů se nemění.</small></span></label>
    <label>Nejvýš za měsíc za AI, kterou platíte Vy, v Kč (0 = bez stropu) <input type="number" name="ai_op_cap" value="<?= e($v['ai_op_cap']) ?>" min="0" max="1000000" required></label>
    <p>Tento měsíc utraceno <strong><?= number_format(ai_op_spent(), 2, ',', "\u{a0}") ?> Kč</strong><?= ai_op_cap() ? ' z ' . ai_op_cap() . ' Kč' . (ai_op_blocked() ? ' – strop je vyčerpaný' : '') : '' ?>.</p>
    <p class="hint">Počítá se měsíční doporučení, které mají domy zdarma, bezplatné čtení (<?= PAP_FREE_PAGES ?> stránek papírů a <?= HLP_FREE_DOCS ?> dokladů hlídače přeplatků na dům, denně nejvýš desetina stropu), pomocník v partnerském portálu a návrhy legislativních novinek. V polovině a při dosažení stropu Vám přijde e-mail na kontaktní adresu. AI, kterou si domy platí z kreditu, strop neomezuje.</p>
  <?= console_set_form_close('ai-pojistky') ?>
  <?= console_set_form_open('ai-model') ?>
    <label>Výchozí model pro domy, které si nevybraly (nevyplněno = podle config.php) <input type="text" name="ai_model" value="<?= e($v['ai_model']) ?>" placeholder="claude-opus-5-5" pattern="[a-z0-9.\-]*"></label>
    <p class="hint">Menší model (například claude-haiku-5-5) je řádově levnější a na krátké texty obvykle stačí; nejsilnější píše nejlépe. Ceny modelů, přirážku a nejnižší cenu za použití nastavíte v <a href="<?= url('/cenik-edice#ai-ceny') ?>">Ceník a edice → Ceny AI</a>.</p>
  <?= console_set_form_close('ai-model') ?>
<form id="ai-test-form" method="post" action="<?= url('/nastaveni/ai-test') ?>" hidden><?= csrf_field() ?></form>
  <?= console_set_form_open('vyhledavace') ?>
    <label>Ověření v Google Search Console <small class="muted">(nepovinné)</small> <input type="text" name="google_verification" value="<?= e($v['google_verification']) ?>" placeholder="kód z meta značky google-site-verification" maxlength="100"></label>
    <label>Ověření v Seznam Webmaster <small class="muted">(nepovinné)</small> <input type="text" name="seznam_verification" value="<?= e($v['seznam_verification']) ?>" placeholder="kód z meta značky seznam-wmt" maxlength="100"></label>
    <label>Ověření v Bing Webmaster <small class="muted">(nepovinné)</small> <input type="text" name="bing_verification" value="<?= e($v['bing_verification']) ?>" placeholder="kód z meta značky msvalidate.01" maxlength="32"></label>
    <label>Veřejné měření dostupnosti <small class="muted">(nepovinné)</small> <input type="url" name="status_monitor_url" value="<?= e($v['status_monitor_url']) ?>" placeholder="https://stats.uptimerobot.com/…" maxlength="200"> <small class="muted">Odkaz se ukáže na stránce Stav služby (/stav).</small></label>
    <p class="hint">V Search Console zvolte ověření „Značka HTML“ a sem vložte jen kód z atributu content. Mapa stránek pro vyhledávače je na <code><?= e(platform_url('/sitemap.xml')) ?></code>.</p>
  <?= console_set_form_close('vyhledavace') ?>
  <?= console_set_form_open('srovnani') ?>
    <label class="check"><input type="checkbox" name="compare_on" value="1"<?= $v['compare_on'] === '1' ? ' checked' : '' ?>> <span>Zveřejnit stránku <a href="<?= e(platform_url('/srovnani')) ?>">/srovnani</a> <small>Údaje o konkurenci jsou v <code>app/ext/compare_lib.php</code> s datem ověření a zdrojem u každé služby. Před zveřejněním je zkontrolujte (srovnávací reklama podle § 2980 občanského zákoníku: jen ověřitelné a srovnatelné údaje). Vypnutá stránka neexistuje.</small></span></label>
  <?= console_set_form_close('srovnani') ?>
  <?= console_set_form_open('aplikace') ?>
    <label>Název balíčku aplikace <input type="text" name="twa_package" value="<?= e($v['twa_package']) ?>" placeholder="cz.webprosvj.app" maxlength="150"></label>
    <label>Otisk podpisového certifikátu SHA-256 (víc otisků na samostatné řádky) <textarea name="twa_sha256" rows="2" placeholder="AB:CD:…"><?= e($v['twa_sha256']) ?></textarea></label>
    <p class="hint">Po vyplnění vrací adresa <code>/.well-known/assetlinks.json</code> na hlavní doméně i na všech webech domů potvrzení, že aplikace z Google Play smí web otevírat bez lišty prohlížeče. Otisk najdete v Google Play Console → Integrita aplikace → Podepisování aplikací. Prázdné = adresa neexistuje.</p>
    <label>Odkaz do Google Play <small class="muted">(nepovinné)</small> <input type="url" name="app_play_url" value="<?= e($v['app_play_url']) ?>" placeholder="<?= e(APP_STORES['app_play_url'][2]) ?>" maxlength="300"></label>
    <p class="hint">Vyplňte, až bude aplikace v obchodě ke stažení. S prvním odkazem se na webu služby ukáže stránka <code>/aplikace</code> a odkaz na ni v patičce; bez odkazů stránka neexistuje.</p>
  <?= console_set_form_close('aplikace') ?>
  <?= console_set_form_open('aplikace-ios') ?>
    <label>Identifikátor aplikace (Team ID, tečka, Bundle ID) <input type="text" name="ios_app_id" value="<?= e($v['ios_app_id']) ?>" placeholder="ABCDE12345.cz.spolecnyweb.app" maxlength="150" autocapitalize="off" autocomplete="off" spellcheck="false"></label>
    <p class="hint">Team ID má 10 znaků a najdete ho na developer.apple.com → Account → Membership details. Bundle ID naší aplikace je <code>cz.spolecnyweb.app</code>. Po vyplnění vrací adresa <code>/.well-known/apple-app-site-association</code> na hlavní doméně i na všech webech domů potvrzení, že aplikace smí otevírat odkazy z e-mailů. Apple si změnu načte do 24 hodin. Prázdné = adresa neexistuje.</p>
    <label>Odkaz do App Storu <small class="muted">(nepovinné)</small> <input type="url" name="app_store_url" value="<?= e($v['app_store_url']) ?>" placeholder="<?= e(APP_STORES['app_store_url'][2]) ?>" maxlength="300"></label>
  <?= console_set_form_close('aplikace-ios') ?>
  <?= console_set_form_open('podminky') ?>
    <p class="hint">Výchozí text je návrh. Před otevřením registrace ho nechte projít právníkem. Formátování: řádek začínající ## je nadpis, **tučně**.</p>
    <label class="check"><input type="checkbox" name="legal_checked"<?= $v['legal_checked'] === '1' ? ' checked' : '' ?>> <span>Obchodní podmínky a smlouvu o zpracování údajů jsme zkontrolovali <small>Texty níže jsou vzor; před spuštěním je nechte projít právníkem a upravte podle své situace.</small></span></label>
    <label>Obchodní podmínky <textarea name="terms" rows="12"><?= e($v['terms']) ?></textarea></label>
    <label>Smlouva o zpracování osobních údajů <textarea name="dpa" rows="12"><?= e($v['dpa']) ?></textarea></label>
    <p class="hint"><a href="<?= url('/nastaveni/smlouva-ai') ?>">Změna smlouvy</a>: oznámení domům a den, od kterého platí.</p>
  <?= console_set_form_close('podminky') ?>
  <section class="card set-part" data-group="funkce" id="isir">
    <h2>Insolvenční rejstřík</h2>
    <p>Hlídání insolvencí vlastníků-firem (podle IČO) přes veřejnou webovou službu insolvenčního rejstříku. Je zdarma. Zapněte ho, až zkouška níže z tohoto serveru projde – ukáže, co rejstřík skutečně vrátil.</p>
    <p>Stav: <strong><?= e(BETA_STAGES[beta_stage('insolvence')]) ?></strong> – mění se v části <a href="#beta">Nové funkce (beta program)</a> níže.</p>
    <?php $it = $_SESSION['isir_test'] ?? null; unset($_SESSION['isir_test']); if ($it): ?>
    <div class="callout">
      <strong><?= $it['ok'] ? 'Spojení funguje' : 'Zkouška se nepovedla' ?></strong> (IČO <?= e($it['ico']) ?>)<?= $it['error'] !== '' ? ': ' . e($it['error']) : '' ?><br>
      Nalezená řízení: <?= count($it['found']) ?><?php foreach ($it['found'] as $f): ?><br>· <?= e($f['sz']) ?> <?= e($f['name']) ?> <?= e($f['state']) ?><?php endforeach ?>
      <?php if ($it['raw'] !== ''): ?><details><summary>Odpověď rejstříku</summary><pre class="report-trace"><?= e($it['raw']) ?></pre></details><?php endif ?>
    </div>
    <?php endif ?>
    <form method="post" action="<?= url('/nastaveni/isir') ?>" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="test">
      <div class="form-row"><label>IČO ke zkoušce <input type="text" name="ico" inputmode="numeric" maxlength="8" required placeholder="např. IČO firmy, která je v insolvenci"></label>
        <label>Řízení <select name="scope"><option value="active">jen probíhající</option><option value="all">i ukončená</option></select></label></div>
      <p class="hint">Pro průkaznou zkoušku zadejte IČO firmy, o které víte, že v rejstříku je (najdete ji na isir.justice.cz) – a pro srovnání i IČO bez řízení.</p>
      <button class="btn btn-ghost" type="submit">Vyzkoušet spojení</button></form>
  </section>
  <?php if (function_exists('sso_console_section')): ?><div class="set-part" data-group="funkce"><?= sso_console_section() ?></div><?php endif ?>
  <section class="card set-part" data-group="funkce" id="beta">
    <h2>Nové funkce (beta program)</h2>
    <p>Novou funkci můžete nejdřív pustit jen edici Premium (slib „přístup k novým funkcím ještě před spuštěním“ v ceníku). Premium domy ji uvidí se štítkem <span class="tag tag-beta">Beta</span>, výzvou k ohlasu a v kartě „Vyzkoušejte“. Až je vyladěná, přepněte ji na <em>spuštěno</em> – pak ji dostanou edice, pro které je určená.</p>
    <form method="post" action="<?= url('/nastaveni/beta') ?>" class="form"><?= csrf_field() ?>
      <table class="table"><thead><tr><th>Funkce</th><th>Stav</th></tr></thead><tbody>
        <?php foreach (BETA_FEATURES as $bk => [$bn]): ?><tr><td data-label="Funkce"><?= e($bn) ?><?= beta_ready($bk) ? '' : '<br><small class="muted">Chybí přístupy ke službě (config.php nebo brána) – domy ji uvidí jen v Připravujeme, i když ji zapnete.</small>' ?></td>
          <td data-label="Stav"><select name="stage[<?= e($bk) ?>]" aria-label="Stav: <?= e($bn) ?>"><?php foreach (BETA_STAGES as $sk => $sl): ?><option value="<?= $sk ?>"<?= beta_stage($bk) === $sk ? ' selected' : '' ?>><?= e($sl) ?></option><?php endforeach ?></select></td></tr><?php endforeach ?>
      </tbody></table>
      <div class="actions"><button class="btn" type="submit">Uložit nové funkce</button></div></form>
  </section>
  <section class="card set-part" data-group="zaloha" id="prenos">
    <h2>Přenos nastavení na jiný web služby</h2>
    <p>Např. ze skutečného webu na zkušební: stáhněte nastavení zde a na druhém webu ho načtěte. Přenesou se údaje z Nastavení služby i z Ceníku a edic (provozovatel, účet, ceny, limity, texty a podmínky) – žádná společenství, uživatelé ani platby. Klíč pro AI ani přístup pro AI k hlášením se nepřenášejí.</p>
    <div class="actions"><a class="btn" href="<?= url('/nastaveni/export') ?>">Stáhnout nastavení</a></div>
    <form method="post" action="<?= url('/nastaveni/import') ?>" enctype="multipart/form-data" class="form" data-confirm="Přepsat nastavení služby hodnotami ze souboru?">
      <?= csrf_field() ?>
      <label>Načíst nastavení ze souboru (.json) <input type="file" name="file" accept=".json,application/json" required></label>
      <div class="actions"><button class="btn btn-ghost" type="submit">Načíst a přepsat nastavení</button></div>
    </form>
  </section>
</div>
