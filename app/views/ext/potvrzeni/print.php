<?php /* Potvrzení o dluzích při převodu jednotky (§ 1186 OZ). $c = debt_certificate() */
$owner = $c['unit']['owner_note'] !== '' ? $c['unit']['owner_note'] : implode(', ', $c['owners']);
$money = fn(float $v) => number_format($v, 2, ',', "\u{a0}") . "\u{a0}Kč"; ?>
<div class="wrap page narrow print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/jednotky/' . (int) $c['unit']['id']) ?>">← Zpět na jednotku</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <h1>Potvrzení o dluzích spojených se správou domu a pozemku</h1>
  <p><strong><?= e(site('full')) ?></strong><?= setting('address') !== '' ? ', ' . e(setting('address')) : '' ?><?= setting('ico') !== '' ? ', IČO ' . e(setting('ico')) : '' ?></p>
  <p>jako osoba odpovědná za správu domu podle § 1186 odst. 2 zákona č. 89/2012 Sb., občanský zákoník, potvrzuje, že ke dni <strong><?= cz_date($c['date'], true) ?></strong> eviduje vůči vlastníkovi jednotky
    <strong><?= e(unit_name($c['unit'])) ?></strong><?= $c['unit']['share'] !== '' ? ' (spoluvlastnický podíl ' . e($c['unit']['share']) . ')' : '' ?>,
    vlastník <strong><?= $owner !== '' ? e($owner) : '.......................................................' ?></strong>,
    dluhy na příspěvcích na správu domu a pozemku a na zálohách na služby ve výši:</p>
  <p class="center cert-amount"><strong><?= $c['amount'] !== null ? e($money($c['amount'])) : '.................................... Kč' ?></strong></p>
  <?php if ($c['items']): ?>
  <table class="table print-table"><thead><tr><th>Předpis</th><th>Splatnost</th><th>Zbývá uhradit</th></tr></thead><tbody>
    <?php foreach ($c['items'] as $r): ?><tr><td data-label="Předpis"><?= e($r['doc_date'] !== '' ? cz_date($r['doc_date']) : '') ?><?= ($r['number'] ?? '') !== '' ? ' · ' . e($r['number']) : '' ?></td><td data-label="Splatnost"><?= $r['due_date'] !== '' ? cz_date($r['due_date']) : '' ?></td><td data-label="Zbývá uhradit"><?= e($money((float) $r['open'])) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <?php endif ?>
  <p>Potvrzení se vydává pro účely převodu jednotky. Nezahrnuje vyúčtování služeb za období, které ještě nebylo vyúčtováno.</p>
  <p>V ...................... dne ......................</p>
  <div class="sign-row"><div>...............................................<br>člen výboru (jméno, podpis)</div><div>...............................................<br>člen výboru (jméno, podpis)</div></div>
  <p class="hint no-print">Částka: <?= $c['source'] !== '' ? e($c['source']) . ($c['as_of'] !== '' ? ' (data k ' . e(cz_date($c['as_of'])) . ')' : '') . ' – před podpisem ji zkontrolujte, platby po tomto datu se nepromítly.' : 'web nemá údaje o platbách této jednotky – doplňte ji ručně.' ?>
    Podepisuje se způsobem jednání výboru podle stanov. Text je vzor; které dluhy přecházejí na nabyvatele, se v praxi vykládá různě – v nejasném případě se poraďte s právníkem.</p>
</div>
