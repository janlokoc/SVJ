<?php $t = strtotime($ev['event_date']); $present = $att['counts']['yes'] + $att['counts']['proxy'] + ($att['counts']['online'] ?? 0); ?>
<div class="wrap page narrow print-doc minutes">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>">← Shromáždění</a> <button class="btn btn-small" type="button" data-print>Vytisknout nebo uložit jako PDF</button></p>
  <p class="hint no-print">Zápis je sestavený z účasti, programu a hlasování přiřazených k tomuto termínu. Text v rámečcích můžete před tiskem přímo na stránce doplnit; úpravy se neukládají, proto zápis rovnou vytiskněte nebo uložte jako PDF a nahrajte do Dokumentů.</p>
  <h1>Zápis ze shromáždění</h1>
  <p><strong><?= e(site('full')) ?></strong><?= setting('ico') !== '' ? ', IČO ' . e(setting('ico')) : '' ?><br><?= e(setting('address')) ?></p>
  <dl class="pay-data">
    <dt>Jednání</dt><dd><?= e($ev['title']) ?></dd>
    <dt>Datum a čas</dt><dd><?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] !== '' ? ' v ' . e($ev['event_time']) : '' ?></dd>
    <?php if ($ev['place'] !== ''): ?><dt>Místo</dt><dd><?= e($ev['place']) ?></dd><?php endif ?>
    <dt>Předsedající</dt><dd contenteditable="true" class="fill">&nbsp;</dd>
    <dt>Zapisovatel</dt><dd contenteditable="true" class="fill">&nbsp;</dd>
  </dl>
  <h2>1. Účast a usnášeníschopnost</h2>
  <p>Přítomni jsou vlastníci <?= $present ?> z <?= (int) $att['units'] ?> jednotek (osobně <?= (int) $att['counts']['yes'] ?>, v zastoupení <?= (int) $att['counts']['proxy'] ?><?= !empty($att['counts']['online']) ? ', online ' . (int) $att['counts']['online'] : '' ?>), kteří mají <strong><?= percent_cz($att['percent']) ?></strong> <?= $att['byShare'] ? 'všech hlasů podle spoluvlastnických podílů' : 'všech hlasů (jeden hlas na jednotku)' ?>.
    Shromáždění <strong><?= $att['quorate'] ? 'je' : 'není' ?> usnášeníschopné</strong> (potřeba je více než <?= (int) $att['threshold'] ?> %). Prezenční listina je přílohou zápisu.</p>
  <?php if ($missing = (int) ($att['missingDocs'] ?? 0)): ?><p>Plná moc nebyla doložena u <?= $missing ?> <?= $missing === 1 ? 'zastoupené jednotky' : 'zastoupených jednotek' ?>.</p>
  <p class="hint no-print">Hlasy těchto jednotek jsou započítané. Plnou moc doplňte v <a href="<?= url('/admin/terminy/' . $ev['id'] . '/prezence-na-miste') ?>">prezenci</a>, nebo jednotku odhlaste a hlasování znovu uzavřete.</p><?php endif ?>
  <?php if (function_exists('hybrid_minutes_block')) { hybrid_minutes_block($ev); } ?>
  <?php if ($ev['program'] !== ''): ?><h2>2. Program</h2><div class="prose"><?= format_text($ev['program'], true) ?></div><?php endif ?>
  <h2><?= $ev['program'] !== '' ? '3' : '2' ?>. Průběh jednání</h2>
