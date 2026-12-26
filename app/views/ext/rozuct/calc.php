<?php /* Výpočet vyúčtování: služby a náklady, podklady jednotek, kontrola a výsledek. $s, $c, $units, $r, $prev, $invoices, $errors. */
$ro = $s['published_at'] !== '';
$base = '/admin/vyuctovani/' . $s['id'] . '/vypocet';
$act = fn(string $a) => csrf_field() . '<input type="hidden" name="action" value="' . $a . '">';
$fix = fn(string $k) => in_array($k, ['sluzby'], true) ? '#sluzby' : ($k === 'jednotky' ? url('/admin/jednotky') : ($k === 'zalohy' ? '#podklady' : url($base . '/sloupec/' . $k))); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/vyuctovani/' . $s['id']) ?>">← <?= e($s['title']) ?></a></p>
  <header class="page-head"><h1>Výpočet vyúčtování</h1>
    <p class="lead">Zadáte náklady domu, zálohy a odečty. Web náklady rozdělí mezi jednotky, zkontroluje je a každé vytvoří vyúčtování v PDF.</p>
    <?= function_exists('help_link') ? help_link('vypocet-vyuctovani') : '' ?></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <?php if (!$c): ?>
  <section class="card">
    <h2>Začít výpočet</h2>
    <p><?= $prev ? 'Služby, způsob dělení a plochy převezmeme z vyúčtování „' . e($prev['settlement']['title']) . '“. Doplníte jen nové náklady, zálohy a odečty.' : 'Připravíme běžné služby domu a plochy jednotek, které už na webu máte. Všechno pak můžete změnit.' ?></p>
    <?php if (!$units): ?><p class="empty">Nejdřív zapište <a href="<?= url('/admin/jednotky') ?>">jednotky domu</a>.</p>
    <?php elseif ($ro): ?><p class="empty">Vyúčtování už je zveřejněné, výpočet v něm nejde založit.</p>
    <?php else: ?><form method="post"><?= $act('start') ?><div class="actions"><button class="btn" type="submit">Začít výpočet</button></div></form><?php endif ?>
  </section>
  <?php else:
    $cols = rzu_columns($c);
    $sids = array_keys($c['services']);
    $months = rzu_months($s); ?>
  <?php if ($ro): ?><p class="callout">Vyúčtování je zveřejněné. Výpočet zůstává k nahlédnutí a nejde měnit.</p><?php endif ?>

  <?php $docs = rzd_docs((int) $s['id']); if (!$ro && (rzd_on() || $docs)): ?>
  <section class="card" id="doklady" aria-labelledby="rzu-d-h">
    <h2 id="rzu-d-h">Máte podklady? Nahrajte je</h2>
    <p>Faktury, rozúčtování tepla, odečty, přehled záloh nebo loňské vyúčtování. AI z nich opíše čísla, web je přiřadí ke službám a jednotkám a Vy je jen potvrdíte.</p>
    <?php if (rzd_on() && (ai_demo() || ai_has_budget())): ?>
    <form method="post" enctype="multipart/form-data" class="form" action="<?= url($base . '/doklady') ?>"><?= csrf_field() ?>
      <label>Dokumenty <small class="muted">(PDF, fotka, XLSX nebo CSV, každý do 8 MB)</small> <input type="file" name="doc[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.csv" required></label>
      <div class="actions"><button class="btn" type="submit">Nahrát a přečíst</button><?php if ($docs): ?> <a class="btn btn-ghost" href="<?= url($base . '/navrh') ?>">Zobrazit návrh z dokumentů (<?= count($docs) ?>)</a><?php endif ?></div>
      <p class="hint">Čtení trvá podle délky dokumentu desítky sekund. Dokument se pošle ke zpracování službě AI (Anthropic) a platí se z kreditu služeb podle počtu stran.</p>
    </form>
    <?php else: ?><?= ai_budget_note('AI přečte Vaše doklady a vyplní z nich náklady, odečty a zálohy.') ?><?php if ($docs): ?><p><a href="<?= url($base . '/navrh') ?>">Zobrazit návrh z dokumentů (<?= count($docs) ?>)</a></p><?php endif ?><?php endif ?>
  </section>
  <?php endif ?>

  <section class="card" id="sluzby" aria-labelledby="rzu-s-h">
    <h2 id="rzu-s-h">1. Služby a náklady domu</h2>
    <p class="hint">Způsob dělení musí odpovídat tomu, co schválilo shromáždění nebo co je ve stanovách. Když nic schváleno není, dělí se úklid, osvětlení, výtah a odpad podle počtu osob (§ 5 zákona č. 67/2013 Sb.).</p>
    <form method="post" class="form"><?= $act('services') ?>
      <div class="rzu-services">
      <?php foreach ($c['services'] + ($ro ? [] : ['nova' => ['name' => '', 'cost' => 0, 'method' => 'plocha', 'scope' => 'byty', 'base' => 50, 'with' => 0]]) as $sid => $x): $new = $sid === 'nova'; $n = 's[' . ($new ? 9999 : $sid) . ']'; ?>
        <fieldset class="rzu-service<?= $new ? ' is-new' : '' ?>">
          <legend><?= $new ? 'Další služba' : e($x['name']) ?></legend>
          <label>Název <input type="text" name="<?= $n ?>[name]" value="<?= e($x['name']) ?>" maxlength="80"<?= $ro ? ' readonly' : '' ?>></label>
          <label>Náklad za období (Kč) <input type="text" inputmode="decimal" name="<?= $n ?>[cost]" value="<?= $x['cost'] ? e(number_format((float) $x['cost'], 2, ',', ' ')) : '' ?>"<?= $ro ? ' readonly' : '' ?>></label>
          <label>Jak se dělí <select name="<?= $n ?>[method]"<?= $ro ? ' disabled' : '' ?>><?php foreach (RZU_METHODS as $k => $l): ?><option value="<?= $k ?>"<?= $x['method'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
          <details class="rzu-more"><summary><?= $new ? 'Kdo platí a záloha' : e(RZU_SCOPES[$x['scope']] . ', záloha ' . ($x['with'] ? 'společná s „' . ($c['services'][$x['with']]['name'] ?? '') . '“' : 'vlastní') . ($x['method'] === 'teplo' ? ', základní složka ' . (int) $x['base'] . ' %' : '')) ?></summary><div class="rzu-more-in">
          <label>Kdo platí <select name="<?= $n ?>[scope]"<?= $ro ? ' disabled' : '' ?>><?php foreach (RZU_SCOPES as $k => $l): ?><option value="<?= $k ?>"<?= $x['scope'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
          <label>Záloha <select name="<?= $n ?>[with]"<?= $ro ? ' disabled' : '' ?>><option value="0">vlastní</option><?php foreach ($c['services'] as $k => $o): if ($k !== $sid && !$o['with']): ?><option value="<?= $k ?>"<?= $x['with'] === $k ? ' selected' : '' ?>>společná: <?= e($o['name']) ?></option><?php endif; endforeach ?></select></label>
          <?php if ($x['method'] === 'teplo'): ?><label>Základní složka (%) <input type="number" min="30" max="70" name="<?= $n ?>[base]" value="<?= (int) $x['base'] ?>"<?= $ro ? ' readonly' : '' ?>></label><?php endif ?>
          </div></details>
        </fieldset>
      <?php endforeach ?>
      </div>
      <p class="hint">Službu odeberete smazáním názvu. U tepla doporučujeme opsat částky z rozúčtování od firmy, která odečítá měřidla. Její dokument obsahuje i srovnání s minulým rokem a další údaje, které vyhláška č. 269/2015 Sb. vyžaduje, a nahrajete ho jednotkám jako přílohu.</p>
      <?php if (!$ro): ?><div class="actions"><button class="btn" type="submit">Uložit služby</button></div><?php endif ?>
    </form>
    <?php if ($invoices && !$ro): ?>
    <details class="rzu-inv"><summary>Sečíst náklady z faktur za období (<?= count($invoices) ?>)</summary>
      <form method="post" class="form"><?= $act('invoices') ?>
        <p class="hint">Vyberte, do které služby faktura patří. Součet přepíše náklad služby. Jsou tu i faktury vystavené do dvou měsíců po konci období, protože často patří ještě do něj.</p>
        <table class="table"><thead><tr><th>Faktura</th><th>Vystavena</th><th>Částka</th><th>Služba</th></tr></thead><tbody>
          <?php foreach ($invoices as $i): ?><tr>
            <td data-label="Faktura"><strong><?= e($i['supplier_name'] !== '' ? $i['supplier_name'] : 'Faktura ' . $i['number']) ?></strong> <small class="muted"><?= e(mb_strimwidth((string) $i['description'], 0, 70, '…')) ?></small></td>
            <td data-label="Vystavena"><?= cz_date($i['issued_on']) ?></td>
            <td data-label="Částka"><?= modf_money((float) $i['amount'], 2) ?></td>
            <td data-label="Služba"><select name="inv[<?= (int) $i['id'] ?>]" aria-label="Služba pro fakturu <?= e($i['number']) ?>"><option value="0">nezapočítat</option><?php foreach ($c['services'] as $k => $o): ?><option value="<?= $k ?>"<?= $i['service'] === $k ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach ?></select></td>
          </tr><?php endforeach ?>
        </tbody></table>
        <div class="actions"><button class="btn btn-small" type="submit">Sečíst do nákladů</button></div>
      </form>
    </details>
    <?php endif ?>
  </section>

  <section class="card" id="podklady" aria-labelledby="rzu-p-h">
    <h2 id="rzu-p-h">2. Podklady jednotek</h2>
    <p class="hint">Vyplňte je tady po jednom sloupci, nebo stáhněte tabulku, doplňte ji v Excelu a nahrajte zpět.</p>
    <table class="table"><thead><tr><th>Údaj</th><th>Vyplněno</th><th></th></tr></thead><tbody>
      <?php foreach ($cols as $k => [$name, $unit, $must]): [$n, $all] = rzu_filled($c, $k, $units); ?><tr>
        <td data-label="Údaj"><strong><?= e($name) ?></strong> <small class="muted"><?= e($unit) ?></small></td>
        <td data-label="Vyplněno"><span class="status <?= $n === $all ? 'status-done' : ($must ? 'status-new' : 'status-poll-planned') ?>"><?= $n ?> z <?= $all ?></span></td>
        <td class="t-actions"><a href="<?= url($base . '/sloupec/' . $k) ?>"><?= $ro ? 'Zobrazit' : ($n ? 'Upravit' : 'Vyplnit') ?></a></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php if (!$ro): ?>
    <div class="actions"><a class="btn btn-ghost" href="<?= url($base . '/tabulka.csv') ?>">Stáhnout tabulku</a>
      <?php if (isset($cols['odecet-sv']) || isset($cols['odecet-tv'])): ?><form method="post" class="inline-form"><?= $act('readings') ?><button class="btn btn-ghost" type="submit">Doplnit vodu z odečtů na webu</button></form><?php endif ?></div>
    <form method="post" enctype="multipart/form-data" class="form"><?= $act('table') ?>
      <label>Vyplněná tabulka <input type="file" name="file" accept=".csv,.xlsx,text/csv" required></label>
      <div class="actions"><button class="btn btn-small" type="submit">Nahrát tabulku</button></div></form>
    <?php endif ?>
  </section>

  <section class="card" id="vysledek" aria-labelledby="rzu-v-h">
    <h2 id="rzu-v-h">3. Kontrola a výsledek</h2>
    <?php if ($r['errors']): ?><p><strong>Než web vytvoří vyúčtování, doplňte:</strong></p>
      <ul class="rzu-check"><?php foreach ($r['errors'] as [$t, $k]): ?><li class="is-neg"><?= e($t) ?> <a href="<?= $fix($k) ?>">Opravit</a></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($r['warnings']): ?><p><strong>Zkontrolujte:</strong></p><ul class="rzu-check"><?php foreach ($r['warnings'] as [$t, $k]): ?><li><?= e($t) ?> <a href="<?= $fix($k) ?>">Zobrazit</a></li><?php endforeach ?></ul><?php endif ?>
    <?php if (!$r['errors']):
        $limited = array_filter($r['rows'], fn($x) => array_filter($x['lines'], fn($l) => $l['limit'] !== ''));
        $old = $prev ? rzu_compute($prev['calc'], $units) : null; ?>
      <div class="dash-tiles dash-tiles-3">
        <div class="dash-tile"><span class="dash-num"><?= rzu_kc($r['cost'], 0) ?></span><span class="dash-label">Kč nákladů rozděleno</span><span class="dash-sub">součet jednotek sedí s náklady domu</span></div>
        <div class="dash-tile"><span class="dash-num"><?= rzu_kc($r['adv'], 0) ?></span><span class="dash-label">Kč na zálohách</span><span class="dash-sub"><?= abs($r['adv'] - $r['cost']) < 1 ? 'stejně jako náklady' : ($r['adv'] >= $r['cost'] ? 'o ' . rzu_kc($r['adv'] - $r['cost'], 0) . ' Kč víc než náklady' : 'o ' . rzu_kc($r['cost'] - $r['adv'], 0) . ' Kč méně než náklady') ?></span></div>
        <div class="dash-tile"><span class="dash-num"><?= count(array_filter($r['rows'], fn($x) => $x['result'] < 0)) ?></span><span class="dash-label">jednotek s nedoplatkem</span><span class="dash-sub"><?= count(array_filter($r['rows'], fn($x) => $x['result'] > 0)) ?> s přeplatkem</span></div>
      </div>
      <?php if ($limited): ?><p class="hint">Teplo je upravené na zákonnou hranici 70 nebo 200 % průměru u jednotek: <?= e(implode(', ', array_map(fn($id) => unit_name($units[$id]), array_keys($limited)))) ?>. Rozdíl nesou ostatní, tak to stanoví § 3 vyhlášky č. 269/2015 Sb.</p><?php endif ?>
      <table class="table table-popis"><thead><tr><th>Jednotka</th><th>Náklad</th><th>Zálohy</th><th>Výsledek</th><?php if ($old): ?><th>Proti minulému období</th><?php endif ?><th>Návrh měsíční zálohy</th><th></th></tr></thead><tbody>
        <?php foreach ($r['rows'] as $id => $x): if (!$x['lines']) { continue; } $was = $old['rows'][$id]['cost'] ?? 0; $pct = $was > 0 ? (int) round(100 * ($x['cost'] - $was) / $was) : null; ?><tr>
          <td data-label="Jednotka"><strong><?= e(unit_name($units[$id])) ?></strong></td>
          <td data-label="Náklad"><?= rzu_kc($x['cost'], 0) ?> Kč</td>
          <td data-label="Zálohy"><?= rzu_kc($x['adv'], 0) ?> Kč</td>
          <td data-label="Výsledek"><strong class="<?= $x['result'] < 0 ? 'is-neg' : '' ?>"><?= $x['result'] === 0 ? 'vyrovnáno' : ($x['result'] > 0 ? 'přeplatek ' : 'nedoplatek ') . rzu_kc(abs($x['result']), 0) . ' Kč' ?></strong></td>
          <?php if ($old): ?><td data-label="Proti minulému období"><?= $pct === null ? '–' : '<span class="' . (abs($pct) >= 50 ? 'tag tag-late' : '') . '">' . ($pct > 0 ? '+' : '') . $pct . ' %</span>' ?></td><?php endif ?>
          <td data-label="Návrh měsíční zálohy"><?= number_format(rzu_next_advance($x['cost'], $months), 0, ',', ' ') ?> Kč</td>
          <td class="t-actions"><a href="<?= url($base . '/nahled/' . $id) ?>" target="_blank" rel="noopener">Náhled PDF</a></td>
        </tr><?php endforeach ?>
      </tbody></table>
      <p class="hint">Návrh zálohy je měsíční náklad jednotky s rezervou 5 %, zaokrouhlený na desetikoruny. Je to jen podklad, nic se tím nemění.</p>
      <div class="actions"><?php if (!$ro): ?><form method="post" class="inline-form"><?= $act('generate') ?><button class="btn btn-accent" type="submit"><?= $c['generated_at'] !== '' ? 'Vytvořit znovu vyúčtování jednotek' : 'Vytvořit vyúčtování jednotek' ?></button></form><?php endif ?>
        <a class="btn btn-ghost" href="<?= url($base . '/vysledek.csv') ?>">Stáhnout výsledek do Excelu</a></div>
      <?php if (!$ro): ?><p class="hint"><?= $c['generated_at'] !== '' ? 'PDF jsou vytvořená ' . e(cz_datetime($c['generated_at'])) . '. Když podklady změníte, vytvořte je znovu.' : 'Vlastníci zatím nic neuvidí. Vyúčtování jim doručíte až na další obrazovce.' ?></p><?php endif ?>
    <?php endif ?>
  </section>

  <section class="card" id="sdeleni" aria-labelledby="rzu-d-h">
    <h2 id="rzu-d-h">Údaje a sdělení do PDF</h2>
    <form method="post" class="form"><?= $act('house') ?>
      <div class="form-row">
        <label>Teplo domu na vytápění (GJ, nepovinné) <input type="text" inputmode="decimal" name="gj_teplo" value="<?= e(rzu_qty($c['house']['gj_teplo'] ?? null)) ?>"<?= $ro ? ' readonly' : '' ?>></label>
        <label>Teplo domu na ohřev vody (GJ, nepovinné) <input type="text" inputmode="decimal" name="gj_tv" value="<?= e(rzu_qty($c['house']['gj_tv'] ?? null)) ?>"<?= $ro ? ' readonly' : '' ?>></label>
      </div>
      <label>Sdělení pro vlastníky (nepovinné) <textarea name="note" rows="3" maxlength="1500" placeholder="Např. kam poslat nedoplatek a kdy výbor vrátí přeplatky."<?= $ro ? ' readonly' : '' ?>><?= e($c['note']) ?></textarea></label>
      <?php if (!$ro): $aiTarget = 'textarea[name=note]'; $aiTasks = ['polish', 'shorten']; $aiContext = 'Sdělení výboru k ročnímu vyúčtování služeb'; $aiFields = []; $aiOutput = null; require __DIR__ . '/../../admin/_ai.php'; ?>
      <div class="actions"><button class="btn btn-small" type="submit">Uložit</button></div><?php endif ?>
    </form>
    <?php if (!$ro): ?><form method="post" data-confirm="Smazat celý výpočet včetně zadaných podkladů a nahraných dokladů? Hotová vyúčtování, která jste nahráli sami, zůstanou."><?= $act('reset') ?><button class="link-danger" type="submit">Smazat výpočet</button></form><?php endif ?>
  </section>
  <?php endif ?>
</div>
