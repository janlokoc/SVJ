<?php /* Přihlášení na webu služby: účty jsou na webech domů – vysvětlení a zaslání seznamu webů na e-mail (login_sites_request). */ ?>
<div class="wrap page narrow">
  <h1>Přihlášení</h1>
  <p class="actions"><a class="btn is-current" href="#dum" aria-current="true">Bydlím v domě nebo jsem ve výboru</a> <a class="btn btn-ghost" href="<?= url('/partner/prihlaseni') ?>">Jsem ze správcovské firmy</a></p>
  <p class="lead" id="dum">Přihlašujete se <strong>na adrese webu svého domu</strong>, ne tady. Adresa vypadá jako <?= e(tenant_address('vas-dum')) ?> a najdete ji v pozvánce od výboru, na plakátu ve vchodu nebo v e-mailu z registrace.</p>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <p>Adresu neznáte? Zadejte e-mail, se kterým účet máte, a pošleme Vám na něj seznam webů, kde se přihlásíte.</p>
    <label>E-mail <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email"></label>
    <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
    <div class="actions"><button class="btn btn-big" type="submit">Poslat adresy na e-mail</button></div>
    <p class="hint">Odpověď je stejná, ať účet máte, nebo ne – nikdo tak nezjistí, kdo kde bydlí.</p>
  </form>
  <p>Váš dům web ještě nemá? <?php if ($open): ?><a href="<?= url('/registrace') ?>">Založte ho zdarma</a><?php else: ?><a href="<?= url('/cenik') ?>">Podívejte se na ceník</a><?php endif ?>.</p>
</div>
