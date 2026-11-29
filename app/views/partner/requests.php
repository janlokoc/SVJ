<?php /* Žádosti obyvatel ze všech domů: $rows, $houses, $filter (cekaji|vse), $house, $counts. */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Žádosti obyvatel</h1>
    <p class="lead">Změny a požadavky obyvatel ze všech domů, které spravujete (telefon, doručovací adresa, počet osob, podnájem, záloha, účet pro přeplatek, dokumenty). Schvalují se ve webu domu – tlačítko Otevřít Vás tam přihlásí rovnou k žádosti; po schválení se změna sama zapíše do evidence domu.</p></header>
  <form method="get" class="filter-row">
    <label>Dům <select name="dum" data-autosubmit><option value="">Všechny domy</option><?php foreach ($houses as $h): ?><option value="<?= e($h['slug']) ?>"<?= $house === $h['slug'] ? ' selected' : '' ?>><?= e($h['name']) ?></option><?php endforeach ?></select></label>
    <input type="hidden" name="f" value="<?= $filter === 'vse' ? 'vse' : '' ?>"><button class="btn btn-small btn-ghost" type="submit">Zobrazit</button>
  </form>
  <nav class="chips" aria-label="Filtr žádostí">
    <?php foreach (['cekaji' => 'Čekají', 'vse' => 'Všechny'] as $k => $label): ?>
      <a href="<?= url('/zadosti?' . http_build_query(array_filter(['f' => $k === 'vse' ? 'vse' : '', 'dum' => $house]))) ?>"<?= $filter === $k ? ' aria-current="page"' : '' ?>><?= $label ?> <small>(<?= $counts[$k] ?>)</small></a>
    <?php endforeach ?>
  </nav>
  <?php if (!$houses): ?><p class="empty">Zatím nespravujete žádný dům.</p>
  <?php elseif (!$rows): ?><p class="empty"><?= $filter === 'cekaji' ? 'Žádná žádost nečeká na vyřízení.' : 'Zatím tu nic není.' ?></p>
  <?php else: ?>
  <table class="table"><thead><tr><th>Žádost</th><th>Dům</th><th>Jednotka</th><th>Odesláno</th><th>Stav</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td data-label="Žádost"><strong><?= e(zadost_title($r)) ?></strong><?= $r['user_name'] ? '<br><small class="muted">' . e($r['user_name']) . '</small>' : '' ?></td>
      <td data-label="Dům"><?= e($r['house']) ?></td>
      <td data-label="Jednotka"><?= $r['unit'] !== '' ? e($r['unit']) : '—' ?></td>
      <td data-label="Odesláno"><?= cz_datetime($r['created_at']) ?></td>
      <td data-label="Stav"><span class="status status-zad-<?= e($r['status']) ?>"><?= e(zadost_status_label($r)) ?></span></td>
      <td class="t-actions"><a class="btn btn-small" href="<?= url('/domy/' . $r['slug'] . '/vstoupit?zadost=' . (int) $r['id']) ?>">Otevřít</a></td></tr>
    <?php endforeach ?>
  </tbody></table>
  <?php endif ?>
</div>
