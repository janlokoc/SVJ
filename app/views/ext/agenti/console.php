<?php /* Konzole → Agenti. $agents, $runs, $pending, $releases, $cfg, $live */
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
    <?php if ($releases): ?>
      <details class="zar-item"><summary>Předchozí vydání</summary>
        <ul class="plain">
        <?php foreach ($releases as $r): ?>
          <li><?= $dt($r['created_at']) ?> · <span class="status <?= $r['status'] === 'deployed' ? 'status-done' : 'status-wait' ?>"><?= e(RELEASE_STATUS[$r['status']] ?? $r['status']) ?></span> <?= e(mb_strimwidth($r['summary'], 0, 120, '…')) ?><?= $r['note'] !== '' ? ' <small class="muted">(' . e($r['note']) . ')</small>' : '' ?></li>
        <?php endforeach ?>
        </ul></details>
    <?php endif ?>
  </section>

  <section class="card" id="agenti">
    <h2>Kdo co dělá</h2>
    <p class="hint">Čas je pražský. Agenti se střídají, aby si nepřepisovali práci; pořadí odpovídá noci a ránu (Stavitel → Průzkum → Zpětná vazba → Hlídací → Vydání → Hlášení). Pravidla každého agenta jsou v repozitáři a platí z větve <code>main</code>.</p>
    <?php foreach ($agents as $a): ?>
    <details class="zar-item"<?= $a['late'] || ($a['last'] && $a['last']['status'] !== 'ok') ? ' open' : '' ?>>
      <summary><strong><?= e($a['name']) ?></strong> <small class="muted"><?= e($a['every']) ?> v <?= e(implode(', ', $a['times'])) ?></small>
        <?php if ($a['never']): ?><span class="status status-wait">ještě neběžel</span>
        <?php else: ?><span class="status <?= $a['late'] ? 'status-new' : ($a['last']['status'] === 'ok' ? 'status-done' : 'status-wait') ?>"><?= $a['late'] ? 'zpožděný' : e(AGENT_RUN_STATUS[$a['last']['status']] ?? $a['last']['status']) ?></span><?php endif ?>
      </summary>
      <p><?= e($a['role']) ?></p>
      <dl class="facts">
        <dt>Čte</dt><dd><?= e($a['reads']) ?></dd>
        <dt>Zapisuje</dt><dd><?= e($a['writes']) ?></dd>
        <dt>Příští běh</dt><dd><?= e($a['next']) ?></dd>
        <dt>Naposledy</dt><dd><?= $a['last'] ? $dt($a['last']['created_at']) . ' – ' . e($a['last']['summary']) : 'zatím neběžel' ?></dd>
        <dt>Za 30 dní</dt><dd><?= (int) $a['counts']['ok'] ?>× hotovo · <?= (int) $a['counts']['problem'] ?>× problém · <?= (int) $a['counts']['needs_you'] ?>× čekalo na Vás</dd>
        <dt>Pravidla</dt><dd><a href="https://github.com/janlokoc/svj/blob/main/docs/<?= e($a['doc']) ?>.md" rel="noopener noreferrer" target="_blank">docs/<?= e($a['doc']) ?>.md</a></dd>
      </dl>
      <?php if ($a['recent']): ?>
      <p class="hint"><strong>Poslední běhy</strong></p>
      <ul class="plain">
        <?php foreach ($a['recent'] as $r): ?><li><?= $dt($r['created_at']) ?> · <span class="status <?= $r['status'] === 'ok' ? 'status-done' : 'status-wait' ?>"><?= e(AGENT_RUN_STATUS[$r['status']] ?? $r['status']) ?></span> <?= e($r['summary']) ?></li><?php endforeach ?>
      </ul>
      <?php endif ?>
    </details>
    <?php endforeach ?>
    <p class="hint">Souhrnná pravidla všech agentů: <a href="https://github.com/janlokoc/svj/blob/main/docs/agenti.md" rel="noopener noreferrer" target="_blank">docs/agenti.md</a>. Naplánované úlohy lze pozastavit v nastavení úloh Claude; ostatní agenti dál fungují.</p>
  </section>

  <section class="card">
    <h2>Poslední běhy</h2>
    <?php if (!$runs): ?><p class="empty">Zatím žádný běh. Agenti se tu objeví po prvním spuštění.</p><?php endif ?>
    <ul class="plain">
    <?php foreach ($runs as $r): $a = AGENTS[$r['agent']] ?? ['name' => $r['agent']]; ?>
      <li><?= $dt($r['created_at']) ?> · <strong><?= e($a['name']) ?></strong> · <span class="status <?= $r['status'] === 'ok' ? 'status-done' : 'status-wait' ?>"><?= e(AGENT_RUN_STATUS[$r['status']] ?? $r['status']) ?></span> <?= e($r['summary']) ?>
        <?php if ($r['details'] !== ''): ?><details><summary class="hint">podrobnosti</summary><p class="hint"><?= nl2br(e($r['details'])) ?></p></details><?php endif ?></li>
    <?php endforeach ?>
    </ul>
  </section>
</div>
