<?php /* Pohyby na účtech domu pro vlastníky (návrh 37): $months, $month, $accounts = hosp_bank_statement(), $years. */
$mn = ['', 'leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
$ml = fn(string $m) => $mn[(int) substr($m, 5, 2)] . ' ' . substr($m, 0, 4);
$um = fn($v) => hosp_money((float) $v, 2); ?>
<div class="wrap page hosp">
  <header class="page-head"><h1>Účty domu</h1>
    <p class="lead">Pohyby na účtech společenství po měsících. U plateb vlastníků se neukazuje, kdo platil; svůj stav najdete v části <a href="<?= url('/platby') ?>">Platby a zálohy</a>.</p></header>
  <?php if ($years): ?><p class="no-print"><a href="<?= url('/hospodareni/' . (int) $years[0]) ?>">← Hospodaření za rok <?= (int) $years[0] ?></a></p><?php endif ?>
  <?php if (!$months): ?><p class="empty">Na účtech zatím nejsou žádné pohyby.</p><?php else: ?>
  <form method="get" action="<?= url('/hospodareni/ucty') ?>" class="inline-form no-print"><label for="ucty-mesic">Měsíc</label>
    <select id="ucty-mesic" name="mesic" data-autosubmit><?php foreach ($months as $mm): ?><option value="<?= e($mm) ?>"<?= $mm === $month ? ' selected' : '' ?>><?= e($ml($mm)) ?></option><?php endforeach ?></select>
    <noscript><button class="btn btn-small" type="submit">Zobrazit</button></noscript></form>
  <?php foreach ($accounts as $a): ?>
  <section class="card hosp-ucet">
    <h2><?= e($a['name']) ?></h2>
    <p><?php if ($a['balance'] !== null): ?>Zůstatek k <?= e(cz_date($a['balance_at'])) ?>: <strong><?= $um($a['balance']) ?></strong> · <?php endif ?><span><?= e($ml($month)) ?></span>: příjmy <strong><?= $um($a['in']) ?></strong>, výdaje <strong><?= $um($a['out']) ?></strong></p>
    <?php if (!$a['rows']): ?><p class="empty">V tomto měsíci žádný pohyb.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Datum</th><th>Pohyb</th><th class="num">Částka</th></tr></thead><tbody>
      <?php foreach ($a['rows'] as $t): ?><tr><td data-label="Datum"><?= e(cz_date($t['date'])) ?></td>
        <td data-label="Pohyb"><?= e($t['label']) ?><?= $t['detail'] !== '' ? ' <small class="muted">' . e($t['detail']) . '</small>' : '' ?></td>
        <td data-label="Částka" class="num<?= $t['amount'] < 0 ? '' : ' is-ok' ?>"><?= ($t['amount'] < 0 ? '−' : '+') . $um(abs($t['amount'])) ?></td></tr><?php endforeach ?>
    </tbody></table></div><?php endif ?>
  </section>
  <?php endforeach ?>
  <p class="hint">Pohyby web stahuje z banky nebo z nahraných výpisů. Doklady k výdajům má výbor; s dotazem se obraťte na něj.</p>
  <?php endif ?>
</div>
