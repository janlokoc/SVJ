<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/jednotky') ?>">← Jednotky</a></p>
  <header class="page-head"><h1>Import z katastru</h1>
    <p class="lead">Založí jednotky a doplní k nim vlastníky a spoluvlastnické podíly podle katastru nemovitostí. <?= help_link('import-z-katastru', 'Návod se snímky') ?></p></header>
  <?php if ($parsed && !$parsed['units']) { $errors = ['Ve vloženém textu se nepodařilo najít žádné vlastníky s jednotkami. Zkopírujte celou stránku stavby včetně části „Vlastníci, jiní oprávnění“.']; require __DIR__ . '/../_errors.php'; } ?>
  <form method="post" action="<?= url('/admin/jednotky/import') ?>" class="card form">
    <?= csrf_field() ?>
    <label>Text z Nahlížení do katastru nemovitostí
      <textarea name="text" id="cadastre-text" rows="<?= $parsed && $parsed['units'] ? 4 : 12 ?>" required><?= e($text) ?></textarea></label>
    <p class="hint">Na webu nahlizenidokn.cuzk.gov.cz otevřete stránku stavby (bytového domu), označte celý její obsah (Ctrl+A), zkopírujte (Ctrl+C) a vložte sem. Před uložením uvidíte náhled.</p>
    <p class="hint only-phone">Na telefonu se to dělá těžko. Vraťte se k tomu na počítači, ostatní kroky jdou i bez jednotek.</p>
    <p class="hint only-phone">Na telefonu se celá stránka kopíruje těžko – pohodlnější je to na počítači. Jednotky můžete také <a href="<?= url('/admin/jednotky') ?>">založit ručně podle čísel bytů</a>.</p>
    <div class="actions">
      <button class="btn<?= $parsed && $parsed['units'] ? ' btn-ghost' : '' ?>" type="submit" name="action" value="preview">Zobrazit náhled</button>
      <?php if ($parsed && $parsed['units']): $extra = count(array_diff_key($existing, array_flip(array_map(fn($u) => $u['entrance'] . '/' . $u['number'], $parsed['units'])))); if ($extra): ?>
        <label class="check"><input type="checkbox" name="remove_others"> <span>Smazat <?= $extra ?> jednotek, které ve výpisu z katastru nejsou <small>Jen jednotky, ke kterým není přiřazen žádný účet. Hodí se po dřívějším chybném importu.</small></span></label>
      <?php endif ?><button class="btn btn-big" type="submit" name="action" value="save">Uložit <?= count($parsed['units']) ?> jednotek</button><?php endif ?>
    </div>
  </form>
  <?php if ($parsed && $parsed['units']): ?>
    <h2>Náhled</h2>
    <p>Nalezeno jednotek: <strong><?= count($parsed['units']) ?></strong>. Součet podílů: <strong><?= percent_cz($parsed['total'] * 100) ?></strong><?= abs($parsed['total'] - 1) < 0.0001 ? ' – sedí.' : ' – nevychází na 100 %, zkontrolujte, zda je text úplný.' ?></p>
    <?php if ($parsed['by_cp']): ?><div class="flash flash-info">Dům má <?= count($parsed['by_cp']) ?> čísel popisných (<?= e(implode(', ', $parsed['by_cp'])) ?>). Vchody se označí těmito čísly a jednotky se budou jmenovat stejně jako v katastru, například <?= e(array_key_first($parsed['units'])) ?>.</div><?php endif ?>
    <?php $snap = cadastre_snapshot(); $diff = cadastre_diff($parsed, $snap); if ($snap): ?>
    <div class="card card-soft"><h3>Změny od posledního importu (<?= e(cz_date(substr($snap['at'], 0, 10))) ?>)</h3>
      <?php if (!$diff): ?><p class="muted">Vlastníci ani podíly se nezměnili.</p><?php else: ?><ul>
      <?php foreach ($diff as $d): ?><li><strong><?= e($d['unit']) ?></strong>: <?= e(match ($d['what']) { 'new' => 'nová jednotka – ' . $d['new'], 'gone' => 'v katastru už není (dřív ' . $d['old'] . ')', 'share' => 'podíl ' . $d['old'] . ' → ' . $d['new'], default => 'vlastník ' . $d['old'] . ' → ' . $d['new'] }) ?></li><?php endforeach ?>
      </ul><p class="hint">Po uložení se u jednotek přepíše vlastník dle evidence; účty obyvatel na webu zůstávají – nového vlastníka pozvěte, bývalému účet ukončete v Uživatelích.</p><?php endif ?></div>
    <?php endif ?>
    <?php if (!empty($parsed['meta'])): $mt = $parsed['meta']; ?><p class="muted">Stavba <?= e($mt['stavba'] ?? '') ?><?= isset($mt['ku']) ? ' · k. ú. ' . e($mt['ku']) : '' ?><?= isset($mt['lv']) ? ' · LV ' . e($mt['lv']) : '' ?><?= isset($mt['pozemek']) ? ' · pozemek ' . e($mt['pozemek']) : '' ?><?= isset($mt['platnost']) ? ' · data k ' . e(cz_date($mt['platnost'])) : '' ?></p><?php endif ?>
    <?php if (array_filter(array_column($parsed['units'], 'kind_est'))): ?><p class="hint">Druh jednotky (byt, garáž) katastr ve vloženém textu neuvádí, proto je to <strong>odhad podle podílu</strong> – garáže a sklepy mají výrazně menší podíl než byty. Po uložení ho můžete u jednotky změnit; ručně zadaný druh další import nepřepíše.</p><?php endif ?>
    <?php foreach ($parsed['warnings'] as $w): ?><div class="flash flash-info"><?= e($w) ?></div><?php endforeach ?>
    <p class="hint">Uložením se u existujících jednotek přepíše vlastník dle evidence a podíl. Patro, poznámka a přiřazené účty zůstanou. Adresy vlastníků z katastru se uloží k jednotce pro seznam členů a doručování; vidí je jen správci webu.</p>
    <table class="table">
      <thead><tr><th>Jednotka</th><th>V katastru</th><th>Druh</th><th>Vlastník dle evidence</th><th>Podíl</th><th>Stav</th></tr></thead>
      <tbody>
      <?php foreach ($parsed['units'] as $key => $u): $ex = $existing[$u['entrance'] . '/' . $u['number']] ?? null; ?>
        <tr>
          <td data-label="Jednotka"><strong><?= e($parsed['by_cp'] ? $u['entrance'] . '/' . $u['number'] : unit_name($u)) ?></strong></td>
          <td data-label="V katastru"><?= e($key) ?></td>
          <td data-label="Druh"><?= e(UNIT_KINDS[$u['kind']] ?? '') ?><?= $u['kind_est'] ? ' <small class="muted">odhad</small>' : '' ?></td>
          <td data-label="Vlastník dle evidence"><?= e($u['owner_note']) ?></td>
          <td data-label="Podíl"><?= e($u['share']) ?> <small class="muted"><?= e(share_percent_cz($u['share'])) ?></small></td>
          <td data-label="Stav"><?php if (!$ex): ?><span class="status status-done">nová</span><?php elseif ($ex['share'] === $u['share'] && $ex['owner_note'] === $u['owner_note']): ?><span class="muted">beze změny</span><?php else: ?><span class="status status-in_progress">změna</span><?php endif ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>
</div>
