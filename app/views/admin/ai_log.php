<?php /* Spotřeba AI: $ym, $months, $rows (ai_log_month), $credits, $limit. */
$sumCred = array_sum(array_map(fn($r) => $r['paid'] === 'credits_h' ? (int) $r['credits'] / 100 : ($r['paid'] === 'credits' ? (int) $r['credits'] : 0), $rows));   // Kč z kreditu (od 12/2026 v haléřích)
$inc = count(array_filter($rows, fn($r) => $r['paid'] === 'included'));
$mName = fn(string $ym) => month_name((int) substr($ym, 5, 2)) . ' ' . substr($ym, 0, 4); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url(function_exists('platform_enabled') && platform_enabled() && shop_shown() ? '/admin/predplatne#ai-kredity' : '/admin/nastaveni#ai') ?>">← <?= function_exists('platform_enabled') && platform_enabled() && shop_shown() ? 'Předplatné' : 'Nastavení' ?></a></p>
  <header class="page-head"><h1>Spotřeba AI</h1>
    <p class="lead">Kdo, kdy a na co AI použil a kolik to stálo. Obsah textů ani otázek se tu neukládá.</p></header>
  <form method="get" class="filter-row"><label>Měsíc <select name="m" data-autosubmit><?php foreach ($months as $m): ?><option value="<?= $m ?>"<?= $m === $ym ? ' selected' : '' ?>><?= e($mName($m)) ?></option><?php endforeach ?></select></label>
    <button class="btn btn-small btn-ghost" type="submit">Zobrazit</button></form>
  <p><?= count($rows) ?> použití<?= $limit ? ' · v ceně edice ' . $inc . ' z ' . $limit : '' ?> · z kreditu <strong><?= number_format($sumCred, 2, ',', "\u{a0}") ?>&nbsp;Kč</strong><?php if (function_exists('platform_enabled') && platform_enabled()): ?> · zbývá <strong><?= number_format($credits, 0, ',', "\u{a0}") ?>&nbsp;Kč</strong><?php endif ?></p>
  <?php if (!$rows): ?><p class="empty">V tomto měsíci se AI nepoužila.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Kdy</th><th>Kdo</th><th>Na co</th><th>Hrazeno</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td data-label="Kdy"><?= e(cz_datetime($r['at'])) ?></td>
        <td data-label="Kdo"><?= $r['user_name'] ? e($r['user_name']) : '<span class="muted">web (automaticky)</span>' ?></td>
        <td data-label="Na co"><?= e($r['what']) ?></td>
        <td data-label="Hrazeno"><?= $r['paid'] === 'credits_h' ? '<strong>' . e(number_format((int) $r['credits'] / 100, 2, ',', "\u{a0}")) . "\u{a0}Kč</strong> z kreditu" : ($r['paid'] === 'credits' ? '<strong>' . (int) $r['credits'] . ' ' . ((int) $r['credits'] === 1 ? 'kredit' : ((int) $r['credits'] <= 4 ? 'kredity' : 'kreditů')) . '</strong>' : e(AI_LOG_PAID[$r['paid']] ?? $r['paid'])) ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</div>
