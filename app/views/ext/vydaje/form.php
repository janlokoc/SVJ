<?php /* Faktura – formulář a detail. $v, $id, $errors, $suppliers, $repairs, $contracts, $canApprove, $approvers. */
$amount = (float) $v['amount'] ? str_replace('.', ',', (string) round((float) $v['amount'], 2)) : '';
$approvalLocked = in_array($v['approval'], ['pending', 'approved'], true); ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/vydaje') ?>">← Faktury a výdaje</a></p>
  <h1><?= e($title) ?></h1>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($id && $v['approval'] === 'pending'): ?>
  <div class="card vyd-approve">
    <p><span class="status status-in_progress">Ke schválení</span> <?= $v['requested_name'] !== '' ? 'O schválení požádal(a) ' . e($v['requested_name']) . '.' : '' ?> Dokud faktura není schválená, nejde označit jako zaplacenou.</p>
    <?php if ($canApprove): ?><form method="post" action="<?= url('/admin/vydaje/' . $id . '/schvalit') ?>" data-confirm="Schválit fakturu na <?= e(modf_money((float) $v['amount'], 2)) ?>?"><?= csrf_field() ?><button class="btn" type="submit">Schválit fakturu</button></form>
    <?php else: ?><p class="hint">Schválit ji může: <?= e(implode(', ', array_column($approvers, 'name'))) ?>.</p><?php endif ?>
  </div>
  <?php elseif ($id && $v['approval'] === 'approved'): ?>
  <p class="hint"><span class="status status-done">Schváleno</span> <?= e($v['approved_name']) ?>, <?= cz_datetime($v['approved_at']) ?>. Změna částky, dodavatele nebo účtu pro platbu schválení zruší.</p>
  <?php endif ?>
  <?php if ($id && $v['status'] !== 'paid' && $v['approval'] !== 'pending'): ?>
  <form method="post" action="<?= url('/admin/vydaje/' . $id . '/zaplaceno') ?>" class="card form vyd-pay">
    <?= csrf_field() ?>
    <div class="form-row"><label>Zaplaceno dne <input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
      <div class="actions"><button class="btn" type="submit">Označit jako zaplacenou</button></div></div>
  </form>
  <?php endif ?>
  <?php if ($id && function_exists('fio_ready') && $v['status'] !== 'paid'): $fioOrder = fio_invoice_order($id); $fioWhy = fio_payable($v); $fioPay = fio_pay_accounts(); $fioAll = array_values(array_filter(fio_accounts(true), fn($a) => $a['number'] !== '')); ?>
  <section class="card vyd-bank" id="banka">
    <h2>Zaplatit přes banku</h2>
    <?php if ($fioOrder): ?><p><span class="status status-<?= $fioOrder['status'] === 'error' ? 'new' : 'in_progress' ?>"><?= $fioOrder['status'] === 'sent' ? 'Odesláno do banky k podpisu' : ($fioOrder['status'] === 'file' ? 'Stažen soubor příkazu' : 'Odeslání se nepovedlo') ?></span>
      <small class="muted"><?= cz_datetime($fioOrder['sent_at']) ?><?= $fioOrder['sent_by'] !== '' ? ', ' . e($fioOrder['sent_by']) : '' ?><?= $fioOrder['message'] !== '' ? ' – ' . e($fioOrder['message']) : '' ?></small></p><?php endif ?>
    <?php if ($fioWhy !== null): ?><p class="hint"><?= e($fioWhy) ?></p>
    <?php elseif (!$fioAll): ?><p class="hint">Propojte účet společenství ve Fio bance v <a href="<?= url('/admin/banka') ?>">Bankovních účtech</a> – pak sem web pošle příkaz k podpisu jedním tlačítkem.</p>
    <?php else: ?>
    <form method="post" action="<?= url('/admin/vydaje/do-banky') ?>" class="form-row"><?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= $id ?>"><input type="hidden" name="back" value="<?= $id ?>">
      <label>Z účtu <select name="account_id"><?php foreach ($fioAll as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['name']) ?><?= (int) $a['can_pay'] ? '' : ' (jen soubor)' ?></option><?php endforeach ?></select></label>
      <div class="actions"><?php if ($fioPay): ?><button class="btn" name="do" value="send" type="submit" data-confirm="Poslat příkaz na <?= e(modf_money((float) $v['amount'], 2)) ?> do Fio? Provede se, až ho podepíšete v bankovnictví.">Poslat do Fio k podpisu</button><?php endif ?>
        <button class="btn btn-ghost" name="do" value="file" type="submit">Stáhnout soubor příkazu (XML)</button></div></form>
    <p class="hint">Banka příkaz neprovede, dokud ho oprávněná osoba nepodepíše v internetovém bankovnictví nebo aplikaci Fio. Po zaplacení se faktura v Bankovních účtech sama označí jako zaplacená (podle odchozí platby). <?= help_link('fio-banka') ?></p>
    <?php endif ?>
  </section>
  <?php endif ?>
  <?php if (!empty($aiNote)): ?><p class="vyd-ai-note" role="status" data-flash><?= e($aiNote) ?></p><?php endif ?>
  <form method="post" enctype="multipart/form-data" class="card form" action="<?= url($id ? '/admin/vydaje/' . $id : '/admin/vydaje/nova') ?>">
    <?= csrf_field() ?>
    <fieldset class="vyd-file">
      <legend>Soubor faktury</legend>
      <label>Faktura (PDF, sken nebo fotka) <input type="file" name="file" accept=".<?= implode(',.', ALLOWED_EXT) ?>"></label>
      <?php if (!$id && function_exists('aifak_on') && aifak_on()): $vydAiNote = ai_budget_note('AI z nahrané faktury vyčte dodavatele, DIČ, číslo, data, částku, účet a variabilní symbol a doplní je do formuláře.'); ?>
      <?php if ($vydAiNote !== ''): ?><?= $vydAiNote ?>
      <?php else: ?><div class="vyd-ai"><button class="btn" type="submit" name="do" value="ai" formnovalidate>Vyplnit z faktury pomocí AI</button> <span class="tag tag-beta">Beta</span>
        <p class="hint">AI doplní dodavatele, DIČ, číslo, data, částku, účet a VS do prázdných polí níže. Nic se neuloží, dokud nedáte Uložit fakturu. Platí se z kreditu služeb jako ostatní AI funkce.</p></div><?php endif ?>
      <?php endif ?>
      <?php if (!empty($aiFile)): ?><p class="hint"><input type="hidden" name="ai_file" value="1">K faktuře se přiloží soubor <strong><?= e((string) $aiFile[1]) ?></strong> (nahraný pro AI). Jiný soubor ho nahradí.</p><?php endif ?>
      <?php if ($v['filename'] !== ''): ?><p class="hint">Uloženo: <a href="<?= url('/admin/vydaje/' . $id . '/soubor') ?>" target="_blank" rel="noopener"><?= e($v['original_name']) ?></a>. Nový soubor ho nahradí.
        <label class="check"><input type="checkbox" name="remove_file" value="1"> odstranit soubor</label></p><?php endif ?>
      <p class="hint"><?= !$id ? 'Soubor je nepovinný – údaje můžete vyplnit i ručně níže. ' : '' ?>Soubor faktury vidí jen správci webu, účetní a kontrolní komise.</p>
    </fieldset>
    <?php $supLabel = vyd_supplier_label($v, $suppliers); ?>
    <label>Dodavatel <input type="text" name="supplier_name" value="<?= e($supLabel) ?>" maxlength="191"<?= $suppliers ? ' list="vyd-suppliers" autocomplete="off"' : '' ?>>
      <?php if ($suppliers): ?><datalist id="vyd-suppliers"><?php foreach ($suppliers as $sname): ?><option value="<?= e($sname) ?>"></option><?php endforeach ?></datalist><?php endif ?></label>
    <?php if ($suppliers): ?><p class="hint">Začněte psát – web nabídne dodavatele z evidence. Jiný název se uloží jen k této faktuře, do evidence dodavatelů se nepřidá.</p><?php endif ?>
    <div class="form-row">
      <label>Číslo faktury <input type="text" name="number" value="<?= e($v['number']) ?>" maxlength="80"></label>
      <label>Vystaveno <input type="date" name="issued_on" value="<?= e($v['issued_on']) ?>" required></label>
      <label>Splatnost <input type="date" name="due_on" value="<?= e($v['due_on']) ?>"></label>
    </div>
    <div class="form-row">
      <label>Částka k úhradě (Kč) <input type="text" name="amount" inputmode="decimal" value="<?= e($amount) ?>" required></label>
      <label>Kategorie nákladu <select name="category"><?php foreach (VYD_CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= $v['category'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    </div>
    <div class="form-row">
      <label>DIČ dodavatele <input type="text" name="supplier_dic" value="<?= e((string) ($v['supplier_dic'] ?? '')) ?>" maxlength="12" placeholder="CZ12345678" autocomplete="off"></label>
    </div>
    <div class="form-row">
      <label>Účet dodavatele <input type="text" name="pay_account" value="<?= e((string) ($v['pay_account'] ?? '')) ?>" maxlength="40" placeholder="123456789/0800" inputmode="numeric" autocomplete="off"></label>
      <label>Variabilní symbol <input type="text" name="pay_vs" value="<?= e((string) ($v['pay_vs'] ?? '')) ?>" maxlength="10" inputmode="numeric" autocomplete="off"></label>
    </div>
    <?php if ((string) ($v['dph_state'] ?? '') !== ''): $dphCls = ['ok' => 'status-done', 'warn' => 'status-in_progress', 'bad' => 'status-bad', 'unknown' => 'status-wait'][$v['dph_state']] ?? 'status-wait'; ?>
    <p class="vyd-dph vyd-dph-<?= e($v['dph_state']) ?>"><span class="status <?= $dphCls ?>">Registr DPH: <?= e(DPH_STATES[$v['dph_state']] ?? '') ?></span> <?= e($v['dph_text']) ?> <small class="muted">Ověřeno <?= cz_datetime($v['dph_at']) ?>.</small></p>
    <?php endif ?>
    <?php if (function_exists('supw_for_dic') && ($sw = supw_for_dic((string) ($v['supplier_dic'] ?? ''))) && $sw['state'] !== 'unknown'): ?>
    <p class="vyd-dph"><span class="status <?= $sw['state'] === 'bad' ? 'status-bad' : 'status-done' ?>">Rejstřík: <?= e(SUPW_STATES[$sw['state']] ?? '') ?></span> <?= e($sw['text']) ?> <small class="muted">Ověřeno v ARES <?= cz_datetime($sw['checked_at']) ?>, dále jednou týdně.</small></p>
    <?php endif ?>
    <p class="hint">Opište z faktury. S DIČ web ověří dodavatele v registru plátců DPH a v ARES (zánik, likvidace, insolvence) a hlídá ho i dál: jestli není nespolehlivý plátce a jestli je účet na faktuře mezi účty zveřejněnými u finančního úřadu. Podle účtu a VS web pozná fakturu v odchozích platbách z Fio (označí ji jako zaplacenou) a může ji poslat do banky k podpisu. U dalších faktur téhož dodavatele z evidence se účet doplní sám.</p>
    <label class="check"><input type="checkbox" name="vat" value="1"<?= (int) $v['vat'] ? ' checked' : '' ?>> <span>Faktura je s DPH <small>Jen pro přehled účetní – web daň nepočítá ani nerozpočítává.</small></span></label>
    <?php if ($repairs || $contracts): ?><div class="form-row">
      <?php if ($repairs): ?><label>K opravě <select name="repair_id"><option value="0">–</option><?php foreach ($repairs as $rid => $rname): ?><option value="<?= (int) $rid ?>"<?= (int) $v['repair_id'] === (int) $rid ? ' selected' : '' ?>><?= e($rname) ?></option><?php endforeach ?></select></label><?php endif ?>
      <?php if ($contracts): ?><label>Ke smlouvě <select name="contract_id"><option value="0">–</option><?php foreach ($contracts as $cid => $cname): ?><option value="<?= (int) $cid ?>"<?= (int) $v['contract_id'] === (int) $cid ? ' selected' : '' ?>><?= e($cname) ?></option><?php endforeach ?></select></label><?php endif ?>
    </div><?php endif ?>
    <?php if ((int) $v['repair_id'] && $id): ?><p class="hint"><a href="<?= url('/admin/opravy/' . (int) $v['repair_id']) ?>">Otevřít opravu</a></p><?php endif ?>
    <label>Popis <textarea name="description" rows="2" maxlength="2000" placeholder="Např. Úklid společných prostor – listopad"><?= e($v['description']) ?></textarea></label>
    <div class="form-row">
      <label>Stav <select name="status"><?php foreach (VYD_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $v['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Zaplaceno dne <input type="date" name="paid_on" value="<?= e($v['paid_on']) ?>"></label>
    </div>
    <?php if (!$approvalLocked && is_accountant()): ?><p class="hint">Nezaplacenou fakturu schvaluje výbor<?= $approvers ? ' (' . e(implode(', ', array_column($approvers, 'name'))) . ')' : '' ?>. Po uložení dostane e-mail.</p><?php elseif (!$approvalLocked): ?><label class="check"><input type="checkbox" name="needs_approval" value="1"<?= !empty($v['needs_approval']) ? ' checked' : '' ?>> <span>Ke schválení výborem <small>Schvalovatelé (<?= e(implode(', ', array_column($approvers, 'name'))) ?>) dostanou e-mail; zapíše se, kdo a kdy fakturu schválil.</small></span></label><?php endif ?>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit fakturu</button><a class="btn btn-ghost" href="<?= url('/admin/vydaje') ?>">Zpět na přehled</a></div>
  </form>
  <?php if ($id): ?><form method="post" action="<?= url('/admin/vydaje/' . $id . '/smazat') ?>" data-confirm="Smazat fakturu i se souborem?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat fakturu</button></form><?php endif ?>
</div>
