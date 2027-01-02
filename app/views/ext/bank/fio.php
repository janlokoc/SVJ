<?php /* Bankovní účty ve Fio. $accounts, $tx, $errors, $form (neuložený formulář), $edit (upravovaný účet). */
$f = $form ?? ($edit ? $edit + ['token' => ''] : ['id' => 0, 'name' => '', 'kind' => $accounts ? 'fond' : 'provozni', 'token' => '', 'can_pay' => 0, 'token_until' => date('Y-m-d', time() + FIO_TOKEN_DAYS * 86400)]);
$today = date('Y-m-d'); $active = array_filter($accounts, fn($a) => (int) $a['active']);
$fioActive = array_filter($active, fn($a) => ($a['provider'] ?? '') !== 'vypis'); ?>
<?php /* Nahrání výpisu jen pro párování záloh (POST /admin/platby, action=bank_upload) – cesta „Nahrát výpis z banky“ z Plateb na jednotku. */
$uploadCard = function () use ($active) { ?>
  <section class="card" id="nahrat-vypis" data-create="Nahrát výpis z banky">
    <h2>Nahrát výpis z banky</h2>
    <p>Stáhněte výpis z internetového bankovnictví účtu společenství a nahrajte ho sem. Příchozí platby se podle variabilního symbolu přiřadí k jednotkám a připočtou se ke stavu v <a href="<?= url('/admin/platby') ?>">Platbách na jednotku</a>. <?= help_link('parovani-plateb') ?></p>
    <?php $stmtAcc = array_filter($active, fn($a) => ($a['provider'] ?? '') === 'vypis'); if ($stmtAcc): ?><p class="hint">Výpis k účtu <?= e(implode(', ', array_column($stmtAcc, 'name'))) ?> nahrajte přímo u účtu nahoře (Nahrát výpis) – web z něj vezme i zůstatek a odchozí platby.</p><?php endif ?>
    <form method="post" action="<?= url('/admin/platby') ?>" enctype="multipart/form-data" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="bank_upload">
      <label>Soubor výpisu <input type="file" name="statement" accept=".xml,.gpc,.abo,.csv,.txt" required></label>
      <p class="hint">Výpis ve formátu XML camt.053, GPC/ABO nebo CSV se sloupci Datum, Částka/Objem a VS. Z výpisu se tady berou jen příchozí platby v korunách. Pro faktury a účetní deník, kde jsou potřeba i odchozí, použijte <a href="#jina-banka">Účet u jiné banky</a>. Stejnou platbu můžete nahrát i víckrát – podruhé se přeskočí. <a href="<?= asset(BANK_SAMPLE) ?>" download>Vzorový výpis CSV</a></p>
      <div class="actions"><button class="btn" type="submit">Načíst výpis</button></div></form>
  </section>
<?php }; ?>
<div class="wrap page">
  <header class="page-head"><h1>Bankovní účty</h1>
    <p class="lead">Všechno o bance na jednom místě. Účet ve Fio web propojí: jednou denně stáhne pohyby, příchozí platby přiřadí k jednotkám, odchozí k fakturám, ukáže zůstatky a umí poslat fakturu do banky k podpisu. Výpis z jiné banky nahrajete níže. <?= help_link('fio-banka') ?></p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <?php if ($active): ?>
  <div class="dash-tiles fio-accounts" id="ucty">
    <?php foreach ($active as $a): $soon = valid_date((string) $a['token_until']) && $a['token_until'] <= date('Y-m-d', strtotime($today) + FIO_WARN_DAYS * 86400); $bad = $a['last_result'] !== '' && !str_starts_with((string) $a['last_result'], 'ok'); ?>
    <div class="dash-tile<?= $bad ? ' is-bad' : '' ?>">
      <span class="dash-label"><?= e($a['name']) ?> <small class="muted"><?= e(FIO_KINDS[$a['kind']] ?? '') ?></small></span>
      <span class="dash-num"><?= $a['balance_at'] !== '' ? account_money((float) $a['balance']) : '–' ?></span>
      <span class="dash-sub"><?= $a['balance_at'] !== '' ? 'zůstatek k ' . cz_date($a['balance_at']) : 'zůstatek po prvním stažení' ?><?= $a['number'] !== '' ? '<br>účet ' . e($a['number'] . '/' . ($a['bank_code'] ?: '2010')) : '' ?></span>
      <span class="dash-sub"><?php if ($bad): ?><strong class="is-debt"><?= e($a['last_result']) ?></strong><?php elseif ($a['last_at'] !== ''): ?><?= ($a['provider'] ?? '') === 'vypis' ? 'výpis nahrán' : 'staženo' ?> <?= cz_datetime($a['last_at']) ?><?php endif ?></span>
      <span class="dash-sub"><?= ($a['provider'] ?? '') === 'vypis' ? 'z nahraného výpisu' : ((int) $a['can_pay'] ? 'token: sledování a příkazy' : 'token: jen sledování') ?><?= $a['token_until'] !== '' ? ', platí do ' . cz_date($a['token_until']) : '' ?><?= $soon ? ' <span class="tag tag-late">prodlužte</span>' : '' ?></span>
      <span class="actions">
        <?php if (($a['provider'] ?? '') === 'vypis'): ?>
        <form method="post" class="inline-form" enctype="multipart/form-data" id="vypis-<?= (int) $a['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="stmt_upload"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <label class="sr-only" for="st-<?= (int) $a['id'] ?>">Výpis</label><input type="file" name="statement" id="st-<?= (int) $a['id'] ?>" accept=".xml,.sta,.mt940,.txt,.gpc,.abo,.csv" required><button class="btn btn-small" type="submit">Nahrát výpis</button></form>
        <?php if (function_exists('bankapi_config') && bankapi_config((string) $a['bank_code'])): $apiOn = bankapi_token((int) $a['id']) !== null; ?>
        <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <?php if ($apiOn): ?><button class="btn btn-small" name="action" value="api_sync" type="submit">Stáhnout z banky</button><button class="btn btn-small btn-ghost" name="action" value="api_disconnect" type="submit" data-confirm="Odpojit účet od banky? Pohyby už stažené zůstanou.">Odpojit od banky</button>
          <?php else: ?><button class="btn btn-small" name="action" value="api_connect" type="submit">Propojit s bankou</button><?php endif ?></form>
        <?php endif ?>
        <?php else: ?>
        <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-small" type="submit">Stáhnout teď</button></form>
        <a class="btn btn-small btn-ghost" href="<?= url('/admin/banka?upravit=' . (int) $a['id']) ?>#ucet">Upravit</a>
        <?php endif ?>
        <form method="post" class="inline-form" data-confirm="Odpojit účet <?= e($a['name']) ?>? Token se smaže, stažené pohyby zůstanou."><?= csrf_field() ?><input type="hidden" name="action" value="disconnect"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="link-btn" type="submit">odpojit</button></form>
      </span>
    </div>
    <?php endforeach ?>
  </div>
  <?php $uploadCard(); ?>
  <?php if ($fioActive): ?>
  <section class="card fio-history" id="historie">
    <h2>Starší historie</h2>
    <p>Automaticky se stahuje jen posledních 90 dní – starší pohyby Fio vydá, až je v internetovém bankovnictví povolíte. Hodí se po prvním propojení, aby zpráva o hospodaření měla celý rok.</p>
    <ol class="fio-history-steps" data-fio-steps>
      <li>V internetovém bankovnictví Fio klikněte vpravo nahoře na <strong>Nastavení</strong> a otevřete záložku <strong>API</strong>.</li>
      <li>U tokenu, který jste sem vložili, klikněte na <strong>ikonu zámku</strong> a vzniklý pokyn autorizujte (SMS nebo potvrzení v aplikaci). Historie je pak 10 minut přístupná.</li>
      <li>Do 10 minut zvolte níže účet a den, od kterého chcete pohyby, a klikněte na „Stáhnout starší historii“.</li>
    </ol>
    <form method="post" class="form inline-fields" action="<?= url('/admin/banka') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="history">
      <label>Účet <select name="id"><?php foreach ($fioActive as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach ?></select></label>
      <label>Od dne <input type="date" name="from" value="<?= e((date('Y', strtotime($today)) - 1) . '-01-01') ?>" min="2000-01-01" max="<?= e(date('Y-m-d', strtotime($today) - 86400)) ?>" required></label>
      <button class="btn" type="submit">Stáhnout starší historii</button>
    </form>
    <p class="hint">Pohyby, které už web má, se nezdvojí. Příchozí platby se spárují s jednotkami stejně jako při denním stažení. Banka vydá najednou nejvýš 50 000 pohybů a jeden dotaz za 30 sekund – u velmi dlouhé historie zvolte kratší období. Postup v bankovnictví je podle dokumentace Fio API (verze 16. 10. 2025); obrazovky banky se mohou změnit.</p>
  </section>
  <?php endif ?>
  <?php if (array_filter($active, fn($a) => $a['kind'] === 'fond')): ?><p class="hint">Zůstatek účtu „Fond oprav“ se po každém stažení sám zapíše do <a href="<?= url('/admin/plan-oprav') ?>">Plánu oprav</a> jako stav fondu.</p><?php endif ?>
  <?php else: ?>
  <p class="empty">Zatím není připojený žádný účet. Stačí token z internetového bankovnictví Fio – postup je v nápovědě.</p>
  <?php $uploadCard(); ?>
  <?php endif ?>

  <form method="post" class="card form" id="jina-banka" action="<?= url('/admin/banka') ?>" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="stmt_add">
    <h2>Účet u jiné banky</h2>
    <p>Máte účet u jiné banky než Fio? Založte ho tu rovnou z výpisu z internetového bankovnictví a další výpis nahrajte třeba jednou za měsíc. Web z něj vezme příchozí i odchozí platby a zůstatek, spáruje zálohy s jednotkami a výdaje s fakturami a zahrne účet do hospodaření za rok. <?= help_link('ucet-jine-banky', 'Návod se snímky') ?></p>
    <div class="form-row">
      <label>Název <input type="text" name="name" maxlength="100" placeholder="např. Fond oprav – Česká spořitelna"></label>
      <label>Účet slouží jako <select name="kind"><?php foreach (FIO_KINDS as $k => $label): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach ?></select></label>
    </div>
    <label>Soubor výpisu <input type="file" name="statement" accept=".xml,.sta,.mt940,.txt,.gpc,.abo,.csv"></label>
    <p class="hint">Výpis můžete nahrát i později u založeného účtu. Formáty: <strong>CAMT.053</strong> (XML), <strong>MT940</strong>, <strong>GPC/ABO</strong> nebo <strong>CSV</strong> se sloupci Datum, Částka a VS. V bankovnictví ho najdete obvykle u výpisů nebo exportu pro účetnictví. Stejné pohyby se při opakovaném nahrání nezdvojí.
      Přímé napojení dalších bank (<?= e(implode(', ', array_column(BANK_API_PLANNED, 0))) ?>) připravujeme – bez poplatků za jednotlivé platby.</p>
    <div class="actions"><button class="btn btn-ghost" type="submit">Založit účet z výpisu</button></div>
  </form>

  <form method="post" class="card form" id="ucet" action="<?= url('/admin/banka') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($f['id'] ?? 0) ?>">
    <h2><?= (int) ($f['id'] ?? 0) ? 'Upravit účet' : ($active ? 'Připojit další účet' : 'Připojit účet ve Fio') ?></h2>
    <div class="form-row">
      <label>Název <input type="text" name="name" value="<?= e((string) $f['name']) ?>" maxlength="100" placeholder="např. Provozní účet"></label>
      <label>Účet slouží jako <select name="kind"><?php foreach (FIO_KINDS as $k => $label): ?><option value="<?= $k ?>"<?= $f['kind'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    </div>
    <label>Token Fio API <input type="password" name="token" autocomplete="off" placeholder="<?= (int) ($f['id'] ?? 0) ? 'token je uložený – pro změnu vložte nový' : 'vložte token z internetového bankovnictví Fio' ?>"></label>
    <div class="form-row">
      <label>Token platí do <input type="date" name="token_until" value="<?= e((string) $f['token_until']) ?>" max="<?= date('Y-m-d', time() + FIO_TOKEN_DAYS * 86400) ?>"></label>
      <fieldset class="checks"><legend>Oprávnění tokenu</legend>
        <label class="check"><input type="radio" name="can_pay" value="0"<?= (int) $f['can_pay'] ? '' : ' checked' ?>> Sledování účtu (jen čtení)</label>
        <label class="check"><input type="radio" name="can_pay" value="1"<?= (int) $f['can_pay'] ? ' checked' : '' ?>> Sledování účtu a zadávání platebních příkazů</label></fieldset>
    </div>
    <p class="hint">Token vytvoříte v internetovém bankovnictví Fio: Nastavení → API → Přidat token; vyberte účet, oprávnění a platnost (nejvýš 180 dní, lze zapnout automatické prodlužování). Token se v bance musí potvrdit a funguje asi 5 minut po vytvoření. I s oprávněním k příkazům web nic nezaplatí sám – každý příkaz musí oprávněná osoba v bance podepsat. Za 14 dní před koncem platnosti správcům webu přijde upozornění.</p>
    <div class="actions"><button class="btn" type="submit"><?= (int) ($f['id'] ?? 0) ? 'Uložit připojení' : 'Připojit a stáhnout pohyby' ?></button><?php if ((int) ($f['id'] ?? 0)): ?> <a href="<?= url('/admin/banka') ?>">Zrušit</a><?php endif ?></div>
  </form>

  <?php if ($tx): ?>
  <section class="card">
    <h2>Poslední pohyby</h2>
    <p class="hint">Nespárované příchozí platby přiřadíte k jednotce v <a href="<?= url('/admin/platby#banka') ?>">Platbách na jednotku</a>. Odchozí platba se spáruje s fakturou ve <a href="<?= url('/admin/vydaje') ?>">Výdajích</a>, když sedí částka a variabilní symbol nebo účet dodavatele.</p>
    <table class="table bank-tx"><thead><tr><th>Datum</th><th>Částka</th><th>Protistrana</th><th>VS</th><th>Patří k</th></tr></thead><tbody>
    <?php foreach ($tx as $t): $in = (float) $t['amount'] > 0; ?>
      <tr<?= $in && !(int) $t['unit_id'] ? ' class="is-unmatched"' : '' ?>>
        <td data-label="Datum"><?= cz_date($t['tx_date']) ?><?= $t['account_name'] ? '<br><small class="muted">' . e($t['account_name']) . '</small>' : '' ?></td>
        <td data-label="Částka"><strong class="<?= $in ? 'is-ok' : 'is-debt' ?>"><?= ($in ? '+' : '−') . account_money(abs((float) $t['amount'])) ?></strong></td>
        <td data-label="Protistrana"><small><?= e($t['counter_name'] !== '' ? $t['counter_name'] : $t['counter_account']) ?><?= $t['message'] !== '' ? '<br><span class="muted">' . e(mb_strimwidth($t['message'], 0, 60, '…')) . '</span>' : '' ?></small></td>
        <td data-label="VS"><?= e($t['vs']) ?: '—' ?></td>
        <td data-label="Patří k"><?php if ($in): ?><?= $t['number'] !== null ? e(unit_name($t)) : '<span class="muted">nespárováno</span>' ?>
          <?php elseif ((int) $t['invoice_id']): ?><a href="<?= url('/admin/vydaje/' . (int) $t['invoice_id']) ?>">faktura <?= e(trim($t['supplier_name'] . ' ' . $t['invoice_number'])) ?></a>
          <?php else: ?><span class="muted">výdaj</span><?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody></table>
  </section>
  <?php endif ?>
</div>
