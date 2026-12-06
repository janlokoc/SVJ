<?php $nl = fn(string $t): string => nl2br(e($t)); $used = (int) $att['submitted_at'] - (int) $att['started_at'];
$mark = fn(?bool $ok): string => $ok === null ? '' : ($ok ? '<span class="kx-ok">✓ správně</span>' : '<span class="kx-bad">✗ chyba</span>'); ?>
<section class="k-card">
  <p class="k-step"><?= e(KOMPAS_SUBJECTS[$exam['subject']]) ?> · <?= e($exam['title']) ?> · <?= e(cz_date(date('Y-m-d', (int) $att['submitted_at']))) ?></p>
  <h1>Vyhodnocení testu</h1>
  <div class="k-tiles">
    <div class="k-tile"><span>Body</span><strong><?= (int) $result['score'] ?> z <?= (int) $result['max'] ?></strong><small><?= $result['pending'] ? 'zatím bez úloh, které čekají na obodování' : 'hodnoceno podle pravidel zkoušky' ?></small></div>
    <div class="k-tile"><span>Čas</span><strong><?= intdiv($used, 60) ?> min</strong><small>limit <?= (int) $exam['minutes'] ?> min<?= $att['late'] ? ' – čas vypršel, test se odevzdal sám' : '' ?></small></div>
  </div>
  <?php if ($result['pending']): ?><p class="k-flash k-flash-info">Některé úlohy hodnotí u zkoušky člověk (celý postup, rýsování). Projdi u nich vzorové řešení níže, přiděl si body a ulož – teprve pak je výsledek úplný.</p><?php endif ?>
  <h2>Body po tématech</h2>
  <div class="k-scroll"><table class="k-table"><thead><tr><th>Téma</th><th>Body</th><th>Úspěšnost</th></tr></thead><tbody>
  <?php foreach ($result['topics'] as $name => $v): $pct = (int) round(100 * $v['pts'] / $v['max']); ?><tr><td><?= e($name) ?></td><td><?= (int) $v['pts'] ?> z <?= (int) $v['max'] ?></td><td><progress class="k-prog" max="100" value="<?= $pct ?>"></progress> <?= $pct ?> %</td></tr><?php endforeach ?>
  </tbody></table></div>
  <p><a class="k-btn k-btn-ghost" href="/kompas/testy">Zpět na testy</a> <a class="k-btn k-btn-ghost" href="/kompas/prehled#zkouska">Přehled a trend</a></p>
</section>

