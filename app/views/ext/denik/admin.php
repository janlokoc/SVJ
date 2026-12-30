<?php /* Účetní deník. $y, $years, $open (platby s návrhem), $openCount, $txCount, $journal, $ledger, $checks, $months, $month, $accounts, $readonly, $suppliers. */
$waiting = ucd_ai_on() ? count(ucd_ai_waiting($open)) : 0;
$sumMd = array_sum(array_column($ledger, 'md'));
$sumD = array_sum(array_column($ledger, 'd')); ?>
<div class="wrap page ucd">
  <header class="page-head row"><h1>Účetní deník <?= $y ?></h1> <?= help_link('ucetni-denik') ?>
    <span class="actions"><?php if ($journal): ?><a class="btn" href="<?= url('/admin/vydaje/denik/export?rok=' . $y) ?>">Stáhnout pro účetní (CSV)</a><?php endif ?></span></header>
  <p class="lead">Web zařadí platby z banky a faktury do účetního deníku. Vy návrhy potvrdíte a hotový deník předáte účetní.</p>
  <?php if (ucp_on()): ?><p class="hint">Deník je podklad, ne účetní závěrka. Není v něm pokladna, mzdy ani vyúčtování, ty doplní účetní.</p>
  <p class="actions"><a class="btn btn-ghost btn-small" href="<?= url('/admin/vydaje/denik/predpisy?rok=' . $y) ?>">Předpisy záloh</a> <a class="btn btn-ghost btn-small" href="<?= url('/admin/vydaje/denik/pocatek?rok=' . $y) ?>">Počáteční stavy</a></p>
  <?php else: ?><p class="hint">Deník je podklad, ne účetní závěrka. Nejsou v něm předpisy záloh, počáteční stavy ani pokladna, ty doplní účetní.</p><?php endif ?>
  <form class="hosp-years" method="get" action="<?= url('/admin/vydaje/denik') ?>"><label>Rok <select name="rok" data-autosubmit>
    <?php foreach ($years as $yy): ?><option value="<?= $yy ?>"<?= $yy === $y ? ' selected' : '' ?>><?= $yy ?></option><?php endforeach ?></select></label>
    <noscript><button class="btn btn-small">Zobrazit</button></noscript>
    <?php if ($txCount): ?><span class="muted">Zařazeno <?= $txCount - $openCount ?> z <?= $txCount ?> plateb</span><?php endif ?></form>

  <?php if (!$txCount): ?>
  <p class="empty">Za rok <?= $y ?> web nemá žádné pohyby z banky. <a href="<?= url('/admin/banka') ?>">Připojte účet nebo nahrajte výpis</a> a platby se tu objeví.</p>
  <?php elseif ($open): ?>
  <section class="card" id="zaradit" aria-labelledby="ucd-open-h">
    <h2 id="ucd-open-h">Zařadit platby (<?= $openCount ?>)</h2>
    <?php if ($openCount > count($open)): ?><p class="hint">Zobrazuje se prvních <?= count($open) ?>, další přijdou po potvrzení.</p><?php endif ?>
    <?php if (!$readonly && dpaz_offer() && ucd_ai_waiting($open)): $from = dpaz_house_from(TENANT); ?>
    <details class="ucd-souhlas"><summary><strong>Zbylé platby může zařadit AI</strong></summary>
      <form class="form" method="post" action="<?= url('/admin/vydaje/denik') ?>"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
        <p>AI přečte jen název příjemce a text odchozích plateb, bez částek a čísel účtů. Platí se z kreditu služeb. Dnešní <a href="<?= url('/admin/data-domu/smlouva') ?>">smlouva o zpracování údajů</a> to neuvádí, proto ji nejdřív doplníme.<?= $from !== '' ? ' Bez Vašeho souhlasu začne změna platit ' . e(cz_date($from)) . '.' : '' ?></p>
        <label class="check"><input type="checkbox" name="opravneni" value="1" required> <span>Souhlasím s doplněním smlouvy a smím za společenství jednat <small>jako předseda nebo člen výboru podle stanov, nebo mě tím výbor pověřil</small></span></label>
        <button class="btn btn-ghost" name="do" value="souhlas">Souhlasit a použít AI hned</button></form></details>
    <?php endif ?>
    <?php if (!$readonly && $waiting): ?>
      <?php if ($note = ai_budget_note('AI navrhne druh u plateb, které web sám nepozná.')): ?><?= $note ?>
      <?php else: ?><form method="post" action="<?= url('/admin/vydaje/denik') ?>" class="ucd-ai"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
        <button class="btn btn-ghost" name="do" value="ai">Navrhnout zbylé pomocí AI (<?= $waiting ?>)</button>
        <p class="hint">Službě Claude (Anthropic) se pošle jen název příjemce a text odchozí platby, bez částek a čísel účtů.</p></form><?php endif ?>
    <?php endif ?>
    <form method="post" action="<?= url('/admin/vydaje/denik') ?>"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
    <table class="table ucd-open" data-no-tools><thead><tr><th>Datum</th><th>Platba</th><th>Částka</th><th>Druh</th></tr></thead><tbody>
      <?php foreach ($open as $t): $a = (float) $t['amount']; ?><tr>
        <td data-label="Datum"><?= cz_date($t['tx_date']) ?></td>
        <td data-label="Platba"><strong><?= e(trim((string) $t['counter_name']) !== '' ? $t['counter_name'] : ($a < 0 ? 'Odchozí platba' : 'Příchozí platba')) ?></strong><?php if (trim((string) $t['message']) !== ''): ?><br><small class="muted"><?= e($t['message']) ?></small><?php endif ?></td>
        <td data-label="Částka"><strong><?= modf_money($a, 2) ?></strong></td>
        <td data-label="Druh"><select name="kind[<?= (int) $t['id'] ?>]" aria-label="Druh platby <?= e(cz_date($t['tx_date']) . ', ' . modf_money($a, 2)) ?>"<?= $readonly ? ' disabled' : '' ?>><option value="">Vyberte</option>
          <?php if ($t['invoices']): ?><optgroup label="Úhrada faktury"><?php foreach ($t['invoices'] as $v): $val = 'faktura:' . (int) $v['id']; ?><option value="<?= $val ?>"<?= $t['pick'] === $val ? ' selected' : '' ?>><?= e(vyd_supplier_label($v, $suppliers) . ($v['number'] !== '' ? ', č. ' . $v['number'] : '')) ?></option><?php endforeach ?></optgroup><optgroup label="Bez faktury"><?php endif ?>
          <?php foreach (ucd_kind_options($a) as $k => $label): ?><option value="<?= $k ?>"<?= $t['pick'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?><?php if ($t['invoices']): ?></optgroup><?php endif ?></select>
          <?php if ($t['why'] !== ''): ?><small class="muted ucd-why">Návrh: <?= e($t['why']) ?></small><?php elseif ($a > 0): ?><small class="ucd-why"><a href="<?= url('/admin/platby') ?>">Je od vlastníka? Přiřaďte ji k bytu</a></small><?php endif ?></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php if (!$readonly): ?><p class="actions"><button class="btn" name="do" value="confirm">Potvrdit zařazení</button> <small class="muted">Platby bez vybraného druhu počkají. Stejný protiúčet příště web zařadí podle Vás.</small></p><?php endif ?>
    </form>
  </section>
  <?php else: ?><p class="flash flash-ok">Všechny platby roku <?= $y ?> jsou zařazené.</p><?php endif ?>

  <?php if ($checks): ?>
  <section class="card" aria-labelledby="ucd-check-h"><h2 id="ucd-check-h">Co ještě zkontrolovat</h2>
    <ul class="hosp-checks"><?php foreach ($checks as $c): ?><li><p><?= e($c['text']) ?> <a href="<?= url($c['link']) ?>">Zobrazit</a></p></li><?php endforeach ?></ul></section>
  <?php endif ?>

  <?php if ($journal): ?>
  <section class="card" id="denik" aria-labelledby="ucd-j-h">
    <h2 id="ucd-j-h">Zápisy</h2>
    <form class="hosp-years" method="get" action="<?= url('/admin/vydaje/denik') ?>#denik"><input type="hidden" name="rok" value="<?= $y ?>"><label>Měsíc <select name="mesic" data-autosubmit>
      <?php foreach ($months as $m): ?><option value="<?= e($m) ?>"<?= $m === $month ? ' selected' : '' ?>><?= (int) $m ?>/<?= $y ?></option><?php endforeach ?></select></label><noscript><button class="btn btn-small">Zobrazit</button></noscript></form>
    <table class="table ucd-journal" data-no-tools><thead><tr><th>Datum</th><th>Text</th><th>Má dáti</th><th>Dal</th><th>Částka</th><th></th></tr></thead><tbody>
      <?php foreach ($journal as $r): if (substr($r['date'], 5, 2) !== $month) { continue; } ?><tr>
        <td data-label="Datum"><?= cz_date($r['date']) ?></td>
        <td data-label="Text"><?= e($r['text']) ?><?= $r['bank'] !== '' ? ' <small class="muted">' . e($r['bank']) . '</small>' : '' ?></td>
        <td data-label="Má dáti"><?= $r['md'] !== '' ? e($r['md']) : '?' ?></td><td data-label="Dal"><?= $r['d'] !== '' ? e($r['d']) : '?' ?></td>
        <td data-label="Částka"><?= modf_money($r['amount'], 2) ?></td>
        <td class="t-actions"><?php if (!$readonly && $r['tx'] && $r['kind'] !== '' && $r['kind'] !== 'vlastnik'): ?><form method="post" action="<?= url('/admin/vydaje/denik') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>"><input type="hidden" name="tx" value="<?= $r['tx'] ?>"><button class="link-btn" name="do" value="reopen">Změnit druh</button></form><?php endif ?></td>
      </tr><?php endforeach ?></tbody></table>
  </section>

  <section class="card" aria-labelledby="ucd-l-h">
    <h2 id="ucd-l-h">Obraty účtů za rok</h2>
    <p class="<?= abs($sumMd - $sumD) < 0.005 ? 'hint' : 'flash flash-error' ?>">Má dáti <?= modf_money($sumMd, 2) ?>, Dal <?= modf_money($sumD, 2) ?>.<?= $openCount ? ' Nezařazené platby (' . $openCount . ') v obratech nejsou.' : '' ?></p>
    <table class="table" data-no-tools><thead><tr><th>Účet</th><th>Skupina podle vyhlášky</th><th>Má dáti</th><th>Dal</th><th>Rozdíl</th></tr></thead><tbody>
      <?php foreach ($ledger as $a => $s): ?><tr><td data-label="Účet"><strong><?= e((string) $a) ?></strong></td><td data-label="Skupina"><?= e($s['group']) ?></td><td data-label="Má dáti"><?= modf_money($s['md'], 2) ?></td>
        <td data-label="Dal"><?= modf_money($s['d'], 2) ?></td><td data-label="Rozdíl"><?= modf_money($s['balance'], 2) ?></td></tr><?php endforeach ?></tbody></table>
  </section>
  <?php endif ?>

  <details class="card" id="ucty"><summary>Čísla účtů</summary>
    <p>Web používá obvyklá čísla. Má-li Vaše účetní jiná, přepište je tady.</p>
    <form method="post" action="<?= url('/admin/vydaje/denik') ?>"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
      <div class="ucd-acc"><?php foreach (['banka' => ['Bankovní účet']] + UCD_KINDS + (ucp_on() ? UCP_ACCOUNTS : []) as $k => $def): ?><label><span><?= e($def[0]) ?></span> <input type="text" name="acc[<?= $k ?>]" value="<?= e($accounts[$k]) ?>" inputmode="decimal" maxlength="13"<?= $readonly ? ' disabled' : '' ?>></label><?php endforeach ?></div>
      <?php if (ucp_on()): ?><label class="check"><input type="checkbox" name="cerpani" value="1"<?= ucp_draw_on() ? ' checked' : '' ?><?= $readonly ? ' disabled' : '' ?>> <span>S každou fakturou za opravu zúčtovat stejnou částku ze záloh na opravy</span></label><?php endif ?>
      <?php if (!$readonly): ?><p class="actions"><button class="btn btn-small" name="do" value="accounts">Uložit účty</button></p><?php endif ?>
    </form></details>
</div>
