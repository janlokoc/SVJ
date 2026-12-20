<div class="wrap page auth"><div class="card auth-card">
  <h1>Pokračujeme do domu</h1>
  <p>Jste přihlášeni do partnerského portálu. Otevíráme administraci domu<?= $house !== '' ? ' <strong>' . e($house) . '</strong>' : '' ?>.</p>
  <p><a class="btn btn-big" href="<?= e($go) ?>">Otevřít dům<?= $house !== '' ? ' ' . e($house) : '' ?></a></p>
  <p class="muted"><a href="<?= url('/prehled') ?>">Zůstat v partnerském portálu</a></p>
</div></div>
