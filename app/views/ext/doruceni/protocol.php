<?php /* Doklad o doručení měsíční informace o spotřebě. $ym, $rows (mnotice_protocol) */
$ok = count(array_filter($rows, fn($r) => $r['delivered'])); ?>
<div class="wrap page print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/odecty/dalkove') ?>">← Dálkové odečty</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <h1>Doklad o doručení informace o spotřebě za <?= e(month_label($ym)) ?></h1>
  <p><?= e(site('full')) ?> · informace zpřístupněna na webu v části Odečty měřidel (chráněný přístup každého obyvatele ke své jednotce) a obyvatelé upozorněni e-mailem (zákon č. 67/2013 Sb., § 8a).</p>
  <p><strong><?= $ok ?> z <?= count($rows) ?></strong> jednotek s daty za tento měsíc má doložené odeslané upozornění.</p>
  <table class="table print-table"><thead><tr><th>Jednotka</th><th>Příjemce</th><th>Upozornění odesláno</th><th>Informaci otevřel(a)</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <?php if (!$r['recipients']): ?><tr><td data-label="Jednotka"><strong><?= e(unit_name($r['unit'])) ?></strong></td><td colspan="3"><em>bez záznamu – nikdo z jednotky nemá účet s e-mailem, nebo upozornění odešlo před zavedením dokladu</em></td></tr><?php endif ?>
    <?php foreach ($r['recipients'] as $i => $p): ?><tr><td data-label="Jednotka"><?= $i === 0 ? '<strong>' . e(unit_name($r['unit'])) . '</strong>' : '' ?></td><td data-label="Příjemce"><?= e((string) ($p['name'] ?? '')) ?> <small class="muted"><?= e($p['email']) ?></small></td>
      <td data-label="Upozornění odesláno"><?= e(cz_datetime(substr($p['sent_at'], 0, 16))) ?><?= (int) $p['ok'] ? '' : ' – <strong>nepodařilo se</strong>' ?></td><td data-label="Informaci otevřel(a)"><?= $p['viewed_at'] ? e(cz_datetime(substr($p['viewed_at'], 0, 16))) : '–' ?></td></tr><?php endforeach ?>
  <?php endforeach ?>
  </tbody></table>
  <p class="hint">„Odesláno“ = e-mail předaný k doručení serveru webu; doručení do schránky příjemce web neověřuje. „Otevřel(a)“ = první zobrazení části Odečty měřidel po upozornění. Obyvatel bez internetu si může vyžádat informaci v listinné podobě.</p>
</div>
