<?php $demoSimple = function_exists('demo_simple') && demo_simple();   /* ukázka pro zájemce: jen co čeká, čísla a grafy až s celým menu (app/ext/ukazka_lib.php) */ ?>
<div class="wrap page">
  <header class="page-head dsh-head"><h1>Přehled</h1><p class="lead"><?php if ($demoSimple): ?>Co teď čeká na výbor. Klepnutím otevřete podrobnosti.<?php else: ?>Stav domu <?= e(site('title')) ?> k <?= cz_date($dash['today']) ?>: co čeká na výbor a stav domu v číslech. Klepnutím na kartu otevřete podrobnosti.<?php endif ?></p></header>
  <?php /* Rychlé akce jsou nahoře (12/2026); seznam úkolů je jen jeden – Co čeká (z Co je potřeba), nic se tu neopakuje. */ ?>
  <?php if (!$demoSimple): ?>
  <div class="actions dsh-actions">
    <a class="btn" href="<?= url('/admin/aktuality/nova') ?>">+ Nová aktualita</a>
    <a class="btn btn-ghost" href="<?= url('/admin/zpravy/nova') ?>">+ Zpráva e-mailem</a>
    <a class="btn btn-ghost" href="<?= url('/admin/dokumenty/novy') ?>">+ Nahrát dokument</a>
    <a class="btn btn-ghost" href="<?= url('/admin/uzivatele/novy') ?>">+ Přidat obyvatele</a>
    <a class="btn btn-ghost" href="<?= url('/admin/zaloha') ?>">Stáhnout zálohu</a>
  </div>
  <?php endif ?>
  <?php $kokpit = function_exists('kokpit') ? dash_try(fn() => kokpit($dash['today'])) : null; ?>
  <div class="flash flash-error" id="storage-probe" data-probe="<?= e(json_encode([url('/storage/.gitkeep'), url('/app/schema.sql'), url('/tools/import-webnode.php')])) ?>" hidden>Pozor: server zpřístupňuje vnitřní soubory webu (složky app, storage nebo tools jsou čitelné zvenku). Soubor .htaccess na tomto hostingu nefunguje – obraťte se na poskytovatele hostingu, než web začnete používat.</div>
  <?php if (plan_managed() && ($pt = plan_tenant()) && (int) $pt['partner_id'] && $pt['partner_status'] === 'pending' && ($pp = partner_row((int) $pt['partner_id']))): ?><div class="flash flash-info">Správcovská firma <strong><?= e($pp['name']) ?></strong> žádá o přístup k administraci webu. <a href="<?= url('/admin/spravce-domu') ?>">Schválit nebo odmítnout</a></div><?php endif ?>
  <?php if (!empty($_SESSION['partner']) || !empty($GLOBALS['DEMO'])): ?><?php elseif (user()['totp_enabled'] == 0): if (!dash_hidden('2fa')): ?><div class="flash flash-info dash-notice"><span>Váš účet správce webu chrání jen heslo. <a href="<?= url('/muj-ucet#overeni') ?>">Zapněte si dvoufázové ověření</a> – trvá to dvě minuty.</span><?= dash_hide_form('2fa') ?></div><?php endif ?>
  <?php elseif ($adminsWithout2fa): ?><div class="flash flash-info">Správců bez dvoufázového ověření: <?= $adminsWithout2fa ?>. Požádejte je, ať si ho zapnou ve svém účtu.</div><?php endif ?>
  <?php if ($failed24 >= 20): ?><div class="flash flash-error">Za posledních 24 hodin bylo <?= $failed24 ?> neúspěšných pokusů o přihlášení. Podívejte se do <a href="<?= url('/admin/zaznamy?jen-problemy') ?>">Záznamů</a>.</div><?php endif ?>
  <?php $revSig = implode('|', array_map(fn($m) => $m['id'] . ':' . $m['next_date'], $maintenanceDue)); if ($maintenanceDue && !$kokpit && !dash_hidden('revize', $revSig)): /* s Co čeká jsou revize tam */ ?><div class="flash flash-<?= maintenance_state($maintenanceDue[0]['next_date']) === 'overdue' ? 'error' : 'info' ?> dash-notice"><span>Blíží se termín revize: <?= e(implode('; ', array_map(fn($m) => $m['title'] . ' (' . cz_date($m['next_date']) . (maintenance_state($m['next_date']) === 'overdue' ? ', po termínu' : '') . ')', $maintenanceDue))) ?>. <a href="<?= url('/admin/revize') ?>">Otevřít revize</a></span><?= dash_hide_form('revize', $revSig) ?></div><?php endif ?>
  <?php if (function_exists('novinky_unseen_for') && empty($_SESSION['partner']) && empty($GLOBALS['DEMO']) && ($nvN = novinky_unseen_for(user())) > 0): ?><div class="flash flash-info">Co je nového: <?= $nvN ?> <?= $nvN === 1 ? 'nová verze' : ($nvN <= 4 ? 'nové verze' : 'nových verzí') ?> služby od Vaší poslední návštěvy. <a href="<?= url('/admin/novinky') ?>">Zobrazit novinky</a></div><?php endif ?>
  <?php foreach ((array) ($GLOBALS['EXT_DASHBOARD'] ?? []) as $extDash) { if (!in_array($extDash, $kokpit ? ['ap_dashboard_html', 'fio_dashboard_html', 'revf_dashboard_html', 'cin_dashboard_html'] : ['ap_dashboard_html', 'revf_dashboard_html'], true)) { echo $extDash(); } }   // autopilot, nálezy a chybějící potvrzení prací jsou v Co čeká   // upozornění modulů (app/ext: $GLOBALS['EXT_DASHBOARD'][] = funkce vracející HTML) ?>
  <?php if (plan_managed() && ($bs = $GLOBALS['BILLING'] ?? null) && $bs['mode'] !== 'free'): $activeTrials = array_filter(plan_trials(), fn($tr) => $tr['ends'] >= date('Y-m-d') && plan_state($tr['feature']) === 'trial'); ?>
  <p class="plan-line">Edice <strong><?= e(EDITIONS[$bs['edition']]) ?></strong><?= match ($bs['mode']) { 'paid' => ' · zaplaceno do ' . cz_date($bs['until']), 'trial' => ' · na zkoušku do ' . cz_date($bs['until']), 'grace' => ' · předplatné skončilo ' . cz_date($bs['until']), default => ' · bez časového omezení' } ?><?php foreach ($activeTrials as $tr): ?> · zkouška „<?= e(PLAN_FEATURES[$tr['feature']][1]) ?>“ do <?= cz_date($tr['ends']) ?><?php endforeach ?>
    <?= shop_link(url('/admin/predplatne'), 'Předplatné a limity', '· ') ?><?= edition_trial_link(' · ') ?></p>
  <?php endif ?>
  <?php if (!$kokpit && ($ct = count(cadastre_todo()))): /* s Co čeká jsou tam */ ?><div class="flash flash-info">Po importu z katastru zbývá ověřit <?= $ct ?> <?= $ct === 1 ? 'věc' : ($ct < 5 ? 'věci' : 'věcí') ?> (společné podíly více jednotek). <a href="<?= url('/admin/jednotky') ?>#k-overeni">Zobrazit a ověřit</a></div><?php endif ?>
  <?php if (!$kokpit && ($jp = join_pending_count())): ?><div class="flash flash-info">Žádosti o přiřazení k jednotce čekají na schválení: <?= $jp ?>. <a href="<?= url('/admin/uzivatele/zadosti') ?>">Ověřit a schválit</a></div><?php endif ?>
  <?= edition_trial_offer(plan_managed() ? plan_tenant() : null, true) ?>
  <?php if ($kokpit): require __DIR__ . '/_kokpit.php'; ?>
  <?php if (!$demoSimple): ?><h2 class="kok-stats-h">Stav domu v číslech</h2><?php endif ?>
  <?php endif ?>
  <?php if (!$demoSimple): require __DIR__ . '/_dash.php'; else: ?>
  <?php if (demo_tour_events()): ?><div class="card demo-tour-card"><h2>Jak proběhne shromáždění</h2><p class="muted">Čtyři zastavení od pozvánky po hotový zápis.</p><p><a class="btn" href="<?= e(demo_tour_link(1)) ?>">Ukázat</a></p></div><?php endif ?>
  <p class="demo-menu-all"><a href="<?= url('/ukazka/vse') ?>">Zobrazit všechny funkce, čísla a grafy</a></p>
  <?php endif ?>
  <?php /* Průvodce nastavením je od 12/2026 jako sekce Nastavení webu na stránce Co je potřeba. */ ?>
  <?php // Karta „Vyzkoušejte“ (tipy na funkce) je od 12/2026 pryč: působila jako odkazy na návod. Nové funkce ukazují Novinky (/admin/novinky). ?>
  <?php if ($external): ?>
  <div class="card card-soft">
    <h2>Převod souborů ze starého webu</h2>
    <p><?= $external ?> dokumentů zatím odkazuje na soubory uložené na původním webu (Webnode). Než starý web zrušíte, stáhněte je sem – jinak odkazy přestanou fungovat.</p>
    <form method="post" action="<?= url('/admin/import') ?>"><?= csrf_field() ?><button class="btn" type="submit">Stáhnout dalších 15 souborů</button></form>
  </div>
  <?php endif ?>
  <?php /* Zvažované funkce jsou jen na stránce Předplatné (12/2026). */ ?>
</div>
