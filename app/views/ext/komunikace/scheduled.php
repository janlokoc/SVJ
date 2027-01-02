<?php
/** @var array $waiting @var array $done */
$what = function (array $s): string {
    $d = (array) json_decode((string) $s['payload'], true);
    if ($s['kind'] === 'mailing') {
        [$who, $where] = rcpt_normalize((string) ($d['audience'] ?? 'owners'), (string) ($d['scope'] ?? ''));
        return 'E-mail · ' . rcpt_label($who, $where) . ' (nyní ' . count(rcpt_users($who, $where)) . ')';
    }
    return 'Aktualita · ' . (VISIBILITY[$d['visibility'] ?? 'public'] ?? '') . (!empty($d['mail']) ? ' · rozešle se e-mailem' : '');
};
?>
<?php $none = !$waiting && !$done; ?>
<div class="wrap page">
  <header class="page-head"><h1>Naplánované odeslání</h1>
    <?php if (!$none): ?>
    <p class="lead">Zprávy e-mailem a aktuality, které odejdou později. Naplánujete je tlačítkem „Odeslat později“ u <a href="<?= url('/admin/zpravy/nova') ?>">nové zprávy</a> nebo „Zveřejnit později“ u <a href="<?= url('/admin/aktuality/nova') ?>">nové aktuality</a>.</p>
    <p class="hint"><?= e(sched_delay_note()) ?> Velké rozesílky nad hodinový limit hostingu pak odcházejí postupně.</p><?php endif ?></header>

  <?php if ($none): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady bude, co odejde později', 'text' => 'Zprávu nebo aktualitu napíšete teď a web ji odešle ve chvíli, kterou zvolíte. Do té doby ji můžete změnit i zrušit.', 'rows' => ['Zítra', 'Za týden', 'Odesláno'], 'href' => '/admin/zpravy/nova', 'label' => 'Napsat zprávu na později', 'plus' => false, 'wait' => 'Odeslání plánuje výbor.', 'more' => empty_can_add('/admin/aktuality/nova') ? '<a class="btn btn-ghost" href="' . url('/admin/aktuality/nova') . '">Napsat aktualitu na později</a>' : '']) ?><?php else: ?><h2>Čeká na odeslání</h2><?php endif ?>
  <?php if ($none): elseif (!$waiting): ?><p class="empty">Nic není naplánované.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Kdy</th><th>Co</th><th>Komu / kde</th><th>Naplánoval(a)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($waiting as $s): ?>
      <tr id="p<?= (int) $s['id'] ?>">
        <td data-label="Kdy"><strong><?= e(cz_datetime($s['run_at'])) ?></strong><?= $s['status'] === 'running' ? ' <span class="tag">odesílá se</span>' : '' ?></td>
        <td data-label="Co"><?= e($s['title']) ?></td>
        <td data-label="Komu / kde"><?= e($what($s)) ?></td>
        <td data-label="Naplánoval(a)"><?= e($s['author'] ?? '') ?></td>
        <td class="row-actions"><?php if ($s['status'] === 'waiting'): ?>
          <a class="btn btn-small btn-ghost" href="<?= url('/admin/naplanovano/' . $s['id']) ?>">Upravit</a>
          <form method="post" action="<?= url('/admin/naplanovano/' . $s['id'] . '/zrusit') ?>" data-confirm="Zrušit <?= $s['kind'] === 'post' ? 'zveřejnění aktuality' : 'odeslání zprávy' ?> „<?= e($s['title']) ?>“?" class="inline"><?= csrf_field() ?>
            <button class="btn btn-small btn-ghost" type="submit">Zrušit odeslání</button></form>
        <?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>

  <?php if ($done): ?>
  <h2>Vyřízené</h2>
  <table class="table">
    <thead><tr><th>Plánováno na</th><th>Co</th><th>Stav</th></tr></thead>
    <tbody>
    <?php foreach ($done as $s): ?>
      <tr>
        <td data-label="Plánováno na"><?= e(cz_datetime($s['run_at'])) ?></td>
        <td data-label="Co"><?php if ($s['status'] === 'done' && (int) $s['result_id']): ?><a href="<?= url(($s['kind'] === 'post' ? '/aktuality/' : '/admin/zpravy/') . (int) $s['result_id']) ?>"><?= e($s['title']) ?></a><?php else: ?><?= e($s['title']) ?><?php endif ?>
          <small class="muted">· <?= e(SCHED_KINDS[$s['kind']] ?? '') ?></small></td>
        <td data-label="Stav"><?= e(SCHED_STATUS[$s['status']] ?? $s['status']) ?><?= $s['done_at'] !== '' ? ' <small class="muted">' . e(cz_datetime($s['done_at'])) . '</small>' : '' ?><?= $s['error'] !== '' ? '<br><small class="muted">' . e($s['error']) . '</small>' : '' ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
