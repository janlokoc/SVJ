<?php /* Návštěvnost webu služby: $days, $v (visits_summary) */
$srcLabel = fn(string $s) => ['přímo' => 'přímo (bez odkazu, záložka, e-mail, aplikace)', 'web' => 'z vlastních stránek'][$s] ?? $s; ?>
<div class="wrap page">
  <header class="page-head"><h1>Návštěvnost webu</h1>
    <p class="lead">Kolikrát si lidé zobrazili stránky webu služby a odkud přišli. Bez cookies a bez IP adres – ukládají se jen součty za den, stránku a zdroj, proto web nepotřebuje souhlasovou lištu. Roboti a Vaše vlastní návštěvy (přihlášení v konzoli) se nepočítají.</p></header>
  <p class="chips"><?php foreach ([7 => '7 dní', 30 => '30 dní', 90 => '90 dní', 365 => 'rok'] as $d => $l): ?><a href="<?= url('/navstevnost?dni=' . $d) ?>"<?= $d === $days ? ' aria-current="page"' : '' ?>><?= e($l) ?></a> <?php endforeach ?></p>
  <?php if (!$v['total']): ?><p class="empty">Za zvolené období zatím žádné návštěvy. Počítá se od nasazení počítadla (prosinec 2026).</p><?php else: ?>
  <ul class="visit-stats">
    <li><strong><?= number_format($v['total'], 0, ',', ' ') ?></strong> zobrazení stránek</li>
    <li><strong><?= number_format($v['entries'], 0, ',', ' ') ?></strong> příchodů na web (první stránka návštěvy)</li>
  </ul>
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
  <p class="hint">Odkaz s <code>?utm_source=nazev</code> (např. <code>spolecnyweb.cz/?utm_source=letak</code>) se v přehledu ukáže jako zdroj „letak“ – hodí se pro letáky, e-maily a příspěvky, kde prohlížeč odkazující stránku neposílá. Příspěvek bez odkazu se nepozná: kdo web dohledá, přijde „přímo“ nebo z vyhledávače.</p>
</div>
