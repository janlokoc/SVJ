<?php /* Žádosti obyvatel – výbor: $rows, $f (cekaji|vyrizene|vse), $pending, $enabled. */ ?>
<div class="wrap page">
  <header class="page-head row"><h1>Žádosti obyvatel</h1><span class="actions"><?= function_exists('help_link') ? help_link('zadosti') : '' ?></span></header>
  <p class="lead">Obyvatelé tu oznamují změny (telefon, doručovací adresa, počet osob, podnájem, účet pro přeplatek) a žádají o změnu zálohy nebo cokoli dalšího. Po schválení se změna sama zapíše do evidence; vrácená žádost jde zpět s Vaší poznámkou.</p>
  <?php if (!$enabled): ?><p class="callout">Obyvatelé žádosti teď podat nemohou – položka Žádosti obyvatel je vypnutá v <a href="<?= url('/admin/nastaveni') ?>#menu">Nastavení → Menu</a>.</p><?php endif ?>
  <nav class="chips" aria-label="Filtr žádostí">
    <?php foreach (['cekaji' => 'Čekají (' . $pending . ')', 'vyrizene' => 'Vyřízené', 'vse' => 'Všechny'] as $k => $label): ?>
      <a href="<?= url('/admin/zadosti' . ($k !== 'cekaji' ? '?f=' . $k : '')) ?>"<?= $f === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
  </nav>
  <?php if (!$rows): ?><p class="empty"><?= $f === 'cekaji' ? 'Žádná žádost nečeká na vyřízení.' : 'Zatím tu nic není.' ?></p><?php else: ?>
  <table class="table">
    <thead><tr><th>Žádost</th><th>Kdo</th><th>Jednotka</th><th>Odesláno</th><th>Stav</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td data-label="Žádost"><a href="<?= url('/admin/zadosti/' . $r['id']) ?>"><strong><?= e(zadost_title($r)) ?></strong></a></td>
        <td data-label="Kdo"><?= e((string) $r['user_name']) ?></td>
        <td data-label="Jednotka"><?= $r['unit'] !== '' ? e($r['unit']) : '—' ?></td>
        <td data-label="Odesláno"><?= e(cz_datetime($r['created_at'])) ?></td>
        <td data-label="Stav"><span class="status status-zad-<?= e($r['status']) ?>"><?= e(zadost_status_label($r)) ?></span></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</div>
