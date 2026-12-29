<?php /* Hlasování mobilem v sále. $ev, $units (jednotky vlastníka hlasující mobilem), $motions (puštěné k hlasování), $myVotes, $sig,
   $grantUnits (jednotky, které účet zastupuje), $grantVotes */
$grantUnits ??= [];
$grantVotes ??= [];
$voting = $units || $grantUnits;
$base = '/shromazdeni/' . $ev['id'] . '/hlasovat'; ?>
<div class="wrap page narrow hybrid-owner"<?= $voting ? ' data-hybrid-poll="' . e(url($base . '/stav')) . '" data-hybrid-sig="' . e($sig) . '"' : '' ?>>
  <header class="page-head">
  <p class="crumbs"><a href="<?= url('/shromazdeni/' . $ev['id']) ?>">← <?= e($ev['title']) ?></a></p>
  <p class="eyebrow"><?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] ? ' <span>v</span> ' . e($ev['event_time']) : '' ?></p>
  <h1>Hlasování v sále</h1>
  </header>
  <?php if (!$voting): ?>
    <div class="flash flash-info">Mobilem hlasuje vlastník, kterého výbor u prezence zapsal jako přítomného osobně s hlasováním mobilem. Když jste přišli a chcete hlasovat mobilem, řekněte to u prezence – jinak hlasujete kartou.</div>
  <?php else: ?>
    <p class="lead">Hlasujete za <?= e(implode(', ', array_map('unit_name', array_merge($units, $grantUnits)))) ?>. Kartu nezvedejte – Váš hlas se započítá odtud.</p>
    <?php if (!$motions): ?>
      <p class="muted" aria-live="polite">Právě se o ničem nehlasuje. Jakmile předsedající pustí návrh k hlasování, objeví se tady sám (stránka se obnovuje).</p>
    <?php endif ?>
    <?php foreach ($motions as $m): $mine = $myVotes[(int) $m['id']] ?? null; $left = $m['closes_at'] !== '' ? max(0, strtotime($m['closes_at']) - time()) : null; ?>
      <article class="card hybrid-motion<?= $mine ? ' is-voted' : '' ?>" id="m<?= $m['id'] ?>">
        <h2 class="h3"><?= e($m['title']) ?></h2>
        <p class="muted">Potřeba: <?= e((MAJORITY[$m['majority']] ?? MAJORITY['half'])[0]) ?></p>
        <?php if ($left !== null): ?><p class="hybrid-countdown" aria-live="polite">Na hlasování zbývá <strong data-countdown="<?= $left ?>"><?= $left ?> s</strong></p><?php endif ?>
        <?php if ($units): ?>
        <form method="post" action="<?= url($base) ?>" class="actions hybrid-choices">
          <?= csrf_field() ?><input type="hidden" name="motion_id" value="<?= $m['id'] ?>">
          <?php foreach (['yes' => 'Pro', 'no' => 'Proti', 'abstain' => 'Zdržuji se'] as $k => $label): ?>
            <button class="btn btn-big<?= $mine === $k ? '' : ' btn-ghost' ?>" type="submit" name="choice" value="<?= $k ?>"<?= $mine === $k ? ' aria-pressed="true"' : '' ?>><?= e($label) ?><?= $mine === $k ? ' ✓' : '' ?></button>
          <?php endforeach ?>
        </form>
        <p class="hint"><?= $mine ? 'Váš hlas: <strong>' . e(MOTION_CHOICES[$mine]) . '</strong>. Do konce hlasování ho můžete změnit.' : 'Když do konce hlasování nic nezvolíte, počítáte se jako „zdržel se“.' ?></p>
        <?php endif ?>
        <?php require __DIR__ . '/../zmocneni/_vote.php'; ?>
      </article>
    <?php endforeach ?>
    <p class="hint">Když Vám telefon přestane fungovat, řekněte to výboru u prezence – přepne Vás na hlasování kartou.</p>
  <?php endif ?>
</div>
