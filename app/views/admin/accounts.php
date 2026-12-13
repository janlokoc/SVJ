<?php /* Platby na jednotku. Pořadí (12/2026): stav → nejčastější akce → jednotky → nahrání z účetnictví → banka → POHODA →
   nastavení a jednorázové věci dole. Bez údajů je nahoře návod, čím začít, a hned pod ním formulář. */
foreach ($rows as &$r) { $r['bank'] = $bank[(int) $r['id']] ?? 0.0; $r['eff'] = (float) $r['balance'] + $r['bank']; } unset($r);
$with = array_filter($rows, fn($r) => $r['as_of'] !== null); $debtors = array_filter($with, fn($r) => $r['eff'] < 0); $unitOpts = $rows;
$example = $rows ? unit_name($rows[0]) : '48A/1';
$days = array_values(array_unique(array_column($with, 'as_of'))); sort($days);
$bankSum = array_sum(array_column($with, 'bank'));
$unmatchedTx = count(array_filter($bankTx, fn($t) => !(int) $t['unit_id']));
$importForm = function () use ($example) { ?>
  <form method="post" class="card form" id="nahrat">
    <?= csrf_field() ?><input type="hidden" name="action" value="import">
    <h2>Nahrát z účetnictví</h2>
    <label>Řádky ve tvaru: <?= e(ACCOUNTS_IMPORT_FORMAT) ?>
      <textarea name="text" rows="6" required placeholder="<?= e($example . ' ; 4 250 ; -1 200 ; 4801') ?>&#10;… záporný stav = nedoplatek, kladný = přeplatek"></textarea></label>
    <p class="hint">Zkopírujte sloupce z Excelu nebo exportu účetního programu (oddělené středníkem nebo tabulátorem). Jednotka se pozná podle označení (<?= e($example) ?>). Nahrané jednotky se přepíší, ostatní zůstanou.</p>
    <label>Stav platí ke dni <input type="date" name="as_of" value="<?= date('Y-m-d') ?>" required></label>
    <div class="actions"><button class="btn" type="submit">Nahrát</button>
      <a href="<?= asset(ACCOUNTS_SAMPLE) ?>" download>Stáhnout vzorový soubor (CSV)</a></div>
    <details class="acc-more"><summary>Co přesně má v řádcích být</summary>
      <ul>
        <li><strong>Jednotka</strong> – označení stejné jako na webu, např. <?= e($example) ?>. Řádek s jednotkou, kterou web nezná, se přeskočí a po nahrání Vám vypíšeme, který to byl.</li>
        <li><strong>Měsíční záloha</strong> a <strong>stav účtu</strong> – částky v Kč (<code>4 250</code>, <code>4250,50</code>). Záporný stav je nedoplatek, kladný přeplatek, nula vyrovnáno.</li>
        <li><strong>Variabilní symbol</strong> – podle něj se k jednotce přiřazují platby z banky a doklady z POHODY. <strong>Poznámka</strong> je nepovinná.</li>
        <li>Stačí první tři sloupce. Řádek se záhlavím na začátku nevadí. Dobré řádky se uloží i tehdy, když jsou v jiných chyby – ty pak stačí opravit a vložit znovu.</li>
      </ul>
      <p class="hint">Vzorový soubor otevřete v Excelu, přepište smyšlené údaje svými, označte řádky a zkopírujte je sem. <?php if (function_exists('acct_read_table')): ?>Umí Váš program export do CSV nebo XLSX s jinými sloupci? Nahrajte ho v záložce <a href="<?= url('/admin/ucetnictvi') ?>#import">Účetnictví – export a import</a>, kde sloupce přiřadíte sami.<?php endif ?></p>
    </details>
  </form>
<?php }; ?>
<div class="wrap page">
  <header class="page-head"><h1>Platby na jednotku</h1>
    <p class="lead">Předpis záloh a stav účtu každé jednotky, jak je vede Vaše účetní. Vlastník vidí jen své jednotky, s QR kódem pro platbu. Web sám nic neúčtuje – údaje sem nahrajete z účetnictví.</p></header>
  <?php if (!$with): ?>
  <section class="card card-soft" id="zaciname">
    <h2>Zatím tu nejsou žádné údaje</h2>
    <p>Začněte tím, že do formuláře níže vložíte řádky z účetnictví – u každé jednotky měsíční zálohu, stav účtu a variabilní symbol. Hned potom tu uvidíte, kdo dluží, a vlastníci u svého bytu stav s QR kódem pro platbu.</p>
  </section>
  <?php $importForm(); ?>
  <?php else: ?>
  <?php if (function_exists('kniha_house') && (ledger_ready() ?? true) && val('SELECT 1 FROM ledger_docs LIMIT 1')): ?><p><a class="btn btn-ghost" href="<?= url('/admin/platby/kniha') ?>">Kniha pohledávek domu</a></p><?php endif ?>
  <div class="stat-grid" id="stav">
    <div class="stat"><span class="stat-num"><?= count($with) ?></span> jednotek s údaji<?= count($with) < count($rows) ? ' z ' . count($rows) : '' ?></div>
    <div class="stat"><span class="stat-num"><?= account_money(array_sum(array_map(fn($r) => (float) $r['prescribed'], $with))) ?></span> měsíční předpis celkem</div>
    <div class="stat"><span class="stat-num<?= $debtors ? ' is-debt' : '' ?>"><?= count($debtors) ?></span> s nedoplatkem</div>
    <div class="stat"><span class="stat-num"><?= account_money(-array_sum(array_map(fn($r) => $r['eff'], $debtors))) ?></span> dlužná částka celkem</div>
  </div>
  <p class="hint acc-asof">Stav z účetnictví <?= count($days) === 1 ? 'ke dni <strong>' . cz_date($days[0]) . '</strong>' : 'k různým dnům: od <strong>' . cz_date($days[0]) . '</strong> do <strong>' . cz_date($days[count($days) - 1]) . '</strong>' ?><?= $bankSum ? ', k němu jsou připočtené pozdější platby z banky (' . account_money($bankSum) . ')' : '' ?>.<?= $unmatchedTx ? ' <a href="#banka">Nespárované platby z banky: ' . $unmatchedTx . '</a> – přiřaďte je k jednotkám.' : '' ?></p>
  <div class="actions" id="akce">
    <?php if ($debtors): ?><form method="post" data-confirm="Poslat e-mail s upomínkou vlastníkům <?= count($debtors) ?> jednotek s nedoplatkem?"><?= csrf_field() ?><input type="hidden" name="action" value="remind"><button class="btn" type="submit">Poslat upomínku dlužníkům (<?= count($debtors) ?>)</button></form><?php endif ?>
    <a class="btn btn-ghost" href="#nahrat">Nahrát nový stav z účetnictví</a>
    <a class="btn btn-ghost" href="#banka">Načíst výpis z banky</a>
  </div>
  <?php endif ?>
  <section id="jednotky">
    <h2>Jednotky <small class="muted">(<?= count($rows) ?>)</small></h2>
    <div class="table-wrap"><table class="table">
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
  <?php if ($with) { $importForm(); } ?>
  <section class="card" id="banka">
    <h2>Párování plateb s bankou</h2>
    <p><?= help_link('parovani-plateb') ?></p>
    <p>Příchozí platby z výpisu účtu společenství se podle variabilního symbolu přiřadí k jednotkám a <strong>přičtou se ke stavu z účetnictví</strong> – jen ty, které přišly po dni, ke kterému stav platí. Nic se tak nezapočítá dvakrát; po dalším nahrání z účetnictví se počítá zase od nového dne.</p>
    <div class="two-col">
      <form method="post" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="bank_upload">
        <h3>Nahrát výpis</h3>
        <label>Soubor výpisu <input type="file" name="statement" accept=".gpc,.abo,.csv,.txt" required></label>
        <p class="hint">Formát GPC/ABO (umí ho většina bank: KB, ČSOB, Česká spořitelna, Raiffeisenbank, Fio…) nebo CSV se sloupci Datum, Částka/Objem a VS. Stejnou platbu můžete nahrát i víckrát – podruhé se přeskočí. <a href="<?= asset(BANK_SAMPLE) ?>" download>Vzorový výpis CSV</a></p>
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
    <?php if ($bankTx): ?>
    <h3>Příchozí platby <small class="muted">(nespárované nahoře)</small></h3>
    <div class="table-wrap"><table class="table bank-tx"><thead><tr><th>Datum</th><th>Částka</th><th>VS</th><th>Od</th><th>Jednotka</th></tr></thead><tbody>
      <?php foreach ($bankTx as $t): ?><tr<?= $t['unit_id'] ? '' : ' class="is-unmatched"' ?>>
        <td data-label="Datum"><?= cz_date($t['tx_date']) ?></td><td data-label="Částka"><?= account_money((float) $t['amount']) ?></td><td data-label="VS"><?= e($t['vs']) ?: '—' ?></td>
        <td data-label="Od"><small><?= e($t['counter_name'] !== '' ? $t['counter_name'] : $t['counter_account']) ?><?= $t['message'] !== '' ? '<br><span class="muted">' . e(mb_strimwidth($t['message'], 0, 60, '…')) . '</span>' : '' ?></small></td>
        <td data-label="Jednotka"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="bank_assign"><input type="hidden" name="tx" value="<?= (int) $t['id'] ?>">
          <select name="unit_id" aria-label="Jednotka pro platbu"><option value="0"><?= $t['unit_id'] ? 'zrušit přiřazení' : 'nespárováno – vyberte' ?></option><?php foreach ($unitOpts as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $t['unit_id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e(unit_name($u)) ?></option><?php endforeach ?></select>
          <?php if ($t['counter_account'] !== '' && !(int) $t['unit_id']): ?><label class="check"><input type="checkbox" name="remember" value="1" checked> <small>i další platby z tohoto účtu</small></label><?php endif ?>
          <button class="btn btn-small btn-ghost" type="submit">Uložit</button></form></td></tr><?php endforeach ?>
    </tbody></table></div>
    <?php endif ?>
  </section>
  <?php require __DIR__ . '/../ext/ledger/_admin.php'; ?>
  <?php require __DIR__ . '/../ext/ledger/_csv.php'; ?>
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
  <section class="card" id="qr-ucet">
    <h2>Účet pro QR platbu</h2>
    <?php if (!$iban): ?><div class="flash flash-info">V <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a> není vyplněné platné číslo účtu společenství, proto se vlastníkům nezobrazí QR platba.</div>
    <?php else: ?><p>Vlastník u svého bytu vidí QR kód pro platbu na účet společenství <strong><?= e((string) setting('account')) ?></strong> se svým variabilním symbolem. Číslo účtu změníte v <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a>.</p><?php endif ?>
  </section>
  <?php if ($with): ?>
  <details class="card danger-zone" id="smazat"><summary><h2>Smazat přehled plateb</h2></summary>
    <p>Smaže předpisy, stavy účtů a variabilní symboly všech jednotek; vlastníci přehled přestanou vidět. Platby načtené z banky a doklady z POHODY zůstanou. Hodí se jen tehdy, když chcete začít znovu – při běžném nahrání nového stavu se údaje přepíší samy.</p>
    <form method="post" data-confirm="Smazat celý přehled plateb? Vlastníci ho přestanou vidět."><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn btn-ghost" type="submit">Smazat přehled</button></form>
  </details>
  <?php endif ?>
</div>
