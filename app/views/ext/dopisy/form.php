<?php
/** Dopis vlastníkům: 1. výběr adresátů, adresy a typ, 2. souhrn s cenou a potvrzení. @var array $src @var bool $all @var string $path @var array $errors @var ?array $draft @var string $nonce @var array $in @var bool $managed @var int $balance @var bool $log @var array $uploads @var array $settlements */
$confirm = $nonce !== '';
$type = is_string($in['type'] ?? null) && isset(DOPIS_TYPES[$in['type']]) ? $in['type'] : $src['type'];
$body = is_string($in['body'] ?? null) ? $in['body'] : (string) $src['body'];
$subject = is_string($in['subject'] ?? null) ? $in['subject'] : (string) $src['subject'];
$own = $src['kind'] === 'vlastni';
$tplQ = $own && is_string($_GET['predloha'] ?? null) && isset(DOPIS_TEMPLATES[$_GET['predloha']]) ? 'predloha=' . $_GET['predloha'] : '';
$ofLetters = fn(int $n) => cz_plural($n, 'dopis', 'dopisy', 'dopisů');
?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url($src['back']) ?>">← Zpět</a></p>
  <header class="page-head"><h1>Poslat dopisem</h1>
    <p class="lead"><?= $own ? 'Vlastní dopis' : e($src['subject']) ?>. Dopisy vytiskne, vloží do obálek a doručí Česká pošta.</p>
    <p><?= help_link('dopisy-postou') ?></p></header>
  <?php $betaKey = 'dopisy'; require __DIR__ . '/../../admin/_beta.php'; ?>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if ($log): ?><p class="callout">Zkušební režim: dopisy se jen zaznamenají, poště nic neodejde.</p><?php endif ?>

  <?php if ($src['closed'] !== ''): ?><p class="callout"><?= e($src['closed']) ?></p>
  <?php elseif ($confirm): $short = $managed && $balance < $draft['total_h']; ?>
  <section class="card dopis-souhrn" id="souhrn">
    <h2>Zkontrolujte adresy a cenu</h2>
    <table class="table"><thead><tr><th>Jednotka</th><th>Adresa na obálce</th><th>Listů</th><th class="num">Cena</th></tr></thead><tbody>
      <?php foreach ($draft['letters'] as $l): ?><tr>
        <td data-label="Jednotka"><strong><?= e($l['unit']) ?></strong></td>
        <td data-label="Adresa"><?= e($l['name']) ?><br><?= e($l['street']) ?><br><?= e(substr($l['zip'], 0, 3) . ' ' . substr($l['zip'], 3) . ' ' . $l['city']) ?><br><small class="muted"><?= e($l['from']) ?><?= $l['keep'] ? ', uložíme ji jako korespondenční' : '' ?></small><?= $l['type'] !== $draft['type'] ? '<br><strong>' . e(DOPIS_TYPES[$l['type']][0]) . '</strong>' : '' ?></td>
        <td data-label="Listů"><?= (int) $l['sheets'] ?><?= $l['no_settlement'] ? '<br><small class="is-neg">bez vyúčtování</small>' : '' ?></td>
        <td data-label="Cena" class="num"><?= e(credit_money($l['price_h'])) ?></td></tr><?php endforeach ?>
    </tbody></table>
    <h3>V každé obálce bude</h3>
    <ul>
      <?php if ($draft['body'] !== null): ?><li>dopis „<?= e($draft['subject']) ?>“</li><?php endif ?>
      <?php foreach ($draft['attach'] as $a): ?><li><a href="<?= url('/admin/dopisy/priloha/' . $a['file']) ?>" target="_blank" rel="noopener"><?= e($a['name']) ?></a> (<?= cz_plural((int) $a['sheets'], 'list', 'listy', 'listů') ?>)</li><?php endforeach ?>
      <?php if ($draft['proxy']): ?><li><a href="<?= url('/admin/dopisy/plna-moc/' . (int) $draft['ref']) ?>" target="_blank" rel="noopener">plná moc k vyplnění</a></li><?php endif ?>
      <?php if ($draft['question']): $nq = count(array_filter($draft['letters'], fn($l) => $l['question'])); ?><li><a href="<?= url('/admin/dopisy/dotaz-na-adresu') ?>" target="_blank" rel="noopener">dotaz na korespondenční adresu</a> (jen <?= $ofLetters($nq) ?>)</li><?php endif ?>
      <?php if ($draft['settlement'] || $draft['kind'] === 'vyuctovani'): ?><li>vyúčtování dané jednotky<?= $draft['settlement'] ? ' „' . e($draft['settlement']['title']) . '“' : '' ?></li><?php endif ?>
    </ul>
    <p>Druh: <strong><?= e(dopis_types_text($draft['letters'])) ?></strong>. Celkem <?= $ofLetters(count($draft['letters'])) ?> za <strong><?= e(credit_money($draft['total_h'])) ?></strong><?= bez_dph() ?><?= $managed ? ' z kreditu služeb (zůstatek ' . e(credit_money($balance)) . ')' : '' ?>.</p>
    <?php if ($src['event']): $need = assembly_notice_days(); $days = (int) round((strtotime((string) $src['event']['event_date']) - strtotime(date('Y-m-d'))) / 86400); if ($days < $need): ?>
      <p class="st-problem">Do shromáždění zbývá <?= cz_plural($days, 'den', 'dny', 'dní') ?>, lhůta podle stanov je <?= $need ?> dní. Pozvánka by odešla pozdě.</p><?php endif; endif ?>
    <?php if ($short): ?><p class="st-problem"><?= credit_short_html($draft['total_h']) ?></p><?php endif ?>
    <div class="actions">
      <?php if (!$short): ?><form method="post" action="<?= url($path) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="send"><input type="hidden" name="nonce" value="<?= e($nonce) ?>">
        <button class="btn btn-big" type="submit">Odeslat <?= $ofLetters(count($draft['letters'])) ?></button></form><?php endif ?>
      <form method="post" action="<?= url($path . ($all ? '?komu=vsem' : '')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="edit"><input type="hidden" name="konec" value="1"><input type="hidden" name="type" value="<?= e($type) ?>">
        <?php if ($own): ?><input type="hidden" name="subject" value="<?= e($subject) ?>"><?php endif ?>
        <?php foreach ($draft['attach'] as $a): ?><input type="hidden" name="att[]" value="<?= e($a['file']) ?>"><?php endforeach ?>
        <?php if ($draft['proxy']): ?><input type="hidden" name="proxy" value="1"><?php endif ?>
        <?php if (!empty($in['question'])): ?><input type="hidden" name="question" value="1"><?php endif ?>
        <?php if ($draft['settlement']): ?><input type="hidden" name="settlement" value="<?= (int) $draft['settlement']['id'] ?>"><?php endif ?>
        <?php if ($src['body'] !== null): ?><input type="hidden" name="body" value="<?= e($body) ?>"><?php endif ?>
        <?php foreach ((array) ($in['r'] ?? []) as $k => $r): if (!isset($src['rows'][$k]) || !is_array($r)) { continue; } foreach (['on', 'name', 'type', 'adr', 'keep', 'street', 'city'] as $f): if (is_string($r[$f] ?? null)): ?><input type="hidden" name="r[<?= e((string) $k) ?>][<?= $f ?>]" value="<?= e($r[$f]) ?>"><?php endif; endforeach; endforeach ?>
        <button class="btn btn-ghost" type="submit">Upravit</button></form>
      <?php if ($draft['body'] !== null): ?><form method="post" action="<?= url('/admin/dopisy/nahled') ?>" target="_blank" ><?= csrf_field() ?><input type="hidden" name="subject" value="<?= e($draft['subject']) ?>"><input type="hidden" name="body" value="<?= e($draft['body']) ?>"><button class="btn btn-ghost" type="submit">Zobrazit dopis (PDF)</button></form><?php endif ?></div>
    <p class="hint">Dopisy podané v pracovní den do 13 hodin předá tiskárna poště ještě týž den. Odeslaný dopis už vzít zpět nejde.</p>
  </section>
  <?php else: ?>
  <?php if (adr_error(dopis_sender()) !== ''): ?><p class="callout">Na obálce bude jako odesílatel společenství. Doplňte jeho adresu ve tvaru „Zahradní 12, 602 00 Brno“ v <a href="<?= url('/admin/nastaveni') ?>">Nastavení</a>, bez ní dopis poslat nejde.</p><?php endif ?>
  <form method="post" action="<?= url($path . ($all ? '?komu=vsem' : '')) ?>" class="card form" enctype="multipart/form-data"><?= csrf_field() ?>
    <h2>Komu</h2>
    <p><?= $all ? 'Všechny jednotky. Zaškrtnuté jsou jen ty bez e-mailu vlastníka.' : 'Jednotky, kde žádný vlastník nemá na webu účet s e-mailem.' ?>
      <?php if ($src['missing'] < $src['units']): ?><a href="<?= url($path . '?' . implode('&', array_filter([$all ? '' : 'komu=vsem', $tplQ]))) ?>"><?= $all ? 'Zobrazit jen bez e-mailu' : 'Vybrat i z ostatních jednotek' ?></a><?php endif ?></p>
    <?php if (!$src['rows']): ?><p class="empty">Všechny jednotky mají vlastníka s e-mailem.</p><?php else: ?>
    <table class="table dopis-rows"><thead><tr><th>Jednotka</th><th>Jméno na obálce</th><th>Kam poslat</th></tr></thead><tbody>
      <?php foreach ($src['rows'] as $k => $r): $p = $in ? (array) ($in['r'][$k] ?? []) : null; $v = fn(string $f, string $d) => $p !== null && is_string($p[$f] ?? null) ? $p[$f] : $d;
        $on = $p !== null ? !empty($p['on']) : ($r['noemail'] && (!$r['sent'] || $r['sent']['delivery'] === 'returned') && $r['returned'] === '' && $r['problem'] === '' && adr_error($r) === ''); $un = unit_name($r['unit']); $n = 'r[' . $k . ']'; $adr = $v('adr', $r['adr']); $adr = isset($r['options'][$adr]) ? $adr : 'jina'; ?>
      <tr>
        <td data-label="Jednotka"><label class="check"><input type="checkbox" name="<?= e($n) ?>[on]" value="1"<?= $on ? ' checked' : '' ?><?= $r['problem'] !== '' ? ' disabled' : '' ?>> <span class="nowrap"><strong><?= e($un) ?></strong></span></label>
          <?php if ($r['sent']): ?><small class="muted">dopis už má: <?= e(dopis_delivery_text($r['sent']) ?: DOPIS_STATUS[$r['sent']['status']] . ($r['sent']['posted_on'] !== '' ? ' ' . cz_date($r['sent']['posted_on']) : '')) ?></small><?php elseif ($r['problem'] !== ''): ?><small class="is-neg"><?= e($r['problem']) ?></small><?php elseif (adr_error($r) !== '' && $p === null): ?><small class="is-neg"><?= e(adr_error($r)) ?></small><?php endif ?></td>
        <td data-label="Jméno"><input type="text" name="<?= e($n) ?>[name]" value="<?= e($v('name', $r['name'])) ?>" maxlength="120" aria-label="Jméno, <?= e($un) ?>">
          <select name="<?= e($n) ?>[type]" class="dopis-druh" aria-label="Druh dopisu, <?= e($un) ?>"><option value="">Druh dopisu jako ostatní</option><?php foreach (DOPIS_TYPES as $t => [$label]): ?><option value="<?= $t ?>"<?= $v('type', '') === $t ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></td>
        <td data-label="Kam poslat" class="dopis-adr">
          <?php foreach ($r['options'] as $ok => $o): ?><label class="check"><input type="radio" name="<?= e($n) ?>[adr]" value="<?= e((string) $ok) ?>"<?= $adr === (string) $ok ? ' checked' : '' ?>> <span><?= e(adr_text($o)) ?> <small><?= e($o['label']) ?><?php if ($o['returned'] !== ''): ?>, <span class="is-neg">dopis se odtud vrátil <?= cz_date($o['returned']) ?></span><?php endif ?></small></span></label><?php endforeach ?>
          <label class="check"><input type="radio" name="<?= e($n) ?>[adr]" value="jina"<?= $adr === 'jina' ? ' checked' : '' ?>> <span>Jiná adresa</span></label>
          <div class="dopis-jina"><input type="text" name="<?= e($n) ?>[street]" value="<?= e($v('street', '')) ?>" maxlength="120" placeholder="Ulice a číslo" aria-label="Ulice a číslo, <?= e($un) ?>">
            <input type="text" name="<?= e($n) ?>[city]" value="<?= e($v('city', '')) ?>" maxlength="120" placeholder="602 00 Brno" aria-label="PSČ a obec, <?= e($un) ?>">
            <label class="check"><input type="checkbox" name="<?= e($n) ?>[keep]" value="1"<?= $p === null || !empty($p['keep']) ? ' checked' : '' ?>> <span>Uložit jako korespondenční adresu</span></label></div></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <p class="hint">Předvybraná je korespondenční adresa, a když ji nemáme, ta z katastru. V katastru bývá trvalá adresa a vlastník na ní nemusí bydlet. Všechny najdete v <a href="<?= url('/admin/adresy') ?>">Korespondenčních adresách</a>. Poslat jde jen na adresu v České republice.</p>

    <h2>Druh dopisu</h2>
    <p>Platí pro všechny. Jinému vlastníkovi ho změníte v tabulce nahoře.</p>
    <?php foreach (DOPIS_TYPES as $t => [$label, $why]): ?><label class="check"><input type="radio" name="type" value="<?= $t ?>"<?= $t === $type ? ' checked' : '' ?>> <span><?= e($label) ?>, <?= e(credit_money(dopis_price_h($t))) ?> <small><?= e($why) ?></small></span></label><?php endforeach ?>
    <p class="hint">Cena je za jeden list<?= bez_dph() ?>, tiskne se oboustranně a barevně. Každý další list <?= e(credit_money(dopis_price_setting('dopis_price_list_h'))) ?>.<?= $managed ? ' Platí se z kreditu služeb, zůstatek ' . e(credit_money($balance)) . '.' : '' ?><?= ($nx = dopis_price_next_text()) !== '' ? ' ' . e($nx) : '' ?></p>
    <?php if ($src['kind'] === 'vyuctovani'): ?><p class="callout">U vyúčtování rozhoduje den, kdy ho vlastník dostal, ne den odeslání (§ 7 zákona č. 67/2013 Sb.). Obyčejný dopis doručení nedoloží, proto je předvybraný doporučený.</p><?php endif ?>

    <?php if ($src['body'] !== null): ?>
    <h2>Text dopisu</h2>
    <?php if ($own): ?><label>Předmět <input type="text" name="subject" value="<?= e($subject) ?>" maxlength="200" required></label><?php endif ?>
    <label>Text <textarea name="body" rows="<?= $own ? 10 : 16 ?>" maxlength="12000"><?= e($body) ?></textarea></label>
    <?php $aiTarget = 'textarea[name=body]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
    <p class="hint">Hlavičku společenství, nadpis, datum a podpis výboru web doplní sám. Když posíláte hotový dopis v PDF, text smažte.</p>
    <?php endif ?>

    <div id="obalka" class="form"><h2>Co ještě vložit do obálky</h2>
    <?php foreach ($uploads as $f => $a): ?><label class="check"><input type="checkbox" name="att[]" value="<?= e($f) ?>" checked> <span><a href="<?= url('/admin/dopisy/priloha/' . $f) ?>" target="_blank" rel="noopener"><?= e($a['name']) ?></a> <small><?= cz_plural((int) $a['sheets'], 'list', 'listy', 'listů') ?></small></span></label><?php endforeach ?>
    <?php if ($src['event']): ?><label class="check"><input type="checkbox" name="proxy" value="1"<?= !$in || !empty($in['proxy']) ? ' checked' : '' ?>> <span>Plná moc k vyplnění <small><a href="<?= url('/admin/dopisy/plna-moc/' . (int) $src['ref']) ?>" target="_blank" rel="noopener">Zobrazit</a></small></span></label><?php endif ?>
    <?php if ($nAsk = count(array_filter($src['rows'], fn($r) => $r['ask']))): ?><label class="check"><input type="checkbox" name="question" value="1"<?= !empty($in['question']) ? ' checked' : '' ?>> <span>Dotaz na korespondenční adresu <small>Dostanou ho jen ti, u kterých ji nemáme (<?= $nAsk ?>). Vyplněný list Vám vrátí. O list víc, <?= e(credit_money(dopis_price_setting('dopis_price_list_h'))) ?> za dopis. <a href="<?= url('/admin/dopisy/dotaz-na-adresu') ?>" target="_blank" rel="noopener">Zobrazit</a></small></span></label><?php endif ?>
    <?php if ($settlements): ?><label>Vyúčtování jednotky <select name="settlement"><option value="0">nepřikládat</option><?php foreach ($settlements as $s): ?><option value="<?= (int) $s['id'] ?>"<?= (int) ($in['settlement'] ?? 0) === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['title']) ?></option><?php endforeach ?></select></label>
    <p class="hint">Každý dostane jen vyúčtování své jednotky. Zvolte raději doporučený dopis, obyčejný jeho doručení nedoloží.</p><?php endif ?>
    <label>Vlastní PDF <input type="file" name="pdf[]" accept="application/pdf,.pdf" multiple></label>
    <p class="hint">Třeba pozvánka, plná moc nebo informace od družstva či správce. Dostanou ho všichni vybraní, proto do něj nedávejte údaje jen jednoho vlastníka. Celý dopis může mít nejvýš <?= DOPIS_MAX_SHEETS ?> listů.</p></div>
    <input type="hidden" name="konec" value="1">
    <div class="actions"><button class="btn" type="submit">Pokračovat na souhrn a cenu</button></div>
    <?php endif ?>
  </form>
  <?php endif ?>
</div>
