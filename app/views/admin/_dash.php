<?php /* Přehled administrace – karty a grafy. $dash = admin_dash() (app/ext/prehled_lib.php); část bez dat je null a nezobrazí se. */
$d = $dash;
$num = fn($v) => number_format((float) $v, 0, ',', "\u{a0}");
$todo = $d['todo'];
$tk = $d['tickets'];
$money = $d['money'];
$fund = $d['fund'];
$inv = $d['invoices'];
$rev = $d['revize'];
$ppl = $d['people'];
$year = substr($d['today'], 0, 4);
$LEVEL = ['late' => 'Po termínu', 'week' => 'Tento týden', 'soon' => 'Brzy'];
?>
<section class="dsh" aria-label="Stav domu">
  <div class="dsh-kpis">
    <?php if ($todo): $c = $todo['counts']; ?>
    <a class="dsh-kpi<?= $c['late'] ? ' is-bad' : ($c['week'] ? ' is-warn' : ' is-ok') ?>" href="<?= url('/admin/autopilot') ?>">
      <span class="dsh-kpi-label">Co je potřeba</span><span class="dsh-kpi-num"><?= (int) $c['all'] ?></span>
      <span class="dsh-kpi-sub"><?= $c['all'] ? 'po termínu ' . (int) $c['late'] . ' · tento týden ' . (int) $c['week'] : 'výbor má hotovo' ?></span></a>
    <?php endif ?>
    <?php if ($tk): ?>
    <a class="dsh-kpi<?= $tk['late'] ? ' is-bad' : ($tk['open'] ? ' is-warn' : ' is-ok') ?>" href="<?= url('/admin/zavady') ?>">
      <span class="dsh-kpi-label">Otevřené závady</span><span class="dsh-kpi-num"><?= (int) $tk['open'] ?></span>
      <span class="dsh-kpi-sub">nové <?= (int) $tk['by']['new'] ?> · řeší se <?= (int) $tk['by']['in_progress'] ?><?= $tk['late'] ? ' · po termínu ' . (int) $tk['late'] : '' ?></span></a>
    <?php endif ?>
    <?php if ($money): ?>
    <a class="dsh-kpi<?= $money['debt_units'] ? ' is-bad' : ' is-ok' ?>" href="<?= url('/admin/platby') ?>">
      <span class="dsh-kpi-label">Nedoplatky</span><span class="dsh-kpi-num"><?= e(dash_czk($money['debt'])) ?></span>
      <span class="dsh-kpi-sub"><?= $money['debt_units'] ? $money['debt_units'] . ' ' . ($money['debt_units'] === 1 ? 'jednotka' : ($money['debt_units'] < 5 ? 'jednotky' : 'jednotek')) : 'všichni platí včas' ?></span></a>
    <?php endif ?>
    <?php if ($fund): ?>
    <a class="dsh-kpi<?= $fund['negative'] ? ' is-warn' : '' ?>" href="<?= url('/admin/plan-oprav') ?>">
      <span class="dsh-kpi-label">Fond oprav</span><span class="dsh-kpi-num"><?= e(dash_czk($fund['balance'])) ?></span>
      <span class="dsh-kpi-sub">+<?= e(dash_czk($fund['monthly'])) ?> měsíčně<?= $fund['negative'] ? ' · nestačí v ' . (int) $fund['negative'] : '' ?></span></a>
    <?php endif ?>
    <?php if ($inv): ?>
    <a class="dsh-kpi<?= $inv['late'] ? ' is-bad' : ($inv['unpaid'] ? ' is-warn' : ' is-ok') ?>" href="<?= url('/admin/vydaje') ?>">
      <span class="dsh-kpi-label">Neuhrazené faktury</span><span class="dsh-kpi-num"><?= e(dash_czk($inv['unpaid_sum'])) ?></span>
      <span class="dsh-kpi-sub"><?= (int) $inv['unpaid'] ?> ks<?= $inv['late'] ? ' · po splatnosti ' . (int) $inv['late'] : '' ?><?= $inv['pending'] ? ' · ke schválení ' . (int) $inv['pending'] : '' ?></span></a>
    <?php endif ?>
    <?php if ($rev && $rev['total']): ?>
    <a class="dsh-kpi<?= $rev['late'] ? ' is-bad' : (count($rev['soon']) ? ' is-warn' : ' is-ok') ?>" href="<?= url('/admin/revize') ?>">
      <span class="dsh-kpi-label">Revize</span><span class="dsh-kpi-num"><?= $rev['late'] ? (int) $rev['late'] : count($rev['soon']) ?></span>
      <span class="dsh-kpi-sub"><?= $rev['late'] ? 'po termínu' . (count($rev['soon']) ? ' · do 30 dní ' . count($rev['soon']) : '') : 'do 30 dní' ?><?= $rev['findings'] && $rev['findings']['open'] ? ' · nálezy ' . (int) $rev['findings']['open'] : '' ?></span></a>
    <?php endif ?>
    <?php if ($ppl && $ppl['units']): ?>
    <a class="dsh-kpi" href="<?= url('/admin/uzivatele') ?>">
      <span class="dsh-kpi-label">Jednotky na webu</span><span class="dsh-kpi-num"><?= (int) round(100 * $ppl['covered'] / $ppl['units']) ?>&nbsp;%</span>
      <span class="dsh-kpi-sub"><?= (int) $ppl['covered'] ?> z <?= (int) $ppl['units'] ?> má účet<?= $ppl['join'] ? ' · žádosti o přiřazení ' . (int) $ppl['join'] : '' ?></span></a>
    <?php endif ?>
  </div>

  <div class="dsh-grid">
    <?php if ($money && $money['series']): ?>
    <section class="card dsh-card dsh-wide" aria-labelledby="dsh-pay-h">
      <div class="dsh-card-head"><h2 id="dsh-pay-h">Platby <?= e($year) ?>: předpis a přijato</h2><a href="<?= url('/admin/platby') ?>">Platby</a></div>
      <p class="dsh-legend"><span class="dsh-key dsh-key-a"></span> předpis záloh <span class="dsh-key dsh-key-b"></span> přijato na účet</p>
      <?= dash_bars_svg($money['series'], 'Platby ' . $year . ' po měsících: předpis ' . dash_czk($money['prescribed']) . ' měsíčně, přijato celkem ' . dash_czk($money['paid_year']) . '.', fn($v) => dash_czk((float) $v)) ?>
      <p class="dsh-foot">Letos přijato <strong><?= e(dash_czk($money['paid_year'])) ?></strong> z předepsaných <?= e(dash_czk($money['expected_year'])) ?><?= $money['expected_year'] > 0 ? ' (' . (int) round(100 * $money['paid_year'] / $money['expected_year']) . ' %)' : '' ?>.</p>
    </section>
    <?php elseif ($tk): ?>
    <section class="card dsh-card dsh-wide" aria-labelledby="dsh-tk-h">
      <div class="dsh-card-head"><h2 id="dsh-tk-h">Závady za 12 měsíců</h2><a href="<?= url('/admin/zavady') ?>">Závady</a></div>
      <p class="dsh-legend"><span class="dsh-key dsh-key-a"></span> nahlášené <span class="dsh-key dsh-key-b"></span> vyřešené</p>
      <?= dash_bars_svg($tk['series'], 'Závady za 12 měsíců po měsících: nahlášené ' . array_sum(array_column($tk['series'], 'a')) . ', vyřešené ' . array_sum(array_column($tk['series'], 'b')) . '.') ?>
    </section>
    <?php endif ?>

    <?php if ($todo && empty($kokpit)): /* s kokpitem je „Co je potřeba“ nahoře jako „Čeká na Vás“ */ ?>
    <section class="card dsh-card" aria-labelledby="dsh-todo-h">
      <div class="dsh-card-head"><h2 id="dsh-todo-h">Co je potřeba</h2><a href="<?= url('/admin/autopilot') ?>">Vše (<?= (int) $todo['counts']['all'] ?>)</a></div>
      <?php if ($todo['brief']): ?><p class="dsh-brief"><span class="ai-tag">AI</span> <?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $todo['brief']['text']), 0, 170, '…')) ?></p><?php endif ?>
      <?php if (!$todo['items']): ?><p class="empty">Nic naléhavého – výbor má hotovo.</p><?php else: ?>
      <ul class="dsh-list">
        <?php foreach ($todo['items'] as $it): ?><li class="is-<?= e($it['level']) ?>"><a href="<?= url($it['href']) ?>"><?= e($it['title']) ?></a><span><?= e($LEVEL[$it['level']] ?? '') ?><?= $it['due'] !== '' ? ' · ' . cz_date($it['due']) : '' ?></span></li><?php endforeach ?>
      </ul>
      <?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($money && $money['series'] && $tk): ?>
    <section class="card dsh-card dsh-wide" aria-labelledby="dsh-tk-h">
      <div class="dsh-card-head"><h2 id="dsh-tk-h">Závady za 12 měsíců</h2><a href="<?= url('/admin/zavady') ?>">Závady</a></div>
      <p class="dsh-legend"><span class="dsh-key dsh-key-a"></span> nahlášené <span class="dsh-key dsh-key-b"></span> vyřešené</p>
      <?= dash_bars_svg($tk['series'], 'Závady za 12 měsíců po měsících: nahlášené ' . array_sum(array_column($tk['series'], 'a')) . ', vyřešené ' . array_sum(array_column($tk['series'], 'b')) . '.') ?>
    </section>
    <?php endif ?>

    <?php if ($tk): $ageMax = max(1, max($tk['age'])); ?>
    <section class="card dsh-card" aria-labelledby="dsh-age-h">
      <div class="dsh-card-head"><h2 id="dsh-age-h">Otevřené závady podle stáří</h2></div>
      <?php if (!$tk['open']): ?><p class="empty">Žádná otevřená závada.</p><?php else: ?>
      <ul class="dsh-meters">
        <?php foreach ($tk['age'] as $label => $n): ?><li><span><?= e($label) ?></span><strong><?= (int) $n ?></strong><?= dash_meter_svg(100 * $n / $ageMax, $label . ': ' . $n, $label === 'přes 30 dní' && $n ? 'bad' : '') ?></li><?php endforeach ?>
      </ul>
      <?php endif ?>
      <p class="dsh-foot"><a href="<?= url('/admin/prehled-spravy') ?>">Rychlost reakce a vyřízení</a></p>
    </section>
    <?php endif ?>

    <?php if ($d['upcoming']): ?>
    <section class="card dsh-card" aria-labelledby="dsh-next-h">
      <div class="dsh-card-head"><h2 id="dsh-next-h">Nejbližší termíny</h2><a href="<?= url('/admin/terminy') ?>">Termíny</a></div>
      <ul class="dsh-dates">
        <?php foreach ($d['upcoming'] as $u): ?><li<?= !empty($u['late']) ? ' class="is-late"' : '' ?>><time datetime="<?= e($u['date']) ?>"><b><?= (int) substr($u['date'], 8, 2) ?></b><?= e(DASH_MONTHS[(int) substr($u['date'], 5, 2) - 1]) ?></time><span><?= e($u['title']) ?></span></li><?php endforeach ?>
      </ul>
    </section>
    <?php endif ?>

    <?php if ($inv && ($inv['year_total'] > 0 || $inv['unpaid'])): $catMax = max(1, ...array_map(fn($c) => (float) $c['sum'], $inv['cats'] ?: [['sum' => 1]])); ?>
    <section class="card dsh-card" aria-labelledby="dsh-inv-h">
      <div class="dsh-card-head"><h2 id="dsh-inv-h">Výdaje <?= e($year) ?></h2><a href="<?= url('/admin/vydaje') ?>">Faktury</a></div>
      <p class="dsh-big"><?= e(dash_czk($inv['year_total'])) ?></p>
      <?php if ($inv['cats']): ?><ul class="dsh-meters">
        <?php foreach ($inv['cats'] as $c): ?><li><span><?= e($c['label']) ?></span><strong><?= e(dash_czk((float) $c['sum'])) ?></strong><?= dash_meter_svg(100 * $c['sum'] / $catMax, $c['label'] . ': ' . dash_czk((float) $c['sum'])) ?></li><?php endforeach ?>
      </ul><?php else: ?><p class="empty">Letos zatím žádná faktura.</p><?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($fund && $fund['years']): ?>
    <section class="card dsh-card" aria-labelledby="dsh-fund-h">
      <div class="dsh-card-head"><h2 id="dsh-fund-h">Fond oprav podle plánu</h2><a href="<?= url('/admin/plan-oprav') ?>">Plán oprav</a></div>
      <?= dash_bars_svg(array_map(fn($y) => ['label' => substr($y['label'], 2), 'a' => max(0, $y['v'])], $fund['years']), 'Zůstatek fondu oprav na konci let podle plánu oprav.', fn($v) => dash_czk((float) $v), false) ?>
      <p class="dsh-foot"><?= $fund['negative'] ? 'Podle plánu oprav by fond v roce <strong>' . (int) $fund['negative'] . '</strong> nestačil.' : 'Podle plánu oprav fond stačí na všechny plánované opravy.' ?></p>
    </section>
    <?php endif ?>

    <?php if ($d['water']): ?>
    <section class="card dsh-card" aria-labelledby="dsh-water-h">
      <div class="dsh-card-head"><h2 id="dsh-water-h">Spotřeba vody v domě</h2><a href="<?= url('/admin/odecty') ?>">Odečty</a></div>
      <?= dash_bars_svg($d['water']['series'], 'Spotřeba studené a teplé vody v domě po měsících v m³.', fn($v) => str_replace('.', ',', (string) $v) . ' m³', false) ?>
      <p class="dsh-foot">m³ studené a teplé vody za uzavřené měsíce<?= $d['water']['alerts'] ? ' · <a href="' . url('/admin/odecty/upozorneni') . '">neobvyklá spotřeba: ' . (int) $d['water']['alerts'] . '</a>' : '' ?></p>
    </section>
    <?php endif ?>

    <?php if ($d['polls']): ?>
    <section class="card dsh-card" aria-labelledby="dsh-poll-h">
      <div class="dsh-card-head"><h2 id="dsh-poll-h">Hlasování</h2><a href="<?= url('/admin/hlasovani') ?>">Vše</a></div>
      <ul class="dsh-meters">
        <?php foreach ($d['polls'] as $p): ?><li><span><a href="<?= url('/admin/hlasovani/' . $p['id']) ?>"><?= e($p['title']) ?></a></span><strong><?= $p['state'] === 'open' ? (int) round($p['turnout']) . ' %' : 'naplánováno' ?></strong><?= $p['state'] === 'open' ? dash_meter_svg($p['turnout'], 'Účast ' . round($p['turnout']) . ' %') : '' ?></li><?php endforeach ?>
      </ul>
      <p class="dsh-foot">Účast podle podílů, do <?= e(cz_date(substr($d['polls'][0]['closes'], 0, 10))) ?></p>
    </section>
    <?php endif ?>

    <?php if ($ppl): ?>
    <section class="card dsh-card" aria-labelledby="dsh-ppl-h">
      <div class="dsh-card-head"><h2 id="dsh-ppl-h">Lidé</h2><a href="<?= url('/admin/uzivatele') ?>">Uživatelé</a></div>
      <?php if ($ppl['units']): ?><p class="dsh-row"><span>Jednotky s účtem</span><strong><?= (int) $ppl['covered'] ?> / <?= (int) $ppl['units'] ?></strong></p><?= dash_meter_svg(100 * $ppl['covered'] / $ppl['units'], 'Jednotky s účtem: ' . $ppl['covered'] . ' z ' . $ppl['units']) ?><?php endif ?>
      <p class="dsh-row"><span>Aktivní účty</span><strong><?= (int) $ppl['accounts'] ?></strong></p>
      <p class="dsh-row"><span>Přihlášení za 30 dní</span><strong><?= (int) $ppl['active30'] ?></strong></p>
      <?php if ($ppl['invites']): ?><p class="dsh-row"><span>Nepřijaté pozvánky</span><strong><?= (int) $ppl['invites'] ?></strong></p><?php endif ?>
      <?php if ($ppl['join']): ?><p class="dsh-row"><a href="<?= url('/admin/uzivatele/zadosti') ?>">Žádosti o přiřazení k jednotce</a><strong><?= (int) $ppl['join'] ?></strong></p><?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($d['comms']): $cm = $d['comms']; ?>
    <section class="card dsh-card" aria-labelledby="dsh-com-h">
      <div class="dsh-card-head"><h2 id="dsh-com-h">Komunikace za 90 dní</h2><a href="<?= url('/admin/zpravy') ?>">E-maily</a></div>
      <p class="dsh-row"><span>Aktuality</span><strong><?= (int) $cm['posts'] ?></strong></p>
      <p class="dsh-row"><span>Rozeslané e-maily</span><strong><?= (int) $cm['mailings'] ?><?= $cm['sent'] ? ' (' . $num($cm['sent']) . ' adresátů)' : '' ?></strong></p>
      <?php if ($cm['open'] !== null): ?><p class="dsh-row"><span>Otevřeno</span><strong><?= (int) $cm['open'] ?> %</strong></p><?= dash_meter_svg((float) $cm['open'], 'Otevřeno ' . $cm['open'] . ' % e-mailů') ?><?php endif ?>
      <p class="dsh-foot"><?= $cm['last_post'] ? 'Poslední aktualita ' . cz_date(substr($cm['last_post'], 0, 10)) . '.' : 'Zatím žádná aktualita.' ?> <a href="<?= url('/admin/aktuality/nova') ?>">Napsat</a></p>
    </section>
    <?php endif ?>

    <?php if ($d['tasks']): $ts = $d['tasks']; ?>
    <section class="card dsh-card" aria-labelledby="dsh-task-h">
      <div class="dsh-card-head"><h2 id="dsh-task-h">Výbor</h2><a href="<?= url('/admin/ukoly') ?>">Úkoly</a></div>
      <p class="dsh-row"><span>Otevřené úkoly</span><strong><?= (int) $ts['open'] ?></strong></p>
      <p class="dsh-row<?= $ts['late'] ? ' is-bad' : '' ?>"><span>Po termínu</span><strong><?= (int) $ts['late'] ?></strong></p>
      <p class="dsh-row"><span>Moje</span><strong><?= (int) $ts['mine'] ?></strong></p>
      <?php if ($ts['meeting']): ?><p class="dsh-foot">Příští schůze výboru <a href="<?= url('/admin/schuze-vyboru/' . (int) $ts['meeting']['id']) ?>"><?= e(cz_date((string) $ts['meeting']['meet_date'])) ?></a></p><?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($d['ai']): $ai = $d['ai']; ?>
    <section class="card dsh-card" aria-labelledby="dsh-ai-h">
      <div class="dsh-card-head"><h2 id="dsh-ai-h"><span class="ai-tag">AI</span> Pomocník tento měsíc</h2><a href="<?= url('/admin/nastaveni#ai') ?>">Nastavení</a></div>
      <p class="dsh-row"><span>Použito</span><strong><?= (int) $ai['used'] ?><?= $ai['limit'] ? ' z ' . (int) $ai['limit'] : '' ?></strong></p>
      <?php if ($ai['limit']): ?><?= dash_meter_svg(100 * $ai['used'] / $ai['limit'], 'Použito ' . $ai['used'] . ' z ' . $ai['limit'], $ai['used'] >= $ai['limit'] ? 'bad' : '') ?><?php endif ?>
      <?php if ($ai['credits']): ?><p class="dsh-row"><span>Dokoupené kredity</span><strong><?= (int) $ai['credits'] ?></strong></p><?php endif ?>
      <p class="dsh-foot"><a href="<?= url('/admin/predplatne#ai-kredity') ?>">Dokoupit kredity</a></p>
    </section>
    <?php endif ?>
  </div>
</section>
