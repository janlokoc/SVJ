<?php /** Odeslané dopisy a odkud nový dopis poslat. @var array $letters @var int $waiting @var array $units @var array $next @var array $settlements @var array $templates */ ?>
<div class="wrap page">
  <header class="page-head"><h1>Dopisy poštou</h1>
    <p class="lead">Vlastníkům bez e-mailu pošlete pozvánku, vyúčtování nebo vlastní dopis na papíře přímo z webu. Vytiskne ho a doručí Česká pošta.</p>
    <p><?= help_link('dopisy-postou') ?></p></header>
  <?php $betaKey = 'dopisy'; require __DIR__ . '/../../admin/_beta.php'; ?>

  <section class="card">
    <h2>Nový dopis</h2>
    <?php if ($next || $settlements): ?><ul>
      <?php foreach ($next as $ev): ?><li><a href="<?= url('/admin/dopisy/pozvanka/' . $ev['id']) ?>">Pozvánka: <?= e($ev['title']) ?>, <?= cz_date($ev['event_date']) ?></a></li><?php endforeach ?>
      <?php foreach ($settlements as $s): ?><li><a href="<?= url('/admin/dopisy/vyuctovani/' . $s['id']) ?>"><?= e($s['title']) ?></a></li><?php endforeach ?>
    </ul><?php else: ?><p class="hint">Pozvánku nebo vyúčtování pošlete ze <a href="<?= url('/admin/shromazdeni') ?>">shromáždění</a> nebo ze zveřejněného <a href="<?= url('/admin/vyuctovani') ?>">vyúčtování</a>.</p><?php endif ?>
    <p><a class="btn btn-small" href="<?= url('/admin/dopisy/vlastni/0') ?>">Napsat dopis nebo vložit PDF</a></p>
    <p>Předlohy: <?php foreach (array_values($templates) as $i => $t): ?><?= $i ? ' · ' : '' ?><a href="<?= url('/admin/dopisy/vlastni/0?predloha=' . array_keys($templates)[$i]) ?>"><?= e($t[0]) ?></a><?php endforeach ?></p>
  </section>

  <?php if ($waiting): ?><form method="post" class="callout"><?= csrf_field() ?><input type="hidden" name="do" value="run">
    <p><strong><?= cz_plural($waiting, 'dopis čeká', 'dopisy čekají', 'dopisů čeká') ?> na odeslání.</strong> Web to dokončí sám do druhého dne, nebo to udělejte hned.</p>
    <button class="btn btn-small" type="submit">Dokončit odeslání</button></form><?php endif ?>

  <?php if ($back = array_filter($letters, fn($l) => $l['delivery'] === 'returned' && $l['delivery_on'] >= date('Y-m-d', strtotime('-60 days')))): ?><div class="callout"><p><strong><?= cz_plural(count($back), 'dopis se vrátil', 'dopisy se vrátily', 'dopisů se vrátilo') ?>.</strong> Ověřte u vlastníka <a href="<?= url('/admin/adresy') ?>">korespondenční adresu</a> a pošlete dopis znovu.</p></div><?php endif ?>
  <?php if ($letters): ?>
  <section class="card">
    <h2>Odeslané dopisy</h2>
    <table class="table"><thead><tr><th>Předáno</th><th>Komu</th><th>Co</th><th>Stav</th><th class="num">Cena</th><th></th></tr></thead><tbody>
      <?php foreach ($letters as $l): ?><tr<?= $l['status'] === 'failed' || $l['delivery'] === 'returned' ? ' class="is-unmatched"' : '' ?>>
        <td data-label="Předáno"><?= $l['posted_on'] !== '' ? cz_date($l['posted_on']) : '–' ?></td>
        <td data-label="Komu"><strong><?= e(isset($units[$l['unit_id']]) ? unit_name($units[$l['unit_id']]) : 'zrušená jednotka') ?></strong><br><?= e($l['name']) ?><br><small class="muted"><?= e($l['street'] . ', ' . substr($l['zip'], 0, 3) . ' ' . substr($l['zip'], 3) . ' ' . $l['city']) ?></small></td>
        <td data-label="Co"><?php foreach (json_decode((string) $l['files'], true) ?: [] as $i => $f): ?><a href="<?= url('/admin/dopisy/' . $l['id'] . '/dopis/' . $i) ?>" target="_blank" rel="noopener"><?= $i ? 'další soubor' : e($l['subject']) ?></a><br><?php endforeach ?><small class="muted"><?= e(DOPIS_TYPES[$l['type']][0] ?? '') ?></small></td>
        <td data-label="Stav"><?= e($l['provider'] === 'log' && $l['status'] === 'sent' ? 'zkouška, neodesláno' : (dopis_delivery_text($l) ?: (DOPIS_STATUS[$l['status']] ?? $l['status']))) ?><?= in_array($l['delivery'], ['returned', 'moving'], true) && $l['delivery_text'] !== '' ? '<br><small class="muted">' . e($l['delivery_text']) . '</small>' : '' ?><?php if ($l['tracking'] !== ''): ?><br><a href="https://www.postaonline.cz/trackandtrace/-/zasilka/cislo?parcelNumbers=<?= e(rawurlencode($l['tracking'])) ?>" target="_blank" rel="noopener"><?= e($l['tracking']) ?></a><?php endif ?><?= $l['error'] !== '' ? '<br><small class="muted">' . e($l['error']) . '</small>' : '' ?></td>
        <td data-label="Cena" class="num"><?= in_array($l['status'], ['failed', 'cancelled'], true) ? '<span class="nowrap">vráceno</span>' : e(credit_money((int) $l['price_h'])) ?></td>
        <td class="t-actions"><?php if ($l['tracking'] !== ''): ?><a href="<?= url('/admin/dopisy/' . $l['id'] . '/podaci-listek') ?>" target="_blank" rel="noopener">Podací lístek</a><?php elseif ($l['status'] === 'queued'): ?><form method="post" data-confirm="Zrušit dopis? Kredit se vrátí."><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="link-danger" type="submit">Zrušit dopis</button></form><?php endif ?></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php if (array_filter($letters, fn($l) => $l['tracking'] !== '' && $l['provider'] === 'posta' && !in_array($l['delivery'], ['delivered', 'returned'], true))): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="track"><button class="btn btn-small btn-ghost" type="submit">Zjistit stav u pošty</button></form><?php endif ?>
    <p class="hint">„Předáno“ je den podání, ne den doručení. Jestli doporučený dopis došel, zjistí web u pošty jednou denně; vrácený Vám ohlásí e-mailem. U obyčejného to zjistit nejde. Dodejka se vrátí poštou na adresu společenství. Záznamy mažeme po čtyřech letech.</p>
  </section>
  <?php endif ?>
</div>
