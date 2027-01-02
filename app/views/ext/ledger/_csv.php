<?php /* Karta nahrání konta bytu tabulkou z účetnictví (návrh 35) na stránce Účetnictví – export a import; POST zůstává /admin/platby/tabulka. */
$cp = $_SESSION['ledger_csv_preview'] ?? null;
$cs = $cp['summary'] ?? null; ?>
<section class="card" id="tabulka">
  <h2>Konto bytu z jiného účetnictví (tabulka)</h2>
  <p>Vede-li účetnictví správce v jiném programu než POHODA, požádejte ho o export pohledávek (předpisy záloh, vyúčtování) a přijatých plateb do tabulky CSV. Vlastník pak v Platby a zálohy uvidí předpis po položkách a svou knihu pohledávek; Vy uvidíte <a href="<?= url('/admin/platby/kniha') ?>">knihu pohledávek domu</a>. Doklady se k jednotkám přiřadí podle variabilního symbolu.</p>
  <p><a href="<?= url('/admin/platby/tabulka-vzor.csv') ?>">Stáhnout vzorovou tabulku</a> · <?= help_link('konto-z-tabulky', 'Jak tabulku připravit') ?></p>
  <?php if ($cs): ?>
    <div class="flash flash-<?= $cs['unmatched'] || $cp['errorCount'] ? 'info' : 'ok' ?>">Soubor <?= e($cp['file']) ?>: pohledávek <strong><?= (int) $cs['receivables'] ?></strong>, plateb <strong><?= (int) $cs['payments'] ?></strong><?= $cs['skipped'] ? ', řádků jiného typu (přeskočí se) ' . (int) $cs['skipped'] : '' ?>. Přiřadí se k <strong><?= (int) $cs['units'] ?></strong> jednotkám.
      <?php if ($cs['unmatched']): ?><br>Neznámé variabilní symboly (doklady se uloží bez jednotky): <?= e(implode(', ', array_slice($cs['unmatched'], 0, 20))) ?><?= count($cs['unmatched']) > 20 ? ' …' : '' ?>.<?php endif ?>
      <?php if ($cp['errorCount']): ?><br>Řádků s chybou (neuloží se): <strong><?= (int) $cp['errorCount'] ?></strong>.<?php endif ?></div>
    <?php if ($cp['errors']): ?><ul class="hint"><?php foreach ($cp['errors'] as [$line, $err]): ?><li>řádek <?= (int) $line ?>: <?= e($err) ?></li><?php endforeach ?></ul><?php endif ?>
    <div class="actions">
      <form method="post" action="<?= url('/admin/platby/tabulka') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="save"><button class="btn" type="submit">Uložit doklady</button></form>
      <form method="post" action="<?= url('/admin/platby/tabulka') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><button class="btn btn-ghost" type="submit">Zrušit import</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="<?= url('/admin/platby/tabulka') ?>" enctype="multipart/form-data" class="form"><?= csrf_field() ?>
      <label>Tabulka CSV z účetnictví <input type="file" name="file" accept=".csv,text/csv,text/plain" required></label>
      <button class="btn" type="submit">Zkontrolovat tabulku</button></form>
    <p class="hint">Nejdřív uvidíte náhled, uloží se až po potvrzení. Opakované nahrání stejné doklady přepíše (např. když mezitím přišla úhrada).</p>
  <?php endif ?>
</section>
