<div class="wrap page">
  <header class="page-head"><h1>Platby a faktury</h1></header>
  <p class="lead">Výzva k platbě vznikne, když si dům něco objedná, nebo sama před koncem zaplaceného roku. Objednávku i nahlášenou platbu Vám pošleme e-mailem. Po připsání platby na účet ji tady podle variabilního symbolu potvrďte – předplatné se tím prodlouží a vystaví se faktura. Zálohovou fakturu, fakturu i opravný doklad otevřete ve sloupci Doklad.</p>
  <?php if (!$rows): ?><p class="empty">Zatím tu nejsou žádné platby.</p><?php else: ?>
  <?php $q = is_string($_GET['hledat'] ?? null) ? mb_substr(trim($_GET['hledat']), 0, 100) : '';
    $found = $q === '' ? $rows : array_filter($rows, fn($p) => hledat_ok($q, (string) $p['vs'], (string) $p['invoice_no'], (string) ($p['storno_no'] ?? ''), (string) $p['tenant_name'], (string) $p['tenant'], (string) ($p['partner_name'] ?? '')));
    $list = stranka($found, (int) ($_GET['strana'] ?? 1)); ?>
  <form class="domy-hledat" method="get" action="<?= url('/platby') ?>" role="search">
    <label>Hledat <input type="search" name="hledat" value="<?= e($q) ?>" maxlength="100" placeholder="Variabilní symbol, číslo faktury nebo název"></label>
    <button class="btn" type="submit">Hledat</button>
  </form>
  <?php if (!$list['total']): ?><p class="empty">Nic neodpovídá. <a href="<?= url('/platby') ?>">Zobrazit všechny platby</a></p><?php endif ?>
  <table class="table" id="payments"<?= $list['pages'] > 1 ? ' data-no-tools' : '' ?>>
    <thead><tr><th>Var. symbol</th><th>Dům</th><th>Částka</th><th>Období</th><th>Stav</th><th>Vytvořeno</th><th>Doklad</th></tr></thead>
    <tbody><?php foreach ($list['rows'] as $p): $open = in_array($p['status'], ['pending', 'claimed'], true); ?>
      <tr<?= $p['status'] === 'cancelled' ? ' class="is-off"' : '' ?>>
        <td data-label="Var. symbol"><code><?= e($p['vs']) ?></code></td>
        <td data-label="Dům"><?php if (!empty($p['partner_name'])): ?><a href="<?= url('/partneri/' . (int) $p['partner_id']) ?>"><?= e($p['partner_name']) ?></a> <small class="muted">(správce, <?= count(partner_lines($p)) ?> domů)</small><?php elseif ($p['tenant_name']): ?><a href="<?= url('/svj/' . $p['tenant']) ?>"><?= e($p['tenant_name']) ?></a><?php else: ?><?= e($p['tenant']) ?> <small class="muted">(smazáno)</small><?php endif ?></td>
        <td data-label="Částka"><?= pay_money($p) ?><?= ($p['kind'] ?? '') === 'domain' ? '<br><small class="muted">doména ' . e($p['item']) . '</small>' : (($p['kind'] ?? '') === 'ai' ? '<br><small class="muted">AI Plus</small>' : (($p['kind'] ?? '') === 'storage' ? '<br><small class="muted">úložiště +' . (int) $p['item'] . ' MB</small>' : (($p['kind'] ?? '') === 'aicredits' ? '<br><small class="muted">AI kredity +' . (int) $p['item'] . '</small>' : (($p['kind'] ?? '') === 'migration' ? '<br><small class="muted">převod obsahu z ' . e($p['item']) . '</small>' : (($p['kind'] ?? '') === 'credit' ? '<br><small class="muted">kredit služeb</small>' : (($p['kind'] ?? '') === 'addon' ? '<br><small class="muted">doplněk ' . e(implode(', ', array_column(payment_addons($p), 'name'))) . '</small>' : (isset(EDITIONS[$p['item'] ?? '']) ? '<br><small class="muted">edice ' . EDITIONS[$p['item']] . (payment_addons($p) ? ' + doplňky' : '') . '</small>' : ''))))))) ?></td>
        <td data-label="Období"><?= $p['period_from'] ? cz_date($p['period_from']) . ' – ' . cz_date($p['period_to']) : ((int) $p['months'] === 12 ? '1 rok' : 'jednorázově') ?></td>
        <td data-label="Stav"><span class="status status-<?= ['pending' => 'in_progress', 'claimed' => 'new', 'paid' => 'done', 'cancelled' => 'rsvp-no', 'storno' => 'rsvp-no'][$p['status']] ?>"><?= e(PAYMENT_STATUS[$p['status']]) ?></span><?= $p['paid_at'] ? '<br><small class="muted">' . cz_datetime($p['paid_at']) . ' · ' . e($p['confirmed_by']) . '</small>' : '' ?><?= $p['status'] === 'storno' ? '<br><small class="muted">storno ' . cz_datetime($p['storno_at']) . ': ' . e($p['storno_reason']) . '</small>' : '' ?></td>
        <td data-label="Vytvořeno"><?= cz_date($p['created_at']) ?></td>
        <td class="t-actions" data-label="Doklad"><a href="<?= url('/platby/' . $p['id'] . '/doklad') ?>"><?= in_array($p['status'], ['paid', 'storno'], true) ? 'Faktura ' . e($p['invoice_no']) : ($p['status'] === 'cancelled' ? '' : 'Zálohová faktura') ?></a>
          <?php if ($p['status'] === 'storno'): ?><br><a href="<?= url('/platby/' . $p['id'] . '/opravny-doklad') ?>">Opravný doklad <?= e($p['storno_no']) ?></a><?php endif ?>
          <?php if ($p['status'] === 'paid'): ?><details class="storno"><summary>Stornovat</summary>
            <form method="post" action="<?= url('/platby/' . $p['id'] . '/storno') ?>" class="form" data-confirm="Stornovat fakturu <?= e($p['invoice_no']) ?> (<?= pay_money($p) ?>)? Vznikne opravný doklad a vrátí se, co platba zapnula. Nejde to vzít zpět."><?= csrf_field() ?>
              <label>Důvod (bude na opravném dokladu) <input type="text" name="reason" maxlength="300" required placeholder="Např. zkušební platba, chybně vystaveno"></label>
              <button class="btn btn-small" type="submit">Stornovat opravným dokladem</button></form></details><?php endif ?>
          <?php if ($open): ?>
          <form method="post" action="<?= url('/platby/' . $p['id'] . '/potvrdit') ?>" class="inline-form" data-confirm="Potvrdit, že platba <?= pay_money($p) ?> s variabilním symbolem <?= e($p['vs']) ?> dorazila na účet?"><?= csrf_field() ?><button class="btn btn-small" type="submit">Platba dorazila</button></form>
          <form method="post" action="<?= url('/platby/' . $p['id'] . '/zrusit') ?>" class="inline-form" data-confirm="Zrušit tuto výzvu k platbě?"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Zrušit výzvu</button></form>
        <?php endif ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table>
  <?= strankovani($list, '/platby', ['hledat' => $q]) ?>
  <?php if (!empty($canReset)): ?>
  <details class="card" id="smazat-stare"><summary><strong>Smazat staré platby a číslovat od začátku</strong></summary>
    <p>Všechny platby v seznamu jsou zrušené nebo stornované. Smažou se i s doklady (celkem <?= count($rows) ?>) a další platba i faktura dostane číslo od 1. Webů domů se to netýká.</p>
    <p class="hint">Chcete-li si doklady nechat, otevřete je ve sloupci Doklad a uložte jako PDF. Jakmile bude některá platba uhrazená nebo bude čekat na zaplacení, tato možnost zmizí.</p>
    <form method="post" action="<?= url('/platby/smazat-stare') ?>" class="form" data-confirm="Smazat všechny platby v seznamu i s doklady? Nejde to vzít zpět."><?= csrf_field() ?>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> <span>Smazat platby i doklady, nejde to vzít zpět</span></label>
      <button class="btn btn-small" type="submit">Smazat a začít od 1</button></form></details>
  <?php endif ?>
  <?php endif ?>
</div>