<?php
    $aiContext = 'Jednání: ' . $ev['title'] . ', ' . cz_date($ev['event_date'], true) . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '') . ($ev['place'] !== '' ? ', ' . $ev['place'] : '')
        . "\nÚčast: " . percent_cz($att['percent']) . ' hlasů, shromáždění ' . ($att['quorate'] ? 'je' : 'není') . ' usnášeníschopné.'
        . ($ev['program'] !== '' ? "\nProgram:\n" . $ev['program'] : '');
    foreach ($motions as $m) {
        $aiContext .= "\nHlasování na shromáždění – " . $m['title'] . ': ' . ($m['res']['passed'] ? 'přijato' : 'nepřijato') . ' (pro ' . percent_cz($m['res']['yes']) . ' přítomných)';
    }
    foreach ($polls as $p) {
        foreach ($p['res']['items'] as $it) {
            $aiContext .= "\nHlasování – " . $it['question'] . ': ' . ($it['passed'] ? 'přijato' : 'nepřijato');
        }
    }
  ?>
  <?= ai_budget_note('Z poznámek nebo přepisu ze shromáždění Vám AI napíše část zápisu „Průběh jednání“.') ?>
  <?php if (ai_available()): ?>
  <form class="card form no-print minutes-ai">
    <?= csrf_field() ?>
    <label>Poznámky nebo přepis ze schůze <textarea name="notes" rows="7" placeholder="Stačí heslovitě: kdo zahájil, co kdo řekl k jednotlivým bodům, co se dohodlo, kdo co zařídí…"></textarea></label>
    <label class="transcript-upload">Nebo nahrajte přepis ze schůze (.txt, .docx, .vtt, .srt)
      <input type="file" accept=".txt,.md,.vtt,.srt,.docx" data-transcript-url="<?= url('/admin/prepis') ?>" data-transcript-target="textarea[name=notes]">
      <span class="hint" data-transcript-status>Přepis vytvoří například Teams, Google Meet, Zoom nebo diktafon v telefonu. Text se načte do pole výše a soubor se nikam neukládá.</span></label>
    <?php $aiTarget = 'textarea[name=notes]'; $aiTasks = ['minutes']; $aiOutput = '#minutes-body'; require __DIR__ . '/_ai.php'; ?>
    <p class="hint">Pomocník z poznámek napíše část „Průběh jednání“ níže. Výsledek si přečtěte a opravte – za zápis odpovídá zapisovatel a ověřovatelé. Poznámky se neukládají.</p>
  </form>
  <?php endif ?>
  <div contenteditable="true" class="fill fill-block" id="minutes-body">Sem doplňte průběh jednání, přednesené zprávy a diskuzi.</div>
  <?php if (function_exists('zu_buttons')) { echo zu_buttons('shromazdeni', (int) $ev['id']); } /* AI blok H: úkoly ze zápisu */ ?>
  <?php $n = $ev['program'] !== '' ? 4 : 3; ?>
  <?php if ($motions): ?>
    <h2><?= $n++ ?>. Hlasování na shromáždění</h2>
    <?php foreach ($motions as $i => $m): $r = $m['res']; ?>
      <p><strong><?= $i + 1 ?>) <?= e($m['title']) ?></strong><br>
        Při hlasování přítomno <?= percent_cz((float) ($r['presentPct'] ?? 0)) ?> všech hlasů<?= isset($r['quorate']) && !$r['quorate'] ? ' – shromáždění nebylo usnášeníschopné' : '' ?>.
        Pro <?= percent_cz($r['yes']) ?> (<?= (int) $r['count']['yes'] ?> jednotek), proti <?= percent_cz($r['no']) ?> (<?= (int) $r['count']['no'] ?>), zdrželo se <?= percent_cz($r['abstain']) ?> (<?= (int) $r['count']['abstain'] ?>) – z hlasů přítomných.
        Usnesení <strong><?= $r['passed'] ? 'bylo přijato' : 'nebylo přijato' ?></strong> (potřeba: <?= e($r['label']) ?>)<?= $m['status'] !== 'closed' ? ' <em class="no-print">– hlasování zatím není uzavřené</em>' : '' ?>.<?= function_exists('hybrid_motion_split') && ($split = hybrid_motion_split($r)) !== '' ? '<br>' . e($split) : '' ?></p>
      <?php foreach (function_exists('assembly_cards_lines') ? assembly_cards_lines($r) : [] as $cl): ?><p class="minutes-cards"><?= e($cl) ?></p><?php endforeach ?>
    <?php endforeach ?>
    <?php if (!function_exists('hybrid_event') || hybrid_event((int) $ev['id'])['form'] === 'prezencni'): ?>
      <p>Způsob hlasování: <?= meeting_negative() ? 'negativní podle stanov (' . e(setting('meeting_negative_ref')) . ') – kdo se nepřihlásil jako proti nebo zdržel se, hlasoval pro' : 'aktivní – u každé přítomné jednotky byl zapsán hlas pro, proti, nebo zdržel se; bez zapsaného hlasu zdržel se' ?>. <?= array_filter($motions, fn($mm) => !empty($mm['res']['cards']) || isset($mm['res']['byMode']['phone']) || isset($mm['res']['byMode']['grant'])) ? ' Kde je to u návrhu uvedeno, hlasovalo se kartami po skupinách stejných podílů nebo na webu (vlastník mobilem v sále, zmocněnec ze svého účtu) – způsob a počty jsou u návrhu.' : '' ?> Jmenovitý přehled hlasů je v příloze Protokol hlasování (uchovává se u společenství, nezveřejňuje se).</p>
    <?php endif ?>
  <?php endif ?>
  <?php foreach ($polls as $p): ?>
    <h2><?= $n++ ?>. Hlasování: <?= e($p['poll']['title']) ?></h2>
    <?php foreach ($p['res']['items'] as $i => $it): ?>
      <p><strong><?= $i + 1 ?>) <?= e($it['question']) ?></strong><br>
        Pro <?= percent_cz($it['percent']['yes']) ?> (<?= (int) $it['count']['yes'] ?> jednotek), proti <?= percent_cz($it['percent']['no']) ?> (<?= (int) $it['count']['no'] ?>), zdrželo se <?= percent_cz($it['percent']['abstain']) ?> (<?= (int) $it['count']['abstain'] ?>).
        Usnesení <strong><?= $it['passed'] ? 'bylo přijato' : 'nebylo přijato' ?></strong> (potřeba je více než <?= (int) $p['res']['threshold'] ?> % všech hlasů).</p>
    <?php endforeach ?>
    <p class="minutes-hash">Otisk odevzdaných hlasů (SHA-256): <code><?= e($p['hash']) ?></code></p>
  <?php endforeach ?>
  <?php if (!$polls && !$motions): ?><div class="callout no-print">K tomuto termínu není přiřazené žádné hlasování. Výsledky hlasování se do zápisu doplní samy, když u hlasování v administraci vyberete tento termín.</div><?php endif ?>
  <?php if ($docs): ?><h2><?= $n++ ?>. Podklady</h2><ul><?php foreach ($docs as $d): ?><li><?= e($d['title']) ?></li><?php endforeach ?></ul><?php endif ?>
  <h2><?= $n ?>. Závěr</h2>
  <div contenteditable="true" class="fill fill-block">Předsedající ukončil shromáždění v …… hodin.</div>
  <p>V <?= e(explode(',', setting('address'))[1] ?? '…………') ?> dne <?= cz_date(date('Y-m-d'), true) ?></p>
  <div class="sign-row"><div>...............................................<br>předsedající</div><div>...............................................<br>zapisovatel</div></div>
</div>
