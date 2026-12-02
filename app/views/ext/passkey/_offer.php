<?php /* Nabídka passkey po přihlášení heslem. $path */ ?>
<div class="wrap"><div class="card pk-offer" data-pk-offer>
  <form method="post" action="<?= url('/muj-ucet/passkey') ?>" data-passkey-register data-options="<?= url('/muj-ucet/passkey/volby') ?>" hidden>
    <?= csrf_field() ?><input type="hidden" name="client"><input type="hidden" name="attestation"><input type="hidden" name="back" value="<?= e($path) ?>"><input type="hidden" name="name" value="<?= e(function_exists('push_device_name') ? push_device_name((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) : '') ?>">
    <p><strong>Přihlašovat se příště Face ID nebo otiskem prstu?</strong> Bez hesla – stejně jako odemykáte telefon.</p>
    <p class="actions"><button class="btn" type="submit">Zapnout</button>
      <button class="btn btn-ghost" type="submit" formaction="<?= url('/muj-ucet/passkey/neptat') ?>" formnovalidate data-pk-skip>Teď ne</button></p>
  </form>
  <script src="<?= e(asset('passkey.js')) ?>" defer></script>
</div></div>
