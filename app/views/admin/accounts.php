<?php foreach ($rows as &$r) { $r['bank'] = $bank[(int) $r['id']] ?? 0.0; $r['eff'] = (float) $r['balance'] + $r['bank']; } unset($r);
$with = array_filter($rows, fn($r) => $r['as_of'] !== null); $debtors = array_filter($with, fn($r) => $r['eff'] < 0); $unitOpts = $rows; ?>
<div class="wrap page">
  <header class="page-head"><h1>Platby na jednotku</h1>
    <p class="lead">Předpis záloh a stav účtu každé jednotky, jak je vede Vaše účetní. Vlastník vidí jen své jednotky, s QR kódem pro platbu. Web sám nic neúčtuje – údaje sem nahrajete z účetnictví.</p></header>
  <?php if (!$iban): ?><div class="flash flash-info">V <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a> není vyplněné platné číslo účtu společenství, proto se vlastníkům nezobrazí QR platba.</div><?php endif ?>
  <div class="stat-grid">
    <div class="stat"><span class="stat-num"><?= count($with) ?></span> jednotek s údaji</div>
    <div class="stat"><span class="stat-num<?= $debtors ? ' is-debt' : '' ?>"><?= count($debtors) ?></span> s nedoplatkem</div>
    <div class="stat"><span class="stat-num"><?= account_money(-array_sum(array_map(fn($r) => $r['eff'], $debtors))) ?></span> dlužná částka celkem</div>
  </div>
  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="action" value="import">
    <h2>Nahrát z účetnictví</h2>
    <label>Řádky ve tvaru: jednotka ; měsíční záloha ; stav účtu ; variabilní symbol ; poznámka
      <textarea name="text" rows="6" required placeholder="<?= e(($rows ? unit_name($rows[0]) : '48A/1') . ' ; 4 250 ; -1 200 ; 4801') ?>&#10;… záporný stav = nedoplatek, kladný = přeplatek"></textarea></label>
    <p class="hint">Zkopírujte sloupce z Excelu nebo exportu účetního programu (oddělené středníkem nebo tabulátorem). Jednotka se pozná podle označení (<?= $rows ? e(unit_name($rows[0])) : '48A/1' ?>). Nahrané jednotky se přepíší, ostatní zůstanou.</p>
    <label>Stav platí ke dni <input type="date" name="as_of" value="<?= date('Y-m-d') ?>" required></label>
    <div class="actions"><button class="btn" type="submit">Nahrát</button></div>
  </form>
  <?php if ($with): ?>
  <div class="actions">
    <?php if ($debtors): ?><form method="post" data-confirm="Poslat e-mail s upomínkou vlastníkům <?= count($debtors) ?> jednotek s nedoplatkem?"><?= csrf_field() ?><input type="hidden" name="action" value="remind"><button class="btn" type="submit">Poslat upomínku dlužníkům (<?= count($debtors) ?>)</button></form><?php endif ?>
    <form method="post" data-confirm="Smazat celý přehled plateb? Vlastníci ho přestanou vidět."><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn btn-ghost" type="submit">Smazat přehled</button></form>
  </div>
  <?php endif ?>
  <?php if ($with): ?>
  <form method="post" class="card form" id="upominky"><?= csrf_field() ?><input type="hidden" name="action" value="remind_auto">
    <h2>Automatické upomínky</h2>
    <label class="check"><input type="checkbox" name="auto" value="1"<?= $remind['auto'] ? ' checked' : '' ?>> <span>Posílat upomínky dlužníkům samy <small>Web je pošle při denní kontrole plateb – vlastníkům jednotek s nedoplatkem (po započtení plateb z banky). Text upomínky upravíte v E-maily → Texty e-mailů.</small></span></label>
    <div class="form-row">
      <label>Od dlužné částky (Kč) <input type="text" name="min" inputmode="numeric" value="<?= (int) $remind['min'] ?>"></label>
      <label>Znovu nejdřív po (dnech) <input type="number" name="every" min="7" max="365" value="<?= (int) $remind['every'] ?>"></label>
    </div>
    <div class="actions"><button class="btn btn-ghost" type="submit">Uložit</button></div>
  </form>
  <?php endif ?>
  <?php require __DIR__ . '/../ext/ledger/_admin.php'; ?>
  <section class="card" id="banka">
    <h2>Párování plateb s bankou</h2>
    <p><?= help_link('parovani-plateb') ?></p>
    <p>Příchozí platby z výpisu účtu společenství se podle variabilního symbolu přiřadí k jednotkám a <strong>přičtou se ke stavu z účetnictví</strong> – jen ty, které přišly po dni, ke kterému stav platí. Nic se tak nezapočítá dvakrát; po dalším nahrání z účetnictví se počítá zase od nového dne.</p>
    <div class="two-col">
      <form method="post" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="bank_upload">
        <h3>Nahrát výpis</h3>
        <label>Soubor výpisu <input type="file" name="statement" accept=".gpc,.abo,.csv,.txt" required></label>
        <p class="hint">Formát GPC/ABO (umí ho většina bank: KB, ČSOB, Česká spořitelna, Raiffeisenbank, Fio…) nebo CSV se sloupci Datum, Částka/Objem a VS. Stejnou platbu můžete nahrát i víckrát – podruhé se přeskočí.</p>
        <button class="btn" type="submit">Načíst výpis</button></form>
      <div class="form">
        <h3>Automaticky z Fio banky</h3>
        <?php if ($fioAccounts): ?><ul class="plain"><?php foreach ($fioAccounts as $a): if (!(int) $a['active']) { continue; } ?><li><strong><?= e($a['name']) ?></strong>
          <?= $a['balance_at'] !== '' ? ' – zůstatek ' . account_money((float) $a['balance']) . ' k ' . cz_date($a['balance_at']) : '' ?>
          <?= $a['last_result'] !== '' && !str_starts_with((string) $a['last_result'], 'ok') ? '<br><small class="is-debt">' . e($a['last_result']) . '</small>' : '' ?></li><?php endforeach ?></ul>
          <p>Pohyby se stahují samy jednou denně.</p><?php else: ?>
        <p>Máte účet ve Fio? Web bude platby stahovat sám, párovat je s jednotkami i s fakturami a ukáže zůstatky.</p><?php endif ?>
        <a class="btn btn-ghost" href="<?= url('/admin/banka') ?>"><?= $fioAccounts ? 'Bankovní účty' : 'Připojit účet ve Fio' ?></a>
      </div>
    </div>
    <?php if (is_file(__DIR__ . '/../ext/bank/_panel.php')) { require __DIR__ . '/../ext/bank/_panel.php'; } ?>
    <?php if ($bankTx): ?>
    <h3>Příchozí platby <small class="muted">(nespárované nahoře)</small></h3>
    <table class="table bank-tx"><thead><tr><th>Datum</th><th>Částka</th><th>VS</th><th>Od</th><th>Jednotka</th></tr></thead><tbody>
      <?php foreach ($bankTx as $t): ?><tr<?= $t['unit_id'] ? '' : ' class="is-unmatched"' ?>>
        <td data-label="Datum"><?= cz_date($t['tx_date']) ?></td><td data-label="Částka"><?= account_money((float) $t['amount']) ?></td><td data-label="VS"><?= e($t['vs']) ?: '—' ?></td>
        <td data-label="Od"><small><?= e($t['counter_name'] !== '' ? $t['counter_name'] : $t['counter_account']) ?><?= $t['message'] !== '' ? '<br><span class="muted">' . e(mb_strimwidth($t['message'], 0, 60, '…')) . '</span>' : '' ?></small></td>
        <td data-label="Jednotka"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="bank_assign"><input type="hidden" name="tx" value="<?= (int) $t['id'] ?>">
          <select name="unit_id" aria-label="Jednotka pro platbu"><option value="0"><?= $t['unit_id'] ? 'zrušit přiřazení' : 'nespárováno – vyberte' ?></option><?php foreach ($unitOpts as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $t['unit_id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e(unit_name($u)) ?></option><?php endforeach ?></select>
          <?php if ($t['counter_account'] !== '' && !(int) $t['unit_id']): ?><label class="check"><input type="checkbox" name="remember" value="1" checked> <small>i další platby z tohoto účtu</small></label><?php endif ?>
          <button class="btn btn-small btn-ghost" type="submit">Uložit</button></form></td></tr><?php endforeach ?>
    </tbody></table>
    <?php endif ?>
  </section>
  <table class="table">
    <thead><tr><th>Jednotka</th><th>Vlastník dle evidence</th><th>Měsíční záloha</th><th>Stav účtu</th><th>Var. symbol</th><th>K datu</th><th>Upomínka</th></tr></thead>
    <tbody><?php foreach ($rows as $r): $bal = (float) $r['balance']; ?>
      <tr<?= $r['as_of'] === null ? ' class="is-off"' : '' ?>>
        <td data-label="Jednotka"><strong><?= e(unit_name($r)) ?></strong><?= $r['accounts'] ? '' : ' <span class="tag">bez účtu na webu</span>' ?></td>
        <td data-label="Vlastník dle evidence"><?= e($r['owner_note']) ?></td>
        <td data-label="Měsíční záloha"><?= $r['as_of'] === null ? '—' : account_money((float) $r['prescribed']) ?></td>
        <td data-label="Stav účtu"><?php $bal = $r['eff']; ?><?= $r['as_of'] === null ? '—' : '<strong class="' . ($bal < 0 ? 'is-debt' : 'is-ok') . '">' . ($bal < 0 ? 'nedoplatek ' . account_money(-$bal) : ($bal > 0 ? 'přeplatek ' . account_money($bal) : 'vyrovnáno')) . '</strong>' . ($r['bank'] ? '<br><small class="muted">vč. plateb z banky ' . account_money($r['bank']) . '</small>' : '') ?></td>
        <td data-label="Var. symbol"><?= e((string) $r['vs']) ?></td>
        <td data-label="K datu"><?= $r['as_of'] ? cz_date($r['as_of']) : '' ?></td>
        <td data-label="Upomínka"><?= $r['reminded_at'] ? cz_date($r['reminded_at']) : '' ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table>
</div>
