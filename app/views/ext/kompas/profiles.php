<?php $k = $GLOBALS['KOMPAS']; ?>
<section class="k-card">
  <h1>Profily dětí</h1>
  <?php if (!$k['children']): ?><p>Začněte tím, že přidáte profil dítěte. Stačí křestní jméno nebo přezdívka.</p><?php endif ?>
  <?php foreach ($k['children'] as $c): ?>
  <div class="k-profile" id="profil-<?= (int) $c['id'] ?>">
    <form method="post" action="/kompas/profily" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="upravit"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      <label>Jméno <input type="text" name="jmeno" value="<?= e($c['name']) ?>" maxlength="30" required></label>
      <label>Cíl bodů ze 100 <input type="number" name="cil" value="<?= (int) $c['target'] ?>" min="1" max="100" required></label>
      <button class="k-btn k-btn-2" type="submit">Uložit profil</button>
    </form>
    <details class="details-action"><summary>Smazat profil <?= e($c['name']) ?></summary>
      <form method="post" action="/kompas/profily" class="k-form"><?= csrf_field() ?><input type="hidden" name="akce" value="smazat"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <label class="k-check"><input type="checkbox" name="potvrdit" value="1" required> Opravdu smazat profil <?= e($c['name']) ?> se všemi odpověďmi a výsledky. Nejde to vrátit.</label>
        <button class="k-btn k-btn-danger" type="submit">Smazat profil</button>
      </form>
    </details>
  </div>
  <?php endforeach ?>
  <?php if (count($k['children']) < KOMPAS_MAX_CHILDREN): ?>
  <h2>Přidat profil</h2>
  <form method="post" action="/kompas/profily" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="pridat">
    <label>Jméno nebo přezdívka <input type="text" name="jmeno" maxlength="30" required></label>
    <label>Cíl bodů ze 100 <input type="number" name="cil" value="70" min="1" max="100" required></label>
    <button class="k-btn" type="submit">Přidat profil</button>
  </form>
  <?php endif ?>
</section>
<section class="k-card" id="odkazy">
  <h2>Odkaz pro dítě</h2>
  <p>Dítě nepotřebuje e-mail ani heslo. Vytvořte mu odkaz a otevřete ho na jeho telefonu nebo počítači (pošlete si ho třeba zprávou). Zařízení zůstane přihlášené <?= KOMPAS_REMEMBER_DAYS ?> dní; dítě uvidí jen svůj trénink, testy a přehled – účet, sourozence ani mazání dat ne.</p>
  <?php if ($linkShow): ?>
  <div class="k-tip" role="status"><strong>Odkaz je vytvořený.</strong> Zkopírujte si ho teď – znovu se už neukáže (dá se ale kdykoli vytvořit nový).
    <label>Odkaz pro dítě <input type="text" readonly value="<?= e($linkShow['url']) ?>" data-select></label></div>
  <?php endif ?>
  <?php foreach ($k['children'] as $c): $has = $links[(int) $c['id']] ?? null; ?>
  <div class="kx-row"><div><strong><?= e($c['name']) ?></strong><br><small class="k-muted"><?= $has ? 'odkaz vytvořen ' . e(cz_date(substr($has, 0, 10))) : 'zatím bez odkazu' ?></small></div>
    <form method="post" action="/kompas/profily" class="kx-inlineform"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      <button class="k-btn<?= $has ? ' k-btn-2' : '' ?>" type="submit" name="akce" value="odkaz-novy"><?= $has ? 'Nový odkaz (starý přestane platit)' : 'Vytvořit odkaz' ?></button>
      <?php if ($has): ?> <button class="k-link" type="submit" name="akce" value="odkaz-zrusit">Zrušit odkaz</button><?php endif ?></form></div>
  <?php endforeach ?>
  <?php if (!$k['children']): ?><p class="k-muted">Nejdřív přidejte profil dítěte.</p><?php endif ?>
</section>
<section class="k-card" id="prihlaseni">
  <h2>Přihlášení otiskem prstu nebo obličejem</h2>
  <p>Pro Vaše přihlášení bez hesla: telefon nebo počítač Vás ověří otiskem, obličejem (Face ID) nebo svým PINem. Zapíná se na každém zařízení zvlášť.</p>
  <?php foreach ($passkeys as $pk): ?>
  <div class="kx-row"><div><strong><?= e($pk['name']) ?></strong><br><small class="k-muted">přidáno <?= e(cz_date(substr($pk['created_at'], 0, 10))) ?><?= $pk['last_used'] !== '' ? ', naposledy použito ' . e(cz_date(substr($pk['last_used'], 0, 10))) : '' ?></small></div>
    <form method="post" action="/kompas/profily" class="kx-inlineform"><?= csrf_field() ?><input type="hidden" name="akce" value="otisk-smazat"><input type="hidden" name="id" value="<?= e($pk['cred_id']) ?>"><button class="k-link" type="submit">Odebrat přihlášení</button></form></div>
  <?php endforeach ?>
  <form method="post" action="/kompas/profily" class="k-form" data-kpk="register" data-options="/kompas/otisk/novy-volby" hidden><?= csrf_field() ?><input type="hidden" name="akce" value="otisk-pridat">
    <input type="hidden" name="client"><input type="hidden" name="attestation">
    <label>Název zařízení <small>(nepovinné, např. „můj telefon“)</small> <input type="text" name="nazev" maxlength="40"></label>
    <button class="k-btn k-btn-2" type="submit">Zapnout na tomto zařízení</button>
    <p class="k-flash k-flash-info" data-kpk-msg role="status" hidden></p>
  </form>
  <p class="k-muted" data-kpk-unsupported>Tento prohlížeč přihlášení otiskem nebo obličejem neumí – použijte heslo, případně volbu „Zůstat přihlášen“ na přihlašovací stránce.</p>
