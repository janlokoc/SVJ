<div class="wrap page narrow center">
  <h1>Web je založen</h1>
  <p class="lead">Web <strong><?= e($done['name']) ?></strong> běží na adrese <?= e(preg_replace('~^https?://~', '', $done['site'])) ?>.<?php if (!empty($done['edition']) && !empty($done['trial_ends'])): ?> Edici <?= e(EDITIONS[$done['edition']]) ?> máte na zkoušku zdarma do <?= e(cz_date($done['trial_ends'])) ?>; potom se web sám vrátí do edice Zdarma, pokud edici neobjednáte.<?php else: ?> Web je zdarma bez časového omezení.<?php endif ?></p>
  <?php if (!empty($done['email'])): ?><div class="flash flash-info" role="status"><strong>Potvrďte e-mail.</strong> Poslali jsme Vám e-mail na <?= e($done['email']) ?>; potvrďte ho odkazem, který v něm najdete. Do té doby web vidíte jen Vy – návštěvníci uvidí „Web se připravuje“. E-mail nepřišel? V administraci webu je tlačítko „Poslat znovu“.</div><?php endif ?>
  <?php if ($done['auto'] ?? true): ?>
  <p>Za okamžik Vás přihlásíme do administrace.</p>
  <p><a class="btn btn-big" href="<?= e($done['go']) ?>">Otevřít administraci</a></p>
  <?php else: ?>
  <p>Do administrace se přihlásíte e-mailem a heslem z registrace.</p>
  <p><a class="btn btn-big" href="<?= e($done['go']) ?>">Přihlásit se na webu</a></p>
  <?php endif ?>
</div>
