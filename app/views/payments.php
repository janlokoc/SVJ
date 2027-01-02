<div class="wrap page narrow">
  <header class="page-head"><h1>Platby a zálohy</h1><?php if ($rows): ?><p class="lead">Předpis záloh a stav plateb u Vašich jednotek podle účetnictví společenství.</p><?php endif ?></header>
  <?php if (!$rows && $hasUnits): ?><?= empty_state(['icon' => 'wallet', 'title' => 'Tady uvidíte své zálohy a platby', 'text' => 'Kolik máte platit, kolik je zaplaceno a QR kód pro platbu. Přehled sem nahrává výbor.', 'rows' => ['Zaplaceno', 'Zaplaceno', 'K úhradě']]) ?><?php elseif (!$rows): ?><p class="empty">K Vašemu účtu není přiřazena žádná jednotka.</p><?php endif ?>
  <?php foreach ($rows as $r): $bal = (float) $r['balance']; ?>
  <section class="card pay-unit">
    <h2 translate="no"><?= e(unit_name($r)) ?></h2>
    <?php /* Co přesně QR kóduje (account_qr): účet, částka a variabilní symbol z číslic, nejvýš 10 – totéž textem ke zkopírování. */
      $payVs = mb_substr((string) preg_replace('/\D/', '', (string) $r['vs']), 0, 10);
      $payOnce = function_exists('obor') && obor() !== '';   // ukázky oborů: platí se jednou za rok, ne měsíčně
      $payWays = array_filter([['Doplatit nedoplatek', $r['qr_debt'], -$bal], ['Zaplatit měsíční zálohu', $payOnce ? '' : $r['qr_month'], (float) $r['prescribed']]], fn($w) => $w[1] !== ''); ?>
    <dl class="pay-data">
      <dt>Měsíční záloha</dt><dd><?= account_money((float) $r['prescribed']) ?></dd>
      <?php if ($showState ?? true): ?><?php if ($r['bank']): ?><dt>Platby přijaté po <?= cz_date($r['as_of']) ?></dt><dd><?= account_money($r['bank']) ?></dd><?php endif ?>
      <dt><?= $r['bank'] ? 'Stav včetně těchto plateb' : 'Stav k ' . cz_date($r['as_of']) ?></dt><dd><strong class="<?= $bal < 0 ? 'is-debt' : 'is-ok' ?>"><?= $bal < 0 ? 'nedoplatek ' . account_money(-$bal) : ($bal > 0 ? 'přeplatek ' . account_money($bal) : 'vyrovnáno') ?></strong><?php if ((string) $r['account_note'] !== ''): ?><span class="pay-reason" translate="no"><?= e($r['account_note']) ?></span><?php endif ?></dd><?php endif ?>
      <?php if (!$payWays): /* s QR kódem jsou účet i symbol níž u platby, i s tlačítkem ke zkopírování */ ?>
      <?php if (setting('account') !== ''): ?><dt>Účet společenství</dt><dd translate="no"><?= e(setting('account')) ?></dd><?php endif ?>
      <?php if ((string) $r['vs'] !== ''): ?><dt>Variabilní symbol</dt><dd><code><?= e($r['vs']) ?></code></dd><?php endif ?>
      <?php endif ?>
    </dl>
    <?php if ($payWays): ?><div class="pay">
      <?php foreach ($payWays as [$payLabel, $payQr, $payAmount]): $payPlain = number_format($payAmount, 2, ',', ''); ?>
      <div class="pay-how">
        <h3><?= $payLabel ?></h3>
        <div class="pay-how-body">
          <div class="pay-qr"><?= $payQr ?></div>
          <dl class="pay-copy">
            <div><dt>Číslo účtu</dt><dd translate="no"><?= e(setting('account')) ?></dd><button class="btn btn-small btn-ghost" type="button" data-copy="<?= e(setting('account')) ?>">Zkopírovat</button></div>
            <?php if ($payVs !== ''): ?><div><dt>Variabilní symbol</dt><dd translate="no"><?= e($payVs) ?></dd><button class="btn btn-small btn-ghost" type="button" data-copy="<?= e($payVs) ?>">Zkopírovat</button></div><?php endif ?>
            <div><dt>Částka</dt><dd><?= account_money($payAmount) ?></dd><button class="btn btn-small btn-ghost" type="button" data-copy="<?= e($payPlain) ?>">Zkopírovat</button></div>
          </dl>
        </div>
        <?php /* Na telefonu: QR kód jako obrázek do galerie (aplikace bank ho umí načíst z obrázku) a všechny údaje naráz.
          Přímé otevření aplikace banky z webu v ČR spolehlivě nefunguje (pro QR platbu není společný odkaz) – proto ne „Otevřít v bance“. */ ?>
        <div class="pay-phone">
          <button class="btn" type="button" data-pay-qr-save="qr-platba-<?= e(($payVs !== '' ? $payVs . '-' : '') . (int) round($payAmount)) ?>-kc.png">Uložit QR kód do telefonu</button>
          <button class="btn btn-ghost" type="button" data-copy="<?= e(pay_copy_all_text(setting('account'), $payAmount, $payVs)) ?>">Zkopírovat vše</button>
          <p class="hint">V aplikaci banky zvolte QR platbu a uložený obrázek načtěte z galerie.</p>
        </div>
      </div>
      <?php endforeach ?>
    </div>
    <p class="hint pay-hint-desk">QR kód načtěte aplikací banky v telefonu. Platíte-li z tohoto zařízení, zkopírujte údaje vedle kódu.</p><?php endif ?>
    <?php if (($showState ?? true) && function_exists('ledger_account') && ($acc = ledger_account((int) $r['id'])) && ($acc['receivables'] || $acc['payments'])): require __DIR__ . '/ext/ledger/_unit.php'; endif ?>
  </section>
  <?php endforeach ?>
  <?php if ($rows): ?><p class="hint">Údaje nahrává výbor z účetnictví k uvedenému dni; platby, které na účet společenství přijdou později, se připočítávají podle výpisu z banky.</p><?php endif ?>
</div>
