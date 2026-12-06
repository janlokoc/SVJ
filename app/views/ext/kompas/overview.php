<?php $child = $GLOBALS['KOMPAS']['child']; $target = (int) $child['target'];
$arrow = ['up' => ['↑', 'zlepšuje se'], 'down' => ['↓', 'zhoršuje se'], 'flat' => ['→', 'drží se'], '' => ['', 'málo odpovědí']];
$sign = fn(?float $v): string => $v === null ? '–' : ($v > 0 ? '+' : '') . str_replace('.', ',', (string) $v);
$weeklyChart = kompas_chart_weekly($stats['weekly']); $testsChart = kompas_chart_tests($tests, $target); ?>
<section class="k-card">
  <h1>Přehled a trend – <?= e($child['name']) ?></h1>
  <div class="k-tiles">
    <div class="k-tile"><span>Vyřešené úlohy</span><strong><?= (int) $stats['n'] ?></strong><small><?= (int) $stats['days'] ?> dní tréninku</small></div>
    <div class="k-tile"><span>Úspěšnost celkem</span><strong><?= $stats['pct'] === null ? '–' : (int) $stats['pct'] . ' %' ?></strong></div>
    <div class="k-tile"><span>Úspěšnost za 7 dní</span><strong><?= $stats['last7']['pct'] === null ? '–' : (int) $stats['last7']['pct'] . ' %' ?></strong><small><?= (int) $stats['last7']['n'] ?> úloh</small></div>
    <div class="k-tile"><span>Dní v řadě</span><strong><?= (int) $stats['streak'] ?></strong></div>
  </div>
  <?php if ($stats['weak']): ?><p class="k-tip"><strong>Co procvičit:</strong> <?= e(implode(', ', array_map(fn($t) => $t['topic'] . ' (' . ($t['subject'] === 'M' ? 'M' : 'ČJ') . ', ' . $t['pct'] . ' %)', $stats['weak']))) ?>.</p>
  <?php elseif ($stats['n'] >= 10): ?><p class="k-tip">Žádné téma teď není pod 70 % – dobrá práce.</p><?php endif ?>
</section>

<section class="k-card">
  <h2>Trénink po týdnech</h2>
  <?php if ($weeklyChart !== ''): ?>
  <p class="k-legend"><span class="k-key k-key-1"></span> Matematika <span class="k-key k-key-2"></span> Čeština <small>– podíl správných odpovědí v týdnu</small></p>
  <div class="k-chart"><?= $weeklyChart ?></div>
  <details><summary>Čísla v tabulce</summary>
    <div class="k-scroll"><table class="k-table"><thead><tr><th>Týden od</th><th>Matematika</th><th>Čeština</th></tr></thead><tbody>
    <?php foreach ($stats['weekly'] as $wk => $w): ?><tr><td><?= e(cz_date($wk)) ?></td><?php foreach (['M', 'CJ'] as $s): ?><td><?= $w[$s]['n'] ? (int) kompas_pct($w[$s]['ok'], $w[$s]['n']) . ' % (' . (int) $w[$s]['ok'] . ' z ' . (int) $w[$s]['n'] . ')' : '–' ?></td><?php endforeach ?></tr><?php endforeach ?>
    </tbody></table></div>
  </details>
  <?php else: ?><p class="k-muted">Graf se ukáže po prvních vyřešených úlohách.</p><?php endif ?>
  <h3>Předměty</h3>
  <div class="k-scroll"><table class="k-table"><thead><tr><th>Předmět</th><th>Úloh</th><th>Správně</th><th>Úspěšnost</th><th>S nápovědou</th></tr></thead><tbody>
  <?php foreach ($stats['subjects'] as $s => $v): ?><tr><td><?= e(KOMPAS_SUBJECTS[$s]) ?></td><td><?= (int) $v['n'] ?></td><td><?= (int) $v['ok'] ?></td><td><?= $v['n'] ? (int) kompas_pct($v['ok'], $v['n']) . ' %' : '–' ?></td><td><?= (int) $v['hinted'] ?></td></tr><?php endforeach ?>
  </tbody></table></div>
</section>

<section class="k-card">
  <h2>Témata od nejslabšího</h2>
  <?php if ($stats['topics']): ?>
  <div class="k-scroll"><table class="k-table"><thead><tr><th>Téma</th><th>Předmět</th><th>Úloh</th><th>Úspěšnost</th><th>Trend</th></tr></thead><tbody>
  <?php foreach ($stats['topics'] as $t): [$ar, $word] = $arrow[$t['trend']]; ?>
    <tr><td><?= e($t['topic']) ?></td><td><?= $t['subject'] === 'M' ? 'M' : 'ČJ' ?></td><td><?= (int) $t['n'] ?></td>
      <td><span class="k-bar"><span class="k-bar-fill k-w<?= (int) (round($t['pct'] / 10) * 10) ?>"></span></span> <?= (int) $t['pct'] ?> %</td>
      <td><?= $ar !== '' ? '<span aria-hidden="true">' . $ar . '</span> ' : '' ?><?= e($word) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
  <p class="k-muted">Trend porovnává posledních pět odpovědí v tématu s pěti předchozími.</p>
  <?php else: ?><p class="k-muted">Zatím žádné odpovědi.</p><?php endif ?>
  <?php if ($stats['reasons']): ?>
  <h3>Proč vznikají chyby</h3>
  <ul class="k-list"><?php foreach ($stats['reasons'] as $rk => $cnt): ?><li><?= e(KOMPAS_REASONS[$rk] ?? $rk) ?>: <strong><?= (int) $cnt ?>×</strong></li><?php endforeach ?></ul>
  <?php endif ?>
