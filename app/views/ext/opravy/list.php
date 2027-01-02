<?php /* Opravy a pojistné události – přehled. $rows, $f (filtr), $years, $totals (součty výběru), $yearTotals (součty celého roku nebo null). */
$filtered = $f['stav'] !== '' || $f['pojistne'] || $f['q'] !== ''; $none = $none ?? false; ?>
<div class="wrap page">
  <header class="page-head row"><h1>Opravy a pojistné události</h1>
    <span class="actions"><a class="btn" href="<?= url('/admin/opravy/nova') ?>">+ Nová oprava</a></span></header>
  <?php if (!$none): ?><p class="lead">Opravy od poptávky přes objednávku po předání, s cenou, dodavatelem, dotčenými jednotkami a přílohami. Opravu založíte i přímo u závady tlačítkem „Založit opravu“. Pokud škodu hradí pojišťovna, označte opravu jako pojistnou událost.</p><?php endif ?>
  <?php if (!$none): ?>
  <form method="get" action="<?= url('/admin/opravy') ?>" class="form opr-filter" role="search">
    <div class="form-row">
      <label>Rok <select name="rok"><option value="0"<?= !$f['rok'] ? ' selected' : '' ?>>Všechny roky</option><?php foreach ($years as $y): ?><option value="<?= $y ?>"<?= $f['rok'] === $y ? ' selected' : '' ?>><?= $y ?></option><?php endforeach ?></select></label>
      <label>Stav <select name="stav"><option value="">Všechny stavy</option><?php foreach (OPR_STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $f['stav'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Hledat <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Oprava, dodavatel, jednotka…"></label>
    </div>
    <label class="check"><input type="checkbox" name="pojistne" value="1"<?= $f['pojistne'] ? ' checked' : '' ?>> <span>Jen pojistné události</span></label>
    <div class="actions"><button class="btn btn-small" type="submit">Zobrazit</button><?php if ($filtered || $f['rok'] !== (int) date('Y')): ?> <a href="<?= url('/admin/opravy') ?>">Zrušit filtr</a><?php endif ?></div>
  </form>
  <?php $t = $yearTotals ?? $totals; ?>
  <div class="dash-tiles" aria-label="Součty">
    <div class="dash-tile"><span class="dash-num"><?= modf_money($t['cost']) ?></span><span class="dash-label">náklady <?= $f['rok'] ? 'za rok ' . $f['rok'] : 'celkem' ?></span><span class="dash-sub">skutečné ceny oprav (<?= $t['count'] ?>)</span></div>
    <div class="dash-tile"><span class="dash-num"><?= modf_money($t['estimate_open']) ?></span><span class="dash-label">odhad rozpracovaných</span><span class="dash-sub">poptávky a objednané opravy</span></div>
    <div class="dash-tile"><span class="dash-num"><?= modf_money($t['payout']) ?></span><span class="dash-label">plnění pojišťovny</span><span class="dash-sub"><?= $t['claims'] ?> pojistných událostí · spoluúčast <?= modf_money($t['deductible']) ?></span></div>
    <div class="dash-tile"><span class="dash-num"><?= modf_money($t['net']) ?></span><span class="dash-label">čistý náklad domu</span><span class="dash-sub">náklady minus plnění</span></div>
  </div>
  <?php if ($yearTotals && $filtered): ?><p class="hint">Součty nahoře jsou za celý rok <?= $f['rok'] ?>; vybrané opravy níže stojí <?= modf_money($totals['cost']) ?> (<?= $totals['count'] ?>).</p><?php endif ?>
  <?php endif ?>
  <?php if ($none): ?><?= empty_state(['icon' => 'wrench', 'title' => 'Tady budou opravy domu', 'text' => 'Od první poptávky po předání na jednom místě: cena, dodavatel, přílohy i plnění pojišťovny.', 'rows' => ['Poptávka', 'Objednáno', 'Hotovo'], 'href' => '/admin/opravy/nova', 'label' => 'Zapsat první opravu', 'wait' => 'Opravy zapisuje výbor.']) ?><?php elseif (!$rows): ?><p class="empty">V tomto výběru žádná oprava není.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Oprava</th><th>Stav</th><th>Dodavatel</th><th>Jednotky</th><th>Odhad</th><th>Cena</th><th>Pojistná událost</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr id="o<?= (int) $r['id'] ?>">
        <td data-label="Oprava"><a href="<?= url('/admin/opravy/' . $r['id']) ?>"><strong><?= e($r['title']) ?></strong></a><br><small class="muted"><?= $r['done_on'] !== '' ? 'hotovo ' . cz_date($r['done_on']) : ($r['ordered_on'] !== '' ? 'objednáno ' . cz_date($r['ordered_on']) : 'založeno ' . cz_date(substr((string) $r['created_at'], 0, 10))) ?><?= (int) $r['ticket_id'] ? ' · ze závady' : '' ?></small></td>
        <td data-label="Stav"><span class="<?= opr_status_class($r['status']) ?>"><?= e(OPR_STATUS[$r['status']] ?? '') ?></span></td>
        <td data-label="Dodavatel"><?= $r['supplier'] !== '' ? e($r['supplier']) : '–' ?></td>
        <td data-label="Jednotky"><?= $r['unit_names'] ? e(implode(', ', $r['unit_names'])) : '<span class="muted">společné části</span>' ?></td>
        <td data-label="Odhad"><?= (float) $r['estimate'] ? modf_money((float) $r['estimate']) : '–' ?></td>
        <td data-label="Cena"><?= (float) $r['cost'] ? '<strong>' . modf_money((float) $r['cost']) . '</strong>' : '–' ?></td>
        <td data-label="Pojistná událost"><?php if ((int) $r['is_claim']): ?><span class="<?= opr_status_class($r['claim_status']) ?>"><?= e(OPR_CLAIM_STATUS[$r['claim_status']] ?? '') ?></span><?= (float) $r['payout'] ? '<br><small>plnění ' . modf_money((float) $r['payout']) . '</small>' : '' ?><?= $r['claim_no'] !== '' ? '<br><small class="muted">č. ' . e($r['claim_no']) . '</small>' : '' ?><?php else: ?>–<?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
