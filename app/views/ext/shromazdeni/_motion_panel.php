<?php /* Panel u návrhu (Prezence na místě): sčítání karet po skupinách a hlasování mobilem v sále.
 $ev, $p, $m, $res, $tally (null = jmenovitě), $voters (card_voters), $phone (unit_id => true), $live, $timer, $progress, $remote */
$closed = $m['status'] === 'closed';
$action = url('/admin/shromazdeni/' . $ev['id'] . '/hlasovani');
$negative = !empty($res['negative']);
$cardCount = array_sum(array_column($voters, 'n'));
$units = fn(int $n) => $n === 1 ? 'jednotka' : ($n >= 2 && $n <= 4 ? 'jednotky' : 'jednotek');
?>
<div class="assembly-panel">
  <?php if ($phone && !$remote && !$closed): ?>
  <div class="assembly-phone">
    <p><strong>Mobilem v sále hlasuje <?= count($phone) ?> <?= $units(count($phone)) ?>.</strong>
      <?php if ($live && $timer && !$timer['ended']): ?>Hlasování na mobilech běží<?= $timer['left'] !== null ? ' – zbývá <strong data-countdown="' . (int) $timer['left'] . '">' . (int) $timer['left'] . ' s</strong>' : '' ?>. Hlasovalo <?= (int) $progress['voted'] ?> z <?= (int) $progress['phone'] ?>. <a href="<?= url('/admin/terminy/' . $ev['id'] . '/prezence-na-miste') ?>#m<?= $m['id'] ?>">Obnovit</a>
      <?php elseif ($live): ?>Hlasování na mobilech skončilo – hlasovalo <?= (int) $progress['voted'] ?> z <?= (int) $progress['phone'] ?>.
      <?php else: ?>Než se zeptáte na karty, pusťte návrh na mobily – vlastníci ho uvidí na stránce shromáždění.<?php endif ?></p>
    <form method="post" action="<?= $action ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="motion_id" value="<?= $m['id'] ?>">
      <?php if ($live && $timer && !$timer['ended']): ?><button class="btn btn-small btn-ghost" name="do" value="phone-off" type="submit">Ukončit hlasování na mobilech</button>
      <?php else: ?><input type="hidden" name="do" value="phone-on"><span class="muted">Pustit na mobily:</span>
        <?php foreach ([60 => '1 minuta', 120 => '2 minuty', 0 => 'bez limitu'] as $sec => $lbl): ?><button class="btn btn-small<?= $sec === 60 ? '' : ' btn-ghost' ?>" name="seconds" value="<?= $sec ?>" type="submit"><?= e($lbl) ?></button> <?php endforeach ?><?php endif ?>
    </form>
  </div>
  <?php endif ?>

  <?php if ($closed && !empty($res['cards'])): ?>
  <div class="table-wrap"><table class="table card-tally" data-no-tools>
    <caption>Karty po skupinách</caption>
    <thead><tr><th>Skupina</th><th>Karet v sále</th><th>Pro</th><th>Proti</th><th>Zdržel se</th><th>Nehlasoval</th></tr></thead>
    <tbody><?php foreach ($res['cards'] as $g): ?><tr><td data-label="Skupina"><?= card_badge((string) $g['label'], (string) $g['color']) ?> <small class="muted"><?= e((string) $g['share']) ?></small></td>
      <td data-label="Karet v sále"><?= (int) $g['present'] ?></td><td data-label="Pro"><?= (int) $g['yes'] ?></td><td data-label="Proti"><?= (int) $g['no'] ?></td><td data-label="Zdržel se"><?= (int) $g['abstain'] ?></td><td data-label="Nehlasoval"><?= (int) $g['none'] ?></td></tr><?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>

  <?php if (!$closed && $tally === null): ?>
  <form method="post" action="<?= $action ?>" class="inline-form card-switch"><?= csrf_field() ?><input type="hidden" name="motion_id" value="<?= $m['id'] ?>">
    <button class="btn btn-small btn-ghost" name="do" value="cards-on" type="submit">Sčítat kartami po skupinách</button>
    <span class="hint">Skrutátor zapíše jen počty zvednutých karet každé barvy; web je přepočítá podle podílů.</span></form>
  <?php elseif (!$closed): ?>
  <form method="post" action="<?= $action ?>" class="form card-count"><?= csrf_field() ?><input type="hidden" name="motion_id" value="<?= $m['id'] ?>">
    <p class="hint">Zeptejte se <?= $negative ? '„Kdo je proti? Kdo se zdržel?“ – kdo kartu nezvedne, hlasuje pro (negativní hlasování podle stanov)' : '„Kdo je pro? Kdo je proti? Kdo se zdržel?“ – kdo kartu nezvedne, počítá se jako zdržel se' ?>. Kartou hlasuje v sále <?= $cardCount ?> <?= $units($cardCount) ?><?= $phone ? '; kdo hlasuje mobilem, se do karet nepočítá' : '' ?>.</p>
    <div class="table-wrap"><table class="table card-tally" data-no-tools>
      <thead><tr><th>Skupina</th><th>Karet v sále</th><?php if (!$negative): ?><th>Pro</th><?php endif ?><th>Proti</th><th>Zdržel se</th><th>Nehlasoval</th></tr></thead>
      <tbody><?php foreach ($voters as $gid => $g): $t = $tally[$gid] ?? ['yes' => 0, 'no' => 0, 'abstain' => 0]; if (!$g['n'] && !array_sum($t)) { continue; } ?>
        <tr data-card-group="<?= (int) $g['n'] ?>"<?= array_sum($t) > $g['n'] ? ' class="is-over"' : '' ?>><td data-label="Skupina"><?= card_badge($g['label'], $g['color']) ?> <small class="muted"><?= e($g['share']) ?></small></td>
          <td data-label="Karet v sále"><?= (int) $g['n'] ?></td>
          <?php foreach ($negative ? ['no', 'abstain'] : ['yes', 'no', 'abstain'] as $k): ?><td data-label="<?= e(MOTION_CHOICES[$k]) ?>"><label><span class="sr-only"><?= e(MOTION_CHOICES[$k]) ?> – skupina <?= e($g['label']) ?></span><input type="number" name="c[<?= (int) $gid ?>][<?= $k ?>]" value="<?= (int) $t[$k] ?>" min="0" max="<?= (int) $g['n'] ?>" inputmode="numeric" class="input-count"></label></td><?php endforeach ?>
          <td data-label="Nehlasoval" data-card-rest><?= max(0, $g['n'] - array_sum($t)) ?></td></tr>
      <?php endforeach ?>
      <?php if (!$cardCount): ?><tr><td colspan="6" class="muted">V sále teď nikdo nehlasuje kartou – nejdřív vyplňte prezenci.</td></tr><?php endif ?></tbody>
    </table></div>
    <div class="actions"><button class="btn btn-small" name="do" value="cards-save" type="submit">Uložit počty karet</button>
      <button class="link-btn" name="do" value="cards-off" type="submit" formnovalidate>hlasovat raději jmenovitě</button></div>
  </form>
  <?php endif ?>
</div>
