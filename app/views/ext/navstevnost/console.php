<?php /* Návštěvnost webu služby: $days, $v (visits_summary) */
$srcLabel = fn(string $s) => ['přímo' => 'přímo (bez odkazu, záložka, e-mail, aplikace)', 'web domu' => 'z webu domu (odkaz z webu existujícího SVJ)', 'web' => 'z vlastních stránek'][$s] ?? $s; ?>
<div class="wrap page">
  <?php $statsLead = 'Kolikrát si lidé zobrazili stránky webu služby a odkud přišli; níže zvlášť používání webů jednotlivých domů. Bez cookies a bez IP adres – ukládají se jen součty za den, stránku a zdroj, proto web nepotřebuje souhlasovou lištu. Roboti a Vaše vlastní návštěvy se nepočítají.'; $statsDays = $days; $statsPath = '/navstevnost'; require __DIR__ . '/../../platform/_stats_head.php'; ?>
  <?php if (!$v['total']): ?><p class="empty">Za zvolené období zatím žádné návštěvy. Počítá se od nasazení počítadla (prosinec 2026).</p><?php else: ?>
  <ul class="stats-kpi">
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
  <p class="hint">Počítají se zobrazení stránek, ne jednotliví lidé: kdo stránku otevře dvakrát, započítá se dvakrát. Bez cookies je jednotlivé kroky nejde spojit s konkrétním člověkem.<?= $f['partial'] ? ' Krok „Vyplnili společenství“ se počítá teprve od ' . e(cz_date(VISIT_FUNNEL_SINCE)) . ', za dřívější dny je u něj méně, než bylo.' : '' ?></p>
  <?php $o ??= signup_stats_summary($days); $nf2 = fn(int $n) => number_format($n, 0, ',', ' '); ?>
  <h3>Co se kolem registrace děje</h3>
  <ul class="stats-kpi">
    <li><strong><?= $nf2($o['demo_total']) ?></strong> vstupů do ukázky<?php if ($o['demo']): ?> <small class="muted">(<?= e(implode(', ', array_map(fn($d) => $d['n'] . ' ' . $d['label'], $o['demo']))) ?>)</small><?php endif ?></li>
    <li><strong><?= $nf2($o['leads']) ?></strong> kontaktů „Ozvěte se mi“ <small class="muted">(v <a href="<?= url('/obchod') ?>">Obchodu</a>)</small></li>
    <?php if (!empty($o['previews'])): ?><li>Náhled webu podle IČO na úvodní stránce: <strong><?= $nf2($o['previews']) ?></strong> zobrazení, <strong><?= $nf2($o['preview_signups'] ?? 0) ?></strong> pokračovalo do registrace, <strong><?= $nf2($o['preview_demos'] ?? 0) ?></strong> do ukázky se svým názvem</li><?php endif ?>
    <?php foreach ($o['offers'] ?? [] as $of): ?><li>Nabídka „<?= e($of['label']) ?>“: <strong><?= $nf2($of['clicks']) ?></strong> prokliků do registrace, <strong><?= $nf2($of['sites']) ?></strong> založených webů</li><?php endforeach ?>
  </ul>
  <?php if ($o['reasons']): ?><p><strong>Co lidi zastavilo:</strong> <?= e(implode(' · ', array_map(fn($r) => $r['label'] . ' ' . $r['n'] . '×', $o['reasons']))) ?></p><?php endif ?>
  <?php if ($o['texts']): ?><details><summary>Co k tomu napsali (posledních <?= count($o['texts']) ?>)</summary><ul>
    <?php foreach ($o['texts'] as $t): ?><li><small class="muted"><?= e(cz_date($t['day'])) ?> · <?= e(SIGNUP_STOP_REASONS[$t['reason']] ?? $t['reason']) ?>:</small> <?= e($t['text']) ?></li><?php endforeach ?>
  </ul></details><?php endif ?>
  <?php if ($o['errors']): ?><p><strong>Chyby ve formuláři registrace:</strong> <?= e(implode(' · ', array_map(fn($r) => $r['label'] . ' ' . $r['n'] . '×', $o['errors']))) ?></p><?php endif ?>
  <?php if (!$o['reasons'] && !$o['errors'] && !$o['demo_total'] && !$o['leads']): ?><p class="muted">Zatím nic – počítá se od prosince 2026.</p><?php endif ?>
  <p class="hint">Chyby počítá jen server; co hlídá prohlížeč sám (nevyplněné povinné pole), se nezapíše. Důvody odchodu jsou anonymní a nedají se spojit s konkrétním návštěvníkem.</p>
  <h2>Odkud lidé přišli</h2>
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
  <p class="hint">Odkaz s <code>?utm_source=nazev</code> (např. <code>spolecnyweb.cz/?utm_source=letak</code>) se v přehledu ukáže jako zdroj „letak“ – hodí se pro letáky, e-maily a příspěvky, kde prohlížeč odkazující stránku neposílá. Příspěvek bez odkazu se nepozná: kdo web dohledá, přijde „přímo“ nebo z vyhledávače.</p>
</div>
