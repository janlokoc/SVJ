<?php $acctOnly = accountant_only($u); /* účetní bez bytu v domě: nic pro obyvatele (app/ext/ucetni_lib.php) */ $isObor = function_exists('obor') && obor() !== ''; /* web spolku: bez jednotek, domácnosti a inzerátů */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Můj účet</h1>
    <p class="lead"><?= e($u['email']) ?> · <?= $isObor ? 'Člen' : (is_accountant($u) ? 'Účetní domu' : KINDS[$u['kind']]) ?><?= $units && !$isObor ? ' · jednotka ' . e(implode(', ', array_map('unit_name', $units))) : '' ?></p>
    <p><?php if (feature_on('zavady') && !$acctOnly): ?><a href="<?= url('/zavady') ?>">Moje závady a požadavky</a> · <?php endif ?><a href="<?= url('/hlaseni') ?>#moje">Moje hlášení chyb webu</a> · <a href="<?= url('/muj-ucet/moje-udaje') ?>">Moje údaje a soukromí</a></p></header>
  <?= function_exists('modf_account_links') ? modf_account_links($u) : '' ?>
  <?php require __DIR__ . '/_errors.php'; ?>
  <div class="two-col">
    <form method="post" action="<?= url('/muj-ucet') ?>" class="card form">
      <h2>Kontaktní údaje</h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <label>Jméno a příjmení <input type="text" name="name" value="<?= e($u['name']) ?>" required></label>
      <label>Telefon <input type="tel" name="phone" value="<?= e($u['phone']) ?>" autocomplete="tel" placeholder="+420 777 123 456"></label>
      <?php if ($acctOnly): ?><?= '<p class="hint">Telefon vidí jen výbor.</p>' ?><?php else: ?><p class="hint"><?= $isObor ? 'Telefon vidí jen vedení.' : 'Telefon vidí jen výbor – kvůli řešení závad a požadavků.' ?></p><?php endif ?>
      <?php if ($acctOnly): foreach (['email_notify', 'push_notify', 'chat_off'] as $k): if (!empty($u[$k])): ?><input type="hidden" name="<?= $k ?>" value="1"><?php endif; endforeach; else: ?>
      <p class="h-small">Jak Vám máme dávat vědět</p>
      <label class="check"><input type="checkbox" name="email_notify"<?= $u['email_notify'] ? ' checked' : '' ?>> <span><?= $isObor ? 'Posílat mi důležité zprávy e-mailem <small>Například pozvánky na schůze.</small>' : 'Posílat mi důležité zprávy výboru e-mailem <small>Například pozvánky na shromáždění nebo oznámení o odstávkách.</small>' ?></span></label>
      <?php if (plan_has('push')): ?><label class="check"><input type="checkbox" name="push_notify"<?= !isset($u['push_notify']) || $u['push_notify'] ? ' checked' : '' ?>> <span>Posílat upozornění do telefonu <small>Na zařízeních, kde jste je zapnuli (níže v části Upozornění do telefonu).</small></span></label><?php endif ?>
      <?php if (feature_on('zpravy')): ?><label class="check"><input type="checkbox" name="chat_off"<?= !empty($u['chat_off']) ? ' checked' : '' ?>> <span>Nechci dostávat zprávy od sousedů <small>Výbor, kontrolní komise a správci webu Vám napsat mohou vždy; Vy můžete psát komukoli.</small></span></label><?php endif ?>
      <?php endif ?>
      <button class="btn" type="submit">Uložit údaje</button>
    </form>
    <form method="post" action="<?= url('/muj-ucet') ?>" class="card form">
      <h2>Změna hesla</h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <label>Současné heslo <input type="password" name="current_password" autocomplete="current-password" required></label>
      <label>Nové heslo (alespoň 10 znaků) <input type="password" name="new_password" minlength="10" autocomplete="new-password" required></label>
      <label>Nové heslo znovu <input type="password" name="new_password2" minlength="10" autocomplete="new-password" required></label>
      <button class="btn" type="submit">Změnit heslo</button>
    </form>
  </div>
  <?php if (!$isObor && adr_can($u)): $adr = adr_mine((int) $u['id']); $adrIn = $_SESSION['adr_in'] ?? null; unset($_SESSION['adr_in']); ?>
  <section class="household" id="korespondencni-adresa">
    <h2>Korespondenční adresa</h2>
    <div class="card form"><p>Kam Vám má výbor posílat dopisy. Vyplňte ji, když nebydlíte na adrese, kterou máte v katastru. Uvidí ji jen výbor.</p>
      <form method="post" action="<?= url('/muj-ucet/adresa') ?>" class="form"><?= csrf_field() ?>
        <label>Ulice a číslo <input type="text" name="street" value="<?= e((string) ($adrIn['street'] ?? $adr['street'] ?? '')) ?>" maxlength="45" autocomplete="street-address" required></label>
        <label>PSČ a obec <input type="text" name="city" value="<?= e((string) ($adrIn['city'] ?? ($adr ? substr($adr['zip'], 0, 3) . ' ' . substr($adr['zip'], 3) . ' ' . $adr['city'] : ''))) ?>" maxlength="60" required></label>
        <button class="btn" type="submit">Uložit adresu</button></form>
      <?php if ($adr): ?><form method="post" action="<?= url('/muj-ucet/adresa') ?>" data-confirm="Smazat korespondenční adresu?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link-danger" type="submit">Smazat adresu</button></form><?php endif ?></div>
  </section>
  <?php endif ?>
  <?php if (!$acctOnly && !$isObor): ?>
  <section class="household" id="upozorneni">
    <h2>Upozornění do telefonu</h2>
    <div class="card form push-card">
      <?php if (app_store_links()): ?><p><a href="<?= url('/telefon') ?>">Aplikace do telefonu a QR kód tohoto domu</a></p><?php endif ?>
      <?php if (!plan_has('push')): ?>
        <p class="muted">Upozornění do telefonu tento web zatím nemá zapnutá (jsou součástí edice Standard).</p>
      <?php else: $devices = array_merge(all('SELECT * FROM push_subs WHERE user_id = ? ORDER BY id', [$u['id']]), apns_devices((int) $u['id'])); ?>
        <p>Nové aktuality, zprávy od výboru a sousedů, změny u Vašich závad a měsíční spotřeba Vám přijdou na displej jako zpráva z aplikace.</p>
        <?php require __DIR__ . '/_push_box.php'; ?>
        <?php if ($devices): ?>
          <p class="h-small">Zařízení s upozorněním</p>
          <ul class="push-devices"><?php foreach ($devices as $d): ?><li><?= e($d['device'] ?: 'zařízení') ?> <small class="muted">od <?= e(cz_date(substr($d['created_at'], 0, 10))) ?><?= $d['last_ok'] !== '' ? ' · naposledy doručeno ' . e(cz_datetime($d['last_ok'])) : '' ?></small></li><?php endforeach ?></ul>
          <div class="actions">
            <form method="post" action="<?= url('/push/zkouska') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small" type="submit">Poslat zkušební upozornění</button></form>
            <form method="post" action="<?= url('/push/odhlasit') ?>" class="inline-form" data-confirm="Vypnout upozornění na všech zařízeních?"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Vypnout všude</button></form>
          </div>
        <?php endif ?>
        <?php if (app_shell() === ''): ?><p class="hint"><a href="<?= url('/napoveda/upozorneni-do-telefonu') ?>">Jak si web přidat na plochu a zapnout upozornění</a></p><?php endif ?>
      <?php endif ?>
    </div>
  </section>
  <?php if ($blockedPeople = moder_blocked_people((int) $u['id'])): ?>
  <section class="household" id="zablokovani">
    <h2>Zablokovaní lidé</h2>
    <div class="card form"><p>Nemohou Vám psát a jejich příspěvky v diskuzi vidíte sbalené.</p>
      <ul class="push-devices"><?php foreach ($blockedPeople as $p): ?><li><?= e($p['name']) ?> <small class="muted"><?= e((string) $p['units']) ?></small>
        <form method="post" action="<?= url('/odblokovat/' . $p['id']) ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Zrušit zablokování</button></form></li><?php endforeach ?></ul></div>
  </section>
  <?php endif ?>
  <?php require __DIR__ . '/ext/moda/_digest_box.php'; ?>
  <?php endif ?>
  <section class="household" id="overeni">
    <h2>Dvoufázové ověření</h2>
    <div class="card form">
      <?php if ($u['totp_enabled']): ?>
        <p><span class="status status-done">Zapnuto</span> Při přihlášení zadáváte kromě hesla i kód z aplikace v telefonu.</p>
        <form method="post" action="<?= url('/muj-ucet/overeni') ?>" class="form">
          <?= csrf_field() ?><input type="hidden" name="action" value="disable">
          <label>Pro vypnutí zadejte současné heslo <input type="password" name="current_password" id="totp-disable-password" autocomplete="current-password" required></label>
          <button class="btn btn-ghost" type="submit">Vypnout dvoufázové ověření</button>
        </form>
      <?php elseif ($totpSetup): ?>
        <?php $host = (string) parse_url(absolute_url('/'), PHP_URL_HOST); ?>
        <p><strong>1.</strong> V telefonu otevřete ověřovací aplikaci (Microsoft Authenticator, Google Authenticator, Aegis apod.), zvolte přidání účtu a <strong>naskenujte tento QR kód</strong>:</p>
        <div class="totp-qr"><?= totp_qr($totpSetup, site('name'), $u['email'], $host) ?></div>
        <p class="hint">Nastavujete to přímo v telefonu? <a href="<?= e(totp_uri($totpSetup, site('name'), $u['email'])) ?>">Otevřít v ověřovací aplikaci</a>. Nebo v aplikaci zvolte zadání klíče ručně (typ: podle času) a opište klíč:<br><code class="totp-key"><?= e(trim(chunk_split($totpSetup, 4, ' '))) ?></code></p>
        <p><strong>2.</strong> Aplikace začne ukazovat šestimístný kód, který se každých 30 sekund mění.</p>
        <form method="post" action="<?= url('/muj-ucet/overeni') ?>" class="form">
          <?= csrf_field() ?><input type="hidden" name="action" value="confirm">
          <label><strong>3.</strong> Zadejte šestimístný kód, který aplikace ukazuje <input type="text" name="code" id="totp-confirm" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label>
          <div class="actions"><button class="btn" type="submit">Zapnout</button><button class="btn btn-ghost" type="submit" name="action" value="cancel" formnovalidate>Zrušit zapnutí</button></div>
        </form>
      <?php else: ?>
        <p>Kromě hesla budete při přihlášení zadávat i krátký kód z aplikace v telefonu. Kdyby někdo Vaše heslo uhodl nebo ukradl, bez telefonu se nepřihlásí.<?= $u['role'] === 'admin' ? ' <strong>Správcům webu to důrazně doporučujeme.</strong>' : '' ?></p>
        <form method="post" action="<?= url('/muj-ucet/overeni') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="start"><button class="btn" type="submit">Nastavit dvoufázové ověření</button></form>
      <?php endif ?>
    </div>
  </section>
  <?= function_exists('stitky_pref_box') && !$acctOnly && !$isObor ? stitky_pref_box($u) : '' ?>
  <?= function_exists('passkey_account_box') ? passkey_account_box($u) : '' ?>
  <?= function_exists('sso_account_box') && empty($_SESSION['partner']) ? sso_account_box('site', (int) $u['id']) : '' ?>
  <?php if ($units && !$isObor): ?>
  <section class="household">
    <h2>Moje domácnost</h2>
    <?php if ($inviteLink): ?>
      <div class="card card-soft credentials">
        <h3>Pozvánka pro: <?= e($inviteLink['name']) ?></h3>
        <p>E-mail s pozvánkou se nepodařilo odeslat. Předejte prosím tento odkaz sami – <strong>zobrazuje se jen teď</strong> a platí <?= $inviteDays ?> dní.</p>
        <p><code><?= e($inviteLink['link']) ?></code></p>
      </div>
    <?php endif ?>
    <?php foreach ($units as $un): ?>
      <div class="card">
        <h3>Jednotka <?= e(unit_name($un)) ?><?= $un['floor'] !== '' ? ' <small class="muted">· ' . e($un['floor']) . '. patro</small>' : '' ?></h3>
        <?php if (unit_area_label($un['area'] ?? null) !== ''): ?><p class="muted">Plocha jednotky: <?= e(unit_area_label($un['area'])) ?></p><?php endif ?>
        <ul class="people">
          <?php foreach ($un['people'] as $p): ?>
            <li><span><?= e($p['name']) ?><?= (int) $p['id'] === (int) $u['id'] ? ' (vy)' : '' ?> <small><?= mb_strtolower(KINDS[$p['kind']]) ?></small></span>
              <?php if ($p['pending']): ?><span class="tag tag-pin">čeká na přijetí pozvánky</span>
                <?php if ((int) $p['invited_by'] === (int) $u['id']): ?><form method="post" action="<?= url('/muj-ucet/pozvanka/' . $p['id'] . '/zrusit') ?>" data-confirm="Zrušit pozvánku pro „<?= e($p['name']) ?>“?"><?= csrf_field() ?><button class="link-danger" type="submit">Zrušit pozvánku</button></form><?php endif ?>
              <?php endif ?></li>
          <?php endforeach ?>
        </ul>
      </div>
    <?php endforeach ?>
    <?php if ($u['kind'] === 'owner' && function_exists('listing_enabled') && listing_enabled()): ?>
      <p><a class="btn btn-ghost" href="<?= url('/inzeraty/moje') ?>">Inzerát na prodej nebo pronájem bytu</a></p>
    <?php endif ?>
    <?php if ($canInvite): ?>
    <form method="post" action="<?= url('/muj-ucet/pozvat') ?>" class="card form">
      <h3><?= $u['kind'] === 'owner' ? 'Pozvat člena domácnosti nebo nájemníka' : 'Pozvat dalšího člena domácnosti' ?></h3>
      <p class="hint">Pozvaný dostane e-mail s odkazem, nastaví si heslo a jeho účet se přiřadí k Vaší jednotce.</p>
      <?= csrf_field() ?>
      <?php if ($u['kind'] === 'owner'): ?>
      <fieldset><legend>Koho zvete</legend>
        <label class="check"><input type="radio" name="kind" value="household" checked> <span>Manžela, manželku, spoluvlastníka nebo jiného člena domácnosti <small>Bude mít stejný přístup jako Vy.</small></span></label>
        <label class="check"><input type="radio" name="kind" value="tenant"> <span>Nájemníka <small>Uvidí informace pro obyvatele a může hlásit závady; nehlasuje, nepřihlašuje se na shromáždění vlastníků a nevidí, zda byt něco dluží.</small></span></label>
      </fieldset>
      <?php endif ?>
      <div class="form-row">
        <label>Jméno a příjmení <input type="text" name="name" id="invite-name" required></label>
        <label>E-mail <input type="email" name="email" id="invite-email" required></label>
      </div>
      <?php if (count($units) > 1): ?>
        <fieldset><legend>K jednotkám</legend>
          <?php foreach ($units as $un): ?><label class="check"><input type="checkbox" name="units[]" value="<?= $un['id'] ?>" checked> <?= e(unit_name($un)) ?></label><?php endforeach ?>
        </fieldset>
      <?php else: ?><input type="hidden" name="units[]" value="<?= $units[0]['id'] ?>"><?php endif ?>
      <button class="btn" type="submit">Odeslat pozvánku</button>
    </form>
    <?php endif ?>
  </section>
  <?php endif ?>
</div>
