<?php /* Administrace: seznam shromáždění. $upcoming, $past (s 'results', 'minutes', 'notice') */ ?>
<div class="wrap page">
  <?php $none = !$upcoming && !$past; ?>
  <header class="page-head"><h1>Shromáždění</h1>
    <?php if (!$none): ?><p class="lead">Shromáždění vlastníků od pozvánky po zápis. Běžné akce (úklid, odečty, brigády) zůstávají v <a href="<?= url('/admin/terminy') ?>">Termínech</a>. <?= help_link('shromazdeni', 'Celý postup shromáždění') ?></p><?php endif ?>
    <p class="actions"><a class="btn" href="<?= url('/admin/shromazdeni/svolat') ?>">+ Svolat shromáždění</a> <?php if (!$none): ?><a class="btn btn-ghost" href="<?= url('/admin/terminy/novy?druh=shromazdeni') ?>">Jen zapsat termín</a> <a class="btn btn-ghost" href="<?= url('/admin/shromazdeni/skupiny') ?>">Hlasovací karty po skupinách</a> <a class="btn btn-ghost" href="<?= url('/admin/shromazdeni/slouceni') ?>">Sloučení jednotek (byt + garáž)</a><?php endif ?></p></header>

  <?php if ($none): ?><?= empty_state(['icon' => 'user', 'title' => 'Tady budou shromáždění vlastníků', 'text' => 'Web Vás provede od pozvánky přes prezenci a hlasování až po zápis. Shromáždění se má sejít alespoň jednou ročně.', 'rows' => ['Svolané', 'Zápis zveřejněn', 'Zápis zveřejněn'], 'href' => '/admin/shromazdeni/svolat', 'label' => 'Svolat první shromáždění', 'wait' => 'Shromáždění svolává výbor.', 'more' => help_link('shromazdeni', 'Celý postup shromáždění') . ' <a class="btn btn-ghost" href="' . url('/admin/terminy/novy?druh=shromazdeni') . '">Jen zapsat termín</a> <a class="btn btn-ghost" href="' . url('/admin/shromazdeni/skupiny') . '">Hlasovací karty po skupinách</a> <a class="btn btn-ghost" href="' . url('/admin/shromazdeni/slouceni') . '">Sloučení jednotek (byt + garáž)</a>']) ?><?php else: ?><h2>Připravovaná</h2><?php endif ?>
  <?php if (!$none && !$upcoming): ?><p class="empty">Žádné shromáždění není svolané. Shromáždění se má sejít alespoň jednou ročně.</p><?php endif ?>
  <?php foreach ($upcoming as $ev): $n = $ev['notice']; $days = (int) round((strtotime($ev['event_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
    <article class="card assembly-row">
      <h3><a href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>"><?= e($ev['title']) ?></a></h3>
      <p class="muted"><?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?><?= $ev['place'] ? ' · ' . e($ev['place']) : '' ?> · <?= $days === 0 ? 'dnes' : 'za ' . $days . ' ' . ($days === 1 ? 'den' : ($days <= 4 ? 'dny' : 'dní')) ?></p>
      <p><?php if ($n['ok'] === true): ?><span class="tag tag-ok">pozvánka včas</span>
        <?php elseif ($n['ok'] === false): ?><span class="tag tag-warn">pozvánka později než <?= (int) $n['need'] ?> dní předem</span>
        <?php elseif ($n['deadline'] >= date('Y-m-d')): ?><span class="tag">pozvánku rozešlete do <?= cz_date($n['deadline']) ?></span>
        <?php else: ?><span class="tag tag-warn">pozvánka zatím nezapsaná</span><?php endif ?></p>
      <p class="actions"><a class="btn btn-small" href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>">Otevřít</a>
        <?php if ($days === 0): ?><a class="btn btn-small btn-ghost" href="<?= url('/admin/terminy/' . $ev['id'] . '/prezence-na-miste') ?>">Prezence a hlasování</a><?php endif ?>
        <?php if ($n['sent'] === '' && $days > 0): ?><a class="btn btn-small btn-ghost" href="<?= url('/admin/shromazdeni/' . $ev['id'] . '/svolat/' . (assembly_points((int) $ev['id']) ? 4 : 2)) ?>">Pokračovat ve svolání</a><?php endif ?></p>
    </article>
  <?php endforeach ?>

  <?php if ($past): ?>
  <h2>Archiv</h2>
  <table class="table">
    <thead><tr><th>Shromáždění</th><th>Datum</th><th>Usnesení</th><th>Zápis</th></tr></thead>
    <tbody>
    <?php foreach ($past as $ev): $r = $ev['results']; ?>
      <tr>
        <td data-label="Shromáždění"><a href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>"><strong><?= e($ev['title']) ?></strong></a></td>
        <td data-label="Datum"><?= cz_date($ev['event_date']) ?></td>
        <td data-label="Usnesení"><?= $r['passed'] + $r['failed'] ? 'přijato ' . $r['passed'] . ', nepřijato ' . $r['failed'] : '<span class="muted">bez hlasování na webu</span>' ?><?= $r['open'] ? ' · <span class="warn">neuzavřeno ' . $r['open'] . '</span>' : '' ?></td>
        <td data-label="Zápis"><?= $ev['minutes'] ? '✓ zveřejněn' : '<a href="' . url('/admin/shromazdeni/' . $ev['id']) . '#po">doplnit</a>' ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
