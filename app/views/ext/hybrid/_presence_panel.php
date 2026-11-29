<?php /* Modul H: panel na obrazovce Prezence na místě. $ev, $h, $p, $motions, $log, $live, $timers (hybrid_live_info) */
$hbase = '/admin/terminy/' . $ev['id'] . '/online'; ?>
<section class="card hybrid-panel" id="online" data-hybrid-admin-poll="<?= e(url($hbase . '/stav')) ?>">
  <h2>Účast a hlasování online</h2>
  <p class="hint"><?= e(HYBRID_FORMS[$h['form']]) ?> shromáždění · <?= e(hybrid_provider($h['video_url'])) ?> · <a href="<?= e($h['video_url']) ?>" target="_blank" rel="noopener noreferrer">otevřít videohovor</a>.
    Vlastníci se připojují na stránce termínu; prezence, podíly a výsledky se tady obnovují samy každé 4 sekundy <span data-hybrid-tick class="muted"></span>.</p>

  <?php $openMotions = array_filter($motions, fn($m) => $m['status'] !== 'closed'); ?>
  <?php if ($openMotions): ?>
  <h3>Hlasování online</h3>
  <p class="hint">Až návrh přednesete, pusťte ho k hlasování online s odpočtem. Připojení vlastníci ho uvidí na webu s předvybraným souhlasem, který potvrdí, nebo změní na nesouhlas či zdržení se. Kdo z online přítomných do konce odpočtu nepotvrdí, počítá se jako „zdržel se“. Mezitím sečtěte hlasy v sále níže – výsledek obsahuje obojí.</p>
  <ul class="hybrid-live-list">
    <?php foreach ($openMotions as $m): $on = in_array((int) $m['id'], $live, true); $tm = $timers[(int) $m['id']] ?? null; ?>
      <li><span><?= e($m['title']) ?></span>
        <form method="post" action="<?= url($hbase) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="motion_id" value="<?= $m['id'] ?>">
          <?php if ($on && $tm && $tm['ended']): ?><span class="tag">online hlasování skončilo</span> <button class="btn btn-small btn-ghost" name="do" value="live-on" type="submit">Pustit znovu</button><input type="hidden" name="seconds" value="60">
          <?php elseif ($on): ?><span class="tag tag-ok">hlasuje se online<?php if ($tm && $tm['left'] !== null): ?> · zbývá <span data-countdown="<?= (int) $tm['left'] ?>"><?= (int) $tm['left'] ?> s</span><?php endif ?></span> <button class="btn btn-small btn-ghost" name="do" value="live-off" type="submit">Zastavit</button>
          <?php else: ?><label class="sr-only" for="dur<?= $m['id'] ?>">Délka hlasování online</label><select id="dur<?= $m['id'] ?>" name="seconds"><?php foreach (HYBRID_DURATIONS as $s => $l): ?><option value="<?= $s ?>"<?= $s === 60 ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
            <button class="btn btn-small" name="do" value="live-on" type="submit">Pustit k hlasování online</button><?php endif ?>
        </form></li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>

  <details<?= $log ? ' open' : '' ?>><summary>Připojení online (<?= count(array_filter($log, fn($a) => $a['left_at'] === '')) ?> právě připojeno)</summary>
    <?php if ($log): ?>
    <table class="table">
      <thead><tr><th>Jednotka</th><th>Kdo se připojil</th><th>Připojen</th><th>Odešel</th><th>Ověření</th><th>IP adresa</th></tr></thead>
      <tbody><?php foreach ($log as $a): ?>
        <tr><td data-label="Jednotka"><?= e(unit_name($a)) ?></td><td data-label="Kdo"><?= e($a['user_name'] ?? '') ?></td>
          <td data-label="Připojen"><?= e(substr($a['joined_at'], 11, 5)) ?></td><td data-label="Odešel"><?= $a['left_at'] !== '' ? e(substr($a['left_at'], 11, 5)) : '–' ?></td>
          <td data-label="Ověření"><?= $a['verified'] === 'email' ? 'přihlášení + kód z e-mailu' : 'přihlášení na web' ?></td><td data-label="IP"><small class="muted"><?= e($a['ip']) ?></small></td></tr>
      <?php endforeach ?></tbody>
    </table>
    <?php else: ?><p class="muted">Zatím se nikdo nepřipojil. Po obnovení stránky se tu objeví seznam.</p><?php endif ?>
  </details>
</section>
