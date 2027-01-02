<?php /* Návštěvnost webu služby: $days, $v (visits_summary) */
$srcLabel = 'visit_source_label'; $p ??= visitors_summary($days); $links ??= campaign_list($days); $nfp = fn($n) => number_format((float) $n, 0, ',', ' '); $lidi = fn(int $n) => $n === 1 ? 'člověk' : ($n >= 2 && $n <= 4 ? 'lidé' : 'lidí'); ?>
<div class="wrap page">
  <?php $statsLead = 'Kolik lidí přišlo na web služby, odkud, co si prohlédli a jak daleko došli v registraci; níže zvlášť používání webů jednotlivých domů. Bez cookies: návštěvu jednoho dne poznáme podle otisku, který se každý den mění, IP adresy se neukládají. Počítá jen server, bez skriptu v prohlížeči, aby nebyla potřeba lišta se souhlasem. Většina robotů a Vaše vlastní návštěvy se nepočítají, část robotů ale v číslech zůstává.' . (($v['clean_since'] ?? '') !== '' ? ' Od ' . cz_date($v['clean_since']) . ' jsou čísla přesnější. Starší dny obsahují robotů víc, cesta k registraci je proto vynechává.' : ''); $statsDays = $days; $statsPath = '/navstevnost'; require __DIR__ . '/../../platform/_stats_head.php'; ?>
  <?php if (!$v['total']): ?><p class="empty">Za zvolené období zatím žádné návštěvy. Počítá se od nasazení počítadla (prosinec 2026).</p><?php else: ?>
  <ul class="stats-kpi">
    <?php if ($p['n']): ?><li><strong><?= $nfp($p['n']) ?></strong> <?= $lidi($p['n']) ?> <small class="muted">(návštěvníci za den)</small></li>
    <li><strong><?= e(str_replace('.', ',', (string) $p['pages'])) ?></strong> průměrně stránek na návštěvu</li>
    <li><strong><?= $nfp(round($p['bounce'] / $p['n'] * 100)) ?> %</strong> odešlo po první stránce</li><?php endif ?>
    <li><strong><?= number_format($v['total'], 0, ',', ' ') ?></strong> zobrazení stránek</li>
    <li><strong><?= number_format($v['entries'], 0, ',', ' ') ?></strong> příchodů na web (první stránka návštěvy)</li>
  </ul>
  <?php $mf = $mf ?? marketing_funnel($days); $mnum = fn($x) => str_replace('.', ',', (string) $x); ?>
  <h2>Cesta od návštěvy k platícímu zákazníkovi</h2>
  <p class="mfunnel-verdict"><?= e(implode(' ', $mf['verdict'])) ?></p>
  <ol class="mfunnel" aria-label="Marketingový trychtýř">
    <?php foreach ($mf['stages'] as $i => $st): ?>
    <li class="mfunnel-row<?= $st['leak'] ? ' is-leak' : '' ?><?= $st['period'] ? '' : ' is-now' ?>">
      <span class="mfunnel-name"><strong><?= e($st['name']) ?></strong><small><?= e($st['what']) ?> · <?= $st['period'] ? 'za ' . (int) $days . ' dní' : 'právě teď' ?></small></span>
      <span class="mfunnel-n"><?= number_format($st['n'], 0, ',', ' ') ?></span>
      <span class="mfunnel-bar"><svg viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="mfunnel-track" x="0" y="4.6" width="100" height="0.8"/><?php if ($st['n'] > 0): ?><rect class="mfunnel-fill mfunnel-s<?= $i ?>" x="<?= e((string) round((100 - $st['width']) / 2, 2)) ?>" y="0" width="<?= e((string) $st['width']) ?>" height="10" rx="1.2"/><?php endif ?></svg></span>
      <span class="mfunnel-note"><?php if ($st['of_prev'] !== null): ?>pokračovalo <strong><?= e($mnum($st['of_prev'])) ?> %</strong> z předchozí fáze<?= $st['lost'] ? ', odpadlo ' . number_format($st['lost'], 0, ',', ' ') : '' ?><?= $st['leak'] ? ' · <strong class="mfunnel-leak">tady ztrácíme nejvíc</strong>' : '' ?><?php elseif (!$st['period']): ?>stav dnes, nesrovnává se s obdobím<?php elseif ($i === 0): ?>začátek cesty<?php else: ?>–<?php endif ?></span>
    </li>
    <?php endforeach ?>
  </ol>
  <?php if ($mf['small']): ?><p class="hint">Čísel je zatím málo (méně než 100 příchodů), procenta proto berte s rezervou.</p><?php endif ?>
  <details class="mfunnel-detail"><summary>Kde lidé odpadají: stejná čísla v tabulce</summary>
  <ol class="stats-funnel">
    <?php foreach ($f['steps'] as $i => $s): ?>
    <li<?= $f['leak'] === $i ? ' class="is-leak"' : '' ?>>
      <span class="stats-funnel-n"><?= number_format($s['n'], 0, ',', ' ') ?></span>
      <span class="stats-funnel-label"><strong><?= e($s['label']) ?></strong> <small class="muted"><?= e($s['hint']) ?></small></span>
      <?php if ($i): ?><span class="stats-funnel-pct"><?= $s['pct'] === null ? '–' : e(str_replace('.', ',', (string) $s['pct'])) . ' % z předchozího' ?><?= $s['lost'] ? ' · odpadlo ' . number_format($s['lost'], 0, ',', ' ') : '' ?><?= $f['leak'] === $i ? ' · <strong>tady ztrácíme nejvíc</strong>' : '' ?></span><?php endif ?>
    </li>
    <?php endforeach ?>
  </ol>
  </details>
  <?php if (!empty($mf['people'])): ?><p class="hint">Fáze Návštěvníci, Zájem a Rozhodnutí počítají lidi: kdo stránku otevře dvakrát týž den, započítá se jednou. Člověka, který přijde jiný den nebo z jiného zařízení, započítáme znovu.<?= !empty($mf['since']) ? ' Lidi počítáme od ' . e(cz_date($mf['since'])) . '; čísla v trychtýři jsou proto za dny od tohoto data.' : '' ?> Tabulka „Kde lidé odpadají“ ukazuje zobrazení stránek.</p>
  <?php else: ?>  <p class="hint">Počítají se zobrazení stránek, ne jednotliví lidé: kdo stránku otevře dvakrát, započítá se dvakrát. Bez cookies je jednotlivé kroky nejde spojit s konkrétním člověkem.<?= $f['partial'] ? ' Krok „Vyplnili společenství“ se počítá teprve od ' . e(cz_date(VISIT_FUNNEL_SINCE)) . ', za dřívější dny je u něj méně, než bylo.' : '' ?></p><?php endif ?>
  <?php $o ??= signup_stats_summary($days); $nf2 = fn(int $n) => number_format($n, 0, ',', ' '); ?>
  <h3>Co se kolem registrace děje</h3>
  <ul class="stats-kpi">
    <li><strong><?= $nf2($o['demo_total']) ?></strong> vstupů do ukázky<?php if ($o['demo']): ?> <small class="muted">(<?= e(implode(', ', array_map(fn($d) => $d['n'] . ' ' . $d['label'], $o['demo']))) ?>)</small><?php endif ?><?php if ($o['demo_tour']): ?> · <?= e(implode(', ', array_map(fn($d) => $d['n'] . ' ' . $d['label'], $o['demo_tour']))) ?><?php endif ?>. <small class="muted">Jen lidé, od <?= e(cz_date($o['demo_since'])) ?>.</small></li>
    <li><strong><?= $nf2($o['leads']) ?></strong> kontaktů „Ozvěte se mi“ <small class="muted">(v <a href="<?= url('/obchod') ?>">Obchodu</a>)</small></li>
    <?php if (!empty($o['previews'])): ?><li>Náhled webu podle IČO na úvodní stránce: <strong><?= $nf2($o['previews']) ?></strong> zobrazení, <strong><?= $nf2($o['preview_signups'] ?? 0) ?></strong> pokračovalo do registrace, <strong><?= $nf2($o['preview_demos'] ?? 0) ?></strong> do ukázky se svým názvem</li><?php endif ?>
    <?php foreach ($o['offers'] ?? [] as $of): ?><li>Nabídka „<?= e($of['label']) ?>“: <strong><?= $nf2($of['clicks']) ?></strong> prokliků do registrace, <strong><?= $nf2($of['sites']) ?></strong> založených webů</li><?php endforeach ?>
  </ul>
  <?php $k1 = $o['step1'] ?? []; /* 'step1' – krok 1 registrace (návrh #57) */ if (array_sum(array_column($k1, 'n'))): ?>
  <h3>Krok 1 registrace: Najděte své SVJ</h3>
  <table class="table stats-step1"><thead><tr><th>Co se stalo</th><th class="num">Kolikrát</th></tr></thead><tbody>
    <?php foreach ($k1 as $r): ?><tr><td data-label="Co se stalo"><?= e($r['label']) ?></td><td data-label="Kolikrát" class="num"><?= $nf2($r['n']) ?></td></tr><?php endforeach ?>
  </tbody></table>
  <p class="hint">Jen součty, bez hledaného textu a bez IČO. „Odeslali hledání“ zahrnuje i hledání bez výsledku a s chybou ARES; „Potvrdili svůj dům“ je klepnutí na tlačítko pod náhledem domu. Počítá se od 24. 12. 2026.</p>
  <?php endif ?>
  <?php if ($o['reasons']): ?><p><strong>Co lidi zastavilo:</strong> <?= e(implode(' · ', array_map(fn($r) => $r['label'] . ' ' . $r['n'] . '×', $o['reasons']))) ?></p><?php endif ?>
  <?php if ($o['texts']): ?><details><summary>Co k tomu napsali (posledních <?= count($o['texts']) ?>)</summary><ul>
    <?php foreach ($o['texts'] as $t): ?><li><small class="muted"><?= e(cz_date($t['day'])) ?> · <?= e(SIGNUP_STOP_REASONS[$t['reason']] ?? $t['reason']) ?>:</small> <?= e($t['text']) ?></li><?php endforeach ?>
  </ul></details><?php endif ?>
  <?php if ($o['errors']): ?><p><strong>Chyby ve formuláři registrace:</strong> <?= e(implode(' · ', array_map(fn($r) => $r['label'] . ' ' . $r['n'] . '×', $o['errors']))) ?></p><?php endif ?>
  <?php if (!$o['reasons'] && !$o['errors'] && !$o['demo_total'] && !$o['leads']): ?><p class="muted">Zatím nic – počítá se od prosince 2026.</p><?php endif ?>
  <p class="hint">Chyby počítá jen server; co hlídá prohlížeč sám (nevyplněné povinné pole), se nezapíše. Důvody odchodu jsou anonymní a nedají se spojit s konkrétním návštěvníkem.</p>
  <?php if ($p['n']): ?>
  <h2>Odkud lidé chodí a jak daleko dojdou</h2>
  <div class="table-scroll"><table class="table"><thead><tr><th>Zdroj</th><th class="t-num">Lidé</th><th class="t-num">Stránek na návštěvu</th><th class="t-num">Otevřeli registraci</th><th class="t-num">Vyplnili společenství</th><th class="t-num">Založili web</th></tr></thead><tbody>
    <?php foreach ($p['sources'] as $r): ?><tr><td data-label="Zdroj"><?= e($srcLabel($r['source'])) ?></td><td class="t-num" data-label="Lidé"><?= (int) $r['n'] ?></td><td class="t-num" data-label="Stránek na návštěvu"><?= e(str_replace('.', ',', (string) $r['pages'])) ?></td><td class="t-num" data-label="Otevřeli registraci"><?= (int) $r['reg'] ?></td><td class="t-num" data-label="Vyplnili společenství"><?= (int) $r['form'] ?></td><td class="t-num" data-label="Založili web"><?= (int) $r['web'] ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <p class="hint">„Založili web“ započítáme, když člověk web založí týž den a ze stejného prohlížeče, ve kterém přišel; kdo se vrátí jindy, u zdroje chybí. Zdroj každého nového webu najdete i v jeho detailu v konzoli.</p>
  <?php if ($p['exits']): ?><h3>Kde odcházejí ti, kdo registraci neotevřeli</h3>
  <div class="table-scroll"><table class="table"><thead><tr><th>Poslední stránka</th><th class="t-num">Lidé</th></tr></thead><tbody>
    <?php foreach ($p['exits'] as $r): ?><tr><td data-label="Poslední stránka"><a href="<?= e(platform_url($r['path'])) ?>"><?= e($r['path']) ?></a></td><td class="t-num" data-label="Lidé"><?= (int) $r['n'] ?></td></tr><?php endforeach ?>
  </tbody></table></div><?php endif ?>
  <?php if ($p['paths']): ?><h3>Cesty webem k registraci</h3>
  <ul class="stats-paths"><?php foreach ($p['paths'] as $trail => $n): ?><li><strong><?= (int) $n ?>×</strong> <?= e($trail) ?></li><?php endforeach ?></ul>
  <p class="hint">Stránky, které si lidé prohlédli, než otevřeli registraci (nejvýš <?= VISITOR_TRAIL_MAX ?> za den).</p><?php endif ?>
  <?php endif ?>
  <h2>Odkud lidé přišli <small class="muted">(zobrazení stránek)</small></h2>
  <div class="table-scroll"><table class="table"><thead><tr><th>Zdroj</th><th>Příchody</th><th>Naposledy</th></tr></thead><tbody>
    <?php foreach ($v['sources'] as $r): ?><tr><td data-label="Zdroj"><?= e($srcLabel($r['source'])) ?></td><td data-label="Příchody"><?= (int) $r['n'] ?></td><td data-label="Naposledy"><?= e(cz_date($r['last'])) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <?php if ($v['landings']): ?><details><summary>Na kterou stránku přišli z odkazů</summary><table class="table"><thead><tr><th>Zdroj</th><th>Stránka</th><th>Příchody</th></tr></thead><tbody>
    <?php foreach ($v['landings'] as $r): ?><tr><td data-label="Zdroj"><?= e($r['source']) ?></td><td data-label="Stránka"><a href="<?= e(platform_url($r['path'])) ?>"><?= e($r['path']) ?></a></td><td data-label="Příchody"><?= (int) $r['n'] ?></td></tr><?php endforeach ?>
  </tbody></table></details><?php endif ?>
  <h2>Nejčtenější stránky</h2>
  <div class="table-scroll"><table class="table"><thead><tr><th>Stránka</th><th>Zobrazení</th></tr></thead><tbody>
    <?php foreach ($v['pages'] as $r): ?><tr><td data-label="Stránka"><a href="<?= e(platform_url($r['path'])) ?>"><?= e($r['path']) ?></a></td><td data-label="Zobrazení"><?= (int) $r['n'] ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <h2>Po dnech</h2>
  <div class="table-scroll"><table class="table"><thead><tr><th>Den</th><th>Zobrazení</th><th>Příchody</th></tr></thead><tbody>
    <?php foreach ($v['days'] as $r): ?><tr><td data-label="Den"><?= e(cz_date($r['day'])) ?></td><td data-label="Zobrazení"><?= (int) $r['n'] ?></td><td data-label="Příchody"><?= (int) $r['entries'] ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
  <h2>Weby domů</h2>
  <?php $nf = fn(int $n) => number_format($n, 0, ',', ' '); ?>
  <?php if (!$h['total']): ?><p class="empty">Za zvolené období žádná zobrazení webů domů. Počítá se od prosince 2026.</p><?php else: ?>
  <ul class="stats-kpi">
    <li><strong><?= $nf($h['total']) ?></strong> zobrazení stránek webů domů</li>
    <?php foreach (HOUSE_VISIT_WHO as $k => $label): ?><li><strong><?= $nf($h['tot'][$k]) ?></strong> <?= e($label) ?></li><?php endforeach ?>
  </ul>
  <div class="table-scroll"><table class="table"><thead><tr><th>Dům</th><th>Veřejnost</th><th>Obyvatelé</th><th>Výbor</th><th>Celkem</th><th>Naposledy</th></tr></thead><tbody>
    <?php foreach ($h['rows'] as $r): ?><tr><td data-label="Dům"><?= e($r['name']) ?></td><td data-label="Veřejnost"><?= (int) $r['host'] ?></td><td data-label="Obyvatelé"><?= (int) $r['obyvatel'] ?></td><td data-label="Výbor"><?= (int) $r['vybor'] ?></td><td data-label="Celkem"><?= (int) $r['n'] ?></td><td data-label="Naposledy"><?= e(cz_date($r['last'])) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
  <?php if ($h['quiet']): ?><p class="hint"><?= $nf($h['quiet']) ?> z <?= $nf($h['houses']) ?> aktivních webů domů za období nikdo neotevřel – mohou potřebovat pomoc s rozjezdem.</p><?php endif ?>
  <p class="hint">Weby domů se počítají zvlášť a do čísel webu služby výše se nepřičítají. Veřejnost = nepřihlášení návštěvníci, obyvatelé = přihlášení vlastníci a nájemníci, výbor = správci webu. Podpora provozovatele, ukázkové weby a roboti se nepočítají; zase jen součty za den, bez cookies a IP adres.</p>
  <h2 id="odkazy">Označené odkazy</h2>
  <p>Odkaz na leták, do e-mailu, k partnerovi nebo do příspěvku. Kdo přes něj přijde, započítá se pod jeho názvem – i když prohlížeč nepošle, odkud přišel (QR kód, e-mail, aplikace).</p>
  <form method="post" action="<?= url('/navstevnost/odkazy') ?>" class="form-row stats-link-form"><?= csrf_field() ?>
    <label>Název <input name="label" required minlength="2" maxlength="80" placeholder="např. Leták Brno, prosinec"></label>
    <label>Kam odkaz vede <select name="target"><?php foreach (CAMPAIGN_TARGETS as $tp => $tl): ?><option value="<?= e($tp) ?>"><?= e($tl) ?></option><?php endforeach ?></select></label>
    <button class="btn" type="submit">Vytvořit odkaz</button>
  </form>
  <?php if (!$links): ?><p class="muted">Zatím žádný označený odkaz.</p><?php else: ?>
  <ul class="stats-links">
    <?php foreach ($links as $c): ?>
    <li class="card stats-link">
      <div class="stats-link-head"><strong><?= e($c['label']) ?></strong> <small class="muted">vede na <?= e(CAMPAIGN_TARGETS[$c['target']] ?? $c['target']) ?> · vytvořeno <?= e(cz_date(substr($c['created_at'], 0, 10))) ?></small></div>
      <div class="stats-link-url"><input type="text" readonly value="<?= e($c['url']) ?>" data-select-all aria-label="Odkaz <?= e($c['label']) ?>"><button class="btn btn-small btn-ghost" type="button" data-copy="<?= e($c['url']) ?>">Zkopírovat</button></div>
      <p class="stats-link-n"><strong><?= $nfp($c['people']) ?></strong> <?= $lidi($c['people']) ?> za období · <strong><?= $nfp($c['reg']) ?></strong> otevřelo registraci · <strong><?= $nfp($c['webs']) ?></strong> <?= $c['webs'] === 1 ? 'založený web' : 'založených webů' ?> <small class="muted">(od vytvoření)</small></p>
      <details><summary>QR kód pro leták</summary><div class="stats-link-qr"><?= qr_svg($c['url'], 'QR kód: ' . $c['label']) ?></div></details>
      <form method="post" action="<?= url('/navstevnost/odkazy') ?>"><?= csrf_field() ?><input type="hidden" name="akce" value="smazat"><input type="hidden" name="code" value="<?= e($c['code']) ?>"><button class="link-btn" type="submit" data-confirm="Smazat odkaz <?= e($c['label']) ?>? Lidé, kteří ho mají na letáku, se na web dostanou dál, jen se nezapočítají pod tímto názvem.">Smazat odkaz</button></form>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <p class="hint">Odkaz vlastně jen přidá na konec adresy <code>?utm_source=kód</code>. Stejně funguje i ručně napsaný kód (např. <code>spolecnyweb.cz/?utm_source=letak</code>). Příspěvek bez odkazu se nepozná: kdo web dohledá, přijde „přímo“ nebo z vyhledávače.</p>
</div>
