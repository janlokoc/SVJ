<?php $represents ??= []; ?>
<div class="wrap page narrow">
  <header class="page-head">
  <p class="crumbs"><a href="<?= url('/hlasovani') ?>">← Hlasování</a></p>
  <p class="post-meta"><span class="status status-poll-<?= $state ?>"><?= POLL_STATES[$state] ?></span> <?= cz_date($poll['opens_at']) ?> – <?= cz_date($poll['closes_at']) ?><?php if (!$poll['online']): ?> <span>· hlasuje se na shromáždění</span><?php elseif (empty($poll['event_id'])): ?> <span>· hlasování mimo zasedání (per rollam)</span><?php endif ?></p>
  <h1><?= e($poll['title']) ?></h1>
  </header>
  <div class="prose"><?= poll_body_html($poll) ?></div>
  <?php if (($pollDocs = poll_materials($poll)) && $pollDocs[0] !== '/dokumenty'): ?><p class="poll-docs">Podklady k hlasování: <a href="<?= url($pollDocs[0]) ?>"><?= $pollDocs[1] ?></a></p><?php endif ?>
  <?php require __DIR__ . '/_errors.php'; ?>

  <?php if ($poll['online'] && $state === 'open'): ?>
    <?php if (viewer_is_tenant() && !$represents): ?><p class="note">Hlasují vlastníci bytů. Jako nájemník hlasovat nemůžete, výsledky tu ale po skončení uvidíte.</p>
    <?php elseif (!$mine && !$represents): ?><p class="note"><?= function_exists('obor') && obor() !== '' ? 'Hlasují členové. K Vašemu účtu není v seznamu členů žádný záznam, napište vedení.' : 'Hlasuje vlastník za svou jednotku. K Vašemu účtu není přiřazena jednotka, nebo nejste vedeni jako vlastník – obraťte se na výbor.' ?></p><?php if (!(function_exists('obor') && obor() !== '') && $flatFor = start_own_flat()): ?><p><a class="btn btn-small" href="<?= url('/admin/uzivatele/' . $flatFor) ?>?byt=1">Přiřadit svůj byt k účtu</a></p><?php endif ?><?php endif ?>
    <?php /* Úvodní stránka odkazuje rovnou sem (#hlasovat): kotva je u první jednotky, za kterou ještě nikdo nehlasoval.
      Bez potvrzovacího okna: volby jsou vidět a upozornění, že hlas nejde změnit, je přímo u tlačítka (12/2026). */
      $pollAnchor = false;
      foreach (array_merge($mine, $represents) as $un): $voted = $myVotes[$un['id']] ?? null; $forOther = in_array($un, $represents, true); $anchorHere = !$voted && !$pollAnchor; $pollAnchor = $pollAnchor || $anchorHere; ?>
      <form method="post" action="<?= url('/hlasovani/' . $poll['id']) ?>" class="card form poll-form"<?= $anchorHere ? ' id="hlasovat"' : '' ?>>
        <?= csrf_field() ?><input type="hidden" name="unit_id" value="<?= $un['id'] ?>">
        <h2><?= function_exists('obor') && obor() !== '' ? 'Člen' : 'Jednotka' ?> <?= e(unit_name($un)) ?></h2>
        <?php if ($forOther): ?><p class="grant-tag">Hlasujete v zastoupení, na základě plné moci.</p><?php endif ?>
        <?php if ($voted): ?>
          <p><span class="status status-done">Odhlasováno</span> <?= cz_datetime(reset($voted)['voted_at']) ?><?= reset($voted)['voter'] ? ' · ' . e(reset($voted)['voter']) : '' ?></p>
          <ol class="poll-items"><?php foreach ($items as $it): ?><li><?= e($it['question']) ?> — <strong><?= CHOICES[$voted[$it['id']]['choice'] ?? ''] ?? 'bez hlasu' ?></strong></li><?php endforeach ?></ol>
          <p class="hint">Hlas už na webu změnit nejde. Pokud jste se spletli, napište výboru – opravu může provést jen on.</p>
        <?php else: ?>
          <ol class="poll-items">
          <?php foreach ($items as $it): ?>
            <li><fieldset><legend><?= e($it['question']) ?></legend>
              <?php foreach (CHOICES as $k => $label): ?><label class="check"><input type="radio" name="choice[<?= $it['id'] ?>]" value="<?= $k ?>" required> <?= $label ?></label><?php endforeach ?>
            </fieldset></li>
          <?php endforeach ?>
          </ol>
          <?php if (function_exists('rollam_method')) { require __DIR__ . '/ext/rollam/_poll_note.php'; } ?>
          <p class="hint">Za jednotku se hlasuje jednou; hlas platí za všechny její spoluvlastníky. Po odeslání už hlas na webu nezměníte – opravu může provést jen výbor.</p>
          <button class="btn btn-big" type="submit">Odeslat hlas za jednotku <?= e(unit_name($un)) ?></button>
        <?php endif ?>
      </form>
      <?php if (!$voted && !$forOther && grant_poll_ok($poll)) { $grant = grant_get('poll', (int) $poll['id'], (int) $un['id']); require __DIR__ . '/ext/zmocneni/_poll_owner.php'; } ?>
    <?php endforeach ?>
  <?php elseif ($mine && isset($myVotes)): ?>
    <?php foreach ($mine as $un): if (empty($myVotes[$un['id']])) continue; ?>
      <div class="card"><h2>Váš hlas – jednotka <?= e(unit_name($un)) ?></h2>
        <ol class="poll-items"><?php foreach ($items as $it): ?><li><?= e($it['question']) ?> — <strong><?= CHOICES[$myVotes[$un['id']][$it['id']]['choice'] ?? ''] ?? 'bez hlasu' ?></strong></li><?php endforeach ?></ol></div>
    <?php endforeach ?>
  <?php endif ?>

  <?php if ($showResults): ?>
    <h2><?= $state === 'closed' ? 'Výsledky' : 'Průběžné výsledky (vidí jen výbor)' ?></h2>
    <?php require __DIR__ . '/_poll_results.php'; ?>
  <?php elseif ($state === 'open'): ?>
    <p class="note">Zatím hlasovalo jednotek: <?= $results['voted'] ?> z <?= count($results['units']) ?>. Výsledky budou zveřejněny po ukončení hlasování.</p>
  <?php endif ?>
  <?php if (is_admin()): ?><p><a class="btn btn-small btn-ghost" href="<?= url('/admin/hlasovani/' . $poll['id'] . '/vysledky') ?>">Hlasy po jednotkách (výbor)</a></p><?php endif ?>
</div>
