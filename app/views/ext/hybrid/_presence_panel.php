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
  <div data-hybrid-live><?= hybrid_live_html((int) $ev['id']) ?></div>
  <?php endif ?>

  <details<?= $log ? ' open' : '' ?>><summary>Připojení online (<?= count(array_filter($log, fn($a) => $a['left_at'] === '')) ?> právě připojeno)</summary>
    <?php if ($log): ?>
    <table class="table">
      <thead><tr><th>Jednotka</th><th>Kdo se připojil</th><th>Připojen</th><th>Odešel</th><th>Ověření</th><th>IP adresa</th></tr></thead>
      <tbody><?php foreach ($log as $a): ?>
        <tr><td data-label="Jednotka"><?= e(unit_name($a)) ?></td><td data-label="Kdo"><?= e($a['user_name'] ?? '') ?><?= !empty($a['proxy_name']) ? ' <small class="muted">zmocněnec</small>' : '' ?></td>
          <td data-label="Připojen"><?= e(substr($a['joined_at'], 11, 5)) ?></td><td data-label="Odešel"><?= $a['left_at'] !== '' ? e(substr($a['left_at'], 11, 5)) : '–' ?></td>
          <td data-label="Ověření"><?= $a['verified'] === 'email' ? 'přihlášení + kód z e-mailu' : 'přihlášení na web' ?></td><td data-label="IP"><small class="muted"><?= e($a['ip']) ?></small></td></tr>
      <?php endforeach ?></tbody>
    </table>
    <?php else: ?><p class="muted">Zatím se nikdo nepřipojil. Po obnovení stránky se tu objeví seznam.</p><?php endif ?>
  </details>
</section>
