<?php /* Písemná výstraha – vystavení. $unit, $reason, $days, $error */ ?>
<div class="wrap page narrow">
  <p class="crumbs"><a href="<?= url('/admin/jednotky/' . (int) $unit['id']) ?>#dodrzovani">← Jednotka <?= e(unit_name($unit)) ?></a></p>
  <header class="page-head"><h1>Písemná výstraha</h1>
    <p class="lead">Výstraha podle § 1184 občanského zákoníku pro vlastníka jednotky <?= e(unit_name($unit)) ?>, který porušuje povinnosti a omezuje tím ostatní vlastníky. Web připraví text k tisku; po doručení zapište den doručení a web připomene konec lhůty.</p></header>
  <form method="post" class="card form" id="vystraha"><?= csrf_field() ?>
    <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
    <label>Důvod výstrahy <textarea name="reason" rows="8" maxlength="4000" required><?= e($reason) ?></textarea>
      <small>Konkrétně: co se děje, kdy a jak to omezuje ostatní. Předvyplněno z hlášení přiřazených k jednotce.</small></label>
    <?php $aiTarget = '#vystraha textarea[name=reason]'; $aiTasks = ['polish']; $aiContext = 'Důvod písemné výstrahy vlastníkovi jednotky. Data, místa a fakta neměň, nic nepřidávej.'; $aiFields = []; $aiOutput = null; require dirname(__DIR__, 2) . '/admin/_ai.php'; ?>
    <label>Lhůta k nápravě (dny) <input type="number" name="days" min="<?= WARN_MIN_DAYS ?>" max="365" value="<?= (int) $days ?>" required><small>Zákon vyžaduje přiměřenou lhůtu, nejméně <?= WARN_MIN_DAYS ?> dnů (§ 1184 odst. 2).</small></label>
    <div class="actions"><button class="btn" type="submit">Vystavit a připravit k tisku</button></div>
    <p class="hint">Zasahuje-li vlastník do společných částí, třeba na balkoně nebo lodžii, může společenství žalovat i o odstranění zásahu. Soud takovou žalobu neodmítne jako předčasnou jen proto, že o ní nerozhodlo shromáždění (Nejvyšší soud, 26 Cdo 2139/2026). Stanovy přesto zkontrolujte.</p>
    <p class="hint">Výstrahu podepište a doručte prokazatelně (doporučeně, do datové schránky nebo osobně proti podpisu). Návrh soudu na nařízení prodeje jednotky je něco jiného: vyžaduje souhlas většiny všech vlastníků (§ 1184 odst. 3). Nejde o právní radu.</p>
  </form>
</div>
