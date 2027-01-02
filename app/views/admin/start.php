<?php
/* Spuštění webu (app/start_lib.php): otázka „Odkud začínáte?“, pak 5 fází po sobě; vždy otevřená jen ta aktuální. $st */
$phaseKeys = array_keys(START_PHASES);
$stepCard = function (array $s) { ?>
  <li class="st-step<?= $s['done'] ? ' is-done' : '' ?><?= $s['problem'] !== '' ? ' has-problem' : '' ?>" id="krok-<?= e($s['key']) ?>">
    <span class="st-mark" aria-hidden="true"><?= $s['done'] ? '✓' : '' ?></span>
    <div class="st-body">
      <h3><?= e($s['title']) ?><?= !$s['required'] ? ' <small class="muted">nepovinné</small>' : '' ?></h3>
      <?php if ($s['done'] && $s['summary'] !== ''): ?><p class="st-summary"><?= e($s['summary']) ?></p>
      <?php elseif ($s['skipped']): ?><p class="st-summary muted">Přeskočeno</p>
      <?php else: ?><p class="muted<?= $s['key'] === 'jednotky' && !cadastre_api_ready() ? ' no-phone' : '' ?>"><?= e($s['why']) ?></p><?php endif ?>
      <?php if ($s['problem'] !== ''): ?><p class="st-problem"><?= e($s['problem']) ?></p><?php endif ?>
      <div class="st-actions">
        <?php if ($s['key'] === 'email' && !$s['done'] && !empty($_SESSION['prep'])): ?>
          <span class="muted">Odkaz výboru pošlete z konzole → Příprava webů.</span>
        <?php elseif ($s['key'] === 'email' && !$s['done']): ?>
          <form method="post" action="<?= url('/overit-email/znovu') ?>"><?= csrf_field() ?><button class="btn btn-small" type="submit">Poslat odkaz znovu</button></form>
          <span class="muted">Klikněte na odkaz v e-mailu z registrace.</span>
        <?php elseif ($s['key'] === 'aktualita' && !$s['done']): ?>
          <a class="btn btn-small" href="<?= url('/admin/start/jdi/aktualita') ?>"><?= e($s['label']) ?></a>
          <form method="post" action="<?= url('/admin/start/uvitani') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Uvítání nechat, jak je</button></form>
        <?php elseif ($s['key'] === 'spustit' && !$s['done']): ?>
          <a class="btn btn-small" href="<?= url('/admin/start/jdi/spustit') ?>"><?= e($s['label']) ?></a>
          <a class="btn btn-small btn-ghost" href="<?= url('/admin/plakat') ?>">Plakát s QR kódem</a>
          <form method="post" action="<?= url('/admin/start/spustit') ?>" data-confirm="Spustit web bez e-mailu? Sousedé se o něm dozví z plakátu ve vchodu."><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Spustit web bez e-mailu</button></form>
        <?php elseif ($s['key'] === 'lide'): ?>
          <?php if (setting('join_on') === '1'): ?><a class="btn btn-small<?= $s['done'] ? ' btn-ghost' : '' ?>" href="<?= url('/admin/start/jdi/lide') ?>">Odkaz a QR kód pro sousedy</a>
          <?php else: /* jedním klepnutím: zapne odkaz a ukáže ho i s QR kódem */ ?><form method="post" action="<?= url('/admin/uzivatele/zadosti/odkaz') ?>"><?= csrf_field() ?><input type="hidden" name="start" value="1"><button class="btn btn-small<?= $s['done'] ? ' btn-ghost' : '' ?>" name="do" value="on" type="submit">Odkaz a QR kód pro sousedy</button></form><?php endif ?>
          <a class="btn btn-small btn-ghost" href="<?= url('/admin/start/jdi/lide') ?>?k=import">Seznam z tabulky</a>
        <?php elseif ($s['key'] === 'kontakty' && !val("SELECT COUNT(*) FROM contacts WHERE grp = 'havarie'")): ?>
          <form method="post" action="<?= url('/admin/start/tisnova-cisla') ?>"><?= csrf_field() ?><button class="btn btn-small" type="submit">Vložit tísňová čísla</button></form>
          <a class="btn btn-small btn-ghost" href="<?= url('/admin/start/jdi/kontakty') ?>">Přidat vlastní kontakt</a>
        <?php elseif ($s['key'] === 'plakat' && !$s['done']): ?>
          <a class="btn btn-small" href="<?= url('/admin/start/jdi/plakat') ?>"><?= e($s['label']) ?></a>
          <form method="post" action="<?= url('/admin/start/plakat-hotovo') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Plakáty visí</button></form>
        <?php elseif ($s['key'] === 'prevod' && !$s['done']): ?>
          <a class="btn btn-small" href="<?= url('/admin/start/jdi/prevod') ?>"><?= e($s['label']) ?></a>
          <form method="post" action="<?= url('/admin/start/prevod-hotovo') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Převod je hotový</button></form>
          <?php if (start_migration_by_us()): ?><a class="link" href="<?= url('/admin/prevod') ?>">Převést sami s AI asistentem</a><?php endif ?>
        <?php elseif ($s['key'] === 'jednotky' && !$s['done'] && !cadastre_api_ready()): /* bez klíče ke katastru jen na počítači */ ?>
          <a class="btn btn-small no-phone" href="<?= url('/admin/start/jdi/jednotky') ?>"><?= e($s['label']) ?></a>
          <span class="only-phone">Tento krok udělejte na počítači, na adrese <?= e(preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/'))) ?>. Dalšími kroky pokračujte klidně tady.</span>
        <?php elseif (!$s['done'] || $s['problem'] !== ''): ?>
          <a class="btn btn-small<?= $s['done'] ? ' btn-ghost' : '' ?>" href="<?= url('/admin/start/jdi/' . $s['key']) ?>"><?= e($s['done'] ? 'Doplnit' : $s['label']) ?></a>
        <?php else: ?>
          <a class="link" href="<?= url('/admin/start/jdi/' . $s['key']) ?>">Upravit</a>
        <?php endif ?>
        <?php if (!$s['required'] && !$s['done'] && $s['key'] !== 'aktualita'): ?><form method="post" action="<?= url('/admin/start/preskocit/' . $s['key']) ?>"><?= csrf_field() ?><button class="link" type="submit">Přeskočit</button></form><?php endif ?>
        <?php if ($s['skipped']): ?><form method="post" action="<?= url('/admin/start/preskocit/' . $s['key']) ?>"><?= csrf_field() ?><input type="hidden" name="undo" value="1"><button class="link" type="submit">Vrátit</button></form><?php endif ?>
      </div>
    </div>
  </li>
<?php }; ?>
<div class="wrap page narrow st-page">
  <header class="page-head"><h1>Spuštění webu</h1>
    <p class="lead"><?= $st['launched'] ? 'Web je spuštěný – sousedé o něm vědí.' : 'Pět kroků, než web oznámíte sousedům. Hotové kroky web pozná sám a napíše, co v nich je. Kdykoli můžete odejít – tady najdete, kde jste skončili.' ?></p></header>

  <?php $vp = explode('|', setting('verify_pending') . '|'); if ($vp[0] !== '' && ($st['current'] !== 'kontrola' || $st['from'] === '')):   // ve fázi Kontrola je totéž jako krok „Potvrzený e-mail“ ?>
  <?php $founderNote = founder_notice_html(); if ($founderNote !== ''): ?><div class="flash flash-info" translate="no"><?= $founderNote ?></div>
  <?php else: ?><div class="flash flash-info" translate="no"><strong>Potvrďte e-mail.</strong> Poslali jsme Vám e-mail na <?= e($vp[1]) ?>; potvrďte ho odkazem, který v něm najdete. Do té doby web vidíte jen Vy – návštěvníci uvidí „Web se připravuje“.
    <form method="post" action="<?= url('/overit-email/znovu') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Poslat znovu</button></form></div>
  <?php endif; endif ?>
  <?php if (!$st['launched'] && $st['from'] === ''): ?>
  <section class="card st-question" aria-labelledby="st-q">
    <h2 id="st-q">Odkud začínáte?</h2>
    <p>Podle odpovědi Vám průvodce nabídne jen to, co potřebujete.</p>
    <form method="post" action="<?= url('/admin/start/odkud') ?>" class="st-choices"><?= csrf_field() ?>
      <button class="st-choice" name="from" value="prevod" type="submit"><strong>Máme starý web nebo export od správcovské firmy</strong><span><?= start_migration_by_us() ? 'Obsah převedeme za Vás, zdarma.' : 'AI asistent obsah přenese – aktuality, dokumenty, kontakty, jednotky. Zdarma, za pár minut.' ?></span></button>
      <button class="st-choice" name="from" value="nula" type="submit"><strong>Začínáme od nuly</strong><span>Byty, kontakty, dokumenty a pozvání sousedů.</span></button>
    </form>
  </section>
  <ol class="st-preview"><?php foreach (START_PHASES as $label): ?><li><?= e($label) ?></li><?php endforeach ?></ol>
  <?php else: ?>

  <?php if (!$st['launched']): ?>
  <ol class="st-progress" aria-label="Postup">
    <?php foreach ($st['phases'] as $ph): $i = array_search($ph['key'], $phaseKeys, true) + 1; ?>
      <li class="<?= $ph['done'] ? 'is-done' : ($ph['key'] === $st['current'] ? 'is-current' : '') ?>"<?= $ph['key'] === $st['current'] ? ' aria-current="step"' : '' ?>><span><?= $ph['done'] ? '✓' : $i ?></span> <?= e($ph['label']) ?></li>
    <?php endforeach ?>
  </ol>
  <p class="st-where">Krok <?= $st['index'] ?> z <?= $st['total'] ?>: <strong><?= e(START_PHASES[$st['current']]) ?></strong></p>
  <?php else: ?>
  <div class="flash flash-ok"><strong>Hotovo – web je spuštěný.</strong> Dál už web běží sám; přehled administrace ukazuje, co se v domě děje.</div>
  <?= edition_trial_offer(plan_managed() ? plan_tenant() : null) ?>
  <?php endif ?>

  <?php foreach ($st['phases'] as $ph): $i = array_search($ph['key'], $phaseKeys, true) + 1; $open = !$st['launched'] && ($ph['key'] === $st['current'] || $ph['key'] === $st['also'] || $ph['key'] === ($focus ?? '')); ?>
  <details class="card st-phase<?= $ph['done'] ? ' is-done' : '' ?>"<?= $open ? ' open' : '' ?> id="faze-<?= e($ph['key']) ?>">
    <summary><span class="st-num"><?= $ph['done'] ? '✓' : $i ?></span> <?= e($ph['label']) ?>
      <small class="muted"><?= $ph['done'] ? e(implode(' · ', array_filter(array_map(fn($s) => $s['summary'], $ph['steps'])))) : ($open ? '' : ($st['launched'] ? 'zbývá: ' . e(implode(', ', array_map(fn($s) => $s['title'], array_filter($ph['steps'], fn($s) => !$s['done'])))) : 'čeká')) ?></small></summary>
    <?php if ($ph['key'] === 'spustit' && !$st['launched'] && $st['blocking']): ?>
      <p class="st-problem">Před oznámením ještě chybí: <?= e(implode(', ', array_map(fn($s) => $s['title'], $st['blocking']))) ?>. Oznámit web můžete i tak – ale sousedům na webu bude tato část chybět<?= in_array('email', array_column($st['blocking'], 'key'), true) ? ', a dokud nepotvrdíte e-mail, uvidí jen „Web se připravuje“' : '' ?>.</p>
    <?php endif ?>
    <ul class="st-steps"><?php foreach ($ph['steps'] as $s) { $stepCard($s); } ?></ul>
    <?php if ($ph['key'] === 'spustit'): ?><p class="hint">Plakát s QR kódem do vchodu: <a href="<?= url('/admin/plakat') ?>">Vývěska a plakát</a>.</p><?php endif ?>
  </details>
  <?php endforeach ?>

  <?php if ($st['launched']): ?>
  <section class="card">
    <h2>Volitelně, až budete mít chvíli</h2>
    <ul class="st-later">
      <?php if ($flatFor = start_own_flat()): ?><li><a href="<?= url('/admin/uzivatele/' . $flatFor) ?>?byt=1">Váš byt</a> – máte v domě byt? Přiřaďte si ho k účtu, jinak nemůžete na webu hlasovat jako vlastník.</li><?php endif ?>
      <li><a href="<?= url('/muj-ucet#overeni') ?>">Dvoufázové ověření správce webu</a> – ochrana účtu, který vidí údaje všech obyvatel.</li>
      <li><a href="<?= url('/admin/uzivatele') ?>">Druhý správce webu</a> – zástup při dovolené nebo nemoci.</li>
      <li><a href="<?= url('/admin/nastaveni') ?>">Vzhled a logo</a> – barva webu a logo domu.</li>
      <li><a href="<?= url('/admin/revize') ?>">Revize a kontroly</a> – web připomene termíny předem.</li>
      <?= edition_trial_link('<li>', ' – bez platby a bez závazku.</li>') ?>
    </ul>
    <p><a class="btn" href="<?= url('/admin') ?>">Přejít na přehled</a></p>
  </section>
  <?php endif ?>

  <?= letter_question_html() /* web z dopisu: krátké otázky výboru */ ?>
  <form method="post" action="<?= url('/admin/start/odkud') ?>" class="st-from"><?= csrf_field() ?>
    <span class="muted">Začínáte: <?= e(START_FROM[$st['from']] ?? '—') ?>.</span> <button class="link" name="from" value="" type="submit">Změnit začátek</button></form>
  <?php endif ?>
</div>
