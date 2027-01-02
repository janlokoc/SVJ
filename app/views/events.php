<?php $none = !$upcoming && !$past; ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Termíny</h1>
    <?php if (!$none): ?><p class="lead">Shromáždění, odečty, revize a další akce v domě. Každý termín si můžete uložit do svého kalendáře.</p><?php endif ?></header>
  <?php if ($none): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady najdete termíny', 'text' => 'Schůze, brigády a další akce. Každou si jedním klepnutím uložíte do svého kalendáře.', 'rows' => ['Za týden', 'Za měsíc', 'Proběhlo'], 'href' => obor() === '' ? '/admin/terminy/novy' : '/admin/schuze/nova', 'label' => 'Přidat první termín']) ?><?php elseif (!$upcoming): ?><p class="empty">Žádný termín teď není naplánován.</p><?php endif ?>
  <div class="ticket-list">
    <?php foreach ($upcoming as $ev): $t = strtotime($ev['event_date']); ?>
    <article class="ticket event-row">
      <div class="event-date"><span class="event-day"><?= date('j', $t) ?></span><span class="event-month"><?= month_name((int) date('n', $t), true) ?> <?= date('Y', $t) ?></span></div>
      <div>
        <h2 class="event-title"><a href="<?= url('/terminy/' . $ev['id']) ?>"><?= e($ev['title']) ?></a></h2>
        <p class="event-meta"><?= e(implode(' · ', array_filter([weekday_name((int) date('w', $t)), $ev['event_time'], $ev['place']]))) ?></p>
        <?php if ($ev['note']): ?><p class="event-note"><?= e($ev['note']) ?></p><?php endif ?>
        <div class="actions cal-actions"><a class="btn btn-small" href="<?= url('/terminy/' . $ev['id'] . '.ics') ?>">Přidat do kalendáře</a>
          <details class="cal-more"><summary>Jiný kalendář</summary>
            <a class="btn btn-small btn-ghost" href="<?= e(google_calendar_url($ev)) ?>" target="_blank" rel="noopener noreferrer">Google Kalendář</a>
            <a class="btn btn-small btn-ghost" href="<?= e(outlook_calendar_url($ev)) ?>" target="_blank" rel="noopener noreferrer">Outlook – pracovní nebo školní účet</a>
            <a class="btn btn-small btn-ghost" href="<?= e(outlook_calendar_url($ev, 'outlook.live.com')) ?>" target="_blank" rel="noopener noreferrer">Outlook – osobní účet (outlook.com, hotmail)</a></details>
          <?php if ($ev['rsvp']): ?><a class="more" href="<?= url('/terminy/' . $ev['id']) ?>">Dát vědět, zda přijdu <?= icon('arrow') ?></a><?php endif ?></div>
      </div>
    </article>
    <?php endforeach ?>
  </div>
  <?php if (!$none): ?>
  <div class="card card-soft cal-feed">
    <h2>Odebírat všechny termíny</h2>
    <p>Přidejte si kalendář domu do telefonu nebo počítače jednou a nové termíny se v něm budou objevovat samy.</p>
    <p class="actions"><a class="btn btn-small" href="<?= e(preg_replace('~^https?://~', 'webcal://', $feed)) ?>">Přidat do kalendáře v zařízení</a>
      <details class="cal-more"><summary>Jiný kalendář</summary>
        <a class="btn btn-small btn-ghost" href="https://calendar.google.com/calendar/r?cid=<?= e(rawurlencode(preg_replace('~^https?://~', 'webcal://', $feed))) ?>" target="_blank" rel="noopener noreferrer">Přidat do Google Kalendáře</a>
        <a class="btn btn-small btn-ghost" href="<?= e(outlook_subscribe_url($feed)) ?>" target="_blank" rel="noopener noreferrer">Outlook – pracovní nebo školní účet</a>
        <a class="btn btn-small btn-ghost" href="<?= e(outlook_subscribe_url($feed, 'outlook.live.com')) ?>" target="_blank" rel="noopener noreferrer">Outlook – osobní účet (outlook.com, hotmail)</a></details></p>
    <p class="hint">Nebo v kalendářové aplikaci zvolte „přidat kalendář z adresy“ (v Outlooku: Přidat kalendář → Přihlásit se k odběru z webu) a vložte: <code translate="no"><?= e($feed) ?></code><br>Adresu nesdílejte mimo dům – kdo ji zná, vidí termíny bez přihlášení.</p>
  </div>
  <?php endif ?>
  <?php if ($past): ?>
  <h2>Proběhlé termíny</h2>
  <ul class="thread-list"><?php foreach ($past as $ev): ?><li><a href="<?= url('/terminy/' . $ev['id']) ?>"><span class="thread-title"><?= e($ev['title']) ?></span><span class="thread-meta"><?= cz_date($ev['event_date'], true) ?><?= $ev['place'] ? ' · ' . e($ev['place']) : '' ?></span></a></li><?php endforeach ?></ul>
  <?php endif ?>
</div>
