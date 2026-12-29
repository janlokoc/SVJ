<?php /* Můj byt: $rows (mujbyt_data), $tickets (počet otevřených hlášení obyvatele, null = sekce vypnutá) */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Můj byt</h1><p class="lead">Co se týká Vaší jednotky, na jednom místě.</p></header>
  <?php if (!$rows): ?><p class="empty">K Vašemu účtu není přiřazena žádná jednotka.</p><?php endif ?>
  <?php foreach ($rows as $r): $un = $r['unit']; $acc = $r['account']; ?>
  <section class="card mybyt">
    <h2 translate="no"><?= e(unit_name($un)) ?></h2>
    <?php if ((string) $un['share'] !== ''): ?><p class="hint"><span>Spoluvlastnický podíl</span> <span translate="no"><?= e((string) $un['share']) ?></span></p><?php endif ?>
    <div class="mybyt-grid">
      <?php if ($r['payOn']): ?>
      <div class="mybyt-box">
        <h3>Platby a zálohy</h3>
        <?php if ($acc): $bal = $acc['balance']; ?>
        <dl class="pay-data"><dt>Měsíční záloha</dt><dd><?= account_money($acc['prescribed']) ?></dd>
          <?php if ($bal !== null): ?><dt>Stav plateb</dt><dd><strong class="<?= $bal < 0 ? 'is-debt' : 'is-ok' ?>"><?= $bal < 0 ? 'nedoplatek ' . account_money(-$bal) : ($bal > 0 ? 'přeplatek ' . account_money($bal) : 'vyrovnáno') ?></strong></dd><?php endif ?></dl>
        <p><a href="<?= url('/platby') ?>"><?= $bal !== null && $bal < 0 && pay_debt_visible() ? 'Zaplatit QR kódem' : 'Podrobnosti a QR platba' ?></a></p>
        <?php else: ?><p class="empty">Výbor zatím přehled plateb k Vaší jednotce nezveřejnil.</p><?php endif ?>
      </div>
      <?php endif ?>
      <?php if ($r['readOn']): ?>
      <div class="mybyt-box">
        <h3>Odečty měřidel</h3>
        <?php if ($r['readings']): ?>
        <dl class="pay-data"><?php foreach ($r['readings'] as $rd): ?><dt><?= e(READING_KINDS[$rd['kind']] ?? $rd['kind']) ?></dt><dd><?= e(str_replace('.', ',', (string) (float) $rd['amount'])) ?> <small>(<?= cz_date($rd['read_date']) ?>)</small></dd><?php endforeach ?></dl>
        <?php else: ?><p class="empty">Zatím tu není žádný odečet.</p><?php endif ?>
        <p><a href="<?= url('/odecty') ?>">Spotřeba a odečty</a></p>
      </div>
      <?php endif ?>
      <?php if ($r['statement'] || !empty($r['statementDoc']) || !empty($r['statementOn'])): $st = $r['statement']; $sd = $r['statementDoc'] ?? null; ?>
      <div class="mybyt-box">
        <h3>Vyúčtování</h3>
        <?php if ($st): ?>
        <p><?= e($st['title']) ?></p>
        <p><a href="<?= url('/vyuctovani') ?>#v<?= (int) $st['id'] ?>">Otevřít vyúčtování</a></p>
        <?php endif ?>
        <?php if ($sd): ?>
        <p><?= e($sd['title']) ?><?php if ($sd['doc_date']): ?> <small class="nowrap">(<?= cz_date($sd['doc_date']) ?>)</small><?php endif ?></p>
        <p><a href="<?= url('/soubor/' . (int) $sd['id']) ?><?= $sd['filename'] ? '?stahnout' : '' ?>"<?= $sd['filename'] ? ' download' : '' ?>><?= icon('download') ?> Stáhnout vyúčtování</a></p>
        <?php endif ?>
        <?php if (!$st && !$sd): ?><p class="empty">Zatím žádné.</p><?php endif ?>
      </div>
      <?php endif ?>
      <?php if ($r['cases'] || $tickets !== null): ?>
      <div class="mybyt-box">
        <h3>Závady</h3>
        <?php if ($tickets !== null): ?><p><a href="<?= url('/zavady') ?>">Nahlásit závadu</a><?php if ($tickets): ?> <small>(<span>otevřená hlášení:</span> <?= (int) $tickets ?>)</small><?php endif ?></p><?php endif ?>
        <?php if ($r['cases'] && $tickets === null): ?><p><a href="<?= url('/byt') ?>">Závady v bytě</a></p><?php endif ?>
      </div>
      <?php endif ?>
    </div>
  </section>
  <?php endforeach ?>
  <?php if ($rows): ?><p class="hint">Údaje jsou stejné jako na jednotlivých stránkách; tady je máte pohromadě.</p><?php endif ?>
  <?php if ($rows && !empty($aiOn)): ?>
  <details class="card mybyt-ai" id="asistent"<?= !empty($aiGrants) ? ' open' : '' ?>>
    <summary>Zeptejte se AI asistenta</summary>
    <p>Svému AI asistentovi (Claude, ChatGPT a dalším, kteří umějí vlastní konektor) můžete dát přístup k údajům na této stránce. Pak se ho zeptáte třeba „Kolik platím na zálohách?“. Asistent uvidí jen Vaše jednotky a nic nemůže měnit.</p>
    <p><input type="text" class="join-url" value="<?= e(absolute_url('/mcp')) ?>" readonly data-select-all aria-label="Adresa pro AI asistenta"> <button class="btn btn-small" type="button" data-copy="<?= e(absolute_url('/mcp')) ?>">Zkopírovat adresu</button></p>
    <p class="hint">Adresu vložte do nastavení asistenta jako vlastní konektor (ne do chatu). Asistent Vás pošle sem na web, přihlásíte se a připojení potvrdíte. Zda to asistent umí, záleží i na jeho tarifu; služba asistenta je mimo tento web a údaje zpracuje podle svých podmínek.</p>
    <?php if (!empty($aiGrants)): ?>
    <table class="table"><thead><tr><th>Připojená aplikace</th><th>Naposledy použita</th><th></th></tr></thead><tbody>
      <?php foreach ($aiGrants as $g): ?><tr>
        <td data-label="Připojená aplikace"><strong><?= e($g['client_name']) ?></strong><br><small class="muted">od <?= e(cz_datetime($g['created_at'])) ?></small></td>
        <td data-label="Naposledy použita"><?= $g['last_used_at'] !== '' ? e(cz_datetime($g['last_used_at'])) : '–' ?></td>
        <td><form method="post" action="<?= url('/muj-byt/aplikace') ?>" data-confirm="Odpojit aplikaci „<?= e($g['client_name']) ?>“? K Vašim údajům se už nedostane."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="btn btn-small btn-ghost nowrap" type="submit">Odpojit</button></form></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php endif ?>
  </details>
  <?php endif ?>
</div>
