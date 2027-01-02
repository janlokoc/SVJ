<?php /* Jedna úřední zpráva. $m (upo_get), $files, $proposals (upo_proposals), $today */
$ro = is_audit();
$open = $m['status'] === 'open';
$post = url('/admin/uredni-posta/' . (int) $m['id']);
$a = $m['ai'];
$late = $open && $m['deadline'] !== '' && $m['deadline'] < $today;
$isObor = obor_live(); $askH = $isObor ? 'Termín k hlídání' : 'Do kdy odpovědět'; $askL = $isObor ? 'Termín' : 'Odpovědět do';
$note = ai_budget_note($isObor ? 'AI dokument shrne, u smlouvy vypíše cenu, dobu a výpověď a najde termíny.' : 'AI zprávu shrne, napíše, co má výbor udělat, a najde lhůtu pro odpověď.');
$auto = isset($_GET['cteni']) && !$a && !$ro;   // hned po nahrání si stránka o čtení řekne sama (assets/app.js)
$fiction = $m['delivered_on'] === '' ? upo_fiction($m['arrived_on']) : ''; ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/uredni-posta') ?>">← Úřední pošta</a></p>
  <header class="page-head"><h1><?= e($m['subject']) ?></h1>
    <p class="lead"><?= e(implode(' · ', array_filter([$m['sender'], $m['ref_no'] !== '' ? 'č. j. ' . $m['ref_no'] : '', $m['delivered_on'] !== '' ? 'doručeno ' . cz_date($m['delivered_on']) : '']))) ?></p></header>
  <?php if ($fiction !== ''): ?><p class="callout">Zpráva byla ve schránce dodaná <?= e(cz_date($m['arrived_on'])) ?>. Když se do schránky nikdo nepřihlásí, platí za doručenou <?= e(cz_date($fiction)) ?>.</p><?php endif ?>

  <section class="card" aria-labelledby="upo-lhuta-h">
    <h2 id="upo-lhuta-h"><?= $askH ?></h2>
    <?php if ($m['deadline'] !== ''): ?>
      <p><span class="tag<?= $late ? ' tag-late' : ($open ? '' : ' tag-ok') ?>"><?= $open ? ($late ? 'Po termínu' : 'Web hlídá') : 'Vyřízeno' ?></span> <strong><?= e(cz_date($m['deadline'], true)) ?></strong><?= $m['deadline_what'] !== '' ? '<br>' . e($m['deadline_what']) : '' ?></p>
      <?php if (!$ro && $open): ?><form method="post" action="<?= $post ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="unwatch"><button class="link-btn" type="submit">Změnit nebo zrušit termín</button></form><?php endif ?>
    <?php elseif (!$open): ?><p class="muted">Zpráva je vyřízená bez termínu.</p>
    <?php elseif ($ro): ?><p class="muted">Termín zatím nikdo nepotvrdil.</p>
    <?php else: ?>
      <?php foreach ($proposals as $i => $p): ?>
      <form method="post" action="<?= $post ?>" class="form stav-item"><?= csrf_field() ?><input type="hidden" name="action" value="watch"><input type="hidden" name="what" value="<?= e($p['what']) ?>">
        <h3><?= e($p['what'] !== '' ? $p['what'] : 'Lhůta ze zprávy') ?></h3>
        <?php if ($p['quote'] !== ''): ?><p><?= $isObor ? 'V dokumentu' : 'Ve zprávě' ?> stojí: „<?= e(trim($p['quote'], '„“"')) ?>“</p><?php endif ?>
        <?php if ($p['found'] === false): ?><p class="is-neg">Tuto větu web ve zprávě nenašel. Lhůtu ověřte v příloze.</p><?php elseif ($p['found'] === null): ?><p class="hint">Zpráva je naskenovaná, citaci web ověřit neumí. Porovnejte ji s přílohou.</p><?php endif ?>
        <div class="form-row form-row-top"><label><?= $askL ?> <input type="date" name="deadline" required value="<?= e($p['due']) ?>"><small><?= e(mb_strtoupper(mb_substr($p['how'], 0, 1)) . mb_substr($p['how'], 1)) ?>.</small></label></div>
        <div class="actions"><button class="btn<?= $i ? ' btn-ghost' : '' ?>" type="submit">Hlídat tento termín</button></div>
      </form>
      <?php endforeach ?>
      <?php if ($proposals): ?><details><summary>Zadat jiný termín</summary><?php endif ?>
      <form method="post" action="<?= $post ?>" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="watch">
        <div class="form-row"><label><?= $askL ?> <input type="date" name="deadline" required></label><label>Co je potřeba udělat <input type="text" name="what" maxlength="250"></label></div>
        <div class="actions"><button class="btn btn-ghost" type="submit">Hlídat termín</button></div>
      </form>
      <?php if ($proposals): ?></details><?php endif ?>
    <?php endif ?>
  </section>

  <section class="card" aria-labelledby="upo-obsah-h">
    <h2 id="upo-obsah-h"><?= $isObor ? 'Co v tom je' : 'Co nám píšou' ?></h2>
    <?php if ($a): ?>
      <p><?= nl2br(e($a['summary'])) ?></p>
      <?php if ($a['steps']): ?><h3>Co udělat</h3><ol><?php foreach ($a['steps'] as $s): ?><li><?= e($s) ?></li><?php endforeach ?></ol><?php endif ?>
      <?php if ($a['risk'] !== ''): ?><h3><?= $isObor ? 'Na co si dát pozor' : 'Když neodpovíte' ?></h3><p><?= e($a['risk']) ?></p><?php endif ?>
      <?php if (!empty($a['skipped'])): ?><p class="is-neg">AI nečetla: <?= e(implode(', ', $a['skipped'])) ?>.</p><?php endif ?>
      <p class="hint"><span class="ai-label">AI</span> Shrnutí se může mýlit a nenahrazuje právníka. Rozhoduje text v příloze.</p>
    <?php else: ?>
      <?php if ($auto): ?><p class="callout" role="status">AI zprávu čte. Nechte prosím stránku otevřenou, trvá to obvykle několik sekund.</p>
      <?php else: ?><p class="muted">Zprávu zatím AI nečetla. Přečtěte si přílohu.</p><?php endif ?>
      <?= $note ?>
    <?php endif ?>
    <?php if (!$ro && $note === '' && rzd_on() && !aif_demo()): ?><form method="post" action="<?= $post ?>"<?= $auto ? ' data-autoread' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="read">
      <div class="actions"><button class="btn btn-small btn-ghost" type="submit"><?= $a ? 'Přečíst znovu' : 'Přečíst pomocí AI' ?></button></div>
      <?php if (!$a && credit_shown()): ?><p class="hint">Platí se z kreditu služeb podle počtu stran.</p><?php endif ?></form><?php endif ?>
    <?php if ($files): ?><h3>Soubory</h3>
    <ul class="plain-list">
      <?php foreach ($files as $f): $zfo = str_ends_with((string) $f['filename'], '.zfo'); ?><li><a href="<?= url('/admin/uredni-posta/soubor/' . (int) $f['id']) ?>"<?= $zfo ? '' : ' target="_blank" rel="noopener"' ?>><?= e($f['original_name']) ?></a><?= $zfo ? ' <small class="muted">originál z datové schránky</small>' : '' ?></li><?php endforeach ?>
    </ul><?php endif ?>
  </section>

  <?php if ($ro): ?><?php if ($m['note'] !== ''): ?><section class="card"><h2>Poznámka výboru</h2><p><?= nl2br(e($m['note'])) ?></p></section><?php endif ?>
  <?php else: ?>
  <form method="post" action="<?= $post ?>" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= $open ? 'done' : 'open' ?>">
    <div class="actions"><button class="btn<?= $open ? '' : ' btn-ghost' ?>" type="submit"><?= $open ? 'Označit jako vyřízené' : 'Vrátit mezi nevyřízené' ?></button></div></form>

  <details class="card"<?= $m['note'] !== '' ? ' open' : '' ?>><summary>Upravit údaje a poznámka</summary>
    <form method="post" action="<?= $post ?>" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="save">
      <label>Čeho se týká <input type="text" name="subject" maxlength="250" required value="<?= e($m['subject']) ?>"></label>
      <div class="form-row">
        <label>Odesílatel <input type="text" name="sender" maxlength="190" value="<?= e($m['sender']) ?>"></label>
        <label>Číslo jednací <input type="text" name="ref_no" maxlength="190" value="<?= e($m['ref_no']) ?>"></label>
        <label>Doručeno <input type="date" name="delivered_on" max="<?= e($today) ?>" value="<?= e($m['delivered_on']) ?>"></label>
      </div>
      <label>Poznámka výboru <textarea name="note" rows="4" maxlength="5000" placeholder="Kdo to řeší a jak to dopadlo"><?= e($m['note']) ?></textarea></label>
      <div class="actions"><button class="btn btn-ghost" type="submit">Uložit údaje</button></div>
    </form>
    <form method="post" action="<?= $post ?>" data-confirm="Smazat zprávu i se soubory? V datové schránce už být nemusí."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="link-danger" type="submit">Smazat zprávu</button></form>
  </details>
  <?php endif ?>
</div>
