<?php /* Přihlášení na webu služby: nahoře formulář e-mail + heslo (site_login_check, přihlášení se předá na web domu),
   pod ním vysvětlení, že účty jsou na webech domů, a zaslání seznamu webů na e-mail (login_sites_request). */ ?>
<?php $auth = ['title' => 'Vítejte zpět', 'lead' => 'Přihlášení pro obyvatele domu a členy výboru.', 'still' => !empty($loginError) || !empty($errors)]; require __DIR__ . '/../_auth_open.php'; ?>
  <form method="post" action="<?= url('/prihlaseni') ?>" class="form site-login" data-auth-enter>
    <?= csrf_field() ?>
    <?php if (!empty($loginError)): ?><div class="flash flash-error" role="alert"><?= e($loginError) ?></div><?php endif ?>
    <label class="auth-f"><input placeholder=" " type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required<?= empty($loginError) ? ' autofocus' : '' ?>><span>E-mail</span></label>
    <label class="auth-f"><input placeholder=" " type="password" name="password" autocomplete="current-password" required<?= empty($loginError) ? '' : ' autofocus' ?>><span>Heslo</span></label>
    <button class="btn btn-big" type="submit">Přihlásit se</button>
    <p class="hint">Po přihlášení Vás přeneseme na web Vašeho domu.</p>
  </form>
  <p class="auth-links"><a href="#adresy">Zapomenuté heslo nebo adresa webu</a></p>
  <p class="hint">Jsem ze správcovské firmy: <a href="<?= url('/partner/prihlaseni') ?>">přihlášení do partnerského portálu</a></p>
<?php require __DIR__ . '/../_auth_close.php'; ?>
<div class="wrap page narrow">

  <h2 id="dum">Jak přihlášení funguje</h2>
  <p>Účet máte na <strong>webu svého domu</strong>. Adresa vypadá jako <?= e(tenant_address('vas-dum')) ?> a najdete ji v pozvánce od výboru, na plakátu ve vchodu nebo v e-mailu z registrace. Tam se přihlásíte i otiskem prstu, obličejem nebo přes Google či Microsoft, pokud je dům zapnul, a tam si obnovíte zapomenuté heslo.</p>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <form method="post" action="<?= url('/prihlaseni') ?>" class="card form" id="adresy">
    <?= csrf_field() ?>
    <p>Zapomněli jste heslo nebo neznáte adresu webu? Zadejte e-mail, se kterým účet máte, a pošleme Vám na něj seznam webů, kde se přihlásíte a kde si heslo obnovíte.</p>
    <label>E-mail <input type="email" name="email" value="<?= e(empty($loginError) ? $email : '') ?>" required autocomplete="email"></label>
    <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
    <div class="actions"><button class="btn btn-ghost" type="submit">Poslat adresy na e-mail</button></div>
    <p class="hint">Odpověď je stejná, ať účet máte, nebo ne – nikdo tak nezjistí, kdo kde bydlí.</p>
  </form>
  <?php if (shop_shown()): ?><p>Váš dům web ještě nemá? <?php if ($open): ?><a href="<?= url('/registrace') ?>">Založte ho zdarma</a><?php else: ?><a href="<?= url('/cenik') ?>">Podívejte se na ceník</a><?php endif ?>.</p><?php endif ?>
</div>
