<?php
/* Zadání jedné úlohy (společné pro test i vyhodnocení): výchozí text, obrázek, číslo, body, text. Proměnné: $exam, $it. */
$ctx = $it['context'] ?? null; $n = (int) $it['n'];
$nl = fn(string $t): string => nl2br(e($t)); ?>
<?php if ($ctx !== null): $shared = array_values(array_filter(array_column($exam['items'], 'context_of', 'n'), fn($of) => (int) $of === $n)); $last = $n + count(array_filter($exam['items'], fn($x) => (int) ($x['context_of'] ?? 0) === $n)); ?>
<div class="kx-context" id="text-<?= $n ?>"><h3>Výchozí text k <?= $last > $n ? 'úlohám ' . $n . '–' . $last : 'úloze ' . $n ?></h3><?php foreach (preg_split('/\n{2,}/', trim($ctx)) as $para): ?><p><?= $nl($para) ?></p><?php endforeach ?></div>
<?php elseif (!empty($it['context_of'])): ?>
<p class="kx-ref"><a href="#text-<?= (int) $it['context_of'] ?>">↑ výchozí text k úloze <?= (int) $it['context_of'] ?></a></p>
<?php endif ?>
<?php if (!empty($it['figure'])): ?><div class="kx-figure"><?= $it['figure'] /* SVG z dat testu, hlídá kompas_exam_problems() */ ?></div><?php endif ?>
<p class="kx-pts"><?= in_array($it['type'], ['choice', 'order'], true) ? '' : 'max. ' ?><?= (int) $it['max'] ?> <?= $it['max'] === 1 ? 'bod' : ($it['max'] < 5 ? 'body' : 'bodů') ?></p>
<h3 class="kx-task"><span class="kx-n"><?= $n ?></span> <?= $nl($it['text']) ?></h3>
