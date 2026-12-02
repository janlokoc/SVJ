<?php $isAssembly = $isAssembly ?? false; $structured = $isAssembly && !empty($ev['id']); /* program shromáždění se upravuje po bodech */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><?php if ($isAssembly): ?><a href="<?= url(!empty($ev['id']) ? '/admin/shromazdeni/' . $ev['id'] : '/admin/shromazdeni') ?>">← Shromáždění</a><?php else: ?><a href="<?= url('/admin/terminy') ?>">← Termíny</a><?php endif ?></p>
  <h1><?= e($title) ?></h1>
  <?php require __DIR__ . '/../_errors.php'; ?>
  <form method="post" class="card form">
    <?= csrf_field() ?>
    <label>Název <input type="text" name="title" value="<?= e($ev['title']) ?>" required></label>
    <div class="form-row">
      <label>Datum <input type="date" name="event_date" value="<?= e($ev['event_date']) ?>" required></label>
      <label>Čas (nepovinné) <input type="time" name="event_time" value="<?= e($ev['event_time']) ?>"></label>
    </div>
    <label>Místo <input type="text" name="place" value="<?= e($ev['place']) ?>" placeholder="Např. sušárna vchodu B"></label>
    <label>Poznámka <input type="text" name="note" value="<?= e($ev['note']) ?>"></label>
    <?php if ($structured): ?>
    <p class="callout">Program shromáždění upravujete po bodech – název, zda se o bodu hlasuje, vysvětlení a návrh usnesení: <a href="<?= url('/admin/shromazdeni/' . $ev['id'] . '/program') ?>">Upravit program</a>.</p>
    <?php else: ?>
    <label>Program <textarea name="program" rows="6" placeholder="- Zahájení a volba předsedajícího&#10;- Schválení účetní závěrky&#10;- …"><?= e($ev['program']) ?></textarea></label>
    <div class="text-preview" data-preview-for="program" data-preview-notes hidden><p class="h-small">Náhled – takhle program uvidí obyvatelé</p><div class="prose" aria-live="polite"></div></div>
    <?php $aiTarget = 'textarea[name=program]'; $aiTasks = ['program', 'polish']; $aiContext = ''; $aiFields = ['title' => 'Název', 'event_date' => 'Datum', 'event_time' => 'Čas', 'place' => 'Místo', 'note' => 'Poznámka']; require __DIR__ . '/_ai.php'; unset($aiFields); ?>
    <p class="hint">Každý bod na samostatný řádek začínající pomlčkou a mezerou; řádek bez pomlčky je jen poznámka k předchozímu bodu (např. „Účast nutná“). Zobrazí se přihlášeným obyvatelům na stránce termínu.<?= $isAssembly ? ' U shromáždění pak každý bod upravíte zvlášť: zda se o něm hlasuje, vysvětlení pro vlastníky a znění návrhu usnesení.' : '' ?></p>
    <?php endif ?>
    <fieldset>
      <legend>Podklady</legend>
      <?php $pickId = 'event-docs'; $pickLabel = 'Vyberte z dokumentů'; $pickSelected = $evDocs; require __DIR__ . '/_doc_pick.php'; ?>
    </fieldset>
    <?php if (function_exists('hybrid_form_fields')) { hybrid_form_fields((int) $ev['id']); } ?>
    <label class="check"><input type="checkbox" name="assembly"<?= $isAssembly ? ' checked' : '' ?>> <span>Shromáždění vlastníků <small>Má vlastní sekci Shromáždění: pozvánka, prezence, hlasování a zápis. Úklid, odečty nebo brigády nechte jako běžný termín.</small></span></label>
    <label class="check"><input type="checkbox" name="rsvp"<?= $ev['rsvp'] ? ' checked' : '' ?>> <span>Sbírat účast vlastníků <small>Vlastníci na webu potvrdí, zda přijdou, a výbor uvidí odhad usnášeníschopnosti.</small></span></label>
    <?= aif_tr_form_hint('event', (int) $ev['id']) ?>
    <div class="actions"><button class="btn btn-big" type="submit"><?= $isAssembly ? 'Uložit shromáždění' : 'Uložit termín' ?></button><a class="btn btn-ghost" href="<?= url($isAssembly ? '/admin/shromazdeni' : '/admin/terminy') ?>">Zrušit</a></div>
  </form>
  <?php if (!empty($ev['id']) && function_exists('event_series_future')): $future = event_series_future((int) $ev['id']); ?>
  <section class="card" id="opakovani">
    <h2>Opakování</h2>
    <?php if ($future): ?><p>Termín se opakuje – budoucích termínů v řadě: <strong><?= count($future) ?></strong> (nejbližší <?= cz_date($future[0]['event_date']) ?>).</p><?php endif ?>
    <form method="post" action="<?= url('/admin/terminy/' . (int) $ev['id'] . '/opakovat') ?>" class="form-row"><?= csrf_field() ?>
      <label>Opakovat <select name="freq"><?php foreach (EVENT_REPEAT_FREQ as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach ?></select></label>
      <label>do <input type="date" name="until" required min="<?= e($ev['event_date']) ?>" max="<?= date('Y-m-d', strtotime('+2 years')) ?>" value="<?= date('Y-12-31') ?>"></label>
      <button class="btn btn-ghost" type="submit">Založit opakování</button>
    </form>
    <p class="hint">Každé opakování je samostatný termín se stejným názvem, časem, místem a poznámkou (bez sběru účasti); upravit nebo smazat ho můžete zvlášť. Nejvýše <?= EVENT_REPEAT_MAX ?> opakování a 2 roky dopředu.</p>
    <?php if ($future): ?><form method="post" action="<?= url('/admin/terminy/' . (int) $ev['id'] . '/opakovat') ?>" data-confirm="Smazat všechny budoucí termíny této řady?"><?= csrf_field() ?><input type="hidden" name="delete_future" value="1"><button class="link-danger" type="submit">Smazat budoucí opakování (<?= count($future) ?>)</button></form><?php endif ?>
  </section>
  <?php endif ?>
</div>
