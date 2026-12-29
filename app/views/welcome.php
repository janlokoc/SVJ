<?php /* Uvítání po přijetí pozvánky: upozornění do telefonu a způsob upozorňování. */ ?>
<div class="wrap page narrow welcome">
  <header class="page-head"><h1>Vítejte, <?= e(cz_vocative(explode(' ', trim($u['name']))[0])) ?>!</h1>
    <p class="lead">Účet je aktivní. Na webu najdete oznámení výboru, dokumenty, termíny a hlasování – a z mobilu nahlásíte závadu. Ještě minutka na nastavení:</p></header>
  <p class="welcome-skip"><button class="btn btn-ghost" type="submit" form="vitejte">Přeskočit a jít na web</button></p>
  <?php if (app_shell() === ''): /* v aplikaci pro iPhone se přidání na plochu nenabízí */ ?>
  <section class="card install-card" id="na-plochu" data-install-card>
    <h2>Web na ploše telefonu</h2>
    <p>Přidejte si web na plochu – otevřete ho jedním klepnutím jako aplikaci.</p>
    <p class="actions" data-install-android hidden><button class="btn btn-big" type="button" data-install-btn>Přidat na plochu</button></p>
    <ol class="install-steps" data-install-ios hidden>
      <li>Dole v Safari klepněte na <span class="install-ico" aria-label="Sdílet"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M8 7l4-4 4 4"/><path d="M5 11v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8"/></svg></span> <strong>Sdílet</strong>.</li>
      <li>Posuňte nabídku dolů a klepněte na <span class="install-ico" aria-label="Přidat na plochu"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M12 8v8M8 12h8"/></svg></span> <strong>Přidat na plochu</strong>.</li>
      <li>Potvrďte tlačítkem <strong>Přidat</strong> a web pak otevírejte z nové ikony na ploše.</li>
    </ol>
    <?php if (app_store_links()): ?><p><a href="<?= url('/telefon') ?>">Aplikace do telefonu a QR kód tohoto domu</a></p><?php endif ?>
    <p class="hint" data-install-other>Návod pro iPhone i Android: <a href="<?= url('/napoveda/upozorneni-do-telefonu') ?>">web na ploše telefonu a upozornění</a>.</p>
    <p class="hint" data-install-done hidden>Web už máte na ploše.</p>
  </section>
  <?php endif ?>
  <?php if (plan_has('push')): ?>
  <section class="card form push-card" id="upozorneni">
    <h2>Upozornění do telefonu</h2>
    <p>Nové oznámení výboru, odstávka, zpráva od souseda nebo vyřízená závada Vám přijde přímo na displej – jako zpráva z aplikace.</p>
    <?php require __DIR__ . '/_push_box.php'; ?>
    <?php if (app_shell() === ''): ?><p class="hint"><a href="<?= url('/napoveda/upozorneni-do-telefonu') ?>">Návod: web na ploše telefonu a upozornění (iPhone i Android)</a></p><?php endif ?>
  </section>
  <?php endif ?>
  <?= function_exists('passkey_welcome_box') ? passkey_welcome_box() : '' ?>
  <form method="post" action="<?= url('/vitejte') ?>" id="vitejte" class="card form">
    <?= csrf_field() ?>
    <h2>Jak Vám máme dávat vědět</h2>
    <label class="check"><input type="checkbox" name="email_notify"<?= $u['email_notify'] ? ' checked' : '' ?>> <span>E-mailem <small>Důležité zprávy výboru a upozornění z webu na <?= e($u['email']) ?>.</small></span></label>
    <?php if (plan_has('push')): ?><label class="check"><input type="checkbox" name="push_notify"<?= !isset($u['push_notify']) || $u['push_notify'] ? ' checked' : '' ?>> <span>Do telefonu <small>Na zařízeních, kde upozornění zapnete.</small></span></label><?php endif ?>
    <p class="hint">Kdykoli to změníte v části Můj účet.</p>
    <button class="btn btn-big" type="submit">Hotovo, pokračovat na web</button>
  </form>
</div>
