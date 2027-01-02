<?php /* Žádosti obyvatel – výbor: $rows, $f (cekaji|vyrizene|vse), $pending, $enabled. */ ?>
<?php $none = $none ?? false; ?>
<div class="wrap page">
  <header class="page-head row"><h1>Žádosti obyvatel</h1><span class="actions"><?= function_exists('help_link') ? help_link('zadosti') : '' ?></span></header>
  <?php if (!$none): ?><p class="lead">Obyvatelé tu oznamují změny (telefon, doručovací adresa, počet osob, podnájem, účet pro přeplatek) a žádají o změnu zálohy nebo cokoli dalšího. Po schválení se změna sama zapíše do evidence; vrácená žádost jde zpět s Vaší poznámkou.</p><?php endif ?>
  <?php if (!$enabled): ?><p class="callout">Obyvatelé žádosti teď podat nemohou – položka Žádosti obyvatel je vypnutá v <a href="<?= url('/admin/nastaveni') ?>#menu">Nastavení → Obyvatelé a menu</a>.</p><?php endif ?>
  <?php if (!$none): ?><nav class="chips" aria-label="Filtr žádostí">
    <?php foreach (['cekaji' => 'Čekají (' . $pending . ')', 'vyrizene' => 'Vyřízené', 'vse' => 'Všechny'] as $k => $label): ?>
      <a href="<?= url('/admin/zadosti' . ($k !== 'cekaji' ? '?f=' . $k : '')) ?>"<?= $f === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
  </nav><?php endif ?>
  <?php if ($none): ?><?= empty_state(['icon' => 'edit', 'title' => 'Tady budou žádosti obyvatel', 'text' => 'Nový telefon, počet osob nebo změna zálohy. Žádost schválíte jedním klepnutím a web ji sám zapíše do evidence.', 'rows' => ['Čeká', 'Schváleno', 'Vráceno'], 'wait' => 'Žádost podává obyvatel, Vy nemusíte dělat nic.']) ?><?php elseif (!$rows): ?><p class="empty"><?= $f === 'cekaji' ? 'Žádná žádost nečeká na vyřízení.' : 'Zatím tu nic není.' ?></p><?php else: ?>
  <table class="table">
    <thead><tr><th>Žádost</th><th>Kdo</th><th>Jednotka</th><th>Odesláno</th><th>Stav</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): /* Co člověk žádá, je vidět v řádku – teprve pak jde schválit odsud. */ ?>
      <tr data-tah><td data-label="Žádost"><a href="<?= url('/admin/zadosti/' . $r['id']) ?>"><strong><?= e(zadost_title($r)) ?></strong></a><?php if ($r['status'] === 'new'): foreach (zadost_rows($r) as [$zl, $zt]): ?><br><small class="muted"><?= e($zl) ?>: <?= e(mb_strimwidth((string) $zt, 0, 120, '…')) ?></small><?php endforeach; endif ?></td>
        <td data-label="Kdo"><?= e((string) $r['user_name']) ?></td>
        <td data-label="Jednotka"><?= $r['unit'] !== '' ? e($r['unit']) : '—' ?></td>
        <td data-label="Odesláno"><?= e(cz_datetime($r['created_at'])) ?></td>
        <td data-label="Stav"><span class="status status-zad-<?= e($r['status']) ?>"><?= e(zadost_status_label($r)) ?></span></td>
        <td class="t-actions"><?php if ($r['status'] === 'new' && is_admin()): ?><form method="post" action="<?= url('/admin/zadosti/' . $r['id']) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-small" type="submit" data-tah-akce="<?= ZADOST_TYPES[$r['type']][3] ? 'Schválit' : 'Vyřízeno' ?>" data-tah-hotovo><?= ZADOST_TYPES[$r['type']][3] ? 'Schválit' : 'Vyřízeno' ?></button></form><?php endif ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
  <?php $shortRent = function_exists('rental_list') ? rental_list('short') : []; if ($shortRent): ?>
  <section class="card" id="kratkodobe">
    <h2>Krátkodobě pronajímané byty <small class="muted">(<?= count($shortRent) ?>)</small></h2>
    <p class="hint">Ze schválených žádostí „Nahlášení pronájmu nebo podnájmu“. Kontakt je pro výbor – když hosté ruší nebo je potřeba vstoupit do bytu. Vidí ho jen výbor.</p>
    <table class="table"><thead><tr><th>Jednotka</th><th>Od</th><th>Kontakt</th></tr></thead><tbody>
      <?php foreach ($shortRent as $r): ?><tr><td data-label="Jednotka"><a href="<?= url('/admin/jednotky/' . (int) $r['unit_id']) ?>"><?= e(unit_name($r)) ?></a></td>
        <td data-label="Od"><?= e(cz_date($r['since'])) ?><?= $r['until'] !== '' ? ' – ' . e(cz_date($r['until'])) : '' ?></td><td data-label="Kontakt"><?= e($r['contact']) ?></td></tr><?php endforeach ?>
    </tbody></table>
    <p class="hint">Co říká občanský zákoník: vlastník oznámí bez zbytečného odkladu, komu přenechal byt k užívání na dobu nikoli přechodnou, a počet osob s domácností v bytě (§ 1177); činnost v bytě, která může narušit obvyklý klid a pořádek v domě na dobu nikoli přechodnou, oznámí předem (§ 1182 odst. 3); dodržování pravidel domu zajišťuje i u osob, kterým umožnil přístup do domu nebo bytu (§ 1176). Porušuje-li vlastník povinnosti i přes písemnou výstrahu tak, že podstatně omezuje práva ostatních, může soud na návrh nařídit prodej jednotky; výstraha musí dát lhůtu nejméně 30 dnů a s návrhem musí souhlasit většina všech vlastníků (§ 1184). Zda se oznámení týká i krátkodobého pronájmu, zákon výslovně neříká. Nejde o právní radu; znění ověřeno 20. 12. 2026.</p>
  </section>
  <?php endif ?>
</div>
