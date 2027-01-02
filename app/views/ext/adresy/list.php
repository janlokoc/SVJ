<?php /** Korespondenční adresy vlastníků. @var array $o adr_overview() @var int $ask kolika vlastníků se jde zeptat @var array $errors @var string $open @var array $in */
$rows = $o['rows'];
uasort($rows, fn($a, $b) => $a['has'] <=> $b['has']);   // nejdřív ti, komu adresa chybí
?>
<div class="wrap page">
  <header class="page-head"><h1>Korespondenční adresy</h1>
    <?php if ($rows): ?><p class="lead">V katastru bývá trvalá adresa a na té vlastník nemusí bydlet. Tady máte, kam mu opravdu psát.</p><?php endif ?></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>
  <?php if (!$rows): ?><?= empty_state(['icon' => 'mail', 'title' => 'Tady bude, kam vlastníkům psát', 'text' => 'Adresa z katastru často neplatí. U každého vlastníka uvidíte, kam mu dopis opravdu dojde.', 'rows' => ['Z katastru', 'Od vlastníka', 'Chybí'], 'href' => '/admin/jednotky/import', 'label' => 'Načíst vlastníky z katastru', 'plus' => false, 'wait' => 'Vlastníky zapisuje výbor.', 'more' => '<a class="btn btn-ghost" href="' . url('/admin/jednotky') . '">Zapsat vlastníky u jednotek</a>']) ?><?php else: ?>
  <section class="card adr-stav" id="stav">
    <h2><?= $o['missing'] ? 'Korespondenční adresu nemá ' . $o['missing'] . ' z ' . cz_plural($o['people'], 'vlastníka', 'vlastníků', 'vlastníků') : 'Korespondenční adresu mají všichni' ?></h2>
    <p>Kdo ji nemá, tomu dopisy půjdou na adresu z katastru. Vlastník ji zadá sám v části Můj účet, nebo ji zapíšete níže.</p>
    <?php if ($ask): ?><form method="post" data-confirm="Poslat dotaz e-mailem? Příjemců: <?= $ask ?>."><?= csrf_field() ?><input type="hidden" name="do" value="ask">
      <button class="btn" type="submit">Zeptat se vlastníků e-mailem (<?= $ask ?>)</button></form>
      <p class="hint">Každého se web zeptá jen jednou. Komu e-mail nechodí, toho se zeptejte osobně<?= function_exists('dopis_question_pdf') && beta_visible('dopisy') ? ' nebo listem přiloženým k dopisu' : '' ?>.</p><?php endif ?>
  </section>
  <?php if ($o['lost']): ?><section class="card callout" id="nesedi"><h2>Jméno nesedí s evidencí</h2>
    <p>Tyto adresy zadal někdo, kdo u jednotky není vedený jako vlastník. Může mít v účtu jiné jméno, nebo byt prodal. Pokud je to vlastník, adresu zapište níže k jeho jménu.</p>
    <ul class="todo-list"><?php foreach ($o['lost'] as $l): ?><li><span><strong><?= e(unit_name($l['unit'])) ?></strong> <?= e($l['name'] . ': ' . adr_text($l)) ?> <small class="muted"><?= cz_date(substr($l['at'], 0, 10)) ?></small></span>
      <form method="post" data-confirm="Smazat tuto adresu?"><?= csrf_field() ?><input type="hidden" name="do" value="drop"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn-small btn-ghost" type="submit">Smazat adresu</button></form></li><?php endforeach ?></ul></section><?php endif ?>
  <table class="table" id="adresy-table"><thead><tr><th>Jednotka</th><th>Vlastník</th><th>Kam psát</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $k => $r): $k = (string) $k; $o1 = $r['options'][$r['adr']] ?? null; $v = $open === $k ? $in : null; ?>
    <tr>
      <td data-label="Jednotka"><strong><?= e(unit_name($r['unit'])) ?></strong></td>
      <td data-label="Vlastník"><?= e($r['name']) ?></td>
      <td data-label="Kam psát"><?php if ($o1): ?><?= e(adr_text($o1)) ?><br><small class="muted"><?= e($o1['label']) ?></small><?php else: ?><span class="is-neg">adresu neznáme</span><?php endif ?>
        <?php if ($r['returned'] !== ''): ?><br><small class="is-neg">dopis se odtud vrátil <?= cz_date($r['returned']) ?></small><?php endif ?></td>
      <td class="t-actions"><details class="row-more adr-edit"<?= $v ? ' open' : '' ?>><summary><?= $r['has'] ? 'Změnit' : 'Zapsat' ?></summary>
        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="name" value="<?= e($r['name']) ?>">
          <label>Ulice a číslo <input type="text" name="street" value="<?= e((string) ($v['street'] ?? ($r['has'] ? $r['street'] : ''))) ?>" maxlength="45" required></label>
          <label>PSČ a obec <input type="text" name="city" value="<?= e((string) ($v['city'] ?? ($r['has'] ? substr($r['zip'], 0, 3) . ' ' . substr($r['zip'], 3) . ' ' . $r['city'] : ''))) ?>" maxlength="60" placeholder="602 00 Brno" required></label>
          <button class="btn btn-small" type="submit">Uložit adresu</button></form>
        <?php if ($r['has']): ?><form method="post" data-confirm="Smazat korespondenční adresu? Dopisy pak půjdou na adresu z katastru."><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="name" value="<?= e($r['name']) ?>"><button class="link-danger" type="submit">Smazat adresu</button></form><?php endif ?>
      </details></td>
    </tr><?php endforeach ?>
  </tbody></table>
  <?php endif ?>
</div>
