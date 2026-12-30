<?php /** Počáteční stavy účtů. @var int $y @var array $rows @var bool $readonly */ ?>
<div class="wrap page ucd">
  <header class="page-head"><h1>Počáteční stavy <?= $y ?></h1></header>
  <p class="lead">Opište zůstatky účtů z rozvahy k 31. 12. <?= $y - 1 ?>. Najdete je v poslední účetní závěrce, nebo je dodá účetní.</p>
  <form class="card form" method="post" action="<?= url('/admin/vydaje/denik/pocatek') ?>"><?= csrf_field() ?><input type="hidden" name="rok" value="<?= $y ?>">
    <table class="table ucp-table" data-no-tools><thead><tr><th>Účet</th><th>Má dáti, aktiva (Kč)</th><th>Dal, pasiva (Kč)</th><th>Skupina</th></tr></thead><tbody>
    <?php foreach ($rows as $i => $r): $n = $r['account'] !== '' ? $r['account'] : 'další účet'; ?><tr>
      <?php foreach (['account' => ['Účet', 'Číslo účtu'], 'md' => ['Má dáti', 'Má dáti'], 'd' => ['Dal', 'Dal']] as $k => [$l, $al]): ?><td data-label="<?= $l ?>"><input type="text" inputmode="decimal" name="r[<?= $i ?>][<?= $k ?>]" value="<?= e($r[$k]) ?>" aria-label="<?= e($al . ', ' . $n) ?>"<?= $readonly ? ' disabled' : '' ?>></td><?php endforeach ?>
      <td data-label="Skupina"><?= e(UCD_GROUPS[substr($r['account'], 0, 2)] ?? '') ?></td></tr><?php endforeach ?>
    </tbody></table>
    <p class="hint">Řádky bez částky se neuloží. Obě strany se musí rovnat, jinak web stavy neuloží.</p>
    <?php if (!$readonly): ?><button class="btn">Uložit počáteční stavy</button><?php endif ?></form>
  <p><a href="<?= url('/admin/vydaje/denik?rok=' . $y) ?>">Zpět na účetní deník</a></p>
</div>
