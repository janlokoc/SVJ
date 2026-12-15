<?php /* Připravenost na dálkové odečty 2027. $r (meter_readiness) */
$c = $r['counts']; $total = array_sum($c);
$days = (int) floor((strtotime($r['deadline']) - time()) / 86400); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/odecty/dalkove') ?>">← Dálkové odečty</a></p>
  <header class="page-head"><h1>Připravenost na dálkové odečty</h1>
    <p class="lead">Od 1. 1. 2027 musí jít měřiče tepla, teplé vody a indikátory topných nákladů odečíst na dálku a obyvatelé musí každý měsíc dostat informaci o spotřebě (zákon č. 406/2000 Sb. a č. 67/2013 Sb.).<?= $days > 0 ? ' Zbývá ' . $days . ' dní.' : '' ?></p></header>
  <section class="card">
    <h2>Kontrolní seznam</h2>
    <ul class="lp-check">
      <li><?= $c['ok'] === $total && $total ? '✓' : '✗' ?> Data chodí dálkově u všech jednotek: <strong><?= $c['ok'] ?> z <?= $total ?></strong><?= $c['manual'] ? ' · ručně nebo bez čerstvých dat ' . $c['manual'] : '' ?><?= $c['none'] ? ' · bez měřidel v evidenci ' . $c['none'] : '' ?></li>
      <li><?= $r['notice_auto'] ? '✓' : '✗' ?> Automatické měsíční upozornění obyvatelům <?= $r['notice_auto'] ? 'je zapnuté' : '<a href="' . e(url('/admin/odecty/dalkove')) . '">zapněte v Dálkových odečtech</a>' ?></li>
      <li><?= !$r['expiring'] ? '✓' : '✗' ?> Metrologické ověření měřidel: <?= $r['expiring'] ? '<strong>' . count($r['expiring']) . '</strong> měřidel končí do 6 měsíců' : 'žádné nekončí do 6 měsíců (u kterých je zadané)' ?></li>
      <li><?= $r['definition_confirmed'] !== '' ? '✓' : '✗' ?> Měřidla odpovídají definici platné od 1. 1. 2027<?= $r['definition_confirmed'] !== '' ? ': <strong>potvrzeno ' . e(cz_date($r['definition_confirmed'])) . '</strong>' : ' – web to nepozná, potvrďte podle vyjádření odečtové firmy' ?></li>
      <li>Dohoda s obyvateli, že informaci dostávají na webu (usnesení nebo souhlas při registraci) – web ji nepozná, zkontrolujte sami.</li>
    </ul>
    <p class="hint">„Dálkově“ = poslední stav měřidla přišel od odečtové firmy (rozhraní nebo soubor) za posledních 75 dní. Jaká měřidla se hlídají, nastavíte v Dálkových odečtech. Nejde o právní radu; pokuty a lhůty podle výkladu MMR na stránce Měsíční informace o spotřebě.</p>
  </section>
  <section class="card" id="definice">
    <h2>Co se od 1. 1. 2027 počítá jako dálkově odečitatelné</h2>
    <p>Dálkově odečitatelné je měřidlo nebo zařízení, k jehož odečtu není nutný přístup do bytů a nebytových prostor. Přístroj instalovaný před 1. 1. 2022 se mezi ně počítá jen tehdy, když je nastaven na dálkový odečet alespoň jednou měsíčně; prokazuje se to jeho technickou dokumentací (zákon č. 67/2013 Sb., § 2 odst. 2 až 4, ve znění od 1. 1. 2027).</p>
    <details><summary>Text dotazu pro odečtovou firmu</summary>
      <p>Dobrý den, prosíme o písemné potvrzení, že měřidla tepla a teplé vody a indikátory topných nákladů v našem domě odpovídají definici dálkově odečitatelného měřidla podle § 2 zákona č. 67/2013 Sb. ve znění od 1. 1. 2027: k odečtu není nutný přístup do bytů a nebytových prostor. U přístrojů instalovaných před 1. 1. 2022 prosíme o technickou dokumentaci, ze které plyne, že jsou nastaveny na dálkový odečet alespoň jednou měsíčně. Pokud některý přístroj definici nesplňuje, napište nám prosím, které to jsou a kdy je vyměníte. Děkujeme.</p>
    </details>
    <form method="post" action="<?= url('/admin/odecty/pripravenost') ?>" class="inline-form"><?= csrf_field() ?>
      <?php if ($r['definition_confirmed'] === ''): ?>
        <input type="hidden" name="def2027" value="1"><button class="btn" type="submit">Odečtová firma to potvrdila</button>
        <small class="muted">Potvrzení a dokumentaci od firmy si uložte do dokumentů domu.</small>
      <?php else: ?>
        <input type="hidden" name="def2027" value="0"><button class="btn btn-ghost" type="submit">Zrušit potvrzení</button>
      <?php endif ?>
    </form>
  </section>
  <form method="post" action="<?= url('/admin/odecty/pripravenost') ?>"><?= csrf_field() ?>
  <table class="table"><thead><tr><th>Jednotka</th><th>Měřidlo</th><th>Poslední stav</th><th>Dálkově</th><th>Ověření platí do</th></tr></thead><tbody>
  <?php foreach ($r['units'] as $u): if (!$u['meters']): ?>
    <tr><td data-label="Jednotka"><strong><?= e(unit_name($u['unit'])) ?></strong></td><td colspan="4" data-label="Stav"><em>žádné měřidlo v evidenci</em></td></tr>
  <?php else: foreach ($u['meters'] as $i => $m): ?>
    <tr><td data-label="Jednotka"><?= $i === 0 ? '<strong>' . e(unit_name($u['unit'])) . '</strong>' : '' ?></td>
      <td data-label="Měřidlo"><?= e(READING_KINDS[$m['kind']] ?? $m['kind']) ?> <small class="muted"><?= e($m['meter_no']) ?></small></td>
      <td data-label="Poslední stav"><?= e(cz_date($m['last_date'])) ?></td>
      <td data-label="Dálkově"><?= $m['remote'] ? 'ano' : '<strong>ne</strong>' ?></td>
      <td data-label="Ověření do"><?php if ($m['meter_no'] !== ''): ?><input type="date" name="vu[<?= e($m['meter_no']) ?>]" value="<?= e($m['verified_until']) ?>" aria-label="Ověření měřidla <?= e($m['meter_no']) ?> platí do"><?php endif ?></td></tr>
  <?php endforeach; endif; endforeach ?>
  </tbody></table>
  <p><button class="btn" type="submit">Uložit data ověření</button> <small class="muted">Datum konce metrologického ověření najdete na štítku měřidla nebo v podkladech odečtové firmy.</small></p>
  </form>
</div>
