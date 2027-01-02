<?php /* Stavební řízení (návrh #49). $rows (stav_list), $errors, $in (odeslaný formulář při chybě), $today */
$ro = is_audit();
$val = fn(string $k) => e((string) ($in[$k] ?? ''));
?>
<div class="wrap page">
  <header class="page-head"><h1>Stavební řízení</h1>
    <p class="lead">Když stavební úřad povoluje záměr, kterého jsou vlastníci jednotek účastníky (stavba na domě nebo vedle něj), zastupuje je společenství (zákon č.&nbsp;283/2021&nbsp;Sb., § 183). Vyrozumění o zahájení řízení proto obvykle přijde do datové schránky společenství a výbor má na námitky jen krátkou lhůtu.</p></header>

  <section class="card">
    <h2>Co platí</h2>
    <ul>
      <li>Úřad ve vyrozumění vyzve k námitkám ve lhůtě <strong>10 dnů od doručení výzvy</strong> (§ 188 odst. 1). Rozhodující je lhůta a případné ústní jednání uvedené ve vyrozumění.</li>
      <li>Námitky je třeba uplatnit nejpozději při ústním jednání, a nebylo-li nařízeno, ve lhůtě z vyrozumění; k později podaným úřad přihlédne, jen týkají-li se později doplněných podkladů (§ 190 odst. 1). V námitce uveďte důvody (§ 190 odst. 3).</li>
      <li>Vlastník jednotky, který nechce být zastupován společenstvím, to může oznámit stavebnímu úřadu; zastoupení pak končí (§ 183).</li>
    </ul>
    <p class="hint">Zapište sem každé vyrozumění – web lhůtu připomene v Co je potřeba. O záměru je vhodné vlastníky informovat aktualitou, aby mohli výboru včas říct své připomínky. Nejde o právní radu; znění zákona ověřeno k 19. 12. 2026.<?php if (function_exists('platform_url')): ?> Podrobně v článku <a href="<?= e(platform_url('/pruvodce/namitky-ve-stavebnim-rizeni')) ?>" target="_blank" rel="noopener">Námitky ve stavebním řízení</a>.<?php endif ?></p>
  </section>

  <?php if (!$ro): ?>
  <form method="post" action="<?= url('/admin/stavebni-rizeni') ?>" class="card form" id="nove" data-create="Zapsat vyrozumění"><?= csrf_field() ?>
    <h2>Zapsat vyrozumění</h2>
    <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
    <label>Čeho se řízení týká <input type="text" name="subject" maxlength="250" required value="<?= $val('subject') ?>" placeholder="Např. Nástavba sousedního domu Lipová 5"></label>
    <div class="form-row">
      <label>Stavební úřad <input type="text" name="authority" maxlength="200" value="<?= $val('authority') ?>" placeholder="Např. Stavební úřad Brno-střed"></label>
      <label>Číslo jednací <input type="text" name="ref_no" maxlength="100" value="<?= $val('ref_no') ?>"></label>
    </div>
    <div class="form-row form-row-top">
      <label>Doručeno společenství <input type="date" name="received_on" required value="<?= $val('received_on') ?>"></label>
      <label>Námitky do <input type="date" name="deadline" value="<?= $val('deadline') ?>"><small>Podle vyrozumění. Necháte-li prázdné, doplní se 10 dnů od doručení.</small></label>
      <label>Ústní jednání <input type="date" name="hearing_on" value="<?= $val('hearing_on') ?>"><small>Jen bylo-li nařízeno.</small></label>
    </div>
    <label>Poznámka nebo text námitky <textarea name="note" rows="4" maxlength="5000"><?= $val('note') ?></textarea></label>
    <?php $aiTarget = '#nove textarea[name=note]'; $aiTasks = ['polish']; $aiContext = ''; $aiFields = ['subject' => 'Řízení']; $aiOutput = null; require dirname(__DIR__, 2) . '/admin/_ai.php'; ?>
    <div class="actions"><button class="btn" type="submit">Uložit vyrozumění</button></div>
  </form>
  <?php endif ?>

  <section class="card">
    <h2>Řízení</h2>
    <?php if (!$rows): ?><p class="muted">Zatím žádné zapsané řízení.</p><?php endif ?>
    <?php foreach ($rows as $r): $open = $r['status'] === 'open'; $late = $open && $r['deadline'] !== '' && $r['deadline'] < $today; ?>
      <article class="stav-item" id="r<?= (int) $r['id'] ?>">
        <h3><?= e($r['subject']) ?></h3>
        <p><span class="tag<?= $late ? ' tag-late' : ($open ? '' : ' tag-ok') ?>"><?= e(STAV_STATUS[$r['status']] ?? $r['status']) ?></span>
          Námitky do <strong><?= e(cz_date($r['deadline'])) ?></strong><?= $r['hearing_on'] !== '' ? ' · ústní jednání ' . e(cz_date($r['hearing_on'])) : '' ?>
          · doručeno <?= e(cz_date($r['received_on'])) ?><?= $r['authority'] !== '' ? ' · ' . e($r['authority']) : '' ?><?= $r['ref_no'] !== '' ? ' · č. j. ' . e($r['ref_no']) : '' ?></p>
        <?php if ($r['note'] !== ''): ?><p><?= nl2br(e($r['note'])) ?></p><?php endif ?>
        <?php if (!$ro): ?>
        <form method="post" action="<?= url('/admin/stavebni-rizeni') ?>" class="inline-form"><?= csrf_field() ?>
          <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <label class="sr-only" for="st<?= (int) $r['id'] ?>">Stav řízení</label>
          <select name="status" id="st<?= (int) $r['id'] ?>"><?php foreach (STAV_STATUS as $k => $t): ?><option value="<?= $k ?>"<?= $k === $r['status'] ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select>
          <button class="btn btn-small btn-ghost" type="submit">Změnit stav</button>
        </form>
        <form method="post" action="<?= url('/admin/stavebni-rizeni') ?>" class="inline-form" data-confirm="Smazat záznam o řízení?"><?= csrf_field() ?>
          <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="btn btn-small btn-ghost" type="submit">Smazat záznam</button>
        </form>
        <?php endif ?>
      </article>
    <?php endforeach ?>
  </section>
</div>
