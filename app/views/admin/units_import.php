<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/jednotky') ?>">← Jednotky</a></p>
  <?php $fromApi = $parsed && ($parsed['owners'] ?? true) === false; $ents = array_values(array_filter(entrances())); $found = $parsed && $parsed['units']; ?>
  <header class="page-head"><h1>Jednotky domu</h1>
    <p class="lead<?= cadastre_api_ready() || $found ? '' : ' no-phone' ?>"><?= $existing ? 'Doplňte vlastníky a podíly z katastru nemovitostí.' : 'Pro začátek stačí byty. Podíly a vlastníky můžete doplnit kdykoli později.' ?> <?= help_link('import-z-katastru', 'Návod se snímky') ?></p></header>
  <?php if (!empty($apiError)) { $errors = [$apiError]; require __DIR__ . '/../_errors.php'; }
  elseif ($parsed && !$parsed['units']) { $errors = ['Ve vloženém textu se nepodařilo najít žádné vlastníky s jednotkami. Zkopírujte celou stránku stavby včetně části „Vlastníci, jiní oprávnění“.']; require __DIR__ . '/../_errors.php'; } ?>
  <?php if (cadastre_api_ready() && !$found): ?>
  <form method="post" action="<?= url('/admin/jednotky/import') ?>" class="card form" id="z-katastru">
    <?= csrf_field() ?><input type="hidden" name="source" value="api">
    <h2>Načíst z katastru</h2>
    <?php if (ares_ico(setting('ico')) !== null): ?>
    <p>Web najde dům podle IČO a načte jednotky s podíly. Jména vlastníků tudy katastr neposílá.</p>
    <div class="actions"><button class="btn btn-big" type="submit" name="action" value="preview">Načíst jednotky</button></div>
    <?php else: ?>
    <p>Web najde dům podle IČO. Nejdřív ho <a href="<?= url('/admin/nastaveni') ?>">doplňte v nastavení</a>.</p>
    <?php endif ?>
  </form>
  <?php endif ?>
  <?php if (!$existing && !$found): ?>
  <form method="post" action="<?= url('/admin/jednotky/pocet') ?>" class="card form<?= cadastre_api_ready() ? '' : ' no-phone' /* bez klíče ke katastru se na telefonu jednotky nezakládají (rozhodnutí provozovatele 30. 12. 2026) */ ?>" id="podle-poctu">
    <?= csrf_field() ?>
    <h2><?= cadastre_api_ready() ? 'Nebo zadejte počet bytů' : 'Stačí počet bytů' ?></h2>
    <?php if (count($ents) > 1): ?>
      <?php foreach ($ents as $en): ?>
      <fieldset class="units-range"><legend>Vchod <?= e($en) ?></legend>
        <label>Byty od <input type="number" inputmode="numeric" name="od[<?= e($en) ?>]" min="1" max="99999"></label>
        <label>do <input type="number" inputmode="numeric" name="do[<?= e($en) ?>]" min="1" max="99999"></label></fieldset>
      <?php endforeach ?>
    <?php else: ?>
      <label>Kolik je v domě bytů <input type="number" inputmode="numeric" name="count" min="1" max="<?= UNITS_QUICK_MAX ?>" required></label>
    <?php endif ?>
    <div class="actions"><button class="btn btn-big" type="submit">Založit byty</button></div>
    <p class="hint"><?= count($ents) > 1 ? '' : 'Očíslujeme je od 1. ' ?>Čísla i vchody můžete potom upravit.</p>
  </form>
  <?php endif ?>
  <?php if (!$fromApi): ?>
  <?php if (!$found): /* na telefonu se text z katastru nevkládá, web odkáže na počítač */ ?>
  <section class="card only-phone" id="na-pocitaci"><h2><?= $existing || cadastre_api_ready() ? 'Vlastníky doplňte na počítači' : 'Jednotky založte na počítači' ?></h2>
    <p>Na počítači se přihlaste na <strong><?= e(preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/'))) ?></strong> a otevřete Jednotky → <?= $existing ? 'Import z katastru' : 'Načíst byty z katastru' ?>.<?= $existing || start_launched() ? '' : ' Ostatní kroky Spuštění webu na to nečekají, pokračovat můžete i tady.' ?></p>
    <?php if (!start_launched()): ?><div class="actions"><a class="btn" href="<?= url('/admin/start') ?>">Zpět na Spuštění webu</a></div><?php endif ?></section>
  <?php endif ?>
  <form method="post" action="<?= url('/admin/jednotky/import') ?>" class="card form<?= $found ? '' : ' no-phone' ?>" id="z-textu">
    <?= csrf_field() ?>
    <?php if (!$found): ?><h2>S vlastníky z katastru</h2><?php endif ?>
    <label>Text z Nahlížení do katastru nemovitostí
      <textarea name="text" id="cadastre-text" rows="<?= $found ? 4 : 8 ?>" required><?= e($text) ?></textarea></label>
    <p class="hint">Na webu <a href="https://nahlizenidokn.cuzk.gov.cz/" target="_blank" rel="noopener noreferrer">nahlizenidokn.cuzk.gov.cz</a> se přihlaste, třeba bankovní identitou. Bez přihlášení katastr vlastníky neukáže. Najděte stavbu, označte celou stránku (Ctrl+A), zkopírujte (Ctrl+C) a vložte sem. Před uložením uvidíte náhled.</p>
  <?php else: ?>
  <form method="post" action="<?= url('/admin/jednotky/import') ?>" class="card form">
    <?= csrf_field() ?><input type="hidden" name="source" value="api">
    <p>Je to Váš dům? <strong><?= e($parsed['meta']['stavba']) ?></strong></p>
  <?php endif ?>
    <div class="actions">
      <?php if (!$fromApi): ?><button class="btn<?= $found ? ' btn-ghost' : '' ?>" type="submit" name="action" value="preview">Zobrazit náhled</button><?php endif ?>
      <?php if ($found): $extra = count(array_diff_key($existing, array_flip(array_map(fn($u) => $u['entrance'] . '/' . $u['number'], $parsed['units'])))); if ($extra): ?>
        <label class="check"><input type="checkbox" name="remove_others"> <span>Smazat <?= $extra ?> jednotek, které ve výpisu z katastru nejsou <small>Jen jednotky, ke kterým není přiřazen žádný účet. Hodí se po dřívějším chybném importu.</small></span></label>
      <?php endif ?><button class="btn btn-big" type="submit" name="action" value="save">Uložit <?= count($parsed['units']) ?> jednotek</button><?php endif ?>
      <?php if ($fromApi): ?><a class="btn btn-ghost" href="<?= url('/admin/jednotky/import') ?>">Zpět</a><?php endif ?>
    </div>
  </form>
  <?php if ($parsed && $parsed['units']): ?>
    <h2>Náhled</h2>
    <p>Nalezeno jednotek: <strong><?= count($parsed['units']) ?></strong>. Součet podílů: <strong><?= percent_cz($parsed['total'] * 100) ?></strong><?= abs($parsed['total'] - 1) < 0.0001 ? ' – sedí.' : ($fromApi ? ' – nevychází na 100 %. Část domu má možná jiné číslo popisné.' : ' – nevychází na 100 %, zkontrolujte, zda je text úplný.') ?></p>
    <?php if ($parsed['by_cp']): ?><div class="flash flash-info">Dům má <?= count($parsed['by_cp']) ?> čísel popisných (<?= e(implode(', ', $parsed['by_cp'])) ?>). Vchody se označí těmito čísly a jednotky se budou jmenovat stejně jako v katastru, například <?= e(array_key_first($parsed['units'])) ?>.</div><?php endif ?>
    <?php $snap = cadastre_snapshot(); $diff = cadastre_diff($parsed, $snap); if ($snap && !$fromApi): ?>
    <div class="card card-soft"><h3>Změny od posledního importu (<?= e(cz_date(substr($snap['at'], 0, 10))) ?>)</h3>
      <?php if (!$diff): ?><p class="muted">Vlastníci ani podíly se nezměnili.</p><?php else: ?><ul>
      <?php foreach ($diff as $d): ?><li><strong><?= e($d['unit']) ?></strong>: <?= e(match ($d['what']) { 'new' => 'nová jednotka – ' . $d['new'], 'gone' => 'v katastru už není (dřív ' . $d['old'] . ')', 'share' => 'podíl ' . $d['old'] . ' → ' . $d['new'], default => 'vlastník ' . $d['old'] . ' → ' . $d['new'] }) ?></li><?php endforeach ?>
      </ul><p class="hint">Po uložení se u jednotek přepíše vlastník dle evidence; účty obyvatel na webu zůstávají – nového vlastníka pozvěte, bývalému účet ukončete v Uživatelích.</p><?php endif ?></div>
    <?php endif ?>
    <?php if (!empty($parsed['meta'])): $mt = $parsed['meta']; ?><p class="muted">Stavba <?= e($mt['stavba'] ?? '') ?><?= isset($mt['ku']) ? ' · k. ú. ' . e($mt['ku']) : '' ?><?= isset($mt['lv']) ? ' · LV ' . e($mt['lv']) : '' ?><?= isset($mt['pozemek']) ? ' · pozemek ' . e($mt['pozemek']) : '' ?><?= isset($mt['platnost']) ? ' · data k ' . e(cz_date($mt['platnost'])) : '' ?></p><?php endif ?>
    <?php if (array_filter(array_column($parsed['units'], 'kind_est'))): ?><p class="hint">Druh jednotky (byt, garáž) katastr ve vloženém textu neuvádí, proto je to <strong>odhad podle podílu</strong> – garáže a sklepy mají výrazně menší podíl než byty. Po uložení ho můžete u jednotky změnit; ručně zadaný druh další import nepřepíše.</p><?php endif ?>
    <?php foreach ($parsed['warnings'] as $w): ?><div class="flash flash-info"><?= e($w) ?></div><?php endforeach ?>
    <?php if ($fromApi): ?><p class="hint">U jednotek, které už na webu jsou, se přepíše jen podíl a druh.</p><?php else: ?><p class="hint">Uložením se u existujících jednotek přepíše vlastník dle evidence a podíl. Patro, poznámka a přiřazené účty zůstanou. Adresy vlastníků z katastru se uloží k jednotce pro seznam členů a doručování; vidí je jen správci webu.</p><?php endif ?>
    <table class="table">
      <thead><tr><th>Jednotka</th><th>V katastru</th><th>Druh</th><?= $fromApi ? '' : '<th>Vlastník dle evidence</th>' ?><th>Podíl</th><th>Stav</th></tr></thead>
      <tbody>
      <?php foreach ($parsed['units'] as $key => $u): $ex = $existing[$u['entrance'] . '/' . $u['number']] ?? null; ?>
        <tr>
          <td data-label="Jednotka"><strong><?= e($parsed['by_cp'] ? $u['entrance'] . '/' . $u['number'] : unit_name($u)) ?></strong></td>
          <td data-label="V katastru"><?= e($key) ?></td>
          <td data-label="Druh"><?= e(UNIT_KINDS[$u['kind']] ?? '') ?><?= $u['kind_est'] ? ' <small class="muted">odhad</small>' : '' ?></td>
          <?php if (!$fromApi): ?><td data-label="Vlastník dle evidence"><?= e($u['owner_note']) ?></td><?php endif ?>
          <td data-label="Podíl"><?= e($u['share']) ?> <small class="muted"><?= e(share_percent_cz($u['share'])) ?></small></td>
          <td data-label="Stav"><?php if (!$ex): ?><span class="status status-done">nová</span><?php elseif ($ex['share'] === $u['share'] && ($fromApi || $ex['owner_note'] === $u['owner_note'])): ?><span class="muted">beze změny</span><?php else: ?><span class="status status-in_progress">změna</span><?php endif ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>
</div>
