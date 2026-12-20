<?php /* Náhled hlasování, jak ho uvidí vlastník (z neuloženého formuláře). $poll, $state, $questions. Stejné prvky jako stránka vlastníka (views/poll.php), jen nic neodešle. */ ?>
<div class="wrap page narrow">
  <p class="flash flash-info" role="status"><strong>Náhled – takto hlasování uvidí vlastník po přihlášení.</strong> Nic se neuložilo ani neodeslalo. Záložku zavřete a pokračujte ve formuláři.</p>
  <p class="post-meta"><span class="status status-poll-<?= $state ?>"><?= POLL_STATES[$state] ?></span> <?= cz_date($poll['opens_at']) ?> – <?= cz_date($poll['closes_at']) ?><?php if (!$poll['online']): ?> <span>· hlasuje se na shromáždění</span><?php elseif (empty($poll['event_id'])): ?> <span>· hlasování mimo zasedání (per rollam)</span><?php endif ?></p>
  <h1><?= e($poll['title'] !== '' ? $poll['title'] : '(bez názvu)') ?></h1>
  <div class="prose"><?= poll_body_html($poll) ?></div>
  <?php if (($pollDocs = poll_materials($poll)) && $pollDocs[0] !== '/dokumenty'): ?><p class="poll-docs">Podklady k hlasování: <a href="<?= url($pollDocs[0]) ?>"><?= $pollDocs[1] ?></a></p><?php endif ?>
  <?php if (!$questions): ?><p class="empty">Zatím žádný bod, o kterém se hlasuje.</p>
  <?php elseif ($poll['online']): ?>
  <div class="card form poll-form" aria-label="Náhled hlasovacího formuláře">
    <h2>Jednotka (vlastníkova)</h2>
    <ol class="poll-items">
    <?php foreach ($questions as $n => $q): ?>
      <li><fieldset><legend><?= e($q) ?></legend>
        <?php foreach (CHOICES as $k => $label): ?><label class="check"><input type="radio" name="nahled[<?= $n ?>]" value="<?= $k ?>"> <?= $label ?></label><?php endforeach ?>
      </fieldset></li>
    <?php endforeach ?>
    </ol>
    <button class="btn btn-big" type="button" disabled>Odeslat hlas</button>
    <p class="hint">Za jednotku se hlasuje jednou; hlas platí za všechny její spoluvlastníky. Opravu po odeslání může provést jen výbor.</p>
  </div>
  <?php else: ?>
  <ol class="poll-items"><?php foreach ($questions as $q): ?><li><?= e($q) ?></li><?php endforeach ?></ol>
  <p class="note">Hlasy zapisuje výbor – vlastník na webu hlasovat nebude.</p>
  <?php endif ?>
</div>
