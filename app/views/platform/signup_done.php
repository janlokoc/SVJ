<div class="wrap page narrow center">
  <header class="page-head ds-pruh"><h1>Web je založen</h1>
  <p class="lead">Web <strong><?= e($done['name']) ?></strong> běží na adrese <?= e(preg_replace('~^https?://~', '', $done['site'])) ?>.<?php if (!empty($done['edition']) && !empty($done['trial_ends'])): ?> Edici <?= e(EDITIONS[$done['edition']]) ?> máte na zkoušku zdarma do <?= e(cz_date($done['trial_ends'])) ?>; potom se web sám vrátí do edice Zdarma, pokud edici neobjednáte.<?php else: ?> Web je zdarma bez časového omezení.<?php endif ?></p></header>
  <?php if (!empty($done['email'])): ?><div class="flash flash-info" role="status"><strong>Potvrďte e-mail.</strong> Poslali jsme Vám e-mail na <?= e($done['email']) ?>; potvrďte ho odkazem, který v něm najdete. Do té doby web vidíte jen Vy – návštěvníci uvidí „Web se připravuje“. <?php if (!($done['auto'] ?? true) && signup_done_can_resend($done)): /* při prvním zobrazení stránka sama přejde do administrace – tlačítko až po návratu sem */ ?>E-mail nepřišel? Podívejte se i do nevyžádané pošty, nebo si ho nechte poslat znovu.
    <form method="post" action="<?= url('/registrace/hotovo/znovu') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Poslat znovu</button></form><?php else: ?>E-mail nepřišel? V administraci webu je tlačítko „Poslat odkaz znovu“.<?php endif ?></div><?php endif ?>
  <?php if ($done['auto'] ?? true): ?>
  <p>Za okamžik Vás přihlásíme do administrace.</p>
  <p><a class="btn btn-big" href="<?= e($done['go']) ?>">Otevřít administraci</a></p>
  <?php else: ?>
  <p>Do administrace se přihlásíte e-mailem a heslem z registrace.</p>
  <p><a class="btn btn-big" href="<?= e($done['go']) ?>">Přihlásit se na webu</a></p>
  <?php endif ?>
</div>
