<?php /* Dům v telefonu: QR kód s adresou webu tohoto domu pro aplikaci i pro fotoaparát. $qr, $web, $links = odkazy do obchodů (app_store_links()). */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Dům v telefonu</h1>
    <p class="lead">Naskenujte kód telefonem a otevře se web tohoto domu.</p></header>
  <section class="card phone-qr" aria-labelledby="tel-qr">
    <div class="phone-qr-code"><?= $qr ?></div>
    <div>
      <h2 id="tel-qr"><?= e(site('name')) ?></h2>
      <p class="phone-qr-web" translate="no"><?= e($web) ?></p>
      <?php if ($links): ?>
      <ol>
        <li>Nainstalujte si do telefonu aplikaci Společný WEB<?php if (app_shell() === ''): ?>: <?php $i = 0; foreach ($links as $k => $href): ?><?= $i++ ? ', ' : '' ?><a href="<?= e($href) ?>" rel="noopener"><?= e(APP_STORES[$k][0]) ?></a><?php endforeach ?><?php endif ?>.</li>
        <li>V aplikaci klepněte na <strong>Naskenovat QR kód</strong> a namiřte telefon na tento kód.</li>
        <li>Aplikace si dům zapamatuje. Příště otevře rovnou jeho web.</li>
      </ol>
      <p class="hint">Bez aplikace stačí na kód namířit fotoaparát telefonu a web se otevře v prohlížeči.</p>
      <?php else: ?>
      <ol>
        <li>Namiřte na kód fotoaparát telefonu a klepněte na odkaz, který se ukáže.</li>
        <li>Web domu se otevře v prohlížeči. Přihlaste se jako na počítači.</li>
        <li>Přidejte si ho na plochu, bude se otevírat jedním klepnutím jako aplikace. <a href="<?= url('/napoveda/upozorneni-do-telefonu') ?>">Jak na to</a></li>
      </ol>
      <?php endif ?>
      <p class="hint">Kód obsahuje jen adresu webu, nikoho nepřihlásí. Můžete ho ukázat sousedům.</p>
    </div>
  </section>
</div>