</section>

<section class="k-card" id="testy">
  <h2>Celé testy psané na papíře</h2>
  <p>Zapište body z celého testu (například z dřívějších ročníků jednotné přijímací zkoušky): matematika i čeština mají každá nejvýše 50 bodů.</p>
  <?php if ($trend): ?>
  <div class="k-tiles">
    <div class="k-tile"><span>Poslední test</span><strong><?= (int) $trend['last'] ?> b.</strong><small><?= e(cz_date($trend['last_date'])) ?></small></div>
    <div class="k-tile"><span>Proti minulému</span><strong><?= $trend['prev_diff'] === null ? '–' : e($sign((float) $trend['prev_diff'])) . ' b.' ?></strong></div>
    <div class="k-tile"><span>Od prvního testu</span><strong><?= $trend['first_diff'] === null ? '–' : e($sign((float) $trend['first_diff'])) . ' b.' ?></strong><small><?= $trend['avg_step'] === null ? '' : 'průměrně ' . e($sign((float) $trend['avg_step'])) . ' b. na test' ?></small></div>
    <div class="k-tile"><span>K cíli <?= $target ?> b.</span><strong><?= $trend['to_target'] ? 'chybí ' . (int) $trend['to_target'] . ' b.' : 'splněno' ?></strong><small>nejlepší <?= (int) $trend['best'] ?> b.</small></div>
  </div>
  <div class="k-chart"><?= $testsChart ?></div>
  <?php endif ?>
  <?php if ($tests): ?>
  <div class="k-scroll"><table class="k-table"><thead><tr><th>Datum</th><th>Matematika</th><th>Čeština</th><th>Celkem</th><th>Poznámka</th><th></th></tr></thead><tbody>
  <?php foreach (array_reverse($tests) as $t): ?><tr><td><?= e(cz_date($t['date'])) ?></td><td><?= $t['m'] ?? '–' ?></td><td><?= $t['cj'] ?? '–' ?></td><td><?= $t['total'] !== null ? '<strong>' . (int) $t['total'] . '</strong>' : '–' ?></td><td><?= e($t['note']) ?></td>
    <td><form method="post" action="/kompas/prehled"><?= csrf_field() ?><input type="hidden" name="akce" value="test-smazat"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="k-link" type="submit" aria-label="Smazat test z <?= e(cz_date($t['date'])) ?>">Smazat</button></form></td></tr><?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
  <form method="post" action="/kompas/prehled" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="test">
    <label>Datum <input type="date" name="datum" max="<?= date('Y-m-d') ?>" required></label>
    <label>Matematika <input type="number" name="m" min="0" max="50" inputmode="numeric" placeholder="0–50"></label>
    <label>Čeština <input type="number" name="cj" min="0" max="50" inputmode="numeric" placeholder="0–50"></label>
    <label>Poznámka <input type="text" name="poznamka" maxlength="80" placeholder="např. řádný termín 2025"></label>
    <button class="k-btn" type="submit">Uložit výsledek</button>
  </form>
</section>

<section class="k-card" id="skoly">
  <h2>Školy a loňské hranice</h2>
  <?php if ($schools): ?>
  <div class="k-scroll"><table class="k-table"><thead><tr><th>Škola</th><th>Hranice</th><th>Rok</th><th>Proti poslednímu testu</th><th></th></tr></thead><tbody>
  <?php foreach ($schools as $s): $gap = $trend ? (int) $trend['last'] - (int) $s['limit_pts'] : null; ?>
    <tr><td><?= e($s['name']) ?></td><td><?= (int) $s['limit_pts'] ?> b.</td><td><?= (int) $s['year'] ?></td>
      <td><?= $gap === null ? '–' : ($gap >= 0 ? '✓ nad hranicí o ' . $gap . ' b.' : 'chybí ' . (-$gap) . ' b.') ?></td>
      <td><form method="post" action="/kompas/prehled"><?= csrf_field() ?><input type="hidden" name="akce" value="skola-smazat"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><button class="k-link" type="submit" aria-label="Smazat školu <?= e($s['name']) ?>">Smazat</button></form></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
  <p class="k-muted">Hranice z minulých let jsou jen orientační – každý rok se liší.</p>
  <?php endif ?>
  <form method="post" action="/kompas/prehled" class="k-form k-inline"><?= csrf_field() ?><input type="hidden" name="akce" value="skola">
    <label>Škola a obor <input type="text" name="nazev" maxlength="80" required></label>
    <label>Hranice bodů <input type="number" name="hranice" min="0" max="100" inputmode="numeric" required></label>
    <label>Rok <input type="number" name="rok" min="2015" max="<?= (int) date('Y') + 1 ?>" value="<?= (int) date('Y') ?>" inputmode="numeric" required></label>
    <button class="k-btn k-btn-2" type="submit">Přidat školu</button>
  </form>
</section>
