<?php /* Závady (12/2026 jedna stránka pro obě funkce): $tickets, $files, $log, $reports (fault_reports), $dest (fault_destinations),
   $forAdmin (správce zapisuje závadu za obyvatele), $side ('tenant'|'owner'), $noTarget (byty, kde druhá strana nemá účet). */
$inFlat = array_filter($dest, fn($k) => $k !== 'dum', ARRAY_FILTER_USE_KEY);
$preselect = ($_GET['kde'] ?? '') === 'byt' && $inFlat ? array_key_first($inFlat) : 'dum';
$open = array_filter($reports, fn($r) => $r['status'] !== 'done' && $r['status'] !== '');
$toWhom = $side === 'tenant' ? 'vlastník' : 'nájemník';
$faultTo = fn(array $r) => $r['type'] === 'dum' ? 'Výbor' : ($side === 'tenant' ? 'Vlastník bytu' : 'Nájemník');
$faultHref = fn(array $r) => $r['type'] === 'dum' ? '#z' . $r['id'] : url('/byt/' . $r['id']); ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Závady</h1>
    <p class="lead">Nahlaste závadu nebo pošlete požadavek. V případě havárie volejte rovnou <a href="<?= url('/kontakty') ?>#havarie">havarijní servis</a>.</p></header>
  <?php if ($open && !$forAdmin): ?>
  <section class="fault-open" aria-labelledby="fault-open-h">
    <h2 id="fault-open-h">Stav Vašich hlášení</h2>
    <ul class="ucase-list">
      <?php foreach ($open as $r): ?>
      <li><a href="<?= $faultHref($r) ?>" class="ucase-row<?= $r['unread'] ? ' is-unread' : '' ?>">
        <span class="ucase-subj"><strong translate="no"><?= e($r['subject']) ?></strong><small class="muted"><span class="fault-to fault-to-<?= $r['type'] ?>"><?= $faultTo($r) ?></span> · <?= e(cz_date(substr($r['date'], 0, 10))) ?></small></span>
        <span class="status status-<?= e($r['status']) ?>"><?= e(TICKET_STATUS[$r['status']] ?? '') ?></span>
        <?php if ($r['unread']): ?><span class="nav-count" title="Nepřečtené zprávy"><?= (int) $r['unread'] ?></span><?php endif ?>
      </a></li>
      <?php endforeach ?>
    </ul>
  </section>
  <?php endif ?>
  <?php if (function_exists('havarie_detect') && !empty($_SESSION['havarie_kinds'])) { $havKinds = (array) $_SESSION['havarie_kinds']; unset($_SESSION['havarie_kinds']); require __DIR__ . '/ext/havarie/_box.php'; } ?>
  <form method="post" action="<?= url('/zavady') ?>" class="card form" id="nova" enctype="multipart/form-data"<?= function_exists('havarie_js_rules') ? ' data-havarie="' . e(json_encode(havarie_js_rules(), JSON_UNESCAPED_UNICODE)) . '"' : '' ?>>
    <h2>Nahlásit závadu</h2>
    <?= csrf_field() ?><?php if (($_GET['zpet'] ?? '') === 'admin' && is_admin()): ?><input type="hidden" name="zpet" value="admin"><?php endif ?>
    <?php if ($inFlat): ?>
    <fieldset class="checks fault-where"><legend>Kde je závada?</legend>
      <label class="check"><input type="radio" name="kde" value="dum"<?= $preselect === 'dum' ? ' checked' : '' ?>> <span>Ve společných prostorách domu <small class="muted">(řeší výbor)</small></span></label>
      <?php foreach ($inFlat as $k => $name): ?>
      <label class="check"><input type="radio" name="kde" value="<?= e($k) ?>"<?= $preselect === $k ? ' checked' : '' ?>> <span><?php if (count($inFlat) > 1): ?>V bytě <?= e($name) ?><?php else: ?>V mém bytě<?php endif ?> <small class="muted"><?= $toWhom === 'vlastník' ? '(dostane ji vlastník, výbor ji neuvidí)' : '(dostane ji nájemník, výbor ji neuvidí)' ?></small></span></label>
      <?php endforeach ?>
    </fieldset>
    <?php endif ?>
    <label class="foto-pole" data-foto><span class="btn btn-ghost foto-btn"><?= icon('camera') ?> Vyfotit nebo přiložit</span> <small class="muted">(nepovinné, nejvýše 4 soubory)</small> <input class="foto-input" type="file" name="files[]" multiple accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" data-shrink></label>
    <label>Popis <textarea name="body" rows="4" maxlength="5000" required data-koncept placeholder="Např. Na chodbě ve 3. patře vchodu C nesvítí světlo."></textarea></label>
    <?php if (function_exists('havarie_detect')) { $havKinds = []; require __DIR__ . '/ext/havarie/_box.php'; } ?>
    <?php if (user() && ai_resident_available()): ?>
    <details class="ai-offer"><summary>Pomoc AI s textem</summary>
      <?php $aiShow = true; $aiUrl = url('/ai-text'); $aiTarget = 'textarea[name=body]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; require __DIR__ . '/_ai_mini.php'; ?>
    </details>
    <?php elseif ($forAdmin): ?><?= ai_budget_note('AI umí popis závady uhladit nebo zkrátit.') ?><?php endif ?>
    <div class="actions"><button class="btn" type="submit">Odeslat hlášení</button></div>
    <p class="hint">Přílohy vidí jen ten, komu hlášení posíláte. Velké fotografie se před odesláním samy zmenší.</p>
  </form>
  <?php if ($inFlat): ?><p class="hint">Nejde o závadu? <a href="<?= url('/byt/novy?druh=zprava') ?>"><?= $side === 'tenant' ? 'Napsat zprávu vlastníkovi' : 'Napsat zprávu nájemníkovi' ?></a></p><?php endif ?>
  <?php foreach ($noTarget as $x): ?>
    <p class="hint"><?php if ($side === 'tenant'): ?>Vlastník bytu <?= e($x['name']) ?> zatím nemá na webu účet, proto mu tady závadu v bytě poslat nejde.<?php else: ?>U bytu <?= e($x['name']) ?> teď není přihlášený žádný nájemník.<?php endif ?></p>
  <?php endforeach ?>
  <h2 id="moje">Moje hlášení</h2>
  <?php if (!$reports): ?><p class="empty">Zatím jste nic neposlali.</p><?php endif ?>
  <div class="ticket-list">
    <?php foreach ($reports as $r): if ($r['type'] === 'byt'): $c = $r['row']; ?>
      <article class="ticket ticket-flat" id="c<?= $r['id'] ?>">
        <header><h3 translate="no"><?= e($c['subject']) ?></h3><?php if ($c['kind'] === 'zavada'): ?><span class="status status-<?= e($c['status']) ?>"><?= e(UNITCASE_STATUS[$c['status']] ?? '') ?></span><?php endif ?></header>
        <p class="post-meta"><span class="fault-to fault-to-byt"><?= $faultTo($r) ?></span> · <?= $c['kind'] === 'zavada' ? 'závada v bytě' : 'zpráva' ?> · <?= e(cz_datetime($c['updated_at'])) ?></p>
        <p><a class="btn btn-small btn-ghost" href="<?= url('/byt/' . $r['id']) ?>">Otevřít a odpovědět</a><?php if ($r['unread']): ?> <span class="nav-count" title="Nepřečtené zprávy"><?= (int) $r['unread'] ?></span><?php endif ?></p>
      </article>
    <?php else: $t = $r['row']; ?>
      <article class="ticket" id="z<?= $t['id'] ?>">
        <header><h3><?= e($t['subject']) ?></h3><span class="status status-<?= e($t['status']) ?>"><?= TICKET_STATUS[$t['status']] ?></span></header>
        <p class="post-meta"><span class="fault-to fault-to-dum">Výbor</span> · <?= cz_datetime($t['created_at']) ?><?= $t['location'] ? ' · ' . e($t['location']) : '' ?><?= !empty($t['supplier_name']) ? ' · řeší: <span translate="no">' . e($t['supplier_name']) . '</span>' : '' ?></p>
        <div class="prose"><?= format_text($t['body']) ?></div>
        <?php $ticketFiles = $files[(int) $t['id']] ?? []; require __DIR__ . '/_ticket_files.php'; ?>
        <?php $history = $log[(int) $t['id']] ?? []; $forStaff = false; require __DIR__ . '/_ticket_thread.php'; ?>
        <?php if ($t['due_date'] !== '' && $t['status'] !== 'done'): ?><p class="hint">Předpokládané vyřešení do <?= cz_date($t['due_date']) ?>.</p><?php endif ?>
        <details class="ticket-reply"<?= $history && end($history)['kind'] === 'msg_admin' ? ' open' : '' ?>><summary><?= $t['status'] === 'done' ? 'Není vyřešeno? Napište výboru' : 'Doplnit nebo odpovědět' ?></summary>
          <form method="post" action="<?= url('/zavady/' . $t['id'] . '/odpoved') ?>" class="form"><?= csrf_field() ?>
            <label>Zpráva <textarea name="message" rows="3" maxlength="5000" required></textarea></label>
            <?php $aiShow = user() && ai_resident_available(); $aiUrl = url('/ai-text'); $aiTarget = 'textarea[name=message]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; require __DIR__ . '/_ai_mini.php'; ?>
            <button class="btn btn-small" type="submit">Odeslat zprávu</button></form></details>
      </article>
    <?php endif; endforeach ?>
  </div>
</div>
