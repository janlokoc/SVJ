<?php /* Faktury a výdaje – přehled. $rows, $f, $years, $year, $summary = vyd_summary(), $chart = vyd_chart(), $pending, $late, $canApprove. */
$filtered = $f['kategorie'] !== '' || $f['stav'] !== ''; ?>
<div class="wrap page">
  <header class="page-head row"><h1>Faktury a výdaje</h1> <?= help_link('kontrola-dodavatelu', 'Kontrola dodavatelů') ?>
    <span class="actions"><a class="btn" href="<?= url('/admin/vydaje/nova') ?>">+ Zapsat fakturu</a><a class="btn btn-ghost" href="<?= url('/admin/vydaje/export?rok=' . $year) ?>">Export pro účetní (CSV, <?= $year ?>)</a></span></header>
  <p class="lead">Evidence přijatých faktur pro domy, které nemají účetní: kdo, kolik, za co a do kdy. Faktury lze nechat schválit výborem a správcům webu přijde upozornění, když se blíží splatnost.</p>
  <p class="hint">Tato evidence je samostatná: nepřenáší se do exportu do účetnictví ani do konta bytu z POHODY (ty pracují s předpisy a platbami vlastníků). Vede-li Vám účetnictví účetní, faktury eviduje ona – tady jim můžete dát jen přehled exportem CSV. Částky se ukládají tak, jak jsou na faktuře; DPH web nepočítá.</p>
  <?php if ($pending || $late): ?><p class="flash flash-info vyd-alert"><?php if ($pending): ?><a href="<?= url('/admin/vydaje?rok=0&stav=pending') ?>"><?= $pending ?> <?= $pending === 1 ? 'faktura čeká' : ($pending < 5 ? 'faktury čekají' : 'faktur čeká') ?> na schválení</a><?= $canApprove ? '' : ' (schvaluje člen výboru)' ?><?php endif ?><?= $pending && $late ? ' · ' : '' ?><?php if ($late): ?><a href="<?= url('/admin/vydaje?rok=0&stav=late') ?>"><?= $late ?> po splatnosti</a><?php endif ?></p><?php endif ?>

  <section class="card" aria-labelledby="vyd-sum-h">
    <h2 id="vyd-sum-h">Náklady za rok <?= $year ?></h2>
    <div class="dash-tiles">
      <div class="dash-tile"><span class="dash-num"><?= modf_money($summary['total']) ?></span><span class="dash-label">celkem</span><span class="dash-sub"><?= $summary['count'] ?> faktur podle data vystavení</span></div>
      <div class="dash-tile"><span class="dash-num"><?= modf_money($summary['paid']) ?></span><span class="dash-label">zaplaceno</span></div>
      <div class="dash-tile<?= $summary['unpaid'] > 0 ? ' is-bad' : '' ?>"><span class="dash-num"><?= modf_money($summary['unpaid']) ?></span><span class="dash-label">nezaplaceno</span></div>
    </div>
    <?php if ($summary['count']): ?>
    <div class="dash-chart vyd-chart" role="img" aria-label="Náklady za rok <?= $year ?> podle kategorií; podrobně v tabulce pod grafem.">
      <div class="dash-gridlines" aria-hidden="true"><span data-v=""></span><span data-v=""></span><span data-v="0"></span></div>
      <div class="dash-bars">
        <?php foreach ($chart['cols'] as $c): ?><div class="dash-col" tabindex="0" data-tip="<?= e($c['label'] . ': ' . modf_money($c['sum'])) ?>">
          <span class="dash-bar" data-h="<?= $c['h'] ?>"></span><span class="dash-x"><?= e($c['label']) ?></span></div><?php endforeach ?>
      </div>
    </div>
    <?php endif ?>
    <table class="table vyd-cats"><thead><tr><th>Kategorie</th><th>Faktur</th><th>Částka</th><th>Podíl</th></tr></thead><tbody>
      <?php foreach ($summary['cats'] as $k => $c): ?><tr><td data-label="Kategorie"><a href="<?= url('/admin/vydaje?rok=' . $year . '&kategorie=' . $k) ?>"><?= e($c['label']) ?></a></td><td data-label="Faktur"><?= $c['count'] ?></td>
        <td data-label="Částka"><?= modf_money($c['sum']) ?></td><td data-label="Podíl"><?= $summary['total'] > 0 ? str_replace('.', ',', (string) round($c['sum'] / $summary['total'] * 100, 1)) . ' %' : '–' ?></td></tr><?php endforeach ?>
      <tr><th scope="row">Celkem</th><td><?= $summary['count'] ?></td><td><strong><?= modf_money($summary['total']) ?></strong></td><td></td></tr>
    </tbody></table>
  </section>

  <form method="get" action="<?= url('/admin/vydaje') ?>" class="form" role="search" id="faktury">
    <div class="form-row">
      <label>Rok vystavení <select name="rok"><option value="0"<?= !$f['rok'] ? ' selected' : '' ?>>Všechny roky</option><?php foreach ($years as $y): ?><option value="<?= $y ?>"<?= $f['rok'] === $y ? ' selected' : '' ?>><?= $y ?></option><?php endforeach ?></select></label>
      <label>Kategorie <select name="kategorie"><option value="">Všechny</option><?php foreach (VYD_CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= $f['kategorie'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
      <label>Stav <select name="stav"><?php foreach (['' => 'Všechny', 'unpaid' => 'Nezaplacené', 'late' => 'Po splatnosti', 'pending' => 'Ke schválení', 'paid' => 'Zaplacené'] as $k => $label): ?><option value="<?= $k ?>"<?= $f['stav'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    </div>
    <div class="actions"><button class="btn btn-small" type="submit">Zobrazit</button><?php if ($filtered || $f['rok'] !== (int) date('Y')): ?> <a href="<?= url('/admin/vydaje') ?>">Zrušit filtr</a><?php endif ?></div>
  </form>
  <?php $fioOn = function_exists('fio_ready') && array_filter(fio_accounts(true), fn($a) => $a['number'] !== ''); $fioPayable = $fioOn ? array_filter($rows, fn($v) => fio_payable($v) === null) : []; ?>
  <?php if ($fioPayable): $fioAll = array_values(array_filter(fio_accounts(true), fn($a) => $a['number'] !== '')); ?>
  <form method="post" action="<?= url('/admin/vydaje/do-banky') ?>" id="pay-bulk" class="card form vyd-bulk"><?= csrf_field() ?>
    <p><strong>Zaplatit přes Fio:</strong> zaškrtněte faktury v tabulce (nabízí se jen schválené nezaplacené s účtem dodavatele) a pošlete je do banky jednou dávkou k podpisu.</p>
    <div class="form-row"><label>Z účtu <select name="account_id"><?php foreach ($fioAll as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['name']) ?><?= (int) $a['can_pay'] ? '' : ' (jen soubor)' ?></option><?php endforeach ?></select></label>
      <div class="actions"><?php if (fio_pay_accounts()): ?><button class="btn" name="do" value="send" type="submit">Poslat vybrané do Fio k podpisu</button><?php endif ?><button class="btn btn-ghost" name="do" value="file" type="submit">Stáhnout soubor příkazů (XML)</button></div></div>
  </form>
  <?php endif ?>
  <?php if (!$rows): ?><p class="empty"><?= $filtered ? 'V tomto výběru žádná faktura není.' : 'Zatím tu žádná faktura není. Zapište první tlačítkem „Zapsat fakturu“.' ?></p><?php else: ?>
  <table class="table">
    <thead><tr><th>Dodavatel</th><th>Kategorie</th><th>Vystaveno</th><th>Splatnost</th><th>Částka</th><th>Stav</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $k => $v): ?>
      <tr id="f<?= (int) $v['id'] ?>"<?= $v['late'] ? ' class="is-neg"' : '' ?>>
        <td data-label="Dodavatel"><?php if (isset($fioPayable[$k])): ?><input type="checkbox" name="ids[]" value="<?= (int) $v['id'] ?>" form="pay-bulk" aria-label="Zaplatit fakturu přes Fio"> <?php endif ?><a href="<?= url('/admin/vydaje/' . $v['id']) ?>"><strong><?= e($v['supplier']) ?></strong></a><?= $v['number'] !== '' ? '<br><small class="muted">č. ' . e($v['number']) . '</small>' : '' ?></td>
        <td data-label="Kategorie"><?= e(VYD_CATEGORIES[$v['category']] ?? '') ?></td>
        <td data-label="Vystaveno"><?= cz_date($v['issued_on']) ?></td>
        <td data-label="Splatnost"><?= $v['due_on'] !== '' ? cz_date($v['due_on']) : '–' ?><?= $v['late'] ? ' <span class="tag tag-late">po splatnosti</span>' : '' ?></td>
        <td data-label="Částka"><strong><?= modf_money((float) $v['amount'], 2) ?></strong><?= (int) $v['vat'] ? ' <small class="muted">s DPH</small>' : '' ?></td>
        <td data-label="Stav"><span class="status status-<?= $v['status'] === 'paid' ? 'done' : 'new' ?>"><?= e(VYD_STATUS[$v['status']]) ?></span><?= $v['paid_on'] !== '' ? ' <small class="muted">' . cz_date($v['paid_on']) . '</small>' : '' ?>
          <?php if ($v['status'] !== 'paid' && function_exists('supw_for_dic') && ($sw = supw_for_dic((string) ($v['supplier_dic'] ?? ''))) && $sw['state'] === 'bad'): ?><br><span class="status status-bad" title="<?= e($sw['text']) ?>">Dodavatel: pozor</span><?php endif ?><?php if (in_array((string) ($v['dph_state'] ?? ''), ['warn', 'bad'], true) && $v['status'] !== 'paid'): ?><br><span class="status <?= $v['dph_state'] === 'bad' ? 'status-bad' : 'status-in_progress' ?>" title="<?= e($v['dph_text']) ?>">DPH: <?= e(DPH_STATES[$v['dph_state']]) ?></span><?php endif ?>
          <?php if ($v['approval'] === 'pending'): ?><br><span class="status status-in_progress">Ke schválení</span><?php elseif ($v['approval'] === 'approved'): ?><br><small class="muted">schválil(a) <?= e($v['approved_name']) ?></small><?php endif ?></td>
        <td class="t-actions">
          <?php if ($v['approval'] === 'pending' && $canApprove): ?><form method="post" action="<?= url('/admin/vydaje/' . $v['id'] . '/schvalit') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="back" value="list"><button class="btn btn-small" type="submit">Schválit</button></form>
          <?php elseif ($v['status'] !== 'paid' && $v['approval'] !== 'pending'): ?><form method="post" action="<?= url('/admin/vydaje/' . $v['id'] . '/zaplaceno') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="back" value="list"><button class="btn btn-small btn-ghost" type="submit">Zaplaceno dnes</button></form><?php endif ?>
          <?php if (str_starts_with((string) ($v['pay_order'] ?? ''), 'sent')): ?><small class="muted">v bance k podpisu</small><?php endif ?>
          <?php if ($v['filename'] !== ''): ?><a href="<?= url('/admin/vydaje/' . $v['id'] . '/soubor') ?>" target="_blank" rel="noopener">Soubor</a><?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <p class="hint">Součet zobrazených faktur: <strong><?= modf_money(array_sum(array_map(fn($v) => (float) $v['amount'], $rows)), 2) ?></strong></p>
  <?php endif ?>
</div>
