<div class="wrap page narrow">
  <header class="page-head"><h1>Diskuze</h1><p class="lead"><?= e(setting('forum_note')) ?></p></header>
  <?php if (!$threads): ?><?= empty_state(['icon' => 'chat', 'title' => 'Tady začíná diskuze', 'text' => 'Zeptejte se ostatních, nebo jim něco nabídněte. První téma založíte hned tady dole.', 'rows' => ['Otázka', 'Nabídka', 'Prosba']]) ?><?php endif ?>
  <ul class="thread-list">
    <?php foreach ($threads as $t): $hide = in_array((int) $t['author_id'], $blocked, true) ? 'Téma od člověka, kterého jste zablokovali' : (in_array((int) $t['id'], $reported, true) ? 'Téma, které jste nahlásili' : ''); ?>
      <li><a href="<?= url('/diskuze/' . $t['id']) ?>">
        <span class="thread-title"><?= $hide !== '' ? '<em class="muted">' . e($hide) . '</em>' : e($t['title']) ?></span>
        <span class="thread-meta"><?= $hide !== '' ? '' : e(author_label($t)) . ' · ' ?><?= cz_datetime($t['last_activity_at']) ?></span>
        <span class="thread-count"><?= icon('chat') ?> <?= (int) $t['replies'] ?></span>
      </a></li>
    <?php endforeach ?>
  </ul>
  <form method="post" action="<?= url('/diskuze') ?>" class="card form">
    <h2>Nové téma</h2>
    <?= csrf_field() ?>
    <label>Název tématu <input type="text" name="title" maxlength="150" required></label>
    <label>Text příspěvku <textarea name="body" rows="5" maxlength="5000" required></textarea></label>
    <?php $aiShow = user() && ai_resident_available(); $aiUrl = url('/ai-text'); $aiTarget = 'textarea[name=body]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; require __DIR__ . '/_ai_mini.php'; ?>
    <?= moder_rules_field((int) user()['id']) ?>
    <button class="btn" type="submit">Založit téma</button>
  </form>
</div>
