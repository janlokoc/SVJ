<?php
/* Údaje z dokumentu (AI blok F): $doc, $res (aidoc_result nebo null), $kind, $errors, $in (odeslaný formulář nebo null), $maintenance. */
$s = $res['data'] ?? [];
$inDo = (string) ($in['do'] ?? '');
$v = fn(string $k, $default = '') => $in !== null && $inDo !== 'apply' && array_key_exists($k, $in) ? (string) $in[$k] : (string) $default;
$va = fn(string $k, $default = '') => $inDo === 'apply' && array_key_exists($k, $in) ? (string) $in[$k] : (string) $default;
$created = (array) ($s['created'] ?? []);
$action = url('/admin/dokumenty/' . (int) $doc['id'] . '/z-dokumentu');
?>
<div class="wrap page narrow aidoc">
  <p class="crumbs"><a href="<?= url('/admin/dokumenty/' . (int) $doc['id']) ?>">← <?= e($doc['title']) ?></a></p>
  <h1>Údaje z dokumentu</h1>
  <p class="lead">Soubor <a href="<?= url('/soubor/' . (int) $doc['id']) ?>" target="_blank" rel="noopener"><?= e($doc['original_name']) ?></a>. Návrh vždy jen předvyplní formulář – nic se neuloží, dokud ho nepotvrdíte.</p>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <?php $scanOnly = (int) $doc['id']; require __DIR__ . '/_skeny.php'; ?>
  <?php if (!aidoc_eligible($doc)): ?>
    <p class="note">Dokument jedné jednotky ani odkaz na starý web se ke zpracování AI neposílá. Údaje vyplňte ručně.</p>
  <?php elseif (!$res || $res['status'] === 'error'): ?>
    <div class="card aidoc-start">
      <?php if ($res): ?><p class="flash flash-error">Minulé čtení se nepovedlo: <?= e($res['error']) ?></p><?php endif ?>
      <p>AI přečte text dokumentu a navrhne název, kategorii, datum a krátké shrnutí. U revizní zprávy, smlouvy nebo faktury navrhne i termíny, nálezy a částky.</p>
      <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="do" value="analyze">
        <button class="btn" type="submit">Vyplnit z dokumentu</button></form>
      <p class="hint">Data, částky a IČO se hledají bez AI; službě AI se pošle nejvýše 6 000 znaků textu. Spotřebuje 1 použití z měsíčního limitu AI. Výsledek se uloží – stejný soubor se podruhé nečte.</p>
    </div>
  <?php elseif ($res['status'] === 'notext'): ?>
    <p class="note">Dokument neobsahuje text, který by šel přečíst – nejspíš je to sken nebo fotografie. Údaje prosím vyplňte ručně v <a href="<?= url('/admin/dokumenty/' . (int) $doc['id']) ?>">úpravě dokumentu</a>.</p>
  <?php else: ?>
    <?php if (!empty($s['demo'])): ?><p class="note">Ukázka: na ukázkovém webu se AI nevolá – návrh vznikl jen z názvu souboru a z údajů nalezených v textu.</p><?php endif ?>
    <?php if ($res['decision'] === 'applied'): ?><p class="note">Návrh už jste použili. Můžete ho použít znovu nebo údaje upravit.</p><?php elseif ($res['decision'] === 'dismissed'): ?><p class="note">Návrh jste zahodili.</p><?php endif ?>
    <?php if (($s['summary'] ?? '') !== ''): ?>
      <section class="card aidoc-summary"><h2 class="h-small">Shrnutí<?= !empty($s['ai']) ? ' <span class="tag">AI</span>' : '' ?></h2><div class="prose"><?= format_text((string) $s['summary']) ?></div></section>
    <?php endif ?>

    <form method="post" action="<?= $action ?>" class="card form">
      <?= csrf_field() ?><input type="hidden" name="do" value="apply">
      <h2 class="h-small">Údaje dokumentu</h2>
      <label>Název <input type="text" name="title" value="<?= e($va('title', ($s['title'] ?? '') ?: $doc['title'])) ?>" maxlength="200" required></label>
      <div class="form-row">
        <label>Kategorie <select name="category"><?php $cat = $va('category', ($s['category'] ?? '') ?: $doc['category']); foreach (CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= $cat === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
        <label>Datum dokumentu <input type="date" name="doc_date" value="<?= e($va('doc_date', ($s['doc_date'] ?? '') ?: (string) $doc['doc_date'])) ?>"></label>
      </div>
      <p class="hint">Nyní: <?= e($doc['title']) ?> · <?= e(CATEGORIES[$doc['category']] ?? $doc['category']) ?> · <?= $doc['doc_date'] ? cz_date($doc['doc_date']) : 'bez data' ?></p>
      <div class="actions"><button class="btn" type="submit">Použít a uložit</button>
        <button class="btn btn-ghost" type="submit" name="do" value="dismiss" formnovalidate>Zahodit návrh</button></div>
    </form>

    <?php if (($s['core'] ?? '') !== '' && isset(CORE_DOCS[$s['core']])): $coreCur = core_doc($s['core']); $coreMine = $coreCur && (int) $coreCur['id'] === (int) $doc['id']; ?>
      <form method="post" action="<?= $action ?>" class="card form aidoc-core"><?= csrf_field() ?><input type="hidden" name="do" value="core">
        <h2 class="h-small">Základní dokument</h2>
        <?php if ($coreMine): ?>
          <p>Dokument je zařazený jako Základní dokument „<?= e(CORE_DOCS[$s['core']][0]) ?>“.</p>
        <?php else: ?>
          <p>Podle názvu a textu jde o: <strong><?= e(CORE_DOCS[$s['core']][0]) ?></strong> (kategorie <?= e(CATEGORIES[CORE_DOCS[$s['core']][1]] ?? '') ?>).</p>
          <?php if ($coreCur): ?>
            <p class="note">Na místě už je <a href="<?= url('/admin/dokumenty/' . (int) $coreCur['id']) ?>"><?= e($coreCur['title']) ?></a> – nahradit?</p>
            <label class="check"><input type="checkbox" name="replace" value="1" required> Ano, nahradit dosavadní dokument (zůstane v Dokumentech, jen přestane být základním)</label>
          <?php endif ?>
          <div class="actions"><button class="btn" type="submit">Zařadit jako Základní dokument: <?= e(CORE_DOCS[$s['core']][0]) ?></button></div>
        <?php endif ?>
      </form>
    <?php endif ?>

    <?php $kinds = array_filter(['revize' => plan_has('revize'), 'smlouva' => plan_has('smlouvy'), 'faktura' => plan_has('vydaje')]); ?>
    <?php if ($kinds): ?>
    <section class="aidoc-kind">
      <h2>Co s dokumentem dál</h2>
      <p><?= isset(AIDOC_KINDS[$s['kind'] ?? '']) ? 'Podle textu jde nejspíš o: <strong>' . e(mb_strtolower(AIDOC_KINDS[$s['kind']])) . '</strong>.' : 'Druh dokumentu se poznat nepodařilo.' ?>
        Zpracovat jako: <?= implode(' · ', array_map(fn($k) => '<a href="' . url('/admin/dokumenty/' . (int) $doc['id'] . '/z-dokumentu?druh=' . $k) . '#druh"' . ($kind === $k ? ' aria-current="true"' : '') . '>' . e(AIDOC_KINDS[$k]) . '</a>', array_keys($kinds))) ?></p>

      <?php if ($kind === 'revize' && isset($kinds['revize'])): $r = $s['revize'] ?? []; ?>
        <form method="post" action="<?= $action ?>" class="card form" id="druh"><?= csrf_field() ?><input type="hidden" name="do" value="revize">
          <h3>Zapsat revizi</h3>
          <?php if (isset($created['revize'])): ?><p class="note">Z tohoto dokumentu už je zapsaná <a href="<?= url('/admin/revize/' . (int) $created['revize'] . '/nalezy') ?>">revize</a>.</p><?php endif ?>
          <label>Revize v evidenci <select name="maintenance_id"><option value="0">— nová revize —</option><?php $mSel = (int) $v('maintenance_id', '0'); foreach ($maintenance as $mid => $mt): ?><option value="<?= (int) $mid ?>"<?= $mSel === (int) $mid ? ' selected' : '' ?>><?= e($mt) ?></option><?php endforeach ?></select></label>
          <div class="form-row">
            <label>Co se kontroluje (u nové) <input type="text" name="title" value="<?= e($v('title', $r['subject'] ?? '')) ?>" maxlength="250"></label>
            <label>Kdo provádí <input type="text" name="contractor" value="<?= e($v('contractor', $r['contractor'] ?? '')) ?>" maxlength="250"></label>
          </div>
          <div class="form-row">
            <label>Provedeno <input type="date" name="done_date" value="<?= e($v('done_date', $r['done_date'] ?? '')) ?>" max="<?= date('Y-m-d') ?>"></label>
            <label>Příští termín <input type="date" name="next_date" value="<?= e($v('next_date', $r['next_date'] ?? '')) ?>"></label>
          </div>
          <label>Nálezy – každý na samostatný řádek <textarea name="findings" rows="5"><?= e($v('findings', implode("\n", (array) ($r['findings'] ?? [])))) ?></textarea></label>
          <label>Závažnost nálezů <select name="severity"><?php $sev = $v('severity', 'zavazna'); foreach (REVF_SEVERITY as $k => $label): ?><option value="<?= $k ?>"<?= $sev === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
          <p class="hint">Dokument se k revizi připojí jako protokol; nálezy se zapíšou jako otevřené. Termín odstranění doplníte u nálezu.</p>
          <div class="actions"><button class="btn" type="submit">Zapsat revizi</button></div>
        </form>
      <?php elseif ($kind === 'smlouva' && isset($kinds['smlouva'])): $c = $s['smlouva'] ?? []; ?>
        <form method="post" action="<?= $action ?>" class="card form" id="druh"><?= csrf_field() ?><input type="hidden" name="do" value="smlouva">
          <h3>Založit smlouvu</h3>
          <?php if (isset($created['smlouva'])): ?><p class="note">Z tohoto dokumentu už je založená <a href="<?= url('/admin/smlouvy/' . (int) $created['smlouva']) ?>">smlouva</a>.</p><?php endif ?>
          <div class="form-row">
            <label>Druhá smluvní strana <input type="text" name="party" value="<?= e($v('party', $c['party'] ?? '')) ?>" maxlength="191" required></label>
            <label>Číslo smlouvy <input type="text" name="number" value="<?= e($v('number', $c['number'] ?? '')) ?>" maxlength="80"></label>
          </div>
          <label>Předmět <input type="text" name="subject" value="<?= e($v('subject', $c['subject'] ?? '')) ?>" maxlength="255" required></label>
          <div class="form-row">
            <label>Začátek <input type="date" name="start_date" value="<?= e($v('start_date', $c['start_date'] ?? '')) ?>"></label>
            <label>Konec <input type="date" name="end_date" value="<?= e($v('end_date', $c['end_date'] ?? '')) ?>"></label>
          </div>
          <div class="form-row">
            <label>Výpovědní lhůta <input type="number" name="notice_value" min="0" max="999" value="<?= e($v('notice_value', (string) ($c['notice_value'] ?? 0))) ?>"></label>
            <label>Jednotka <select name="notice_unit"><?php $nu = $v('notice_unit', $c['notice_unit'] ?? 'm'); foreach (MODF_NOTICE_UNITS as $k => $label): ?><option value="<?= $k ?>"<?= $nu === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
          </div>
          <label class="check"><input type="checkbox" name="auto_renew" value="1"<?= ($in !== null ? !empty($in['auto_renew']) : !empty($c['auto_renew'])) ? ' checked' : '' ?>> Automaticky se prodlužuje</label>
          <input type="hidden" name="note" value="<?= e($s['summary'] ?? '') ?>">
          <p class="hint">Soubor dokumentu se ke smlouvě připojí jako kopie. Cenu a připomínku doplníte v úpravě smlouvy.</p>
          <div class="actions"><button class="btn" type="submit">Založit smlouvu</button></div>
        </form>
      <?php elseif ($kind === 'faktura' && isset($kinds['faktura'])): $f = $s['faktura'] ?? []; ?>
        <form method="post" action="<?= $action ?>" class="card form" id="druh"><?= csrf_field() ?><input type="hidden" name="do" value="faktura">
          <h3>Zapsat fakturu</h3>
          <?php if (isset($created['faktura'])): ?><p class="note">Z tohoto dokumentu už je zapsaná <a href="<?= url('/admin/vydaje/' . (int) $created['faktura']) ?>">faktura</a>.</p><?php endif ?>
          <div class="form-row">
            <label>Dodavatel <input type="text" name="supplier_name" value="<?= e($v('supplier_name', ($f['supplier'] ?? '') ?: (($s['ico'] ?? '') !== '' ? 'IČO ' . $s['ico'] : ''))) ?>" maxlength="191" required></label>
            <label>Číslo faktury <input type="text" name="number" value="<?= e($v('number', $f['number'] ?? '')) ?>" maxlength="80"></label>
          </div>
          <div class="form-row">
            <label>Vystaveno <input type="date" name="issued_on" value="<?= e($v('issued_on', ($f['issued_on'] ?? '') ?: ($s['doc_date'] ?? ''))) ?>" required></label>
            <label>Splatnost <input type="date" name="due_on" value="<?= e($v('due_on', $f['due_on'] ?? '')) ?>"></label>
          </div>
          <div class="form-row">
            <label>Částka v Kč <input type="text" name="amount" inputmode="decimal" value="<?= e($v('amount', isset($f['amount']) ? number_format((float) $f['amount'], 2, ',', '') : '')) ?>" required></label>
            <label>Kategorie nákladu <select name="category"><?php $vc = $v('category', 'jine'); foreach (VYD_CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= $vc === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
          </div>
          <input type="hidden" name="description" value="<?= e($s['summary'] ?? '') ?>">
          <p class="hint">Soubor dokumentu se k faktuře připojí jako kopie. Faktura se zapíše jako nezaplacená.</p>
          <div class="actions"><button class="btn" type="submit">Zapsat fakturu</button></div>
        </form>
      <?php endif ?>
    </section>
    <?php endif ?>
  <?php endif ?>
</div>
