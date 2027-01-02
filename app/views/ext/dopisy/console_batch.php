<?php /** Kontrola a odeslání zásilky výborům. @var array $batch @var array $sender @var bool $ready */
$draft = $batch['confirmed_at'] === '';
$bad = count(array_filter($batch['letters'], fn($l) => $l['problem'] !== ''));
$ok = count($batch['letters']) - $bad;
$personal = (bool) array_filter(array_column($batch['letters'], 'code'));
$noName = $personal ? count(array_filter($batch['letters'], fn($l) => $l['greeting'] === '')) : 0;
$noIco = $personal ? count(array_filter($batch['letters'], fn($l) => $l['ico'] === '')) : 0;
$waiting = count(array_filter($batch['letters'], fn($l) => in_array($l['status'], ['queued', 'sending', 'unsure'], true)));
$zip = fn(string $z) => substr($z, 0, 3) . ' ' . substr($z, 3); ?>
<div class="wrap page">
  <header class="page-head"><p class="crumbs"><a href="<?= url('/posta') ?>">← Dopisy výborům</a></p><h1><?= e($batch['title']) ?></h1></header>
  <?php if (posta_post_due((int) $batch['id'])): ?>
  <section class="card" id="prispevek">
    <h2>Dopisy odešly. Zveřejněte ještě dnes příspěvek</h2>
    <p>Dejte ho na facebookovou stránku a připněte ho nahoru místo představení. Kdo dopis dostane, si tam ověří, že je od nás.</p>
    <blockquote class="prose"><?= nl2br(e(POSTA_FACEBOOK_POST)) ?></blockquote>
    <p class="actions"><button class="btn" type="button" data-copy="<?= e(POSTA_FACEBOOK_POST) ?>">Zkopírovat text</button></p>
    <form method="post" action="<?= url('/zarizeni/hotovo/prispevek-dopisy') ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Hotovo, je zveřejněný</button></form>
  </section>
  <?php endif ?>
  <section class="card">
    <p><a href="<?= url('/posta/' . (int) $batch['id'] . '/dopis') ?>" target="_blank" rel="noopener">Otevřít dopis</a> · <?= e(DOPIS_TYPES[$batch['type']][0]) ?> · <?= cz_plural((int) $batch['sheets'], 'list', 'listy', 'listů') ?>, tisk oboustranný a barevný</p>
    <p>Odesílatel na obálce: <strong><?= e($sender['name']) ?></strong>, <?= e($sender['street'] . ', ' . $zip($sender['zip']) . ' ' . $sender['city']) ?></p>
    <p><?php if ($personal): ?><strong>Každý dům má v dopise vlastní QR kód</strong> na stránku se svým názvem, kde si web založí jedním klepnutím.<?= $noIco ? ' Bez IČO: ' . $noIco . '. U nich stránka ukáže jen název a adresu z obálky, bez výboru z rejstříku.' : '' ?><?= $noName ? ' Bez oslovení jménem: ' . $noName . '. Tyto dopisy osloví celý výbor.' : '' ?><?php else: ?>Dopis je pro všechny stejný, místo pro vlastní QR kód domu v něm není.<?php endif ?></p>
    <?php if ($draft): ?>
      <?php if ($bad): ?><p class="callout"><strong><?= cz_plural($bad, 'adresa má', 'adresy mají', 'adres má') ?> chybu a dopis na ni neodejde.</strong> Opravte ji v souboru a zásilku nahrajte znovu, nebo pošlete jen ostatní.</p><?php endif ?>
      <?php if ($ok && $ready): ?>
      <form method="post" data-confirm="Odeslat <?= cz_plural($ok, 'dopis', 'dopisy', 'dopisů') ?>? Vrátit to nejde a pošta je naúčtuje."><?= csrf_field() ?><input type="hidden" name="do" value="send"><button class="btn" type="submit">Odeslat <?= cz_plural($ok, 'dopis', 'dopisy', 'dopisů') ?></button></form>
      <p class="hint">Cenu naúčtuje Česká pošta podle svého ceníku. <?= is_staging() ? 'Tady na zkušebním webu se nic neposílá, dopisy se jen zapíšou.' : 'Nejdřív doporučujeme poslat jeden dopis na vlastní adresu. Po odeslání celé zásilky Vám web připomene příspěvek na Facebook.' ?></p>
      <?php elseif ($ok): ?><p class="callout">Odeslat půjde, až bude nastavený účet u České pošty.</p><?php endif ?>
      <form method="post" data-confirm="Smazat návrh zásilky?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link-danger" type="submit">Smazat návrh</button></form>
    <?php elseif ($waiting): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="run"><p><strong><?= cz_plural($waiting, 'dopis čeká', 'dopisy čekají', 'dopisů čeká') ?> na odeslání.</strong> Web to dokončí do druhého dne, nebo to udělejte hned.</p><button class="btn btn-small" type="submit">Dokončit odeslání</button></form>
    <?php endif ?>
  </section>
  <section class="card"><h2>Adresy na obálkách</h2>
    <table class="table"><thead><tr><th>Komu</th><th>Adresa</th><th>Stav</th><?php if ($personal): ?><th>Dopis a web</th><?php endif ?></tr></thead><tbody>
    <?php foreach ($batch['letters'] as $l): ?><tr<?= $l['problem'] !== '' || $l['status'] === 'failed' ? ' class="is-unmatched"' : '' ?>>
      <td data-label="Komu"><strong><?= e($l['company']) ?></strong><?= $l['name'] !== '' ? '<br>' . e($l['name']) : '' ?><?= $l['greeting'] !== '' ? '<br><small class="muted">' . e($l['greeting']) . '</small>' : '' ?></td>
      <td data-label="Adresa"><?= e($l['street']) ?><br><?= e($zip($l['zip']) . ' ' . $l['city']) ?></td>
      <td data-label="Stav"><?php if ($l['problem'] !== ''): ?><?= e($l['problem']) ?><?php elseif ($l['status'] === 'draft'): ?>v pořádku<?php else: ?><?= e($l['provider'] === 'log' && $l['status'] === 'sent' ? 'zkouška, neodesláno' : (DOPIS_STATUS[$l['status']] ?? $l['status'])) ?><?= $l['posted_on'] !== '' ? ' ' . cz_date($l['posted_on']) : '' ?><?= $l['tracking'] !== '' ? '<br>' . e($l['tracking']) : '' ?><?= $l['error'] !== '' ? '<br><small class="muted">' . e($l['error']) . '</small>' : '' ?><?php endif ?></td>
      <?php if ($personal): ?><td data-label="Dopis a web"><a href="<?= url('/posta/' . (int) $batch['id'] . '/dopis?komu=' . (int) $l['id']) ?>" target="_blank" rel="noopener">Dopis</a> · <a href="<?= e(platform_url(letter_path($l))) ?>" target="_blank" rel="noopener">Stránka domu</a><?php if ($l['site'] !== ''): ?><br><?= letter_state($l)[0] === 'mine' ? 'web založen ' . cz_date(substr($l['site_at'], 0, 10)) . ', zatím bez e-mailu' : 'web založen ' . cz_date(substr($l['site_at'], 0, 10)) . ' a převzat' ?><?php endif ?></td><?php endif ?>
    </tr><?php endforeach ?></tbody></table>
  </section>
</div>