<form method="post" action="/kompas/test/<?= (int) $att['id'] ?>"><?= csrf_field() ?><input type="hidden" name="akce" value="obodovat">
<?php foreach ($exam['items'] as $it): $n = (int) $it['n']; $r = $result['items'][$n]; $ans = $att['answers'][$n] ?? null; ?>
<section class="k-card kx-item <?= $r['pending'] ? 'kx-pending' : ($r['pts'] === $r['max'] ? 'kx-full' : ($r['pts'] > 0 ? 'kx-some' : 'kx-none')) ?>" id="u<?= $n ?>">
  <?php require __DIR__ . '/_item.php'; ?>
  <p class="kx-got"><strong><?= $r['pending'] ? 'čeká na obodování' : (int) $r['pts'] . ' z ' . (int) $r['max'] . ' b.' ?></strong></p>
  <?php if ($it['type'] === 'choice'): $g = $r['parts'][0]['given']; ?>
  <ul class="kx-review"><?php foreach ($it['options'] as $i => $o): ?>
    <li class="<?= $i === (int) $it['correct'] ? 'kx-right' : '' ?> <?= $g === $i ? 'kx-chosen' : '' ?>"><b><?= chr(65 + $i) ?>)</b> <?= $nl($o) ?><?= $i === (int) $it['correct'] ? ' <span class="kx-ok">správná odpověď</span>' : '' ?><?= $g === $i ? ' <span class="kx-tag">tvoje volba</span>' : '' ?></li><?php endforeach ?>
  </ul><?php if ($g === null): ?><p class="k-muted">Bez odpovědi.</p><?php endif ?>
  <?php elseif ($it['type'] === 'dich'): ?>
  <ul class="kx-review"><?php foreach (array_values($it['parts']) as $i => $pt): $p = $r['parts'][$i]; ?>
    <li><b><?= $n ?>.<?= $i + 1 ?></b> <?= $nl($pt['text']) ?> – správně <b><?= e($it['labels'][$pt['correct'] ? 0 : 1]) ?></b>, tvoje odpověď: <?= $p['given'] === '' ? 'žádná' : e($it['labels'][$p['given'] === 'A' ? 0 : 1]) ?> <?= $mark($p['ok']) ?></li><?php endforeach ?>
  </ul><p class="k-muted">Svazek se boduje jako celek: <?php $bits = []; foreach ($it['score'] as $cnt => $pts) { $bits[] = $cnt . ' správně = ' . $pts . ' b.'; } echo e(implode(', ', $bits)); ?>, jinak 0 b.</p>
  <?php elseif ($it['type'] === 'match'): ?>
  <ul class="kx-review"><?php foreach (array_values($it['parts']) as $i => $pt): $p = $r['parts'][$i]; ?>
    <li><b><?= $n ?>.<?= $i + 1 ?></b> <?= $nl($pt['text']) ?> – správně <b><?= e($pt['correct']) ?></b>, tvoje odpověď: <?= $p['given'] === '' ? 'žádná' : e($p['given']) ?> <?= $mark($p['ok']) ?></li><?php endforeach ?>
  </ul><ol class="kx-letters" type="A"><?php foreach ($it['options'] as $o): ?><li><?= $nl($o) ?></li><?php endforeach ?></ol>
  <?php elseif ($it['type'] === 'order'): $p = $r['parts'][0]; ?>
  <ol class="kx-letters" type="A"><?php foreach ($it['pieces'] as $o): ?><li><?= $nl($o) ?></li><?php endforeach ?></ol>
  <p>Správné pořadí: <b><?= e(implode(' – ', str_split($it['correct']))) ?></b>. Tvoje: <?= $p['given'] === '' ? 'žádné' : e(implode(' – ', str_split($p['given']))) ?> <?= $mark($p['ok']) ?></p>
  <p class="k-muted">Uspořádání se boduje jen celé správně (3 b.), jinak 0 b.</p>
  <?php elseif ($it['type'] === 'open'): ?>
  <ul class="kx-review"><?php foreach (array_values($it['parts']) as $i => $pt): $p = $r['parts'][$i]; $right = !empty($pt['words']) ? implode(', ', $pt['words']) : (string) $pt['accept'][0]; ?>
    <li><?php if (($pt['label'] ?? '') !== ''): ?><b><?= e($pt['label']) ?></b> <?php endif ?><?= $nl($pt['text'] ?? '') ?> – správně <b><?= e($right) ?><?= !empty($pt['unit']) ? ' ' . e($pt['unit']) : '' ?></b>, tvoje odpověď: <?= $p['given'] === '' ? 'žádná' : '<i>' . e($p['given']) . '</i>' ?> <?= $mark($p['ok']) ?> <small class="k-muted">(<?= (int) $p['pts'] ?> z <?= (int) $pt['pts'] ?> b.)</small></li><?php endforeach ?>
  </ul>
  <?php else: ?>
  <?php foreach (array_values($it['parts']) as $i => $pt): $have = $att['self'][$n][$i] ?? null; ?>
  <div class="kx-self">
    <p><?php if (($pt['label'] ?? '') !== ''): ?><b><?= e($pt['label']) ?></b> <?php endif ?><?= $nl($pt['text'] ?? '') ?></p>
    <?php if (!empty($pt['figure'])): ?><div class="kx-figure"><?= $pt['figure'] ?></div><?php endif ?>
    <p class="k-expl"><b>Vzorové řešení:</b><br><?= $nl($pt['solution']) ?></p>
    <p class="k-muted"><b>Bodování:</b> <?= $nl($pt['rubric']) ?></p>
    <label>Body za <?= e(($pt['label'] ?? '') !== '' ? $pt['label'] : 'úlohu ' . $n) ?> podle mého řešení na papíře
      <select name="s[<?= $n ?>][<?= $i ?>]"<?= $have === null ? ' required' : '' ?>><option value="">vyber</option><?php for ($b = 0; $b <= (int) $pt['pts']; $b++): ?><option value="<?= $b ?>"<?= $have === $b ? ' selected' : '' ?>><?= $b ?> b.</option><?php endfor ?></select></label>
  </div>
  <?php endforeach ?>
  <button class="k-btn" type="submit">Uložit body</button>
  <?php endif ?>
  <p class="k-expl"><b>Komentář:</b> <?= $nl($it['explain']) ?></p>
</section>
<?php endforeach ?>
</form>