</section>
<section class="k-card" id="rodice">
  <h2>Rodiče</h2>
  <p>Profily dětí můžete sdílet s druhým rodičem (případně s dalším blízkým). Každý se přihlašuje svým e-mailem a heslem a vidí stejné děti, výsledky i testy.</p>
  <?php foreach ($parents as $p): ?>
  <div class="kx-row"><div><strong><?= e($p['email']) ?></strong><?= $p['id'] === $me ? ' <small class="k-muted">(Vy)</small>' : '' ?><br><small class="k-muted"><?= $p['owner'] ? 'založil(a) profily' : 'pozvaný rodič' ?><?= $p['last_login'] ? ', naposledy přihlášen(a) ' . e(cz_date(substr((string) $p['last_login'], 0, 10))) : '' ?></small></div>
    <?php if ($me === $family && !$p['owner']): ?><form method="post" action="/kompas/profily" class="kx-inlineform" data-confirm="Odebrat rodiči <?= e($p['email']) ?> přístup k profilům dětí?"><?= csrf_field() ?><input type="hidden" name="akce" value="rodic-odebrat"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="k-link" type="submit">Odebrat přístup</button></form><?php endif ?></div>
  <?php endforeach ?>
  <?php foreach ($invites as $i): ?>
  <div class="kx-row"><div><strong><?= e($i['email']) ?></strong><br><small class="k-muted">pozvánka čeká, platí do <?= e(cz_date(date('Y-m-d', (int) $i['expires']))) ?></small></div>
    <form method="post" action="/kompas/profily" class="kx-inlineform"><?= csrf_field() ?><input type="hidden" name="akce" value="rodic-zrusit"><input type="hidden" name="email" value="<?= e($i['email']) ?>"><button class="k-link" type="submit">Zrušit pozvánku</button></form></div>
  <?php endforeach ?>
  <?php if ($parentLink): ?>
  <div class="k-tip" role="status"><strong>Pozvánku jsme poslali na <?= e($parentLink[0]) ?>.</strong> Kdyby e-mail nedorazil, pošlete tento odkaz třeba zprávou (platí 7 dní; znovu se neukáže, ale můžete poslat novou pozvánku).
    <label>Odkaz s pozvánkou <input type="text" readonly value="<?= e($parentLink[1]) ?>" data-select></label></div>
  <?php endif ?>
  <?php if (count($parents) + count($invites) < KOMPAS_MAX_PARENTS): ?>
  <form method="post" action="/kompas/profily" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="rodic-pozvat">
    <label>E-mail druhého rodiče <input type="email" name="email" maxlength="190" autocomplete="off" required></label>
    <button class="k-btn k-btn-2" type="submit">Poslat pozvánku</button>
  </form>
  <?php endif ?>
</section>
<section class="k-card">
  <h2>Účet</h2>
  <p>Přihlášen: <strong><?= e($k['account']['email']) ?></strong></p>
  <p><a class="k-btn k-btn-2" href="/kompas/export">Stáhnout všechna data (JSON)</a></p>
  <?php $shared = count($parents) > 1; ?>
  <details><summary><?= $shared ? 'Smazat můj účet' : 'Smazat účet a všechna data' ?></summary>
    <form method="post" action="/kompas/profily" class="k-form"><?= csrf_field() ?><input type="hidden" name="akce" value="smazat-ucet">
      <p><?= $shared ? 'Smaže se Vaše přihlášení. Profily dětí, odpovědi a výsledky zůstanou ostatním rodičům. Chcete-li smazat i je, smažte nejdřív profily dětí výše.' : 'Smaže se účet, všechny profily, odpovědi a výsledky. Nejde to vrátit.' ?></p>
      <label>Pro potvrzení zadejte heslo <input type="password" name="heslo" autocomplete="current-password" required></label>
      <button class="k-btn k-btn-danger" type="submit">Smazat účet</button>
    </form>
  </details>
</section>
