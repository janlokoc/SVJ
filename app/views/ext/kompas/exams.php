<?php $child = $GLOBALS['KOMPAS']['child'];
$byExam = []; foreach ($attempts as $a) { $byExam[$a['exam_id']][] = $a; }
$offDone = []; foreach ($officialResults as $r) { $offDone[$r['ref']][] = $r; } ?>
<section class="k-card">
  <h1>Testy naostro</h1>
  <p>Celý test jako u jednotné přijímací zkoušky na čtyřleté obory: stejný počet a typy úloh, stejný čas a stejné bodování. Matematika má 16 úloh na 70 minut, čeština 30 úloh na 60 minut, každý test nejvýše 50 bodů. Výsledek je v bodech zkoušky, takže je vidět, jak na tom <?= e($child['name']) ?> opravdu je.</p>
</section>

<section class="k-card" id="cvicne">
  <h2>Cvičné testy na čas</h2>
  <p class="k-muted">Vlastní úlohy Kompasu. Vyhodnotí se samy; úlohy s celým postupem a rýsování si po odevzdání obodujete podle vzorového řešení.</p>
  <?php foreach (KOMPAS_SUBJECTS as $sk => $sn): ?>
  <h3><?= e($sn) ?></h3>
  <?php $any = false; foreach ($exams as $ex): if ($ex['subject'] !== $sk) { continue; } $any = true; $mine = $byExam[$ex['id']] ?? []; $open = null; $done = [];
    foreach ($mine as $a) { if ($a['submitted_at'] === null && time() <= (int) $a['deadline'] + KOMPAS_GRACE) { $open = $a; } elseif ($a['submitted_at'] !== null) { $done[] = $a; } } ?>
  <div class="kx-row">
    <div><strong><?= e($ex['title']) ?></strong><br><small class="k-muted"><?= count($ex['items']) ?> úloh · <?= (int) $ex['minutes'] ?> minut · 50 bodů</small>
      <?php foreach ($done as $a): ?><br><a href="/kompas/test/<?= (int) $a['id'] ?>"><?= e(cz_date(date('Y-m-d', (int) $a['submitted_at']))) ?>: <?= (int) $a['score'] ?> b. z 50</a><?php endforeach ?></div>
    <?php if ($open): ?><a class="k-btn" href="/kompas/test/<?= (int) $open['id'] ?>">Pokračovat (běží čas)</a>
    <?php else: ?><form method="post" action="/kompas/testy"><?= csrf_field() ?><input type="hidden" name="akce" value="start"><input type="hidden" name="test" value="<?= e($ex['id']) ?>">
      <button class="k-btn<?= $done ? ' k-btn-ghost' : '' ?>" type="submit"><?= $done ? 'Psát znovu' : 'Začít – spustí se čas' ?></button></form><?php endif ?>
  </div>
  <?php endforeach; if (!$any): ?><p class="k-muted">Zatím žádný test.</p><?php endif ?>
  <?php endforeach ?>
</section>

<section class="k-card" id="oficialni">
  <h2>Oficiální testy z minulých let</h2>
  <p>Skutečná zadání jednotné přijímací zkoušky zveřejňuje CERMAT. Jsou chráněná autorským právem, proto je tu nepřebíráme – odkazujeme na ně. Postup: vytiskněte zadání a záznamový arch, dítě test napíše na čas, podle oficiálního klíče ho opravíte a body po úlohách zapíšete sem. Kompas je sečte a zařadí do trendu.</p>
  <?php foreach (KOMPAS_SUBJECTS as $sk => $sn): ?>
  <h3><?= e($sn) ?> <small class="k-muted">· <?= KOMPAS_FORMAT[$sk]['minutes'] ?> minut</small></h3>
  <div class="k-scroll"><table class="k-table"><thead><tr><th>Rok a termín</th><th>Na webu CERMAT</th><th>Výsledek</th><th></th></tr></thead><tbody>
  <?php foreach ($official as $ref => $o): if ($o['s'] !== $sk) { continue; } ?>
  <tr><td><?= (int) $o['year'] ?> · <?= e($o['term']) ?></td>
    <td><a href="<?= e(kompas_official_url($o['ts'])) ?>" rel="noopener noreferrer" target="_blank">zadání</a><?php if ($o['za'] !== ''): ?> · <a href="<?= e(kompas_official_url($o['za'])) ?>" rel="noopener noreferrer" target="_blank">arch</a><?php endif ?><?php if ($o['ksr'] !== ''): ?> · <a href="<?= e(kompas_official_url($o['ksr'])) ?>" rel="noopener noreferrer" target="_blank">klíč</a><?php endif ?></td>
    <td><?php foreach ($offDone[$ref] ?? [] as $r): ?><?php if (empty($GLOBALS['KOMPAS']['kid'])): ?><form method="post" action="/kompas/testy" class="kx-inlineform"><?= csrf_field() ?><input type="hidden" name="akce" value="oficialni-smazat"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><?= e(cz_date($r['date'])) ?>: <strong><?= (int) $r['score'] ?> b.</strong> <button class="k-link" type="submit" aria-label="Smazat výsledek z <?= e(cz_date($r['date'])) ?>">smazat</button></form><?php else: ?><p class="kx-inlineform"><?= e(cz_date($r['date'])) ?>: <strong><?= (int) $r['score'] ?> b.</strong></p><?php endif ?><?php endforeach ?></td>
    <td><a href="/kompas/oficialni/<?= e($ref) ?>">Zapsat body</a></td></tr>
  <?php endforeach ?>
  </tbody></table></div>
  <?php endforeach ?>
  <p class="k-muted">Odkazy vedou na prijimacky.cermat.cz (otevřou se v novém okně). Starší ročníky mohou mít trochu jinou stavbu testu.</p>
</section>
