<div class="wrap page narrow center">
  <h1>Web je založen</h1>
  <p class="lead">Web <strong><?= e($done['name']) ?></strong> běží na adrese <?= e(preg_replace('~^https?://~', '', $done['site'])) ?>.<?php if (!empty($done['edition']) && !empty($done['trial_ends'])): ?> Edici <?= e(EDITIONS[$done['edition']]) ?> máte na zkoušku zdarma do <?= e(cz_date($done['trial_ends'])) ?>; potom se web sám vrátí do edice Zdarma, pokud edici neobjednáte.<?php else: ?> Web je zdarma bez časového omezení.<?php endif ?></p>
  <p>Za okamžik Vás přihlásíme do administrace.</p>
  <p><a class="btn btn-big" href="<?= e($done['go']) ?>">Otevřít administraci</a></p>
</div>
