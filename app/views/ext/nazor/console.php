<?php $withContact = count(array_filter($rows, fn($r) => $r['contact'] !== '')); ?>
<div class="wrap page">
  <header class="page-head"><h1>Odpovědi na dopisy</h1></header>
  <p class="lead">Co výbory napsaly na stránce <a href="<?= e(platform_url('/nazor')) ?>" target="_blank" rel="noopener">Váš názor</a>, a na krátké otázky, které web klade výborům po založení webu z dopisu.</p>
  <?php if (!$rows): ?><p class="empty">Zatím nikdo neodpověděl. Každá nová odpověď Vám přijde i e-mailem.</p><?php else: ?>
  <ul class="stats-kpi"><li><strong><?= count($rows) ?></strong> <?= count($rows) === 1 ? 'odpověď' : (count($rows) < 5 ? 'odpovědi' : 'odpovědí') ?></li><li><strong><?= $withContact ?></strong> s kontaktem</li></ul>
  <?php foreach ($rows as $r): ?>
  <article class="card">
    <h2 class="h-small"><?= e($r['house'] !== '' ? $r['house'] : 'Dům neuvedený') ?></h2>
    <p class="muted"><?= cz_datetime($r['created_at']) ?><?= $r['contact'] !== '' ? ' · ' . e($r['contact']) : ' · bez kontaktu' ?><?= $r['news'] ? ' · souhlasí s novinkami e-mailem' : '' ?></p>
    <?php foreach (OPINION_QUESTIONS as $k => $q): if ($r[$k] === '') { continue; } ?><p><strong><?= e($q) ?></strong><br><?= nl2br(e($r[$k])) ?></p><?php endforeach ?>
    <form method="post" action="<?= url('/odpovedi/' . (int) $r['id'] . '/smazat') ?>" data-confirm="Smazat tuto odpověď? Vrátit to nejde."><?= csrf_field() ?><button class="link-danger" type="submit">Smazat</button></form>
  </article>
  <?php endforeach ?>
  <p class="hint">Webu založenému z dopisu se poděkování připíše samo. Komu ho chcete dát ručně, pro toho jsou to dva kroky. Premium: Weby domů → dům → Předplatné → edice Premium, „Platí do“ <?= cz_date(date('Y-m-d', strtotime('+' . OPINION_GIFT_MONTHS . ' months'))) ?> (počítáno ode dneška) a „Nastavit do zvoleného data“. Kredit na AI: Obchod a peníze → <a href="<?= url('/kredit') ?>">Kredit služeb</a> → dům, částka <?= OPINION_GIFT_CREDIT ?>, poznámka „poděkování za odpověď“ a „Upravit kredit“. Platba ani faktura tím nevznikne. Odpovědi se po 2 letech samy smažou.</p>
  <?php endif ?>
</div>
