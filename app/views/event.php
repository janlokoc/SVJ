<?php $t = strtotime($ev['event_date']); $isAssembly = function_exists('assembly_is') && assembly_is($ev); $listUrl = $isAssembly ? '/shromazdeni' : '/terminy'; ?>
<div class="wrap page narrow">
  <header class="page-head">
  <p class="crumbs"><a href="<?= url($listUrl) ?>">← <?= $isAssembly ? 'Shromáždění' : 'Termíny' ?></a></p>
  <p class="eyebrow"><?= weekday_name((int) date('w', $t)) ?> <?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?></p>
  <h1><?= e($ev['title']) ?></h1>
  <?= aif_tr_note($ev) ?>
  <p class="lead"><?= e(implode(' · ', array_filter([$ev['place'], $ev['note']]))) ?></p>
  </header>
  <div class="actions cal-actions"><a class="btn btn-small" href="<?= url('/terminy/' . $ev['id'] . '.ics') ?>"><?= icon('doc') ?> Přidat do kalendáře</a>
    <details class="cal-more"><summary>Jiný kalendář</summary>
      <a class="btn btn-small btn-ghost" href="<?= e(google_calendar_url($ev)) ?>" target="_blank" rel="noopener noreferrer">Google Kalendář</a>
      <a class="btn btn-small btn-ghost" href="<?= e(outlook_calendar_url($ev)) ?>" target="_blank" rel="noopener noreferrer">Outlook – pracovní nebo školní účet</a>
      <a class="btn btn-small btn-ghost" href="<?= e(outlook_calendar_url($ev, 'outlook.live.com')) ?>" target="_blank" rel="noopener noreferrer">Outlook – osobní účet (outlook.com, hotmail)</a></details>
    <a class="more" href="<?= url($listUrl) ?>"><?= $isAssembly ? 'Všechna shromáždění' : 'Všechny termíny' ?> <?= icon('arrow') ?></a></div>

  <?php if ($isAssembly) { assembly_resident_box($ev); } ?>
  <?php if (function_exists('hybrid_event_box')) { hybrid_event_box($ev); } ?>
  <?php if (function_exists('brigade_event_box')) { brigade_event_box($ev); } ?>
  <?php if ($ev['rsvp']): ?>
    <section class="rsvp">
      <h2>Přijdete?</h2>
      <?php if (viewer_is_tenant()): ?>
        <p class="note">Účast potvrzují vlastníci bytů. Jako nájemník tu nic vyplňovat nemusíte.</p>
      <?php elseif (!$mine): ?>
        <p class="note">Účast potvrzuje vlastník za svou jednotku. K Vašemu účtu zatím není přiřazena žádná jednotka, nebo nejste vedeni jako vlastník – obraťte se prosím na výbor.</p>
      <?php endif ?>
      <?php foreach ($mine as $un): ?>
        <div class="card rsvp-card" id="j<?= $un['id'] ?>">
          <h3>Jednotka <?= e(unit_name($un)) ?></h3>
          <?php if ($un['status']): ?><p class="rsvp-current">Zaznamenáno: <strong><?= RSVP[$un['status']] ?></strong><?= $un['status'] === 'proxy' && (string) $un['proxy_name'] !== '' ? ' – <strong translate="no">' . e($un['proxy_name']) . '</strong>' : '' ?><?php if ($un['responder'] && $un['responder'] !== user()['name']): ?> <small><span>Odpověď zadal(a):</span> <span translate="no"><?= e($un['responder']) ?></span></small><?php endif ?></p><?php endif ?>
          <?php if ($open): ?>
          <form method="post" action="<?= url('/terminy/' . $ev['id'] . '/ucast') ?>" class="rsvp-choice">
            <?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>">
            <?php foreach (['yes', 'no'] as $k): ?>
              <button class="btn<?= $un['status'] === $k ? '' : ' btn-ghost' ?>" type="submit" name="status" value="<?= $k ?>"><?= RSVP[$k] ?></button>
            <?php endforeach ?>
          </form>
          <?php /* Zvláštní formulář: klávesa Enter („Přejít“ na telefonu) v poli se jménem dřív odeslala první tlačítko, tedy „Přijdu osobně“. */ ?>
          <form method="post" action="<?= url('/terminy/' . $ev['id'] . '/ucast') ?>" class="rsvp-proxy">
            <?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>">
            <label>Kdo Vás zastoupí <small class="muted">(když nemůžete přijít; jméno můžete doplnit i později)</small> <input type="text" name="proxy_name" value="<?= e($un['proxy_name'] ?? '') ?>" maxlength="190"></label>
            <button class="btn<?= $un['status'] === 'proxy' ? '' : ' btn-ghost' ?>" type="submit" name="status" value="proxy"><?= RSVP['proxy'] ?></button>
            <?php if ($un['status'] !== 'proxy'): ?><p class="hint">Plnou moc Vám web hned vyplní, stačí ji vytisknout a podepsat.</p><?php endif ?>
          </form>
          <?php endif ?>
          <?php if ($un['status'] === 'proxy'): ?><p><a class="more" href="<?= url('/terminy/' . $ev['id'] . '/plna-moc?jednotka=' . $un['id']) ?>">Vytisknout plnou moc<?= !empty($un['proxy_name']) ? ' pro: ' . e($un['proxy_name']) : '' ?> <?= icon('arrow') ?></a></p><?php endif ?>
        <?php if ($un['status'] === 'proxy' || $un['file_name']): ?>
          <div class="proxy-upload">
            <h4>Podepsaná plná moc</h4>
            <?php if ($un['file_name']): ?>
              <p>✓ Nahráno: <a href="<?= url('/terminy/' . $ev['id'] . '/plna-moc/soubor?jednotka=' . $un['id']) ?>" target="_blank" rel="noopener"><?= e($un['file_name']) ?></a> <small class="muted"><?= cz_datetime($un['file_at']) ?></small></p>
            <?php else: ?>
              <p class="hint">Plnou moc vytiskněte, podepište a nahrajte sem sken nebo fotografii. Výbor ji tak bude mít připravenou u prezence.</p>
            <?php endif ?>
            <?php if ($open): ?>
            <form method="post" action="<?= url('/terminy/' . $ev['id'] . '/plna-moc/nahrat') ?>" enctype="multipart/form-data" class="inline-form">
              <?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>">
              <label><span class="sr-only">Soubor s plnou mocí</span><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required></label>
              <button class="btn btn-small" type="submit"><?= $un['file_name'] ? 'Nahrát jinou' : 'Nahrát plnou moc' ?></button>
            </form>
            <?php if ($un['file_name']): ?><form method="post" action="<?= url('/terminy/' . $ev['id'] . '/plna-moc/nahrat') ?>" class="inline-form" data-confirm="Odstranit nahranou plnou moc?"><?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>"><button class="btn btn-small btn-ghost" name="do" value="delete" type="submit">Odstranit</button></form><?php endif ?>
            <?php endif ?>
          </div>
        <?php endif ?>
        </div>
      <?php endforeach ?>
      <?php if ($mine && $open): ?><p class="hint">Za jednotku stačí jedna odpověď, kterou může kdykoli změnit kterýkoli z jejích vlastníků.</p><?php endif ?>
      <?php if ($att['units']): ?>
      <div class="quorum<?= $att['quorate'] ? ' is-ok' : '' ?>">
        <p class="eyebrow">Zatím přihlášeno</p>
        <p class="quorum-num"><?= percent_cz($att['percent']) ?> <small><?= $att['byShare'] ? 'všech hlasů' : 'jednotek' ?></small></p>
        <div class="meter" role="img" aria-label="Přihlášeno <?= percent_cz($att['percent']) ?>, potřeba více než <?= $att['threshold'] ?> %"><span class="meter-fill" data-width="<?= round(min(100, $att['percent']), 1) ?>"></span><span class="meter-mark" data-left="<?= $att['threshold'] ?>"></span></div>
        <p><?= $att['quorate'] ? 'Podle přihlášek bude shromáždění usnášeníschopné.' : 'Aby bylo shromáždění usnášeníschopné, je potřeba více než ' . $att['threshold'] . ' %.' ?></p>
        <p class="quorum-counts">Z <?= $att['units'] ?> jednotek: přijde osobně <strong><?= $att['counts']['yes'] ?></strong>, v zastoupení <strong><?= $att['counts']['proxy'] ?></strong>, nepřijde <strong><?= $att['counts']['no'] ?></strong>, zatím bez odpovědi <strong><?= $att['counts']['none'] ?></strong>.</p>
      </div>
      <?php endif ?>
    </section>
  <?php endif ?>

  <?php if ($ev['program'] !== ''): ?><h2>Program</h2><div class="prose"><?= format_text($ev['program'], true) ?></div><?php endif ?>
  <?php if ($evDocs): ?><h2>Podklady</h2><?php $docs = $evDocs; require __DIR__ . '/_doclist.php'; ?><?php endif ?>
  <?php if ($evPolls): ?><h2>Hlasování</h2><ul class="thread-list"><?php foreach ($evPolls as $pl): ?><li><a href="<?= url('/hlasovani/' . $pl['id']) ?>"><span class="thread-title"><?= e($pl['title']) ?></span><span class="thread-meta"><?= POLL_STATES[poll_state($pl)] ?></span></a></li><?php endforeach ?></ul><?php endif ?>
  <?php if (is_admin()): ?><p><a class="btn btn-small btn-ghost" href="<?= url($isAssembly ? '/admin/shromazdeni/' . $ev['id'] : '/admin/terminy/' . $ev['id'] . '/ucast') ?>"><?= $isAssembly ? 'Shromáždění v administraci' : 'Přehled účasti pro výbor' ?></a></p><?php endif ?>
</div>
