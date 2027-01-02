<?php /* Oprava – formulář a detail. $r, $id, $errors, $suppliers, $units, $contracts, $planItems, $files, $invoices (null = bez modulu výdajů), $ticket, $offers a $choice (výběr dodavatele, _nabidky.php), $p (postup opravy, opr_postup_data; null = nová). */
$money = fn($v) => (float) $v ? str_replace('.', ',', (string) round((float) $v, 2)) : ''; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/opravy') ?>">← Opravy a pojistné události</a></p>
  <header class="page-head"><h1><?= e($title) ?></h1><?= help_link('velka-oprava') ?></header>
  <?php if ($ticket): ?><p class="hint">Založeno ze závady <a href="<?= url('/admin/zavady?f=vse#z' . (int) $ticket['id']) ?>">„<?= e($ticket['subject']) ?>“</a> (<?= e(mb_strtolower(TICKET_STATUS[$ticket['status']] ?? '')) ?>).</p><?php endif ?>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($p) { require __DIR__ . '/_postup.php'; } ?>
  <form method="post" class="card form" action="<?= url($id ? '/admin/opravy/' . $id : '/admin/opravy/nova') ?>">
    <?= csrf_field() ?>
    <label>Oprava <input type="text" name="title" value="<?= e($r['title']) ?>" required maxlength="191" placeholder="Např. Výměna stoupačky ve 3. patře"></label>
    <label>Popis <textarea name="description" rows="4" maxlength="5000"><?= e($r['description']) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=description]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
    <div class="form-row">
      <?php if ($suppliers): ?><label>Dodavatel z evidence <select name="supplier_id"><option value="0">– jiný (vyplňte vedle) –</option><?php foreach ($suppliers as $sid => $sname): ?><option value="<?= (int) $sid ?>"<?= (int) $r['supplier_id'] === (int) $sid ? ' selected' : '' ?>><?= e($sname) ?></option><?php endforeach ?></select></label><?php endif ?>
      <label><?= $suppliers ? 'nebo jiný dodavatel' : 'Dodavatel' ?> <input type="text" name="supplier_name" value="<?= e($r['supplier_name']) ?>" maxlength="191"></label>
    </div>
    <div class="form-row">
      <label>Stav <select name="status"><?php foreach (OPR_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $r['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Objednáno dne <input type="date" name="ordered_on" value="<?= e($r['ordered_on']) ?>"></label>
      <label>Hotovo dne <input type="date" name="done_on" value="<?= e($r['done_on']) ?>"></label>
    </div>
    <div class="form-row">
      <label>Odhad ceny (Kč) <input type="text" id="opr-odhad" name="estimate" inputmode="decimal" value="<?= e($money($r['estimate'])) ?>"></label>
      <label>Skutečná cena (Kč) <input type="text" name="cost" inputmode="decimal" value="<?= e($money($r['cost'])) ?>"></label>
    </div>
    <p class="hint">Částky, jak je fakturuje dodavatel. Stav „Hotovo“ bez data dokončení uloží dnešní datum.</p>
    <fieldset>
      <legend>Dotčené jednotky</legend>
      <?php if (!$units): ?><p class="hint">Dům zatím nemá jednotky.</p><?php else: ?>
      <p class="hint">Nechte prázdné, pokud jde jen o společné části domu. U zaškrtnutých jednotek se oprava zobrazí v jejich historii.</p>
      <label>Hledat jednotku <input type="search" data-filter="#opr-units" placeholder="Číslo jednotky…"></label>
      <div class="pick" id="opr-units">
        <?php foreach ($units as $u): ?><label class="check"><input type="checkbox" name="units[]" value="<?= (int) $u['id'] ?>"<?= in_array((int) $u['id'], $r['units'], true) ? ' checked' : '' ?>> <span><?= e(unit_name($u)) ?><?= $u['owner_note'] !== '' ? ' <small>' . e($u['owner_note']) . '</small>' : '' ?></span></label><?php endforeach ?>
      </div>
      <?php endif ?>
    </fieldset>
    <?php if ($planItems): ?>
    <fieldset>
      <legend>Plán oprav</legend>
      <label>Položka plánu, které se oprava týká <select name="plan_repair_id"><option value="0">– žádná –</option><?php foreach ($planItems as $pid => $pname): ?><option value="<?= (int) $pid ?>"<?= (int) $r['plan_repair_id'] === (int) $pid ? ' selected' : '' ?>><?= e($pname) ?></option><?php endforeach ?></select></label>
      <label class="check"><input type="checkbox" name="plan_close" value="1"<?= !empty($r['plan_close']) ? ' checked' : '' ?>> <span>Po uložení se stavem „Hotovo“ označit položku plánu jako hotovou <small>Fond oprav ji pak už nepočítá mezi plánované náklady.</small></span></label>
    </fieldset>
    <?php endif ?>
    <fieldset class="opr-claim">
      <legend>Pojistná událost</legend>
      <label class="check"><input type="checkbox" name="is_claim" value="1"<?= (int) $r['is_claim'] ? ' checked' : '' ?>> <span>Škodu uplatňujeme u pojišťovny</span></label>
      <?php if ($contracts): ?><label>Pojistná smlouva <select name="contract_id"><option value="0">– vyplním ručně –</option><?php foreach ($contracts as $cid => $c): ?><option value="<?= (int) $cid ?>"<?= (int) $r['contract_id'] === (int) $cid ? ' selected' : '' ?>><?= e($c['title'] . ($c['number'] !== '' ? ' · č. ' . $c['number'] : '')) ?></option><?php endforeach ?></select></label>
      <p class="hint">Pojišťovnu a číslo smlouvy web doplní ze Smluv a pojištění, pokud je nevyplníte.</p><?php endif ?>
      <div class="form-row">
        <label>Pojišťovna <input type="text" name="insurer" value="<?= e($r['insurer']) ?>" maxlength="191"></label>
        <label>Číslo pojistné smlouvy <input type="text" name="policy_no" value="<?= e($r['policy_no']) ?>" maxlength="80"></label>
      </div>
      <div class="form-row">
        <label>Číslo škody <input type="text" name="claim_no" value="<?= e($r['claim_no']) ?>" maxlength="80"></label>
        <label>Nahlášeno dne <input type="date" name="reported_on" value="<?= e($r['reported_on']) ?>"></label>
        <label>Stav <select name="claim_status"><?php foreach (OPR_CLAIM_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= ($r['claim_status'] ?: 'nahlaseno') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      </div>
      <div class="form-row">
        <label>Plnění pojišťovny (Kč) <input type="text" name="payout" inputmode="decimal" value="<?= e($money($r['payout'])) ?>"></label>
        <label>Spoluúčast (Kč) <input type="text" name="deductible" inputmode="decimal" value="<?= e($money($r['deductible'])) ?>"></label>
      </div>
    </fieldset>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit opravu</button><a class="btn btn-ghost" href="<?= url('/admin/opravy') ?>">Zpět na přehled</a></div>
  </form>

  <?php if ($id): ?>
  <?php if (opr_offers_editable($r) || $offers || ($choice['inquiry'] ?? '') !== '') { require __DIR__ . '/_nabidky.php'; } ?>
  <section class="card" id="prilohy" aria-labelledby="opr-files-h">
    <h2 id="opr-files-h">Přílohy</h2>
    <?php if ($files): ?><ul class="plain-list">
      <?php foreach ($files as $f): ?><li><span class="tag"><?= e(OPR_FILE_KINDS[$f['kind']] ?? 'Jiné') ?></span> <a href="<?= url('/admin/opravy/soubor/' . (int) $f['id']) ?>" target="_blank" rel="noopener"><?= e($f['original_name']) ?></a> <small class="muted"><?= cz_date(substr((string) $f['uploaded_at'], 0, 10)) ?></small>
        <form method="post" action="<?= url('/admin/opravy/' . $id . '/soubor/' . (int) $f['id'] . '/smazat') ?>" class="inline-form" data-confirm="Smazat přílohu <?= e($f['original_name']) ?>?"><?= csrf_field() ?><button class="link-danger" type="submit">smazat</button></form></li>
      <?php endforeach ?></ul>
    <?php else: ?><p class="muted">Zatím žádné přílohy. Nahrajte nabídku dodavatele, předávací protokol nebo fotografie.</p><?php endif ?>
    <form method="post" enctype="multipart/form-data" action="<?= url('/admin/opravy/' . $id . '/soubor') ?>" class="form">
      <?= csrf_field() ?>
      <div class="form-row">
        <label>Druh <select name="kind"><?php foreach (OPR_FILE_KINDS as $k => $label): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach ?></select></label>
        <label>Soubory <input type="file" name="files[]" multiple required accept=".<?= implode(',.', ALLOWED_EXT) ?>"></label>
      </div>
      <p class="hint">Přílohy vidí jen správci webu a kontrolní komise.</p>
      <div class="actions"><button class="btn btn-small" type="submit">Nahrát přílohy</button></div>
    </form>
  </section>
  <?php if ($invoices !== null): ?>
  <section class="card" aria-labelledby="opr-inv-h">
    <h2 id="opr-inv-h">Faktury k opravě</h2>
    <?php if ($invoices): ?><ul class="plain-list"><?php foreach ($invoices as $v): ?><li><a href="<?= url('/admin/vydaje/' . (int) $v['id']) ?>"><?= e($v['number'] !== '' ? 'Faktura ' . $v['number'] : 'Faktura') ?></a> · <?= modf_money((float) $v['amount'], 2) ?> · <?= cz_date($v['issued_on']) ?> · <?= e(VYD_STATUS[$v['status']] ?? '') ?></li><?php endforeach ?></ul>
      <p>Fakturováno celkem: <strong><?= modf_money(array_sum(array_map(fn($v) => (float) $v['amount'], $invoices)), 2) ?></strong></p>
    <?php else: ?><p class="muted">K opravě zatím není zapsaná žádná faktura.</p><?php endif ?>
    <p><a class="btn btn-small btn-ghost" href="<?= url('/admin/vydaje/nova?oprava=' . $id) ?>">+ Zapsat fakturu k opravě</a></p>
  </section>
  <?php endif ?>
  <form method="post" action="<?= url('/admin/opravy/' . $id . '/smazat') ?>" data-confirm="Smazat opravu i s přílohami a nabídkami firem?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat opravu</button></form>
  <?php endif ?>
</div>
