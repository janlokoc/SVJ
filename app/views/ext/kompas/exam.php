<?php $f = KOMPAS_FORMAT[$exam['subject']]; $nl = fn(string $t): string => nl2br(e($t)); ?>
<form method="post" action="/kompas/test/<?= (int) $att['id'] ?>" class="kx" id="kx-form" data-left="<?= (int) $left ?>"><?= csrf_field() ?>
<section class="k-card kx-headcard">
  <p class="k-step"><?= e(KOMPAS_SUBJECTS[$exam['subject']]) ?> · čtyřleté obory · <?= e($exam['title']) ?></p>
  <h1>Test naostro</h1>
  <p><?= (int) $f['items'] ?> úloh · nejvýše <?= (int) $f['points'] ?> bodů · <?= (int) $f['minutes'] ?> minut · povolené pomůcky: <?= e($exam['aids'] ?? $f['aids']) ?>. Kalkulačka ani tabulky se nepoužívají.</p>
  <ul class="kx-rules">
    <li>U úloh s nabídkou je vždy právě jedna odpověď správná. Za špatnou nebo chybějící odpověď se body neodečítají.</li>
    <li>Počítej a rýsuj na papír. <?= $exam['subject'] === 'M' ? 'U úloh „s celým postupem“ a u konstrukcí se hodnotí to, co máš na papíře – po odevzdání je porovnáš se vzorovým řešením.' : 'Vypisovaná slova odděluj čárkou a piš je přesně včetně háčků a čárek.' ?></li>
    <li>Odpovědi se průběžně ukládají. Po vypršení času se test sám odevzdá.</li>
  </ul>
  <p class="kx-noprint"><button type="button" class="k-btn k-btn-ghost" id="kx-print">Vytisknout zadání</button></p>
</section>
<div class="kx-timer" id="kx-timer" role="timer" aria-live="off">Zbývá <strong id="kx-clock"><?= sprintf('%d:%02d', intdiv($left, 60), $left % 60) ?></strong> <span id="kx-saved" class="k-muted"></span></div>

<?php foreach ($exam['items'] as $it): $n = (int) $it['n']; $ans = $att['answers'][$n] ?? null; ?>
<section class="k-card kx-item" id="u<?= $n ?>">
  <?php require __DIR__ . '/_item.php'; ?>
  <?php if ($it['type'] === 'choice'): ?>
  <div class="kx-options"><?php foreach ($it['options'] as $i => $o): ?>
    <label class="kx-opt"><input type="radio" name="a[<?= $n ?>]" value="<?= $i ?>"<?= $ans === $i ? ' checked' : '' ?>> <b><?= chr(65 + $i) ?>)</b> <span><?= $nl($o) ?></span></label><?php endforeach ?>
  </div>
  <?php elseif ($it['type'] === 'dich'): ?>
  <table class="kx-dich"><thead><tr><th></th><th><?= e($it['labels'][0]) ?></th><th><?= e($it['labels'][1]) ?></th></tr></thead><tbody>
  <?php foreach (array_values($it['parts']) as $i => $pt): $g = $ans[$i] ?? ''; ?>
    <tr><td><b><?= $n ?>.<?= $i + 1 ?></b> <?= $nl($pt['text']) ?></td>
      <td><input type="radio" name="a[<?= $n ?>][<?= $i ?>]" value="A" aria-label="<?= $n ?>.<?= $i + 1 ?>: <?= e($it['labels'][0]) ?>"<?= $g === 'A' ? ' checked' : '' ?>></td>
      <td><input type="radio" name="a[<?= $n ?>][<?= $i ?>]" value="N" aria-label="<?= $n ?>.<?= $i + 1 ?>: <?= e($it['labels'][1]) ?>"<?= $g === 'N' ? ' checked' : '' ?>></td></tr>
  <?php endforeach ?></tbody></table>
  <?php elseif ($it['type'] === 'match'): ?>
  <?php foreach (array_values($it['parts']) as $i => $pt): $g = $ans[$i] ?? ''; ?>
  <label class="kx-part"><span><b><?= $n ?>.<?= $i + 1 ?></b> <?= $nl($pt['text']) ?></span>
    <select name="a[<?= $n ?>][<?= $i ?>]"><option value="">–</option><?php foreach (array_keys($it['options']) as $L): ?><option<?= $g === $L ? ' selected' : '' ?>><?= e((string) $L) ?></option><?php endforeach ?></select></label>
  <?php endforeach ?>
  <ol class="kx-letters" type="A"><?php foreach ($it['options'] as $o): ?><li><?= $nl($o) ?></li><?php endforeach ?></ol>
  <?php elseif ($it['type'] === 'order'): $g = (string) ($ans ?? ''); ?>
  <ol class="kx-letters" type="A"><?php foreach ($it['pieces'] as $o): ?><li><?= $nl($o) ?></li><?php endforeach ?></ol>
  <div class="kx-order"><?php for ($i = 0; $i < 6; $i++): ?>
    <label><?= $n ?>.<?= $i + 1 ?> <select name="a[<?= $n ?>][<?= $i ?>]" aria-label="<?= $i + 1 ?>. část v pořadí"><option value="">–</option><?php foreach (array_keys($it['pieces']) as $L): ?><option<?= ($g[$i] ?? '') === $L ? ' selected' : '' ?>><?= e((string) $L) ?></option><?php endforeach ?></select></label><?php endfor ?>
  </div>
  <?php elseif ($it['type'] === 'open'): ?>
  <?php foreach (array_values($it['parts']) as $i => $pt): ?>
  <label class="kx-part"><span><?php if (($pt['label'] ?? '') !== ''): ?><b><?= e($pt['label']) ?></b> <?php endif ?><?= $nl($pt['text'] ?? '') ?></span>
    <span class="kx-in"><input type="text" name="a[<?= $n ?>][<?= $i ?>]" value="<?= e((string) ($ans[$i] ?? '')) ?>" maxlength="200" autocomplete="off" autocapitalize="off" spellcheck="false"<?= !empty($pt['words']) ? ' placeholder="slova oddělená čárkou"' : '' ?> aria-label="Odpověď <?= e(($pt['label'] ?? '') !== '' ? $pt['label'] : (string) $n) ?>"><?php if (!empty($pt['unit'])): ?> <?= e($pt['unit']) ?><?php endif ?></span></label>
  <?php endforeach ?>
  <?php else: ?>
  <?php foreach (array_values($it['parts']) as $pt): ?>
  <div class="kx-part"><span><?php if (($pt['label'] ?? '') !== ''): ?><b><?= e($pt['label']) ?></b> <?php endif ?><?= $nl($pt['text'] ?? '') ?> <small class="k-muted">(<?= (int) $pt['pts'] ?> b.)</small></span></div>
  <?php endforeach ?>
  <p class="kx-paper">Řeš na papír – celý postup<?= $it['topic'] === 'Konstrukční úlohy' ? ' a rýsování (obrázek si přerýsuj nebo vytiskni)' : '' ?>. Body si přidělíš po odevzdání podle vzorového řešení.</p>
  <?php endif ?>
</section>
<?php endforeach ?>

<section class="k-card kx-noprint">
  <h2>Odevzdat</h2>
  <p>Po odevzdání už odpovědi nejde měnit. Zkontroluj, že máš vyplněno všechno, co umíš.</p>
  <label class="k-check"><input type="checkbox" required> Mám hotovo a chci test odevzdat.</label>
  <p class="k-flash k-flash-info" id="kx-note" role="status" hidden></p>
  <button class="k-btn" type="submit" name="akce" value="odevzdat">Odevzdat test</button>
</section>
</form>
