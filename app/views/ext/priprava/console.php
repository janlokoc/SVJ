<?php /* Konzole → Příprava webů (app/ext/priprava_lib.php). $items = čekající přípravy s kontrolním seznamem, $sent = poslední odeslané, $enter = odkaz pro vstup */
$crawlLabel = ['ceka' => 'čeká na stažení', 'pokracuje' => 'stahuje se po částech', 'hotovo' => 'hotovo', 'chyba' => 'starý web nejde načíst']; ?>
<div class="wrap page">
  <header class="page-head"><h1>Příprava webů</h1>
    <p class="lead">Výbory, které v registraci zvolily „Připravte nám web“. Web už běží skrytý s výborem z rejstříku, havarijními čísly a úvodní aktualitou.
      Doplňte jednotky a stanovy, zkontrolujte dokumenty ze starého webu a pošlete odkaz. Když to do lhůty nestihnete, odkaz odejde sám (bez toho, co chybí).</p></header>
  <?php if (!empty($enter)): ?><div class="flash flash-ok" role="status">Vstup do webu je připravený (platí 2 minuty, jednou): <a class="btn btn-small" href="<?= e($enter['link']) ?>" target="_blank" rel="noopener">Otevřít web <?= e($enter['slug']) ?> s možností úprav</a></div><?php endif ?>
  <?php if (!$items): ?>
    <div class="card"><p>Žádná příprava nečeká. O nové žádosti Vám přijde e-mail<?= pset('contact_email') === '' ? ' – až v Nastavení vyplníte kontaktní e-mail' : '' ?>.</p></div>
  <?php endif ?>
  <div class="prep-list">
  <?php foreach ($items as $p): $t = tenant_row($p['slug']); $late = $p['due_on'] < date('Y-m-d'); ?>
    <section class="card" id="p-<?= e($p['slug']) ?>">
      <h2><?= e($p['name']) ?> <small class="muted"><?= e(tenant_address($p['slug'])) ?></small></h2>
      <p class="prep-meta">Žádost <?= e(cz_datetime($p['requested_at'])) ?> · <?= e($p['person']) ?>, <a href="mailto:<?= e($p['email']) ?>"><?= e($p['email']) ?></a><?= $p['phone'] !== '' ? ', ' . e($p['phone']) : '' ?> · IČO <?= e($p['ico']) ?></p>
      <p class="prep-meta<?= $late ? ' prep-late' : '' ?>">Slíbeno výboru do <?= e(cz_date($p['due_on'])) ?><?= $late ? ' – po termínu' : '' ?> · odkaz odejde sám <?= e(cz_date($p['auto_on'])) ?></p>
      <ul class="prep-check">
        <li class="is-ok"><span class="mark" aria-hidden="true">✓</span> Název, adresa, IČO z ARES; výbor v Kontaktech (<?= (int) $p['c_vybor'] ?>), havarijní čísla a úvodní aktualita – automaticky</li>
        <li class="<?= $p['c_units'] ? 'is-ok' : 'is-todo' ?>"><span class="mark" aria-hidden="true"><?= $p['c_units'] ? '✓' : '☐' ?></span>
          <?= $p['c_units'] ? 'Jednotky: ' . (int) $p['c_units'] : 'Jednotky z katastru' ?> – v <a href="https://nahlizenidokn.cuzk.gov.cz/" target="_blank" rel="noopener">Nahlížení do KN</a> se přihlaste (jinak neukáže vlastníky), najděte dům<?= $t && $t['address'] !== '' ? ' (' . e($t['address']) . ')' : '' ?>, zkopírujte seznam jednotek a ve webu vložte v Jednotky → Import z katastru<?php if ($t): ?> (<a href="<?= e(tenant_url($t, '/admin/napoveda/import-z-katastru')) ?>" target="_blank" rel="noopener">návod</a>)<?php endif ?></li>
        <li class="<?= $p['c_stanovy'] ? 'is-ok' : 'is-todo' ?>"><span class="mark" aria-hidden="true"><?= $p['c_stanovy'] ? '✓' : '☐' ?></span>
          Stanovy – <a href="https://or.justice.cz/ias/ui/rejstrik-$firma?ico=<?= e($p['ico']) ?>" target="_blank" rel="noopener">Sbírka listin podle IČO</a>, stáhněte poslední úplné znění a nahrajte do Dokumentů (Stanovy a smlouvy)</li>
        <?php if ($p['old_web'] !== ''): ?>
        <li class="<?= $p['crawl_status'] === 'hotovo' ? 'is-ok' : 'is-todo' ?>"><span class="mark" aria-hidden="true"><?= $p['crawl_status'] === 'hotovo' ? '✓' : '☐' ?></span>
          Dokumenty ze starého webu <a href="<?= e($p['old_web']) ?>" target="_blank" rel="noopener nofollow"><?= e(preg_replace('~^https?://~', '', $p['old_web'])) ?></a>: <?= e($crawlLabel[$p['crawl_status']] ?? $p['crawl_status']) ?>, staženo <?= (int) $p['c_imported'] ?>
          <?php if (in_array($p['crawl_status'], ['ceka', 'pokracuje', 'chyba'], true)): ?><form method="post" action="<?= url('/priprava/' . $p['slug'] . '/stahnout') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit"><?= $p['crawl_status'] === 'chyba' ? 'Zkusit znovu' : 'Stáhnout teď' ?></button></form><?php endif ?></li>
        <?php endif ?>
      </ul>
      <?php if ($p['c_imported']): ?>
        <details><summary>Stažené dokumenty (<?= (int) $p['c_imported'] ?>) – jsou jen pro přihlášené; ve webu zkontrolujte kategorie a co má být veřejné</summary>
          <ul><?php foreach (prep_imported($p['slug']) as $d): ?><li><?= e($d['title']) ?> <small class="muted">· <?= e(CATEGORIES[$d['category']] ?? $d['category']) ?> · <?= e($d['original_name']) ?></small></li><?php endforeach ?></ul>
        </details>
      <?php endif ?>
      <div class="actions">
        <form method="post" action="<?= url('/priprava/' . $p['slug'] . '/vstup') ?>" class="inline-form"><?= csrf_field() ?><button class="btn" type="submit">Vstoupit a upravit</button></form>
        <form method="post" action="<?= url('/priprava/' . $p['slug'] . '/odeslat') ?>" class="inline-form" data-confirm="Poslat výboru odkaz na první přihlášení? Po odeslání už do webu přes přípravu nevstoupíte."><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Hotovo – poslat odkaz</button></form>
      </div>
    </section>
  <?php endforeach ?>
  </div>
  <?php if ($sent): ?>
  <h2>Naposledy odeslané</h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Dům</th><th>Žádost</th><th>Odkaz odešel</th><th>Kdo</th></tr></thead>
    <tbody><?php foreach ($sent as $p): ?><tr><td data-label="Dům"><a href="<?= url('/svj/' . $p['slug']) ?>"><?= e($p['name']) ?></a></td><td data-label="Žádost"><?= e(cz_datetime($p['requested_at'])) ?></td>
      <td data-label="Odkaz odešel"><?= e(cz_datetime($p['sent_at'])) ?></td><td data-label="Kdo"><?= e($p['sent_by']) ?></td></tr><?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</div>
