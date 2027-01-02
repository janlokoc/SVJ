<?php /* Hlídač přeplatků. $rows = hlp_rows(), $open = otevřené nálezy, $closed = hlp_states(), $lifts, $todo = doklady ke kontrole, $saved. */
$ro = is_audit();
$total = hlp_total($open);
$once = (float) array_sum(array_column($open, 'once'));
$free = $ro ? 0 : hlp_free_left();
$note = $ro || $free ? '' : ai_budget_note('Z faktur a smluv opíše dodavatele, období a cenu.');
$v = HLP_VYTAH; ?>
<div class="wrap page">
  <header class="page-head"><h1>Hlídač přeplatků</h1>
    <p class="lead">Najde zdražení proti loňsku, fakturu vyšší než smlouva a službu účtovanou dvakrát. Servis výtahu porovná s jinými budovami.</p></header>
  <?php if ($rows): ?>
  <div class="dash-tiles">
    <div class="dash-tile"><span class="dash-num"><?= modf_money($total) ?></span><span class="dash-label">možná úspora ročně</span></div>
    <?php if ($once): ?><div class="dash-tile"><span class="dash-num"><?= modf_money($once) ?></span><span class="dash-label">možná zaplaceno dvakrát</span></div><?php endif ?>
    <?php if ($saved): ?><div class="dash-tile"><span class="dash-num"><?= modf_money($saved) ?></span><span class="dash-label">už ušetřeno ročně</span></div><?php endif ?>
  </div>
  <?php endif ?>
  <?php if ($todo): ?><p class="callout"><a href="<?= url('/admin/preplatky/doklady') ?>">Zkontrolujte nahrané doklady (<?= $todo ?>)</a>. Do porovnání se počítají až po uložení.</p><?php endif ?>

  <?php foreach ($open as $f): $sid = str_replace(':', '-', $f['key']); ?>
  <section class="card hlp-nalez" aria-labelledby="<?= $sid ?>">
    <p class="hlp-castka"><?= $f['year'] ? 'až ' . modf_money($f['year']) . ' <small>ročně</small>' : modf_money($f['once']) . ' <small>jednou</small>' ?></p>
    <h2 id="<?= $sid ?>"><?= e($f['title']) ?></h2>
    <p class="muted"><?= e($f['supplier']) ?> · <?= e(HLP_SERVICES[$f['service']]) ?></p>
    <p><?= e($f['text']) ?></p>
    <p><small><?php foreach ($f['rows'] as $i => $r): ?><?= $i ? ' · ' : 'Doklady: ' ?><?php $label = ($r['kind'] === 'smlouva' ? 'smlouva' : 'faktura') . ($r['number'] !== '' ? ' ' . $r['number'] : '') . ($r['date'] !== '' ? ' z ' . cz_date($r['date']) : ''); ?><?php if ($r['href'] !== ''): ?><a href="<?= url($r['href']) ?>"<?= $r['source'] === 'soubor' ? ' target="_blank" rel="noopener"' : '' ?>><?= e($label) ?></a><?php else: ?><?= e($label) ?><?php endif ?><?php endforeach ?></small></p>
    <?php if (!$ro): ?>
    <div class="actions"><a class="btn btn-small" href="<?= url('/admin/preplatky/dopis/' . $f['key']) ?>">Napsat dodavateli</a>
      <form method="post" class="inline-form" action="<?= url('/admin/preplatky/vyridit') ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($f['key']) ?>"><input type="hidden" name="state" value="vporadku"><button class="btn btn-small btn-ghost" type="submit">Je to v pořádku</button></form></div>
    <details><summary>Už je to vyřešené</summary>
      <form method="post" class="form" action="<?= url('/admin/preplatky/vyridit') ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($f['key']) ?>"><input type="hidden" name="state" value="vyreseno">
        <label>Kolik dům ušetří za rok (Kč) <input type="text" name="saved" inputmode="numeric" maxlength="12" placeholder="nemusíte vyplnit"></label>
        <div class="actions"><button class="btn btn-small" type="submit">Uložit úsporu</button></div></form></details>
    <?php endif ?>
  </section>
  <?php endforeach ?>
  <?php if ($rows && !$open && !$todo): ?><p class="card">V dokladech, které web zná, jsme žádný přeplatek nenašli. Hlídač zkontroluje i každou další fakturu.</p><?php endif ?>

  <?php if (!$ro): ?>
  <section class="card" id="nahrat" aria-labelledby="hlp-up-h">
    <h2 id="hlp-up-h">Přidat faktury a smlouvy</h2>
    <?= $note ?>
    <?php if (($freeNote = ai_free_note('docs')) !== ''): ?><p class="note">Prvních <?= HLP_FREE_DOCS ?> dokladů přečteme zdarma. <?= e($freeNote) ?></p><?php endif ?>
    <?php if ($note === '' && rzd_on()): ?>
    <form method="post" enctype="multipart/form-data" class="form" action="<?= url('/admin/preplatky/nahrat') ?>"><?= csrf_field() ?>
      <label>Soubory nebo fotky <input type="file" name="doc[]" multiple required accept=".<?= implode(',.', array_keys(RZD_TYPES)) ?>"></label>
      <p class="hint">Nejvíc ukáže letošní a loňská faktura od stejné firmy a smlouva k nim. AI (Claude od Anthropic) z nich opíše údaje, Vy je zkontrolujete.<?= $free ? ' <strong>Prvních ' . HLP_FREE_DOCS . ' dokladů přečteme zdarma</strong>, zbývá ' . $free . '.' : '' ?><?= shop_shown() ? ($free ? ' Další se platí' : ' Platí se') . ' z kreditu služeb podle počtu stran.' : '' ?></p>
      <div class="actions"><button class="btn" type="submit">Nahrát a přečíst</button></div>
    </form>
    <?php elseif ($note === ''): ?><p>Čtení nahraných dokladů je teď vypnuté. Nové faktury proto zapište do Faktur a výdajů.</p>
    <?php endif ?>
    <p>Máte vlastního AI asistenta, třeba Claude nebo ChatGPT? <a href="<?= url('/admin/preplatky/asistent') ?>">Nechte doklady opsat jeho</a>, kredit k tomu nepotřebujete.</p>
    <p class="hint">Faktury z části <a href="<?= url('/admin/vydaje') ?>">Faktury a výdaje</a> a smlouvy z části <a href="<?= url('/admin/smlouvy') ?>">Smlouvy a pojištění</a> hlídač zná sám, znovu je nenahrávejte.<?php if ($docs): ?> <a href="<?= url('/admin/preplatky/doklady') ?>">Nahrané doklady (<?= $docs ?>)</a><?php endif ?></p>
  </section>
  <?php endif ?>

  <section class="card" aria-labelledby="hlp-lift-h">
    <h2 id="hlp-lift-h">Kolik stojí servis výtahu jinde</h2>
    <?php foreach ($lifts as $l): ?><p><strong><?= e($l['row']['supplier']) ?>:</strong> platíte <?= modf_money($l['price']) ?> za výtah měsíčně bez DPH<?= $l['price'] > $v['q3'] ? ', víc než u tří čtvrtin srovnávaných výtahů.' : ($l['price'] < $v['q1'] ? ', to patří k nejnižším cenám.' : ', to je obvyklá cena.') ?></p><?php endforeach ?>
    <p>Polovina výtahů stojí <?= modf_money($v['q1']) ?> až <?= modf_money($v['q3']) ?> měsíčně bez DPH, prostřední cena je <?= modf_money($v['median']) ?>.</p>
    <p class="hint">Vychází z <?= $v['n'] ?> cen v <?= $v['contracts'] ?> smlouvách obcí, úřadů, škol a dalších veřejných institucí, které jsme přečetli ve státním <a href="https://smlouvy.gov.cz/" target="_blank" rel="noopener">registru smluv</a> (stav <?= cz_date($v['as_of']) ?>). Rozsah servisu se v nich liší, berte to jako orientaci.<?= $lifts ? '' : ' Pro srovnání nahrajte fakturu nebo smlouvu, kde je počet výtahů a cena bez DPH.' ?></p>
  </section>

  <?php if ($closed): ?>
  <details class="card"><summary>Vyřízené (<?= count($closed) ?>)</summary>
    <ul class="plain-list"><?php foreach ($closed as $c): ?><li><?= e($c['title']) ?> <small class="muted"><?= e(HLP_STATES[$c['state']] ?? '') ?> <?= cz_date(substr((string) $c['updated_at'], 0, 10)) ?><?= (int) $c['saved'] ? ', ušetřeno ' . modf_money((int) $c['saved']) . ' ročně' : '' ?></small>
      <?php if (!$ro): ?><form method="post" class="inline-form" action="<?= url('/admin/preplatky/vratit') ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($c['fkey']) ?>"><button class="link-btn" type="submit">vrátit mezi otevřené</button></form><?php endif ?></li><?php endforeach ?></ul></details>
  <?php endif ?>
</div>
