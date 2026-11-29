<?php /* Modul H: návrhy a ovládání hlasování online (panel výboru, obnovuje se průběžně). $ev, $motions, $live, $timers */
$hbase = '/admin/terminy/' . $ev['id'] . '/online';
$openMotions = array_filter($motions, fn($m) => $m['status'] !== 'closed'); ?>
<ul class="hybrid-live-list">
  <?php foreach ($openMotions as $m): $on = in_array((int) $m['id'], $live, true); $tm = $timers[(int) $m['id']] ?? null; $running = $on && !($tm && $tm['ended']);
    $pr = $on ? hybrid_live_progress((int) $ev['id'], (int) $m['id']) : null; ?>
    <li class="<?= $running ? 'is-running' : '' ?>"><span class="hl-title"><?= e($m['title']) ?></span>
      <form method="post" action="<?= url($hbase) ?>" class="inline-form hl-controls"><?= csrf_field() ?><input type="hidden" name="motion_id" value="<?= $m['id'] ?>">
        <?php if ($running): ?>
          <span class="tag tag-ok">hlasuje se online<?php if ($tm && $tm['left'] !== null): ?> · zbývá <span data-countdown="<?= (int) $tm['left'] ?>"><?= (int) $tm['left'] ?> s</span><?php endif ?></span>
          <?php if ($tm && $tm['left'] !== null): ?><button class="btn btn-small btn-ghost" name="do" value="extend-30" type="submit">+30 s</button><button class="btn btn-small btn-ghost" name="do" value="extend-60" type="submit">+1 min</button><?php endif ?>
          <button class="btn btn-small" name="do" value="end" type="submit">Ukončit hlasování online</button>
        <?php elseif ($on): ?>
          <span class="tag">online hlasování skončilo</span>
          <label class="sr-only" for="dur<?= $m['id'] ?>">Délka</label><select id="dur<?= $m['id'] ?>" name="seconds"><?php foreach (HYBRID_DURATIONS as $s => $l): ?><option value="<?= $s ?>"<?= $s === 60 ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
          <button class="btn btn-small btn-ghost" name="do" value="live-on" type="submit">Pustit znovu</button>
        <?php else: ?>
          <label class="sr-only" for="dur<?= $m['id'] ?>">Délka hlasování online</label><select id="dur<?= $m['id'] ?>" name="seconds"><?php foreach (HYBRID_DURATIONS as $s => $l): ?><option value="<?= $s ?>"<?= $s === 60 ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
          <button class="btn btn-small" name="do" value="live-on" type="submit">Pustit k hlasování online</button>
        <?php endif ?>
      </form>
      <?php if ($pr): ?>
        <p class="hl-progress"><strong><?= (int) $pr['voted'] ?> z <?= (int) $pr['online'] ?></strong> online jednotek hlasovalo<?= $pr['online'] && $pr['voted'] === $pr['online'] && $running ? ' – <strong>všichni, můžete ukončit</strong>' : '' ?>.
          <?php if ($pr['missing'] && $running): ?><br><small>Ještě nehlasovali: <?= e(implode('; ', $pr['missing'])) ?></small><?php endif ?></p>
        <?php if ($pr['requests'] && $running): ?><p class="hl-request" role="status">Žádost o víc času: <?= e(implode('; ', $pr['requests'])) ?></p><?php endif ?>
      <?php endif ?>
    </li>
  <?php endforeach ?>
</ul>
