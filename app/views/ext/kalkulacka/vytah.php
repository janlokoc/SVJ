<?php /* Web služby: kalkulačka ceny servisu výtahu. $in = kvy_input(), $r = kvy_result(), $open = registrace otevřená. */
$v = HLP_VYTAH;
$err = $r['error'] ?? '';
$ok = $r !== null && $err === '' && $r['band'] !== 'divna';
$bad = fn(string $f): string => $err !== '' && $r['field'] === $f ? ' aria-invalid="true" aria-describedby="kvy-chyba"' : '';
$heads = ['draha' => 'Váš servis patří k dražším', 'levna' => 'Váš servis patří k levnějším', 'obvykla' => 'Platíte obvyklou cenu', 'divna' => 'Tohle číslo je nezvyklé'];
$dots = kvy_dots();
$base = 26 + 13 * max(array_column($dots, 2));
$pct = fn(float $p): string => (string) round(min($p, KVY_AXIS) / KVY_AXIS * 100, 2); ?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1>Kolik stojí servis výtahu</h1>
  <p class="lead">Zadejte, co platí Váš dům, a porovnejte to se smlouvami obcí, úřadů a škol. Bez registrace.</p>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <form class="card form kvy-form"<?= $err !== '' ? ' id="vysledek"' : '' /* odeslání míří na #vysledek: chyba musí být vidět */ ?> method="get" action="<?= url('/cena-servisu-vytahu') ?>#vysledek">
      <?php if ($err !== ''): ?><p class="flash flash-error" role="alert" id="kvy-chyba"><?= e($err) ?></p><?php endif ?>
      <div class="kvy-pole">
        <label>Kolik platíte (Kč) <input type="text" name="cena" inputmode="decimal" autocomplete="off" maxlength="20" required value="<?= e($in['cena']) ?>"<?= $bad('cena') ?>></label>
        <label>Za <select name="za"><?php foreach (KVY_PERIODS as $k => [, $l]): ?><option value="<?= $k ?>"<?= $in['za'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
        <label>Počet výtahů <input type="number" name="vytahu" inputmode="numeric" min="1" max="50" required value="<?= e($in['vytahu']) ?>"<?= $bad('vytahu') ?>></label>
        <label>Cena je <select name="dph"><?php foreach (KVY_VAT as $k => $l): ?><option value="<?= $k ?>"<?= $in['dph'] === (string) $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
      </div>
      <p class="hint">Jen pravidelný servis, bez oprav účtovaných zvlášť. Sazbu DPH najdete na faktuře.</p>
      <button class="btn btn-big" type="submit">Porovnat cenu</button>
    </form>

    <div<?= $err === '' ? ' id="vysledek"' : '' ?> class="kvy-vysledek">
    <?php if ($r !== null && $err === ''): ?>
      <h2><?= $heads[$r['band']] ?></h2>
      <p class="kvy-cena"><strong><?= modf_money($r['price']) ?></strong> za výtah a měsíc bez DPH</p>
      <?php if ($r['band'] === 'divna'): ?>
      <p>Zkontrolujte, zda sedí období a počet výtahů. Ve srovnání stojí výtahy od <?= modf_money(kvy_prices()[0]) ?> do <?= modf_money(max(kvy_prices())) ?> měsíčně.</p>
      <?php else: ?>
      <p><?= kvy_below_text($r['below']) ?><?php if ($r['band'] === 'draha'): ?> Proti prostřední ceně <?= modf_money($v['median']) ?> platíte ročně o <?= modf_money($r['year']) ?> víc<?= $r['lifts'] > 1 ? ', a to za všechny výtahy dohromady' : '' ?>.<?php endif ?></p>
      <?php if ($r['band'] === 'draha'): ?><p>Není to důkaz, že přeplácíte. Je to důvod zeptat se, co všechno za to máte.</p>
      <?php elseif ($r['band'] === 'levna'): ?><p>Podívejte se, zda cena zahrnuje všechno, co dům potřebuje, třeba nepřetržitou pohotovost.</p><?php endif ?>
      <?php endif ?>
    <?php else: ?>
      <h2>Kolik platí jinde</h2>
      <p>Polovina výtahů ve srovnání stojí mezi <?= modf_money($v['q1']) ?> a <?= modf_money($v['q3']) ?> měsíčně bez DPH.</p>
    <?php endif ?>
    </div>

    <figure class="kvy-graf">
      <svg height="<?= $base + 46 ?>" role="img" aria-label="<?= e($v['n'] . ' cen od ' . modf_money(kvy_prices()[0]) . ' do ' . modf_money(max(kvy_prices())) . ', prostřední je ' . modf_money($v['median']) . '.' . ($ok ? ' Vaše cena je ' . modf_money($r['price']) . '.' : '')) ?>">
        <rect class="kvy-pas" x="<?= $pct($v['q1']) ?>%" y="0" width="<?= round((float) $pct($v['q3']) - (float) $pct($v['q1']), 2) ?>%" height="<?= $base + 10 ?>"/>
        <line class="kvy-osa" x1="0" x2="100%" y1="<?= $base + 10 ?>" y2="<?= $base + 10 ?>"/>
        <?php foreach ($dots as [$p, $x, $row]): ?><circle cx="<?= $x ?>%" cy="<?= $base - 13 * $row ?>" r="5"><title><?= modf_money($p) ?></title></circle><?php endforeach ?>

        <?php if ($ok): $over = $r['price'] > KVY_AXIS; $mx = $pct($r['price']); ?>
        <line class="kvy-vy" x1="<?= $mx ?>%" x2="<?= $mx ?>%" y1="16" y2="<?= $base + 10 ?>"/>
        <text class="kvy-vy-text" x="<?= $mx ?>%" y="11" text-anchor="<?= (float) $mx > 85 ? 'end' : ((float) $mx < 10 ? 'start' : 'middle') ?>">Vy<?= $over ? ' (mimo graf)' : '' ?></text>
        <?php endif ?>
        <?php foreach ([0, 1000, 2000, 3000, 4000] as $t): ?><text x="<?= $t / KVY_AXIS * 100 ?>%" y="<?= $base + 30 ?>" text-anchor="<?= $t === 0 ? 'start' : ($t === KVY_AXIS ? 'end' : 'middle') ?>"><?= number_format($t, 0, ',', "\u{a0}") ?></text><?php endforeach ?>

      </svg>
      <figcaption>Tečka je jeden výtah, osa Kč za měsíc bez DPH. V šedém pruhu leží prostřední polovina cen.</figcaption>
    </figure>

    <p><strong>Je to malý vzorek, ne ceník.</strong> <?= $v['n'] ?> cen z <?= $v['contracts'] ?> smluv jsme opsali ze státního registru smluv k <?= cz_date($v['as_of']) ?>. Uzavřely je obce, úřady, školy a další veřejné instituce, ne SVJ.</p>
    <details class="kvy-smlouvy"><summary>Všechny ceny a smlouvy</summary>
      <div class="table-wrap"><table class="table"><thead><tr><th>Smlouva v registru</th><th>Kč za výtah a měsíc bez DPH</th></tr></thead><tbody>
      <?php foreach (HLP_VYTAH_CENY as $id => $prices): ?><tr><td><a href="https://smlouvy.gov.cz/smlouva/<?= $id ?>" rel="noopener" target="_blank">č. <?= $id ?></a></td><td data-label="Kč za výtah a měsíc bez DPH"><?= implode(', ', array_map(fn($p) => number_format($p, 0, ',', "\u{a0}"), $prices)) ?></td></tr><?php endforeach ?>

      </tbody></table></div>
    </details>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <h2>Než se ozvete dodavateli</h2>
    <ul>
      <li><strong>Co je v ceně.</strong> Opravy, díly, pohotovost a prohlídky někde platíte paušálem, jinde zvlášť.</li>
      <li><strong>Jaký máte výtah.</strong> Stáří, počet stanic a stav cenu mění.</li>
      <li><strong>Kdy můžete odejít.</strong> Výpovědní dobu najdete ve smlouvě.</li>
    </ul>
    <p>Zdražil Vám dodavatel? <a href="<?= url('/pruvodce/dodavatel-zdrazil') ?>">Kdy smí a jak mu napsat</a></p>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <h2>Další faktury pohlídá web domu</h2>
    <p>Hlídač přeplatků je porovná se smlouvou i s loňskem. Fakturu vyfotíte, údaje opíše AI a Vy je zkontrolujete. Prvních <?= HLP_FREE_DOCS ?> dokladů přečteme zdarma, další z kreditu služeb.</p>
    <p>Web domu je zdarma. Hlídač patří do edice Premium a <?= PLAN_TRIAL_DAYS ?> dní ho vyzkoušíte bez platby.</p>
    <div class="actions"><?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a> <?php endif ?><a class="btn btn-big btn-ghost" href="<?= url('/funkce/finance') ?>">Co web umí s financemi</a></div>
  </div>
</section>
