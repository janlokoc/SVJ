<?php /* Aplikace do telefonu: tlačítka obchodů a hned vedle QR kód tohoto domu, podle kterého aplikace dům najde. $qr, $web, $links = odkazy do obchodů (app_store_links()), vždy aspoň jeden. */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Aplikace do telefonu</h1>
    <p class="lead">Stáhněte si aplikaci a naskenujte v ní kód tohoto domu.</p></header>
  <section class="card phone-qr" aria-labelledby="tel-qr">
    <div class="phone-qr-code"><?= $qr ?></div>
    <div>
      <h2 id="tel-qr"><?= e(site('name')) ?></h2>
      <p class="phone-qr-web" translate="no"><?= e($web) ?></p>
      <?php if (app_shell() === ''): ?><div class="actions"><?php foreach ($links as $k => $href): ?><a class="btn" href="<?= e($href) ?>" rel="noopener" translate="no"><?= e(APP_STORES[$k][0]) ?></a><?php endforeach ?></div><?php endif ?>
      <ol>
        <li>Nainstalujte si do telefonu aplikaci Společný WEB.</li>
        <li>V aplikaci klepněte na <strong>Naskenovat QR kód</strong> a namiřte telefon na tento kód.</li>
        <li>Aplikace si dům zapamatuje. Příště otevře rovnou jeho web.</li>
      </ol>
      <p class="hint">Kód obsahuje jen adresu webu, nikoho nepřihlásí. Můžete ho ukázat sousedům.</p>
    </div>
  </section>
</div>
