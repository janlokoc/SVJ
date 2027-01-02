<?php
$me = user();
$item = function (array $p) use ($me, $blocked, $reported) {
    $mine = (int) $p['author_id'] === (int) $me['id'];
    $hide = in_array((int) $p['author_id'], $blocked, true) ? 'Příspěvek od člověka, kterého jste zablokovali' : (in_array((int) $p['id'], $reported, true) && $me['role'] !== 'admin' ? 'Příspěvek, který jste nahlásili' : ''); ?>
  <?php if ($hide !== ''): ?><details class="moder-hidden"><summary><?= e($hide) ?></summary><?php endif ?>
  <article class="reply<?= ($p['author_role'] ?? '') === 'admin' ? ' is-admin' : '' ?>" id="p<?= (int) $p['id'] ?>">
    <header><strong><?= e(author_label($p)) ?></strong><?php if (($p['author_role'] ?? '') === 'admin'): ?> <span class="tag">výbor</span><?php endif ?>
      <time><?= cz_datetime($p['created_at']) ?></time>
      <?php if ($me['role'] === 'admin'): ?><a class="reply-edit" href="<?= url('/admin/diskuze/' . $p['id']) ?>">Upravit</a><?php endif ?>
      <?php if ($me['role'] === 'admin' || (int) $p['author_id'] === (int) $me['id']): ?>
        <form method="post" action="<?= url('/diskuze/' . $p['id'] . '/smazat') ?>" data-confirm="Opravdu smazat tento příspěvek?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat příspěvek</button></form>
      <?php endif ?>
      <?php if (!$mine && $p['author_id'] && $me['role'] !== 'admin'): ?><a class="reply-edit" href="<?= url('/nahlasit/prispevek/' . $p['id']) ?>" rel="nofollow">Nahlásit</a><?php endif ?>
    </header>
    <div class="prose"><?= format_text($p['body']) ?></div>
    <?php if (!empty($p['edited_note'])): ?><p class="hint edited-note"><?= e($p['edited_note']) ?></p><?php endif ?>
  </article>
  <?php if ($hide !== ''): ?></details><?php endif ?>
<?php } ?>
<div class="wrap page narrow">
  <header class="page-head">
  <p class="crumbs"><a href="<?= url('/diskuze') ?>">← Diskuze</a></p>
  <h1><?= in_array((int) $thread['author_id'], $blocked, true) || (in_array((int) $thread['id'], $reported, true) && $me['role'] !== 'admin') ? 'Skryté téma' : e($thread['title']) ?></h1>
  </header>
  <div class="replies">
    <?php $item($thread); foreach ($replies as $r) { $item($r); } ?>
  </div>
  <form method="post" action="<?= url('/diskuze/' . $thread['id']) ?>" class="card form">
    <h2>Odpovědět</h2>
    <?= csrf_field() ?>
    <label>Vaše odpověď <textarea name="body" rows="4" maxlength="5000" required></textarea></label>
    <?php $aiShow = user() && ai_resident_available(); $aiUrl = url('/ai-text'); $aiTarget = 'textarea[name=body]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; require __DIR__ . '/_ai_mini.php'; ?>
    <?= moder_rules_field((int) $me['id']) ?>
    <button class="btn" type="submit">Odeslat odpověď</button>
  </form>
</div>
