<?php /* Dům z krabice papírů (app/ext/papiry_lib.php): $docs (návrhy s 'form' a 'notes'), $ready, $kept, $done, $left, $bad, $errors, $open, $in, $maintenance. */
$demo = aif_demo();
$can = !is_audit() && rzd_on() && ($demo || pap_quota_error() === null);
$free = pap_free_left();
$name = fn(array $d) => ($d['data']['title'] ?? '') !== '' ? $d['data']['title'] : 'Papír bez názvu';
$n = fn(int $c, string $one, string $few, string $many) => $c . "\u{a0}" . ($c === 1 ? $one : ($c >= 2 && $c <= 4 ? $few : $many));
$paper = fn(array $d) => $d['files'] !== '' ? '<a href="' . url('/admin/papiry/' . $d['id'] . '/soubor') . '" target="_blank" rel="noopener">Zobrazit papír</a>' : '';
$made = pap_made_counts([...$done, ...$kept]); ?>
<div class="wrap page pap">
  <header class="page-head"><h1>Papíry domu</h1>
    <p class="lead">Vyfoťte staré papíry. AI v nich najde smlouvy, revize a termíny, Vy je jen potvrdíte a web je začne hlídat.</p>
    <?= help_link('papiry-domu') ?></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <?php if ($can && $demo): ?>
  <p class="note">Na ukázkovém webu se AI nevolá. Tyto papíry jsou smyšlené a ukazují, co z nich web připraví.</p>
  <?php elseif ($can): ?>
  <section class="card" id="nahrat">
    <?php if (($freeNote = ai_free_note('pages')) !== ''): ?><p class="note">Prvních <?= PAP_FREE_PAGES ?> stránek přečteme zdarma. <?= e($freeNote) ?></p><?php endif ?>
    <form method="post" enctype="multipart/form-data" class="form pap-up" action="<?= url('/admin/papiry/nahrat') ?>" data-papiry="<?= url('/admin/papiry/cist') ?>" data-left="<?= (int) $left ?>"><?= csrf_field() ?>
      <label class="pap-drop"><span class="btn btn-big"><?= icon('camera') ?> Vyfotit nebo vybrat papíry</span>
        <input class="sr-only" type="file" name="papir[]" multiple accept="image/jpeg,image/png,image/webp,.pdf,.docx,.odt" required></label>
      <ul class="pap-list" data-pap-list hidden></ul>
      <div class="actions" data-pap-send><button class="btn" type="submit">Nahrát a přečíst</button></div>
      <div class="pap-run" data-pap-run role="status" hidden><progress class="bar" max="100" value="0"></progress><p></p></div>
      <p class="hint">Jde i PDF a Word. Stránky jednoho papíru foťte za sebou. Papíry pošleme ke čtení službě AI (Anthropic).<?php if ($free): ?> <strong>Prvních <?= PAP_FREE_PAGES ?> stránek přečteme zdarma</strong>, zbývá <?= $free ?>.<?php endif ?><?php if (shop_shown()): ?> <?= $free ? 'Další se platí z kreditu služeb, stránka' : 'Platí se z kreditu služeb, jedna stránka' ?> asi <?= number_format(pap_page_price(), 2, ',', "\u{a0}") ?>&nbsp;Kč<?= bez_dph() ?>.<?php endif ?> Papíry o dluzích a bytech jednotlivých vlastníků sem nedávejte.</p>
    </form>
    <?php if ($left): ?>
    <form method="post" action="<?= url('/admin/papiry/cist') ?>" class="pap-more" data-pap-more><?= csrf_field() ?>
      <p><strong>Nepřečtené soubory: <?= (int) $left ?>.</strong></p><button class="btn btn-small" type="submit">Pokračovat ve čtení</button></form>
    <?php endif ?>
  </section>
  <?php else: ?>
    <?php if (!is_audit()): ?><?= ai_budget_note('AI přečte staré papíry domu a navrhne z nich smlouvy, revize a termíny.') ?><?php if (($freeNote = ai_free_note('pages')) !== ''): ?><p class="note">Prvních <?= PAP_FREE_PAGES ?> stránek přečteme zdarma. <?= e($freeNote) ?></p><?php endif ?><?php endif ?>
    <?php if ($left): ?><p class="note">Na přečtení čeká souborů: <?= (int) $left ?>.</p><?php endif ?>
  <?php endif ?>

  <?php if ($bad): ?>
  <section class="card"><h2>Tyto soubory se nepodařilo přečíst</h2>
    <ul class="pap-rows"><?php foreach ($bad as $b): ?><li><div><strong><?= e($b['original_name']) ?></strong><small class="is-neg"><?= e($b['note']) ?></small></div>
      <?php if (!is_audit()): ?><form method="post" action="<?= url('/admin/papiry/soubor/' . $b['id']) ?>"><?= csrf_field() ?><?php if ($can): ?><button class="link-btn" name="do" value="again" type="submit">Zkusit znovu</button><?php endif ?> <button class="link-danger" name="do" value="remove" type="submit">Smazat soubor</button></form><?php endif ?></li><?php endforeach ?></ul>
  </section>
  <?php endif ?>

  <?php if ($docs): ?>
  <section class="pap-docs" aria-labelledby="pap-n-h">
    <h2 id="pap-n-h">K potvrzení: <?= $n(count($docs), 'papír', 'papíry', 'papírů') ?></h2>
    <?php if ($ready > 1 && !is_audit()): ?>
    <form method="post" action="<?= url('/admin/papiry/vse') ?>" class="callout pap-all" data-confirm="Uložit <?= $n($ready, 'papír', 'papíry', 'papírů') ?> podle návrhu? Každý pak můžete upravit."><?= csrf_field() ?>
      <p><?= $ready === count($docs) ? 'U žádného papíru nic nechybí.' : 'U ' . $ready . ' z ' . count($docs) . ' papírů nic nechybí.' ?></p><button class="btn" type="submit">Uložit <?= $ready === count($docs) ? 'všechny' : 'tyto najednou' ?> (<?= $ready ?>)</button></form>
    <?php endif ?>
    <?php foreach ($docs as $i => $d): $x = $d['data']; $isOpen = $open === (int) $d['id']; $f = $d['form'];
      if ($isOpen && $in !== null) {   // odeslaný formulář s chybou: zůstane, co výbor vyplnil
          $f = array_merge($f, array_filter(array_intersect_key($in, $f), 'is_scalar'), ['auto_renew' => !empty($in['auto_renew']), 'add_supplier' => (string) ($in['add_supplier'] ?? '')]);
          foreach ($f['terms'] as $ti => $t) {
              $p = is_array($in['terms'][$ti] ?? null) ? $in['terms'][$ti] : [];
              $f['terms'][$ti] = ['title' => is_string($p['title'] ?? null) ? $p['title'] : $t['title'], 'date' => is_string($p['date'] ?? null) ? $p['date'] : $t['date'], 'on' => !empty($p['on'])];
          }
      }
      $facts = pap_facts($x, $d['form']); $hard = (bool) array_filter($d['notes'], fn($t) => $t[1]); ?>
    <form method="post" action="<?= url('/admin/papiry/' . $d['id']) ?>" class="card form pap-doc<?= $hard ? ' is-check' : '' ?>" id="papir-<?= (int) $d['id'] ?>"><?= csrf_field() ?>
      <div class="pap-head"><h3><?= e($name($d)) ?></h3> <span class="tag"><?= e(PAP_KINDS[$x['kind']]) ?></span></div>
      <?php if ($facts !== ''): ?><p class="pap-facts"><?= e($facts) ?></p><?php endif ?>
      <?php if ($x['summary'] !== ''): ?><p class="muted"><?= e($x['summary']) ?></p><?php endif ?>
      <?php foreach ($d['notes'] as [$t, $isHard]): ?><p class="<?= $isHard ? 'pap-warn' : 'hint' ?>"><?= e($t) ?></p><?php endforeach ?>
      <label>Uložit do <select name="target"><?php foreach (PAP_TARGETS as $k => $label): if (($k === 'smlouva' && !(isset($x['smlouva']) && plan_has('smlouvy'))) || ($k === 'revize' && !isset($x['revize']))) { continue; } ?><option value="<?= $k ?>"<?= $f['target'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>

      <?php foreach ($f['terms'] as $ti => $t): ?>
      <fieldset class="pap-term"><label class="check"><input type="checkbox" name="terms[<?= $ti ?>][on]" value="1"<?= $t['on'] ? ' checked' : '' ?>> <span>Hlídat termín</span></label>
        <input type="text" name="terms[<?= $ti ?>][title]" value="<?= e($t['title']) ?>" maxlength="250" aria-label="Co je potřeba udělat"><input type="date" name="terms[<?= $ti ?>][date]" value="<?= e($t['date']) ?>" aria-label="Do kdy"></fieldset>
      <?php endforeach ?>

      <details class="pap-edit"<?= $isOpen || $hard ? ' open' : '' ?>><summary>Upravit údaje</summary>
        <?php if (isset($x['smlouva']) && plan_has('smlouvy')): ?>
        <div class="pap-part" data-for="smlouva">
          <input type="hidden" name="kind" value="<?= e($f['kind']) ?>"><input type="hidden" name="renew_months" value="<?= (int) $f['renew_months'] ?>"><input type="hidden" name="lifts" value="<?= (int) $f['lifts'] ?>">
          <div class="form-row"><label>Předmět <input type="text" name="subject" value="<?= e($f['subject']) ?>" maxlength="255"></label>
            <label><?= $f['kind'] === 'insurance' ? 'Pojišťovna' : 'S kým' ?> <input type="text" name="party" value="<?= e($f['party']) ?>" maxlength="191"></label>
            <label>Číslo <input type="text" name="number" value="<?= e($f['number']) ?>" maxlength="80"></label></div>
          <div class="form-row"><label>Začátek <input type="date" name="start_date" value="<?= e($f['start_date']) ?>"></label><label>Konec nebo konec období <input type="date" name="end_date" value="<?= e($f['end_date']) ?>"></label></div>
          <label class="check"><input type="checkbox" name="auto_renew" value="1"<?= $f['auto_renew'] ? ' checked' : '' ?>> <span>Sama se prodlužuje, pokud ji nevypovíme</span></label>
          <div class="form-row"><label>Výpovědní lhůta <input type="number" name="notice_value" value="<?= (int) $f['notice_value'] ?>" min="0" max="999"></label>
            <label>&nbsp;<select name="notice_unit" aria-label="Jednotka výpovědní lhůty"><?php foreach (MODF_NOTICE_UNITS as $k => $label): ?><option value="<?= $k ?>"<?= $f['notice_unit'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label></div>
          <div class="form-row"><label>Cena (Kč) <input type="text" name="price" inputmode="decimal" value="<?= e((float) str_replace(',', '.', (string) $f['price']) ? str_replace('.', ',', (string) $f['price']) : '') ?>"></label>
            <label>&nbsp;<select name="price_period" aria-label="Období ceny"><?php foreach (MODF_PRICE_PERIODS as $k => $label): ?><option value="<?= $k ?>"<?= $f['price_period'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
            <label>&nbsp;<select name="price_vat" aria-label="DPH u ceny"><?php foreach (MODF_PRICE_VAT as $k => $label): ?><option value="<?= $k ?>"<?= $f['price_vat'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label></div>
          <?php if ($d['form']['add_supplier'] === '1'): ?><label class="check"><input type="checkbox" name="add_supplier" value="1"<?= $f['add_supplier'] === '1' ? ' checked' : '' ?>> <span>Zapsat firmu i mezi dodavatele</span></label><?php endif ?>
        </div>
        <?php elseif (isset($x['revize'])): ?>
        <div class="pap-part" data-for="revize">
          <?php if ($maintenance): ?><label>Revize v evidenci <select name="maintenance_id"><option value="0">nová</option><?php foreach ($maintenance as $mid => $mt): ?><option value="<?= (int) $mid ?>"<?= (int) $f['maintenance_id'] === (int) $mid ? ' selected' : '' ?>><?= e($mt) ?></option><?php endforeach ?></select></label><?php endif ?>
          <div class="form-row"><label>Co se kontrolovalo <input type="text" name="subject" value="<?= e($f['subject']) ?>" maxlength="250"></label><label>Kdo ji provedl <input type="text" name="party" value="<?= e($f['party']) ?>" maxlength="191"></label></div>
          <div class="form-row"><label>Provedeno <input type="date" name="done_date" value="<?= e($f['done_date']) ?>" max="<?= date('Y-m-d') ?>"></label><label>Příští termín <input type="date" name="next_date" value="<?= e($f['next_date']) ?>"></label>
            <label>Opakovat po měsících <input type="number" name="interval_months" value="<?= (int) $f['interval_months'] ?: '' ?>" min="0" max="600"></label></div>
          <label>Neodstraněné závady <small class="muted">(každá na nový řádek; co už je opravené, smažte)</small> <textarea name="findings" rows="3"><?= e($f['findings']) ?></textarea></label>
          <p class="hint">Zprávu najdou přihlášení obyvatelé i v Dokumentech.</p>
          <input type="hidden" name="severity" value="<?= e($f['severity']) ?>">
        </div>
        <?php endif ?>
        <div class="pap-part" data-for="dokument">
          <input type="hidden" name="core" value="<?= e($f['core']) ?>">
          <label>Název <input type="text" name="title" value="<?= e($f['title']) ?>" maxlength="200"></label>
          <div class="form-row"><label>Kategorie <select name="category"><?php foreach (CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= $f['category'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
            <label>Datum <input type="date" name="doc_date" value="<?= e($f['doc_date']) ?>"></label>
            <label>Kdo ho uvidí <select name="visibility"><?php foreach (VISIBILITY as $k => $label): ?><option value="<?= $k ?>"<?= $f['visibility'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label></div>
        </div>
        <?php if (!is_audit()): ?><p class="pap-tools"><?php if ($i > 0 && $can && !$demo && $d['files'] !== ''): ?><button class="link-btn" name="do" value="join" type="submit" formnovalidate>Je to další stránka předchozího papíru</button> <?php endif ?><?php if ($can && !$demo && $d['files'] !== ''): ?><button class="link-btn" name="do" value="again" type="submit" formnovalidate>Přečíst znovu</button><?php endif ?></p><?php endif ?>
      </details>
      <div class="actions"><?php if (!is_audit()): ?><button class="btn" name="do" value="apply" type="submit">Uložit údaje</button><button class="btn btn-ghost" name="do" value="remove" type="submit" formnovalidate data-confirm="Smazat papír i jeho soubor?">Smazat papír</button><?php endif ?><?= $paper($d) ?></div>
    </form>
    <?php endforeach ?>
  </section>
  <?php endif ?>

  <?php if ($done || $kept): ?>
  <section class="card"><h2>Uložené papíry</h2>
    <?php if ($made): ?><p>Z papírů vzniklo: <?= e(implode(', ', array_map(fn($k, $c) => mb_strtolower($k) . ' ' . $c . '×', array_keys($made), $made))) ?>.</p><?php endif ?>
    <?php foreach (['Jen u výboru' => $kept, 'Uložené na web' => $done] as $label => $rows): if (!$rows) { continue; } ?>
    <details<?= $label === 'Jen u výboru' && !$docs ? ' open' : '' ?>><summary><?= $label ?> (<?= count($rows) ?>)</summary>
      <ul class="pap-rows"><?php foreach ($rows as $d): ?><li><div><strong><?= e($name($d)) ?></strong>
        <small><?= e(implode(' · ', array_filter([PAP_KINDS[$d['data']['kind']] ?? '', ($d['data']['doc_date'] ?? '') !== '' ? cz_date($d['data']['doc_date']) : '']))) ?><?php foreach ($d['result'] as [$k, $t, $href]): ?> · <a href="<?= url($href) ?>"><?= e($k . ': ' . $t) ?></a><?php endforeach ?></small></div>
        <?php if ($d['state'] === 'vybor'): ?><form method="post" action="<?= url('/admin/papiry/' . $d['id']) ?>" data-confirm="Smazat papír „<?= e($name($d)) ?>“?"><?= csrf_field() ?><?= $paper($d) ?><?php if (!is_audit()): ?> <button class="link-danger" name="do" value="remove" type="submit">Smazat papír</button><?php endif ?></form><?php endif ?></li><?php endforeach ?></ul>
    </details>
    <?php endforeach ?>
  </section>
  <?php endif ?>
</div>
