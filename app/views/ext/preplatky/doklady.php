<?php /* Doklady nahrané do hlídače přeplatků. $docs = hlp_docs(). */
$ro = is_audit();
$num = fn($v) => $v ? str_replace('.', ',', (string) $v) : '';
$by = fn(string $s) => array_values(array_filter($docs, fn($d) => $d['state'] === $s));
$link = fn(array $d) => $d['filename'] !== '' ? '<a href="' . url('/admin/preplatky/soubor/' . $d['id']) . '" target="_blank" rel="noopener">' . e($d['original_name']) . '</a>' : e($d['original_name']);
$wait = count($by('ceka'));
$fields = function (array $d) use ($num) { $x = $d['data']; $n = 'd[' . $d['id'] . ']'; ?>
      <div class="form-row">
        <label>Druh <select name="<?= $n ?>[kind]"><?php foreach (['faktura' => 'Faktura', 'smlouva' => 'Smlouva', 'jine' => 'Vyberte'] as $k => $l): ?><option value="<?= $k ?>"<?= $x['kind'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label>
        <label>Služba <select name="<?= $n ?>[service]"><?php foreach (HLP_SERVICES as $k => $l): ?><option value="<?= $k ?>"<?= $x['service'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
      </div>
      <label>Dodavatel <input type="text" name="<?= $n ?>[supplier]" maxlength="190" value="<?= e($x['supplier']) ?>"></label>
      <input type="hidden" name="<?= $n ?>[ico]" value="<?= e($x['ico']) ?>">
      <div class="form-row">
        <label>Cena bez DPH (Kč) <input type="text" name="<?= $n ?>[net]" inputmode="decimal" value="<?= e($num($x['net'])) ?>"></label>
        <label>Cena s DPH (Kč) <input type="text" name="<?= $n ?>[gross]" inputmode="decimal" value="<?= e($num($x['gross'])) ?>"></label>
        <label>Cena ve smlouvě platí <select name="<?= $n ?>[price_period]"><option value="">jde o fakturu</option><?php foreach (MODF_PRICE_PERIODS as $k => $l): ?><option value="<?= $k ?>"<?= $x['price_period'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
      </div>
      <div class="form-row">
        <label>Číslo dokladu <input type="text" name="<?= $n ?>[number]" maxlength="60" value="<?= e($x['number']) ?>"></label>
        <label>Datum <input type="date" name="<?= $n ?>[date]" value="<?= e($x['date']) ?>"></label>
      </div>
      <div class="form-row">
        <label>Fakturováno od <input type="date" name="<?= $n ?>[period_from]" value="<?= e($x['period_from']) ?>"></label>
        <label>Fakturováno do <input type="date" name="<?= $n ?>[period_to]" value="<?= e($x['period_to']) ?>"></label>
        <label>Počet výtahů <input type="text" name="<?= $n ?>[lifts]" inputmode="numeric" maxlength="2" value="<?= $x['lifts'] ?: '' ?>"></label>
      </div>
<?php }; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/preplatky') ?>">← Hlídač přeplatků</a></p>
  <header class="page-head"><h1>Nahrané doklady</h1><?php if ($by('navrh')): ?><p class="lead">AI údaje opsala z dokladů. Zkontrolujte hlavně cenu a období a uložte je.</p><?php endif ?></header>
  <?php if (!$docs): ?><p class="empty">Zatím tu žádný doklad není.</p><?php endif ?>
  <?php if ($wait && !$ro): ?><form method="post" class="callout"><?= csrf_field() ?><input type="hidden" name="action" value="read"><p>Ještě nepřečtené doklady: <?= $wait ?>.</p><div class="actions"><button class="btn btn-small" type="submit">Pokračovat ve čtení</button></div></form><?php endif ?>
  <?php if ($by('navrh')): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
    <?php foreach ($by('navrh') as $d): ?><fieldset class="card form"<?= $ro ? ' disabled' : '' ?>><legend class="sr-only"><?= e($d['original_name']) ?></legend>
      <p><strong><?= $link($d) ?></strong></p>
      <?php if ($m = hlp_missing($d['data'])): ?><p class="is-neg"><?= e($m) ?></p><?php endif ?>
      <?php if ($d['data']['note'] !== ''): ?><p class="hint">Poznámka AI: <?= e($d['data']['note']) ?></p><?php endif ?>
      <?php $fields($d) ?></fieldset><?php endforeach ?>
    <?php if (!$ro): ?><div class="actions"><button class="btn btn-big" type="submit">Uložit a porovnat</button></div><?php endif ?>
  </form>
  <?php endif ?>
  <?php if ($docs): ?>
  <section class="card" aria-labelledby="hlp-dok-h"><h2 id="hlp-dok-h">Všechny soubory</h2>
    <ul class="plain-list"><?php foreach ($docs as $d): $x = $d['data']; ?><li><?= $link($d) ?> <small class="muted"><?= ['ceka' => 'čeká na přečtení', 'chyba' => 'nepřečteno', 'navrh' => 'ke kontrole'][$d['state']] ?? e(trim($x['supplier'] . ' · ' . HLP_SERVICES[$x['service']] . ' · ' . ($x['net'] ? modf_money($x['net']) . ' bez DPH' : modf_money((float) $x['gross'])))) ?></small>
      <?php if ($d['note'] !== ''): ?><br><small class="is-neg"><?= e($d['note']) ?></small><?php endif ?>
      <?php if (!$ro): ?><br><?php if ($d['state'] === 'chyba' && rzd_on()): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="again"><input type="hidden" name="doc" value="<?= e($d['id']) ?>"><button class="link-btn" type="submit">přečíst znovu</button></form> <?php endif ?>
      <form method="post" class="inline-form" data-confirm="Smazat doklad „<?= e($d['original_name']) ?>“?"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="doc" value="<?= e($d['id']) ?>"><button class="link-danger" type="submit">smazat</button></form>
      <?php if ($d['state'] === 'hotovo'): ?><details><summary>Opravit údaje</summary><form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><?php $fields($d) ?><div class="actions"><button class="btn btn-small" type="submit">Uložit</button></div></form></details><?php endif ?><?php endif ?></li><?php endforeach ?></ul>
  </section>
  <?php endif ?>
</div>
