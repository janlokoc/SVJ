<?php /* Passkeys v Můj účet. $u, $keys */ ?>
<section class="household" id="passkeys">
  <h2>Přihlášení otiskem prstu nebo obličejem</h2>
  <div class="card form">
    <p>S passkey se přihlásíte bez hesla – otiskem prstu, obličejem nebo PINem telefonu či počítače. Je bezpečnější než heslo: nejde uhodnout ani vylákat na podvodném webu.</p>
    <?php if ($keys): ?>
      <ul>
        <?php foreach ($keys as $k): ?><li><strong><?= e($k['name']) ?></strong> <small class="muted">přidáno <?= cz_date(substr($k['created_at'], 0, 10)) ?><?= $k['last_used'] !== '' ? ', naposledy ' . cz_date(substr($k['last_used'], 0, 10)) : '' ?></small>
          <form method="post" action="<?= url('/muj-ucet/passkey/odebrat') ?>" class="inline-form" data-confirm="Odebrat passkey „<?= e($k['name']) ?>“?"><?= csrf_field() ?><input type="hidden" name="cred" value="<?= e($k['cred_id']) ?>"><button class="link-danger" type="submit">Odebrat passkey</button></form></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <form method="post" action="<?= url('/muj-ucet/passkey') ?>" class="form" data-passkey-register data-options="<?= url('/muj-ucet/passkey/volby') ?>" hidden>
      <?= csrf_field() ?><input type="hidden" name="client"><input type="hidden" name="attestation">
      <?php if (passkey_needs_password()): ?><label>Současné heslo (z bezpečnostních důvodů) <input type="password" name="current_password" autocomplete="current-password" required></label><?php endif ?>
      <label>Název zařízení (pro Vaši orientaci) <input type="text" name="name" maxlength="60" placeholder="např. Telefon, Notebook"></label>
      <div class="actions"><button class="btn" type="submit">Přidat passkey na tomto zařízení</button></div>
    </form>
    <p class="hint" data-passkey-unsupported>Tento prohlížeč passkeys nepodporuje. Zkuste aktuální Chrome, Edge, Safari nebo Firefox.</p>
    <script src="<?= e(asset('passkey.js')) ?>" defer></script>
  </div>
</section>
