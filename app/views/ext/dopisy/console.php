<?php /** Dopisy výborům: nová zásilka a přehled. @var array $batches @var array $errors @var array $in @var bool $ready */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Dopisy výborům</h1></header>
  <p class="lead">Jeden dopis pošlete na celý seznam adres. Vytiskne ho a doručí Česká pošta, odesílatelem jste Vy. Dokud zásilku nepotvrdíte, nic neodejde.</p>
  <?php if (!$ready): ?><p class="callout">Účet u České pošty zatím není nastavený. Zásilku si připravíte a zkontrolujete, odeslat půjde až potom. Postup je v <a href="<?= url('/zarizeni') ?>">Co je potřeba zařídit</a>.</p><?php endif ?>
  <?php foreach ($errors as $err): ?><p class="flash flash-error" role="alert"><?= e($err) ?></p><?php endforeach ?>
  <form method="post" enctype="multipart/form-data" class="card form"><?= csrf_field() ?>
    <h2>Nová zásilka</h2>
    <label>Název zásilky <input name="title" required maxlength="120" value="<?= e($in['title']) ?>" placeholder="Žádost o názor, leden"></label>
    <label>Dopis (PDF, nejvýš <?= DOPIS_MAX_SHEETS ?> listů) <input type="file" name="pdf" accept="application/pdf,.pdf" required></label>
    <label>Adresy (CSV) <input type="file" name="csv" accept=".csv,text/csv" required></label>
    <p class="hint">První řádek: Název; K rukám; Ulice; Město; PSČ; IČO; Oslovení. Adresa se vytiskne na obálku, do dopisu ji nedávejte. Podle IČO web pozná, který dům si otevřel svůj QR kód. Oslovení napište celé („Vážená paní předsedkyně Vzorová“). Kde bude prázdné, dopis osloví celý výbor.</p>
    <label>Druh dopisu <select name="type"><?php foreach (DOPIS_TYPES as $k => $t): ?><option value="<?= $k ?>"<?= $in['type'] === $k ? ' selected' : '' ?>><?= e($t[0]) ?></option><?php endforeach ?></select></label>
    <button class="btn" type="submit">Zkontrolovat adresy</button>
  </form>
  <?php if ($batches): ?>
  <section class="card"><h2>Zásilky</h2>
    <table class="table"><thead><tr><th>Zásilka</th><th>Vytvořeno</th><th class="num">Adres</th><th>Stav</th></tr></thead><tbody>
    <?php foreach ($batches as $b): ?><tr>
      <td data-label="Zásilka"><a href="<?= url('/posta/' . (int) $b['id']) ?>"><strong><?= e($b['title']) ?></strong></a></td>
      <td data-label="Vytvořeno"><?= cz_datetime($b['created_at']) ?></td>
      <td data-label="Adres" class="num"><?= (int) $b['total'] ?></td>
      <td data-label="Stav"><?= $b['confirmed_at'] === '' ? 'návrh, nic neodešlo' : 'předáno ' . (int) $b['sent'] . ($b['waiting'] ? ', čeká ' . (int) $b['waiting'] : '') . ($b['failed'] ? ', neodesláno ' . (int) $b['failed'] : '') ?></td>
    </tr><?php endforeach ?></tbody></table>
    <p class="hint">Zásilky i s adresami po roce mažeme.</p>
  </section>
  <?php endif ?>
</div>
