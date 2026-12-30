<?php /* Opis dokladů vlastním AI asistentem výboru, bez kreditu. $new = právě vytvořený klíč, $key = aktivní klíč, $prompt = zadání. */
$ro = is_audit(); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/preplatky') ?>">← Hlídač přeplatků</a></p>
  <header class="page-head"><h1>Vlastní AI asistent</h1>
    <p class="lead">Faktury a smlouvy opíše Váš asistent, třeba Claude nebo ChatGPT. Kredit se nečerpá, porovnání udělá web.</p></header>
  <section class="card"><h2>1. Připojte asistenta</h2>
    <?php if ($new !== ''): ?>
    <p>V asistentovi přidejte vlastní konektor (MCP server) s touto adresou. Zobrazíme ji jen teď a platí 24 hodin. Je v ní klíč, nikomu ji neposílejte.</p>
    <p><input type="text" class="join-url" value="<?= e(absolute_url('/mcp/' . $new)) ?>" readonly data-select-all aria-label="Adresa pro asistenta"></p>
    <div class="actions"><button class="btn" type="button" data-copy="<?= e(absolute_url('/mcp/' . $new)) ?>">Zkopírovat adresu</button></div>
    <?php else: ?>
    <p><?= $key ? 'Asistent má přístup do ' . e(cz_datetime($key['expires_at'])) . '. Adresu jsme už ukázali; když ji nemáte, vytvořte novou a stará přestane platit.' : 'Web vytvoří adresu, přes kterou asistent smí jen poslat opis dokladů. Nic jiného na webu neuvidí ani nezmění.' ?></p>
    <?php endif ?>
    <?php if (!$ro): ?><div class="actions"><?php if ($new === ''): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="key"><button class="btn" type="submit"><?= $key ? 'Vytvořit novou adresu' : 'Vytvořit adresu' ?></button></form><?php endif ?>
      <?php if ($key): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="revoke"><button class="btn btn-ghost" type="submit">Odpojit asistenta</button></form><?php endif ?></div><?php endif ?>
  </section>
  <section class="card"><h2>2. Pošlete mu doklady</h2>
    <p>Zkopírujte zadání, vložte ho asistentovi a přiložte faktury a smlouvy.</p>
    <textarea rows="8" readonly data-select-all aria-label="Zadání pro asistenta"><?= e($prompt) ?></textarea>
    <div class="actions"><button class="btn" type="button" data-copy="<?= e($prompt) ?>">Zkopírovat zadání</button></div>
    <p class="hint">Doklady čte služba, kterou používáte Vy, podle jejích podmínek.</p>
  </section>
  <section class="card"><h2>3. Zkontrolujte opis</h2>
    <p>Až asistent skončí, najdete údaje v <a href="<?= url('/admin/preplatky/doklady') ?>">nahraných dokladech</a>. Do porovnání se počítají až po Vašem uložení.</p></section>
</div>
