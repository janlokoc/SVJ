<div class="wrap page narrow center"><header class="page-head ds-pruh"><h1><?= e($title) ?></h1><p class="lead"><?= e($message) ?></p></header>
<?php if (!empty($hint)): /* co dělat dál (např. nepovedené přihlášení přes Google) */ ?><p><?= e($hint) ?></p><?php endif ?>
<?php if (!empty($back)): /* [adresa, popisek] – cesta zpět, ať stránka není slepá ulička */ ?><p class="actions"><a class="btn" href="<?= e($back[0]) ?>"><?= e($back[1]) ?></a></p><?php endif ?>
<?php if (!empty($links)): /* stránka nenalezena: kam dál (dřív slepá ulička) */ ?>
  <p>Chcete se přihlásit? Přihlašuje se na webu Vašeho domu, ne tady – <a href="<?= url('/prihlaseni') ?>">poradíme, kde ho najdete</a>.</p>
  <p class="actions"><a class="btn" href="<?= url('/') ?>">Úvodní stránka</a><?php if (shop_shown() && !signup_from_app()): ?><a class="btn btn-ghost" href="<?= url('/cenik') ?>">Ceník</a><a class="btn btn-ghost" href="<?= url('/registrace') ?>">Založit web</a><?php endif ?></p>
<?php endif ?></div>
