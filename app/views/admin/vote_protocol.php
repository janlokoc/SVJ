<?php /* Protokol hlasování na shromáždění: $ev, $h (hybrid_event), $protocol = votelog_protocol(), $p = presence() */
$MODE = ['self' => 'v sále osobně', 'proxy' => 'v sále – zmocněnec', 'online' => 'online', 'phone' => 'v sále osobně – mobilem', 'grant' => 'zmocněnec ze svého účtu'];
$ACT = VOTELOG_ACTIONS; ?>
<div class="wrap page vote-protocol">
  <p class="no-print"><a href="<?= url('/admin/shromazdeni/' . $ev['id']) ?>">← Shromáždění</a> · <a href="<?= url('/admin/terminy/' . $ev['id'] . '/prezence-na-miste') ?>">Prezence a hlasování</a> · <button class="link-btn" type="button" data-print>Vytisknout / uložit jako PDF</button></p>
  <header class="page-head"><h1>Protokol hlasování</h1>
    <p class="lead"><?= e($ev['title']) ?> · <?= cz_date($ev['event_date']) ?><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?><?= !empty($h['form']) && isset(HYBRID_FORMS[$h['form']]) ? ' · ' . e(HYBRID_FORMS[$h['form']]) : '' ?></p>
    <p class="hint">Jmenovitý přehled hlasů po jednotkách: způsob účasti, hlas, kdo ho zaznamenal (člen výboru v sále, nebo vlastník přihlášený na webu), čas a u hlasů z webu IP adresa. U zastoupených jednotek je uvedeno jméno zmocněnce. Podíly jsou podíly na společných částech domu. Příloha zápisu ze shromáždění.</p></header>

  <p>Přítomno <strong><?= e(percent_cz($p['percent'])) ?></strong> hlasů (v sále osobně <?= (int) $p['counts']['yes'] ?>, zmocněnci <?= (int) $p['counts']['proxy'] ?>, online <?= (int) ($p['counts']['online'] ?? 0) ?> jednotek) –
    <?= $p['quorate'] ? 'shromáždění je usnášeníschopné' : 'shromáždění není usnášeníschopné' ?> (stav teď; u uzavřených návrhů platí stav při uzavření).</p>

  <?php if (!$protocol): ?><p class="empty">K tomuto termínu nejsou žádné návrhy k hlasování.</p><?php endif ?>
  <?php foreach ($protocol as $i => $pr): $m = $pr['m']; $r = $pr['res']; $ms = motion_summary($r); ?>
  <section class="card vp-motion">
    <h2><?= $i + 1 ?>. <?= e($m['title']) ?></h2>
    <p><strong><?= e($ms['verdict']) ?></strong><br>
      Pro <?= e($ms['yes']) ?> (<?= (int) $ms['cyes'] ?> jednotek) · proti <?= e($ms['no']) ?> (<?= (int) $ms['cno'] ?>) · zdrželo se <?= e($ms['abstain']) ?> (<?= (int) $ms['cabstain'] ?>)
      <?= $m['status'] === 'closed' ? ' · uzavřeno ' . e(cz_datetime($m['closed_at'])) : ' · <em>hlasování ještě není uzavřené</em>' ?></p>
    <?php if (function_exists('hybrid_motion_split') && ($split = hybrid_motion_split($r)) !== ''): ?><p class="hint"><?= e($split) ?></p><?php endif ?>
    <?php foreach (function_exists('assembly_cards_lines') ? assembly_cards_lines($r) : [] as $cl): ?><p class="hint"><?= e($cl) ?></p><?php endforeach ?>
    <div class="table-wrap"><table class="table" data-no-tools>
      <thead><tr><th>Jednotka</th><th>Vlastník</th><th>Podíl</th><th>Účast</th><th>Hlas</th><th>Jak a kdo</th><th>Čas</th><th>IP</th></tr></thead>
      <tbody>
      <?php foreach ($pr['lines'] as $l): ?>
        <tr>
          <td data-label="Jednotka"><strong><?= e($l['unit']) ?></strong></td>
          <td data-label="Vlastník"><?= e($l['owner']) ?></td>
          <td data-label="Podíl"><?= e(str_replace('.', ',', (string) round($l['pct'], 3))) ?> %</td>
          <td data-label="Účast"><?= e($MODE[$l['mode']] ?? $l['mode']) ?><?= $l['proxy'] !== '' ? '<br><strong>' . e($l['proxy']) . '</strong>' : '' ?></td>
          <td data-label="Hlas"><strong><?= e($l['choice'] === 'card' ? 'karta' : (MOTION_CHOICES[$l['choice']] ?? $l['choice'])) ?></strong></td>
          <td data-label="Jak a kdo"><?= e($l['how']) ?><?= $l['by'] !== '' ? '<br><small class="muted">' . e($l['by']) . '</small>' : '' ?>
            <?php if ($l['changes']): ?><details><summary>změněno <?= (int) $l['changes'] ?>×</summary><ul><?php foreach ($l['history'] as $hst): ?><li><?= e(substr($hst['at'], 11, 8)) ?> · <?= e(MOTION_CHOICES[$hst['choice']] ?? $hst['choice']) ?> · <?= e((string) ($hst['user_name'] ?? '')) ?><?= ['online' => ' (online)', 'phone' => ' (mobilem v sále)', 'grant' => ' (zmocněnec ze svého účtu)'][$hst['method']] ?? ' (v sále)' ?></li><?php endforeach ?></ul></details><?php endif ?></td>
          <td data-label="Čas"><?= $l['at'] !== '' ? e(substr($l['at'], 11, 8)) : '–' ?></td>
          <td data-label="IP"><small class="muted"><?= e($l['ip']) ?></small></td>
        </tr>
      <?php endforeach ?>
      <?php if (!$pr['lines']): ?><tr><td colspan="8" class="muted">Nikdo nebyl přítomen.</td></tr><?php endif ?>
      </tbody>
    </table></div>
    <?php if ($pr['steps']): ?>
    <details class="vp-steps"><summary>Průběh hlasování (<?= count($pr['steps']) ?> kroků)</summary>
      <ul><?php foreach ($pr['steps'] as $st): ?><li><?= e(substr($st['at'], 11, 8)) ?> · <?= e($ACT[$st['action']] ?? $st['action']) ?><?= $st['detail'] !== '' ? ' (' . e($st['detail']) . ')' : '' ?><?= !empty($st['user_name']) ? ' · ' . e($st['user_name']) : '' ?></li><?php endforeach ?></ul>
    </details>
    <?php endif ?>
  </section>
  <?php endforeach ?>
</div>
