<?php /* Potvrzení přihlášení odkazem: $token, $name */ ?>
<?php $auth = ['title' => 'Přihlášení odkazem', 'flip' => true]; require __DIR__ . '/../../_auth_open.php'; ?>
    <p>Přihlásíte se jako <strong><?= e($name) ?></strong>.</p>
    <form method="post" action="<?= url('/prihlaseni/odkaz/' . $token) ?>" class="form">
      <?= csrf_field() ?>
      <button class="btn btn-big" type="submit">Přihlásit se</button>
    </form>
    <p class="hint">Odkaz platí jen jednou. Pokud jste o přihlášení nežádali, stránku zavřete.</p>
<?php require __DIR__ . '/../../_auth_close.php'; ?>
