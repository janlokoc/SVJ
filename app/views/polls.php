<div class="wrap page narrow">
  <header class="page-head"><h1>Hlasování</h1><?php if ($polls): ?><p class="lead">Hlasování vlastníků mimo zasedání a výsledky hlasování ze shromáždění.</p><?php endif ?></header>
  <?php if (!$polls): ?><?= empty_state(['icon' => 'vote', 'title' => 'Tady budete hlasovat', 'text' => 'Až výbor vyhlásí hlasování, najdete ho tady i s výsledkem.',
    'rows' => ['Probíhá', 'Přijato', 'Nepřijato'], 'href' => '/admin/hlasovani/nove', 'label' => 'Připravit první hlasování']) ?><?php endif ?>
  <div class="post-list">
    <?php foreach ($polls as $p): $st = poll_state($p); ?>
      <article class="post-card">
        <p class="post-meta"><span class="status status-poll-<?= $st ?>"><?= POLL_STATES[$st] ?></span> <?= cz_date($p['opens_at']) ?> – <?= cz_date($p['closes_at']) ?></p>
        <h3><a href="<?= url('/hlasovani/' . $p['id']) ?>"><?= e($p['title']) ?></a></h3>
        <p><?= e(excerpt((string) $p['body'], 160)) ?></p>
      </article>
    <?php endforeach ?>
  </div>
</div>
