<div class="wrap page">
  <header class="page-head"><h1>Kontakty</h1>
    <p class="lead">Správu domu zajišťuje výbor SVJ.<?php $ids = array_filter([setting('ico') !== '' ? 'IČ ' . setting('ico') : '', setting('account') !== '' ? 'číslo účtu ' . setting('account') : '']); ?><?= $ids ? ' ' . e(implode(', ', $ids)) . '.' : '' ?></p></header>
  <?php /* Výbor jedním seznamem (contacts_board): lidé s funkcí i ruční kontakty výboru, každý člověk jednou. */
    $board = $board ?? ['board' => [], 'kk' => []]; ?>
  <?php if ($board['board'] || $board['kk']): ?>
    <section class="contact-group" id="vybor">
      <h2><?= CONTACT_GROUPS['vybor'] ?></h2>
      <?php foreach (['Výbor a vedení' => $board['board'], 'Kontrolní komise' => $board['kk']] as $bodyName => $members): if (!$members) { continue; } ?>
      <?php if ($board['kk']): ?><h3 class="bodies-head"><?= e($bodyName) ?></h3><?php endif ?>
      <div class="contact-grid">
        <?php foreach ($members as $c): ?>
          <div class="contact">
            <?php if ($c['role'] !== ''): ?><p class="eyebrow"><?= e($c['role']) ?></p><?php endif ?>
            <h3><?= e($c['name']) ?></h3>
            <?php if ($c['note'] !== ''): ?><p class="contact-note"><?= e($c['note']) ?></p><?php endif ?>
            <?php if (user() && $c['units'] !== ''): ?><p class="contact-note">jednotka <?= e($c['units']) ?></p><?php endif ?>
            <?php if ($c['phone'] !== ''): ?><a class="contact-line" href="<?= e(tel_href($c['phone'])) ?>"><?= icon('phone') ?> <?= e($c['phone']) ?></a><?php endif ?>
            <?php if ($c['email'] !== ''): ?><a class="contact-line" href="mailto:<?= e($c['email']) ?>"><?= icon('mail') ?> <?= e($c['email']) ?></a><?php endif ?>
            <?php if ($c['user_id'] && user() && feature_on('zpravy') && $c['user_id'] !== (int) user()['id']): ?><a class="contact-line" href="<?= url('/zpravy/' . $c['user_id']) ?>"><?= icon('chat') ?> Napsat zprávu</a><?php endif ?>
          </div>
        <?php endforeach ?>
      </div>
      <?php endforeach ?>
    </section>
  <?php endif ?>
  <?php foreach (CONTACT_GROUPS as $k => $label): if ($k === 'vybor' || empty($groups[$k])) continue; ?>
    <section class="contact-group<?= $k === 'havarie' ? ' is-alert' : '' ?>" id="<?= $k ?>">
      <h2><?= $k === 'havarie' ? icon('alert') . ' ' : '' ?><?= $label ?></h2>
      <div class="contact-grid">
        <?php foreach ($groups[$k] as $c): ?>
          <div class="contact">
            <?php if ($c['role']): ?><p class="eyebrow"><?= e($c['role']) ?></p><?php endif ?>
            <h3><?= e($c['name']) ?></h3>
            <?php if ($c['note']): ?><p class="contact-note"><?= e($c['note']) ?></p><?php endif ?>
            <?php if ($c['phone']): ?><a class="contact-line" href="<?= e(tel_href($c['phone'])) ?>"><?= icon('phone') ?> <?= e($c['phone']) ?></a><?php endif ?>
            <?php if ($c['email']): ?><a class="contact-line" href="mailto:<?= e($c['email']) ?>"><?= icon('mail') ?> <?= e($c['email']) ?></a><?php endif ?>
          </div>
        <?php endforeach ?>
      </div>
      <?php if ($k === 'havarie' && setting('emergency_note')): ?><div class="prose callout"><?= format_text(setting('emergency_note')) ?></div><?php endif ?>
    </section>
  <?php endforeach ?>
</div>
