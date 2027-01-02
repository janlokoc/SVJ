<?php /* Neobvyklá spotřeba vody – nastavení a poslední upozornění. $cfg = spot_settings(), $recent = spot_recent(). */
$num = fn(float $v) => rtrim(rtrim(number_format($v, 3, ',', ''), '0'), ','); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/odecty') ?>">← Odečty měřidel</a></p>
  <header class="page-head"><h1>Neobvyklá spotřeba vody</h1>
    <p class="lead">Z dálkových odečtů vodoměrů web pozná neobvykle vysokou spotřebu – typicky protékající splachovač, kapající kohoutek nebo prasklé potrubí – a upozorní vlastníka jednotky i správce webu.</p>
    <p><?= function_exists('help_link') ? help_link('neobvykla-spotreba-vody') : '' ?></p></header>

  <section class="card" aria-labelledby="spot-rule-h">
    <h2 id="spot-rule-h">Jak to web posuzuje</h2>
    <ul>
      <li>U každého vodoměru (studená i teplá voda) spočítá z po sobě jdoucích odečtů průměrnou spotřebu za den.</li>
      <li>Nejnovější úsek porovná s <strong>mediánem</strong> (prostřední hodnotou) denní spotřeby za předchozích 30 dní; když přicházejí jen měsíční odečty, s mediánem posledních 6 odečtů. Potřebuje aspoň 5 odečtů (3 předchozí úseky a nejnovější).</li>
      <li>Upozorní, když je denní spotřeba aspoň <strong><?= e($num($cfg['factor'])) ?>× vyšší</strong> než obvyklá a zároveň aspoň <strong><?= e($num($cfg['min'])) ?> m³ za den</strong>. Trvale protékající voda se tak pozná i v prázdném bytě.</li>
      <li>Kontrola běží jednou denně nad odečty z posledních 7 dní; každý úsek se ohlásí jen jednou.</li>
      <li>Vlastník dostane e-mail, jen když má na webu účet a zapnutá upozornění e-mailem. Správci webu dostanou souhrn vždy.</li>
    </ul>
  </section>

  <form method="post" class="card form">
    <h2>Nastavení</h2>
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="on" value="1"<?= $cfg['on'] ? ' checked' : '' ?>> <span>Hlídat neobvyklou spotřebu vody</span></label>
    <div class="form-row">
      <label>Kolikrát víc než obvykle <input type="text" name="factor" value="<?= e($num($cfg['factor'])) ?>" inputmode="decimal" required></label>
      <label>Nejméně m³ za den <input type="text" name="min" value="<?= e($num($cfg['min'])) ?>" inputmode="decimal" required></label>
    </div>
    <p class="hint">Výchozí: 3× víc než obvykle a aspoň 0,3 m³ (300 litrů) za den. Domácnost běžně spotřebuje 0,1–0,3 m³ za den; protékající splachovač až 1 m³.</p>
    <label class="check"><input type="checkbox" name="owner" value="1"<?= $cfg['owner'] ? ' checked' : '' ?>> <span>Upozornit i vlastníka jednotky <small>Jinak jde upozornění jen správcům webu.</small></span></label>
    <button class="btn" type="submit">Uložit nastavení</button>
  </form>

  <h2>Poslední upozornění</h2>
  <?php if (!$recent): ?><p class="empty">Zatím žádné.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Jednotka</th><th>Vodoměr</th><th>Období</th><th>Za den</th><th>Obvykle</th><th>Vlastník upozorněn</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $a): ?>
      <tr>
        <td data-label="Jednotka"><?= $a['number'] !== null ? e(unit_name($a)) : '–' ?></td>
        <td data-label="Vodoměr"><?= e(READING_KINDS[$a['kind']] ?? $a['kind']) ?><?= $a['meter_no'] !== '' ? ' <small class="muted">č. ' . e($a['meter_no']) . '</small>' : '' ?></td>
        <td data-label="Období"><?= cz_date($a['from_date']) ?> – <?= cz_date($a['read_date']) ?></td>
        <td data-label="Za den"><strong><?= e(spot_m3((float) $a['rate'])) ?></strong></td>
        <td data-label="Obvykle"><?= e(spot_m3((float) $a['median'])) ?></td>
        <td data-label="Vlastník upozorněn"><?= (int) $a['owners'] ? 'ano' : 'ne' ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
