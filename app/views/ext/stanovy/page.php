<?php /* Rozbor stanov. $doc, $res, $resolution, $pick */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Rozbor stanov</h1>
    <p class="lead">Upravují Vaše stanovy online shromáždění, hlasování per rollam a elektronické doručování? Tady to uvidíte a ke každé chybějící věci dostanete vzorovou formulaci změny a návrh usnesení.</p></header>
  <?php if (!$doc): ?>
    <div class="card"><p>Stanovy zatím nejsou nahrané mezi Základní dokumenty.</p>
      <p><a class="btn" href="<?= url('/admin/dokumenty/zakladni') ?>#stanovy">Nahrát stanovy</a></p></div>
  <?php else: ?>
    <p class="muted">Stanovy: <a href="<?= url('/soubor/' . $doc['id']) ?>?nahled"><?= e($doc['original_name']) ?></a> · posouzeno <?= e(cz_date(substr($res['at'], 0, 10))) ?> <?= $res['ai'] ? 'pomocí AI' : 'vyhledáním klíčových slov (bez AI)' ?></p>
    <?php if (mb_strlen(trim($doc['text'])) < 200): ?><p class="flash flash-error">Ze souboru stanov se nepodařilo přečíst text (sken?). Rozbor proto nemusí odpovídat – nahrajte stanovy jako PDF s textem nebo DOCX.</p><?php endif ?>
    <?php $key = statutes_key_clause($doc['text']); if ($key !== null): ?>
      <section class="card statute-check" id="klic-prispevku">
        <p><span class="status status-in_progress">zkontrolujte</span> <strong>Klíč příspěvků ve stanovách</strong></p>
        <p>Stanovy zřejmě určují, jak se mezi jednotky dělí příspěvky na správu domu. Jiný klíč než podle podílů na společných částech ale může určit jen <strong>prohlášení vlastníka</strong> (§ 1180 odst. 1 občanského zákoníku; Nejvyšší soud, 26 Cdo 2959/2025).</p>
        <p>Pokud se na tom vlastníci dohodli ve stanovách před 1. 7. 2020, pravidlo platí dál jako součást prohlášení. Novější klíč nechte posoudit právníkem.</p>
        <p><small class="muted">Nalezeno: „<?= e($key) ?>“ – zkontrolujte, že jde opravdu o příspěvky na správu domu, ne o zálohy na služby.</small></p>
        <p><a href="<?= e(platform_url('/pruvodce/prispevky-na-spravu-domu')) ?>">Jak se příspěvky určují</a></p>
      </section>
    <?php endif ?>
    <form method="get" action="<?= url('/admin/stanovy-rozbor') ?>#usneseni">
    <?php foreach (STATUTE_CHECKS as $k => [$name, $why, , $tpl]): $c = $res['checks'][$k] ?? ['status' => 'ne', 'where' => '', 'note' => '', 'quote' => '']; ?>
      <section class="card statute-check" id="<?= e($k) ?>">
        <p><span class="status status-<?= $c['status'] === 'ano' ? 'done' : ($c['status'] === 'castecne' ? 'in_progress' : 'rsvp-no') ?>"><?= e(STATUTE_STATUS[$c['status']]) ?></span> <strong><?= e($name) ?></strong><?= $c['where'] !== '' ? ' <small class="muted">(' . e($c['where']) . ')</small>' : '' ?></p>
        <p class="muted"><?= e($why) ?></p>
        <?php if ($c['note'] !== ''): ?><p><?= e($c['note']) ?></p><?php endif ?>
        <?php if ($c['quote'] !== '' && !$res['ai']): ?><p><small class="muted">Nalezeno: „<?= e($c['quote']) ?>“ – zkontrolujte, že jde opravdu o tuto úpravu.</small></p><?php endif ?>
        <?php if ($c['status'] !== 'ano'): ?>
          <details><summary>Vzorová formulace</summary><p><?= e($tpl) ?></p></details>
          <label class="check"><input type="checkbox" name="doplnit[]" value="<?= e($k) ?>"<?= in_array($k, $pick, true) ? ' checked' : '' ?>> <span>Zařadit do návrhu usnesení</span></label>
        <?php endif ?>
      </section>
    <?php endforeach ?>
    <?php if (!empty($res['other'])): ?><section class="card"><h2>Další zjištění</h2><ul><?php foreach ($res['other'] as $o): ?><li><?= e($o) ?></li><?php endforeach ?></ul></section><?php endif ?>
    <div class="actions"><button class="btn" type="submit">Sestavit návrh usnesení</button></div>
    </form>
    <?php if ($resolution !== ''): ?>
      <section class="card" id="usneseni"><h2>Návrh usnesení pro shromáždění</h2>
        <label class="sr-only" for="resolution">Text návrhu usnesení</label>
        <textarea id="resolution" rows="14" readonly><?= e($resolution) ?></textarea>
        <p class="hint">Text zkopírujte do pozvánky jako bod programu. Potřebnou většinu pro změnu stanov určují stanovy a zákon; po schválení se úplné znění stanov zakládá do sbírky listin.</p></section>
    <?php endif ?>
        <?= ai_budget_note('Pravidla hlasování ze stanov Vám AI posoudí přesněji než základní rozbor.') ?>
        <form method="post" action="<?= url('/admin/stanovy-rozbor') ?>" class="actions"><?= csrf_field() ?>
      <?php if (ai_available()): ?><button class="btn btn-ghost" type="submit" name="do" value="ai">Posoudit přesněji pomocí AI</button><?php endif ?>
      <button class="btn btn-ghost" type="submit" name="do" value="basic">Posoudit znovu bez AI</button>
    </form>
  <?php endif ?>
  <p class="hint">Vzorové formulace jsou obecné a nejde o právní radu. Před shromážděním je vhodné změnu stanov nechat zkontrolovat právníkem. Posouzení pomocí AI se počítá do kreditů AI.</p>
</div>
