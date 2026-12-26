<?php /* Aplikace do telefonu (/aplikace). $links = vyplněné odkazy do obchodů (app_store_links()), vždy aspoň jeden. */
$play = $links['app_play_url'] ?? '';
$apple = $links['app_store_url'] ?? '';
$phones = $play !== '' && $apple !== '' ? 'pro Android a iPhone' : ($play !== '' ? 'pro Android' : 'pro iPhone');
?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Web domu jako aplikace v telefonu</h1>
  <p class="lead">Aplikace <?= $phones ?> otevře web Vašeho domu na celou obrazovku. Obsah i přihlášení jsou stejné jako v prohlížeči.</p>
  <div class="actions"><?php if ($play !== ''): ?><a class="btn btn-big" href="<?= e($play) ?>" rel="noopener">Otevřít v Google Play</a><?php endif ?><?php if ($apple !== ''): ?><a class="btn btn-big" href="<?= e($apple) ?>" rel="noopener">Otevřít v App Storu</a><?php endif ?></div>
</section>

<section class="wrap lp-section">
  <h2>Co aplikace umí</h2>
  <div class="mgr-grid">
    <div class="card"><h3>Najde Váš dům</h3><p>Zadáte adresu webu domu, nebo naskenujete QR kód z plakátu ve vchodu či z webu domu. Aplikace si dům zapamatuje a příště ho otevře rovnou.</p></div>
    <div class="card"><h3>Upozorní Vás</h3><p>Nová aktualita, zpráva od výboru nebo změna u nahlášené závady přijde přímo na displej. Upozornění fungují u domů s edicí Standard nebo Premium a zapnete si je sami.</p></div>
    <div class="card"><h3>Celý web domu</h3><p>Aktuality, dokumenty, hlášení závad, hlasování i údaje o Vašem bytě – to, co na webu domu vidíte v prohlížeči, máte i v aplikaci.</p></div>
  </div>
</section>

<section class="wrap lp-section" id="jak">
  <h2>Jak začít</h2>
  <ol class="ref-steps">
    <li><strong>Nainstalujte aplikaci</strong> z obchodu ve svém telefonu.</li>
    <li><strong>Vyberte svůj dům.</strong> Zadejte adresu webu domu, nebo naskenujte QR kód z plakátu či z webu domu (v patičce Aplikace do telefonu). Adresu neznáte? Zeptejte se výboru, nebo si ji nechte <a href="<?= url('/prihlaseni') ?>">poslat e-mailem</a>.</li>
    <li><strong>Přihlaste se</strong> stejně jako na webu domu.</li>
  </ol>
  <?php if ($play === '' || $apple === ''): ?><p class="hint">Aplikace <?= $play === '' ? 'pro Android' : 'pro iPhone' ?> zatím v obchodě není. Web domu na takovém telefonu otevřete v prohlížeči.</p><?php endif ?>
</section>
