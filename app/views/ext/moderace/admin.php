<?php $item = function (array $r) { $waiting = $r['resolved_at'] === ''; ?>
  <article class="card moder-item">
    <header><strong><?= e(MODER_KINDS[$r['kind']] ?? '') ?></strong> <span class="tag"><?= e(MODER_REASONS[$r['reason']] ?? '') ?></span>
      <p class="muted">Autor: <?= e($r['reported_name'] ?? 'bývalý uživatel') ?><?= $r['reported_name'] !== null && !$r['reported_active'] ? ' (účet je vypnutý)' : '' ?> · nahlásil(a): <?= e($r['reporter_name'] ?? 'bývalý uživatel') ?> · <?= cz_datetime($r['created_at']) ?></p></header>
    <blockquote class="moder-quote"><?= $r['kind'] === 'zpravy' && support_mode() ? 'Text soukromých zpráv se při podpoře neukazuje.' : nl2br(e((string) $r['excerpt'])) ?></blockquote>
    <?php if ((string) $r['note'] !== ''): ?><p><strong>Poznámka:</strong> <?= nl2br(e((string) $r['note'])) ?></p><?php endif ?>
    <?php if ($waiting): ?>
    <div class="actions">
      <?php if ($r['post_id'] !== null): ?>
        <form method="post" action="<?= url('/admin/nahlaseni/' . $r['id'] . '/smazano') ?>" data-confirm="Opravdu smazat tento příspěvek<?= $r['parent_id'] === null ? ' i se všemi odpověďmi' : '' ?>?"><?= csrf_field() ?><button class="btn btn-small" type="submit">Smazat příspěvek</button></form>
        <a class="btn btn-small btn-ghost" href="<?= url('/diskuze/' . ($r['parent_id'] ?: $r['post_id']) . '#p' . $r['post_id']) ?>">Otevřít v diskuzi</a>
      <?php endif ?>
      <?php if ($r['reported_name'] !== null): ?><a class="btn btn-small btn-ghost" href="<?= url('/admin/uzivatele/' . $r['reported_id']) ?>">Účet autora</a><?php endif ?>
      <form method="post" action="<?= url('/admin/nahlaseni/' . $r['id'] . '/ponechano') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit"><?= $r['post_id'] !== null ? 'Ponechat' : 'Vyřízeno' ?></button></form>
    </div>
    <?php if ($r['kind'] === 'prispevek' && $r['post_id'] === null): ?><p class="hint">Příspěvek už v diskuzi není.</p><?php endif ?>
    <?php else: ?><p class="hint"><?= $r['resolution'] === 'smazano' ? 'Příspěvek smazán' : 'Vyřízeno' ?> <?= cz_datetime($r['resolved_at']) ?><?= $r['resolver_name'] !== null ? ' · ' . e($r['resolver_name']) : '' ?></p><?php endif ?>
  </article>
<?php } ?>
<div class="wrap page">
  <header class="page-head"><h1>Nahlášený obsah</h1>
    <p class="lead">Co lidé z domu nahlásili jako nevhodné. Podívejte se na to prosím do 24 hodin. Kdo hlášení poslal, autorovi neříkejte.</p></header>
  <?php if (!$open): ?><p class="empty">Nic nečeká na vyřízení.</p><?php endif ?>
  <?php foreach ($open as $r) { $item($r); } ?>
  <?php if ($open): ?><p class="hint">Opakovaně hrubému člověku můžete vypnout účet na stránce Účet autora. Vyhrožování patří na policii.</p><?php endif ?>
  <?php if ($done): ?>
    <details class="moder-done"><summary>Vyřízená hlášení (<?= count($done) ?>)</summary><?php foreach ($done as $r) { $item($r); } ?>
      <p class="hint">Vyřízená hlášení se po <?= MODER_KEEP_DAYS ?> dnech smažou.</p></details>
  <?php endif ?>
</div>
