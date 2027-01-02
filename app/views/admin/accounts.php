<?php /* Platby na jednotku (12/2026, úklid Financí): přehled jednotek a nahoře jedno tlačítko „Aktualizovat stav plateb“ se třemi
   cestami – z účetnictví (Účetnictví – export a import), nahrát výpis (Bankovní účty) a automaticky z banky (Bankovní účty).
   Nastavení bank, POHODA i tabulka jsou na svých stránkách; tady zůstává stav, přiřazení plateb z banky, upomínky a mazání. */
foreach ($rows as &$r) { $r['bank'] = $bank[(int) $r['id']] ?? 0.0; $r['eff'] = (float) $r['balance'] + $r['bank']; } unset($r);
$with = array_filter($rows, fn($r) => $r['as_of'] !== null); $debtors = array_filter($with, fn($r) => $r['eff'] < 0); $unitOpts = $rows;
$days = array_values(array_unique(array_column($with, 'as_of'))); sort($days);
$bankSum = array_sum(array_column($with, 'bank'));
$unmatched = array_values(array_filter($bankTx, fn($t) => !(int) $t['unit_id']));
$matched = array_values(array_filter($bankTx, fn($t) => (int) $t['unit_id']));
$linked = array_filter($fioAccounts, fn($a) => (int) $a['active']);
$fioOn = array_filter($linked, fn($a) => ($a['provider'] ?? '') !== 'vypis');
$hasLedger = function_exists('kniha_house') && (ledger_ready() ?? true) && val('SELECT 1 FROM ledger_docs LIMIT 1');
$txTable = function (array $list) use ($unitOpts) { ?>
    <div class="table-wrap"><table class="table bank-tx"><thead><tr><th>Datum</th><th>Částka</th><th>VS</th><th>Od</th><th>Jednotka</th></tr></thead><tbody>
      <?php foreach ($list as $t): ?><tr<?= $t['unit_id'] ? '' : ' class="is-unmatched"' ?>>
        <td data-label="Datum"><?= cz_date($t['tx_date']) ?></td><td data-label="Částka"><?= account_money((float) $t['amount']) ?></td><td data-label="VS"><?= e($t['vs']) ?: '—' ?></td>
        <td data-label="Od"><small><?= e($t['counter_name'] !== '' ? $t['counter_name'] : $t['counter_account']) ?><?= $t['message'] !== '' ? '<br><span class="muted">' . e(mb_strimwidth($t['message'], 0, 60, '…')) . '</span>' : '' ?></small></td>
        <td data-label="Jednotka"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="bank_assign"><input type="hidden" name="tx" value="<?= (int) $t['id'] ?>">
          <select name="unit_id" aria-label="Jednotka pro platbu"><option value="0"><?= $t['unit_id'] ? 'zrušit přiřazení' : 'nespárováno – vyberte' ?></option><?php foreach ($unitOpts as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $t['unit_id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e(unit_name($u)) ?></option><?php endforeach ?></select>
          <?php if ($t['counter_account'] !== '' && !(int) $t['unit_id']): ?><label class="check"><input type="checkbox" name="remember" value="1" checked> <small>i další platby z tohoto účtu</small></label><?php endif ?>
          <button class="btn btn-small btn-ghost" type="submit">Uložit jednotku</button></form></td></tr><?php endforeach ?>
    </tbody></table></div>
<?php }; ?>
<div class="wrap page">
  <header class="page-head"><h1>Platby na jednotku</h1>
    <p class="lead">Předpis záloh a stav účtu každé jednotky. Vlastník vidí jen své jednotky, s QR kódem pro platbu.</p></header>
  <details class="upd-menu" id="aktualizovat"<?= $with ? '' : ' open' ?>>
    <summary class="btn">Aktualizovat stav plateb</summary>
    <div class="upd-paths">
      <a class="upd-path" href="<?= url('/admin/ucetnictvi') ?>#z-uctu"><strong>Z účetnictví</strong><span>Vložte řádky z tabulky, nebo nahrajte export z POHODY či jiného programu.</span></a>
      <a class="upd-path" href="<?= url('/admin/banka') ?>#nahrat-vypis"><strong>Nahrát výpis z banky</strong><span>Soubor z internetového bankovnictví. Platby se přiřadí k jednotkám podle variabilního symbolu.</span></a>
      <a class="upd-path" href="<?= url('/admin/banka') ?>#<?= $linked ? 'ucty' : 'ucet' ?>"><strong>Automaticky z banky</strong><span><?= $fioOn ? 'Fio je napojené – platby se stahují samy jednou denně.' : 'Fio a další napojení: platby se pak stahují samy jednou denně.' ?></span></a>
    </div>
  </details>
  <?php if ($linked): ?>
  <p class="hint acc-bank" id="banka-stav"><?php foreach ($linked as $i => $a): $bad = $a['last_result'] !== '' && !str_starts_with((string) $a['last_result'], 'ok'); ?><?= $i ? '<br>' : '' ?>
    <?= ($a['provider'] ?? '') === 'vypis' ? 'Účet ' . e($a['name']) . ': ' . ($a['last_at'] !== '' ? 'výpis naposledy nahrán ' . cz_datetime($a['last_at']) : 'zatím bez výpisu') : 'Napojeno na Fio (' . e($a['name']) . ')' . ($a['last_at'] !== '' ? ', poslední načtení ' . cz_datetime($a['last_at']) : '') ?><?= $bad ? ' – <strong class="is-debt">' . e($a['last_result']) . '</strong>' : '' ?>.
  <?php endforeach ?> <a href="<?= url('/admin/banka') ?>">Bankovní účty</a></p>
  <?php endif ?>
  <?php if (!$with): ?>
  <section class="card card-soft" id="zaciname">
    <h2>Zatím tu nejsou žádné údaje</h2>
    <p>Klepněte na <strong>Aktualizovat stav plateb</strong> a zvolte, odkud stav vezmete. Nejčastěji jde o řádky z účetnictví – u každé jednotky měsíční záloha, stav účtu a variabilní symbol. Hned potom tu uvidíte, kdo dluží, a vlastníci u svého bytu stav s QR kódem pro platbu.</p>
  </section>
  <?php else: ?>
  <div class="stat-grid" id="stav">
    <div class="stat"><span class="stat-num"><?= count($with) ?></span> jednotek s údaji<?= count($with) < count($rows) ? ' z ' . count($rows) : '' ?></div>
    <div class="stat"><span class="stat-num"><?= account_money(array_sum(array_map(fn($r) => (float) $r['prescribed'], $with))) ?></span> měsíční předpis celkem</div>
    <div class="stat"><span class="stat-num<?= $debtors ? ' is-debt' : '' ?>"><?= count($debtors) ?></span> s nedoplatkem</div>
    <div class="stat"><span class="stat-num"><?= account_money(-array_sum(array_map(fn($r) => $r['eff'], $debtors))) ?></span> dlužná částka celkem</div>
  </div>
  <p class="hint acc-asof">Stav z účetnictví <?= count($days) === 1 ? 'ke dni <strong>' . cz_date($days[0]) . '</strong>' : 'k různým dnům: od <strong>' . cz_date($days[0]) . '</strong> do <strong>' . cz_date($days[count($days) - 1]) . '</strong>' ?><?= $bankSum ? ', k němu jsou připočtené pozdější platby z banky (' . account_money($bankSum) . ')' : '' ?>.<?= $unmatched ? ' <a href="#banka">Nespárované platby z banky: ' . count($unmatched) . '</a> – přiřaďte je k jednotkám.' : '' ?></p>
  <?php if ($debtors || $hasLedger): ?>
  <div class="actions" id="akce">
    <?php if ($debtors): ?><form method="post" data-confirm="Poslat e-mail s upomínkou vlastníkům <?= count($debtors) ?> jednotek s nedoplatkem?"><?= csrf_field() ?><input type="hidden" name="action" value="remind"><button class="btn" type="submit">Poslat upomínku dlužníkům (<?= count($debtors) ?>)</button></form><?php endif ?>
    <?php if ($hasLedger): ?><a class="btn btn-ghost" href="<?= url('/admin/platby/kniha') ?>">Kniha pohledávek domu</a><?php endif ?>
  </div>
  <?php endif ?>
  <?php endif ?>
  <section id="jednotky">
    <h2>Jednotky <small class="muted">(<?= count($rows) ?>)</small></h2>
    <div class="table-wrap"><table class="table acc-units">
      <thead><tr><th>Jednotka</th><th>Vlastník dle evidence</th><th>Měsíční záloha</th><th>Stav účtu</th><th>Var. symbol</th><th>K datu</th><th>Upomínka</th></tr></thead>
      <tbody><?php foreach ($rows as $r): $bal = $r['eff']; ?>
        <tr<?= $r['as_of'] === null ? ' class="is-off"' : '' ?>>
          <td data-label="Jednotka"><strong><?= e(unit_name($r)) ?></strong><?= $r['accounts'] ? '' : ' <span class="tag">bez účtu na webu</span>' ?></td>
          <td data-label="Vlastník dle evidence"><?= e($r['owner_note']) ?></td>
          <td data-label="Měsíční záloha"><?= $r['as_of'] === null ? '—' : account_money((float) $r['prescribed']) ?></td>
          <td data-label="Stav účtu"><?= $r['as_of'] === null ? '—' : '<strong class="' . ($bal < 0 ? 'is-debt' : 'is-ok') . '">' . ($bal < 0 ? 'nedoplatek ' . account_money(-$bal) : ($bal > 0 ? 'přeplatek ' . account_money($bal) : 'vyrovnáno')) . '</strong>' . ($r['bank'] ? '<br><small class="muted">vč. plateb z banky ' . account_money($r['bank']) . '</small>' : '') ?></td>
          <td data-label="Var. symbol"><?= e((string) $r['vs']) ?></td>
          <td data-label="K datu"><?= $r['as_of'] ? cz_date($r['as_of']) : '' ?></td>
          <td data-label="Upomínka"><?= $r['reminded_at'] ? cz_date($r['reminded_at']) : '' ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php if (!$rows): ?><p class="hint">Dům zatím nemá žádné jednotky – založte je v části <a href="<?= url('/admin/jednotky') ?>">Jednotky</a>.</p><?php endif ?>
  </section>
  <?php if ($bankTx): ?>
  <section class="card" id="banka">
    <h2>Příchozí platby z banky</h2>
    <p class="hint">Platby se k jednotkám přiřazují podle variabilního symbolu a připočtou se ke stavu z účetnictví – jen ty, které přišly po dni, ke kterému stav platí. <?= help_link('parovani-plateb') ?></p>
    <?php if ($unmatched): ?><h3>Nespárované <small class="muted">(<?= count($unmatched) ?>)</small></h3><?php $txTable($unmatched); ?>
    <?php else: ?><p>Všechny platby jsou přiřazené k jednotkám.</p><?php endif ?>
    <?php if ($matched): ?><details class="acc-more" id="sparovane"><summary>Spárované platby (<?= count($matched) ?>) – změnit přiřazení</summary><?php $txTable($matched); ?></details><?php endif ?>
  </section>
  <?php endif ?>
  <?php if ($with): ?>
  <details class="card acc-fold" id="upominky-box">
    <summary><h2>Automatické upomínky</h2> <small class="muted"><?= $remind['auto'] ? 'zapnuto, od ' . account_money((float) $remind['min']) : 'vypnuto' ?></small></summary>
    <form method="post" class="form" id="upominky"><?= csrf_field() ?><input type="hidden" name="action" value="remind_auto">
      <label class="check"><input type="checkbox" name="auto" value="1"<?= $remind['auto'] ? ' checked' : '' ?>> <span>Posílat upomínky dlužníkům samy <small>Web je pošle při denní kontrole plateb – vlastníkům jednotek s nedoplatkem (po započtení plateb z banky). Text upomínky upravíte v E-maily → Texty e-mailů.</small></span></label>
      <div class="form-row">
        <label>Od dlužné částky (Kč) <input type="text" name="min" inputmode="numeric" value="<?= (int) $remind['min'] ?>"></label>
        <label>Znovu nejdřív po (dnech) <input type="number" name="every" min="7" max="365" value="<?= (int) $remind['every'] ?>"></label>
      </div>
      <div class="actions"><button class="btn btn-ghost" type="submit">Uložit upomínky</button></div>
    </form>
  </details>
  <?php endif ?>
  <p class="hint" id="qr-ucet"><?php if (!$iban): ?>V <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a> není vyplněné platné číslo účtu společenství, proto se vlastníkům nezobrazí QR platba.
    <?php else: ?>QR platba pro vlastníky jde na účet společenství <strong><?= e((string) setting('account')) ?></strong> s variabilním symbolem jednotky. Číslo účtu změníte v <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a>.<?php endif ?></p>
  <?php if ($with): ?>
  <details class="card danger-zone" id="smazat"><summary><h2>Smazat přehled plateb</h2></summary>
    <p>Smaže předpisy, stavy účtů a variabilní symboly všech jednotek; vlastníci přehled přestanou vidět. Platby načtené z banky a doklady z POHODY zůstanou. Hodí se jen tehdy, když chcete začít znovu – při běžném nahrání nového stavu se údaje přepíší samy.</p>
    <form method="post" data-confirm="Smazat celý přehled plateb? Vlastníci ho přestanou vidět."><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn btn-ghost" type="submit">Smazat přehled</button></form>
  </details>
  <?php endif ?>
</div>
