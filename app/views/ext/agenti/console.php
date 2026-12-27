<?php /* Konzole → Agenti. $agents, $pending, $releases, $cfg, $live. Každý agent má vlastní sekci. */
$dt = fn($s) => $s ? e(substr((string) $s, 8, 2) . '. ' . substr((string) $s, 5, 2) . '. ' . substr((string) $s, 11, 5)) : '–'; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Agenti</h1>
    <p class="lead">Naplánované úlohy Claude, které web vylepšují samy. Vy rozhodujete jen o dvou věcech: <strong>co se má stavět</strong> (<a href="<?= url('/navrhy') ?>">Návrhy zlepšení</a>) a <strong>kdy se nasadí do produkce</strong> (níže). Všechno ostatní se děje na stagingu.</p>
  </header>

  <section class="card" id="vydani">
    <h2>Ke schválení</h2>
    <?php if ($pending): ?>
      <p><strong><?= e($pending['summary']) ?></strong></p>
      <?php if ($pending['changes'] !== ''): ?><p><?= nl2br(e($pending['changes'])) ?></p><?php endif ?>
      <p class="hint"><strong>Bezpečnostní kontrola:</strong> <?= nl2br(e($pending['security'])) ?></p>
      <?php if ($pending['tests'] !== ''): ?><p class="hint"><strong>Testy:</strong> <?= e($pending['tests']) ?></p><?php endif ?>
      <p class="hint">Commit <code><?= e(substr($pending['sha'], 0, 10)) ?></code> · připraveno <?= $dt($pending['created_at']) ?>. Před nasazením se znovu spustí testy, ověří se, že staging je na tomto commitu, a když právě probíhá online shromáždění, nasazení počká.<?= $live ? ' <strong>Teď online shromáždění probíhá.</strong>' : '' ?></p>
      <?php if (!$cfg['ok']): ?><p class="flash flash-error">Tlačítko zatím nefunguje: chybí nastavení GitHubu. Postup je v <a href="<?= url('/zarizeni') ?>">Co je potřeba zařídit</a> („Nasazení tlačítkem v konzoli“).</p><?php endif ?>
      <form method="post" action="<?= url('/agenti/vydani') ?>" class="actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $pending['id'] ?>">
        <input type="text" name="note" placeholder="Poznámka (nepovinné)" aria-label="Poznámka" maxlength="500">
        <button class="btn" name="akce" value="nasadit" type="submit"<?= $cfg['ok'] ? '' : ' disabled' ?>>Nasadit do produkce</button>
        <button class="btn btn-ghost" name="akce" value="ne" type="submit">Zatím ne</button>
      </form>
    <?php else: ?>
      <p class="empty">Nic ke schválení. Agent Vydání připraví souhrn, jakmile bude na stagingu něco hotového.</p>
    <?php endif ?>
    <form method="post" action="<?= url('/agenti/spojeni') ?>" class="actions"><?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit">Otestovat spojení s GitHubem</button>
      <span class="hint">Nic nespustí. Ověří název repozitáře a token, které tlačítko „Nasadit do produkce“ používá.</span>
    </form>
    <?php if ($releases): ?>
      <details class="zar-item"><summary>Předchozí vydání</summary>
        <ul class="plain">
        <?php foreach ($releases as $r): ?>
          <li><?= $dt($r['created_at']) ?> · <span class="status <?= $r['status'] === 'deployed' ? 'status-done' : 'status-wait' ?>"><?= e(RELEASE_STATUS[$r['status']] ?? $r['status']) ?></span> <?= e(mb_strimwidth($r['summary'], 0, 120, '…')) ?><?= $r['note'] !== '' ? ' <small class="muted">(' . e($r['note']) . ')</small>' : '' ?></li>
        <?php endforeach ?>
        </ul></details>
    <?php endif ?>
  </section>

  <?php $badge = function (array $a): string {
      if ($a['never']) { return '<span class="status status-wait">ještě neběžel</span>'; }
      if ($a['late']) { return '<span class="status status-new">zpožděný</span>'; }
      if ($a['last']['status'] !== 'ok' && !$a['open']) { return '<span class="status status-done">vyřízeno</span>'; }
      return '<span class="status ' . ($a['last']['status'] === 'ok' ? 'status-done' : 'status-wait') . '">' . e(AGENT_RUN_STATUS[$a['last']['status']] ?? $a['last']['status']) . '</span>';
  }; ?>
  <nav class="agent-nav" id="agenti" aria-label="Agenti">
    <?php foreach ($agents as $a): ?><a href="#agent-<?= e($a['slug']) ?>"<?= $a['stuck'] ? ' class="is-stuck"' : '' ?>><?= e($a['name']) ?> <?= $badge($a) ?></a><?php endforeach ?>
  </nav>
  <p class="hint">Každý agent má níže vlastní sekci. Čas je pražský. Agenti se střídají, aby si nepřepisovali práci (Stavitel → Průzkum → Zpětná vazba → Hlídací → Vydání → Hlášení). Pravidla platí z větve <code>main</code>; souhrn je v <a href="https://github.com/janlokoc/svj/blob/main/docs/agenti.md" rel="noopener noreferrer" target="_blank">docs/agenti.md</a>. Naplánované úlohy lze pozastavit v nastavení úloh Claude.</p>

  <?php foreach ($agents as $a): ?>
  <section class="card agent-card<?= $a['stuck'] ? ' is-stuck' : '' ?>" id="agent-<?= e($a['slug']) ?>">
    <h2><?= e($a['name']) ?> <?= $badge($a) ?></h2>
    <p class="hint"><?= e($a['every']) ?> v <?= e(implode(', ', $a['times'])) ?> · příští běh <?= e($a['next']) ?></p>
    <?php if ($a['stuck']): ?>
      <div class="agent-stuck"><strong><?= $a['stuck']['kind'] === 'needs_you' ? 'Čeká na Vás' : ($a['stuck']['kind'] === 'late' ? 'Zpožděný' : 'Na čem se zasekl') ?></strong> <small class="muted"><?= $dt($a['stuck']['at']) ?></small>
        <p><?= e($a['stuck']['text']) ?></p>
        <?php if ($a['stuck']['details'] !== ''): ?><details><summary class="hint">podrobnosti</summary><p class="hint"><?= nl2br(e($a['stuck']['details'])) ?></p></details><?php endif ?>
        <?php if ($a['open']): ?>
        <form method="post" action="<?= url('/agenti/videno') ?>" class="actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['last']['id'] ?>">
          <button class="btn btn-ghost" type="submit">Beru na vědomí</button>
          <span class="hint">Upozornění zmizí, záznam zůstane.</span>
        </form>
        <?php endif ?>
      </div>
    <?php elseif (!$a['never']): ?>
      <p class="agent-fine">Nic nevázne. Poslední běh <?= $dt($a['last']['created_at']) ?><?= $a['last']['status'] === 'ok' ? ' skončil v pořádku' : ' je vyřízený' ?>.<?= $a['missed'] ? ' Poslední plánovaný běh vynechal; upozorníme Vás, když vynechá i další.' : '' ?></p>
    <?php endif ?>
    <dl class="facts">
      <dt>Dělá</dt><dd><?= e($a['role']) ?></dd>
      <dt>Nedělá</dt><dd><?= e($a['not']) ?></dd>
      <dt>Čte</dt><dd><?= e($a['reads']) ?></dd>
      <dt>Zapisuje</dt><dd><?= e($a['writes']) ?></dd>
      <dt>Za 30 dní</dt><dd><?= (int) $a['counts']['ok'] ?>× hotovo · <?= (int) $a['counts']['problem'] ?>× problém · <?= (int) $a['counts']['needs_you'] ?>× čekalo na Vás</dd>
      <dt>Pravidla</dt><dd><a href="https://github.com/janlokoc/svj/blob/main/docs/<?= e($a['doc']) ?>.md" rel="noopener noreferrer" target="_blank">docs/<?= e($a['doc']) ?>.md</a></dd>
    </dl>
    <h3>Poslední běhy</h3>
    <?php if (!$a['recent']): ?><p class="empty">Zatím žádný běh.</p><?php endif ?>
    <ul class="plain agent-runs">
      <?php foreach ($a['recent'] as $r): ?>
      <li><?= $dt($r['created_at']) ?> · <span class="status <?= $r['status'] === 'ok' ? 'status-done' : 'status-wait' ?>"><?= e(AGENT_RUN_STATUS[$r['status']] ?? $r['status']) ?></span> <?= e($r['summary']) ?>
        <?php if ($r['details'] !== ''): ?><details><summary class="hint">podrobnosti</summary><p class="hint"><?= nl2br(e($r['details'])) ?></p></details><?php endif ?></li>
      <?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>
</div>
