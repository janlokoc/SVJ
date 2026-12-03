<?php /* Passkey na uvítací stránce (/vitejte). */ ?>
<section class="card form" id="bez-hesla">
  <h2>Přihlašování bez hesla</h2>
  <p>Příště se můžete přihlásit <strong>otiskem prstu nebo obličejem</strong> – stejně jako odemykáte telefon. Heslo si pamatovat nemusíte a nejde ho vylákat na podvodném webu.</p>
  <form method="post" action="<?= url('/muj-ucet/passkey') ?>" data-passkey-register data-options="<?= url('/muj-ucet/passkey/volby') ?>" hidden>
    <?= csrf_field() ?><input type="hidden" name="client"><input type="hidden" name="attestation"><input type="hidden" name="back" value="vitejte"><input type="hidden" name="name" value="">
    <?php if (passkey_needs_password()): ?><label>Současné heslo (z bezpečnostních důvodů) <input type="password" name="current_password" autocomplete="current-password" required></label><?php endif ?>
    <button class="btn btn-big" type="submit">Zapnout přihlášení otiskem nebo obličejem</button>
  </form>
  <p class="hint" data-passkey-unsupported>Tento prohlížeč přihlášení otiskem neumí – nevadí, přihlásíte se heslem. Zapnout ho můžete později v Můj účet.</p>
  <script src="<?= e(asset('passkey.js')) ?>" defer></script>
</section>
