<?php /* Průvodce Svolat shromáždění (app/ext/routes_svolani.php). $ev, $step (1–4), $done [krok => bool], $errors, $warning a proměnné kroku. */
$id = (int) $ev['id'];
$base = '/admin/shromazdeni/' . $id . '/svolat/';
$action = $id ? url($base . $step) : url('/admin/shromazdeni/svolat') . ($_GET ? '?' . e(http_build_query(array_intersect_key($_GET, ['datum' => 1, 'program' => 1]))) : '');
?>
<div class="wrap page narrow svolani">
  <p class="crumbs"><a href="<?= url($id ? '/admin/shromazdeni/' . $id : '/admin/shromazdeni') ?>">← <?= $id ? e($ev['title']) : 'Shromáždění' ?></a></p>
  <header class="page-head"><h1>Svolat shromáždění</h1>
    <p class="lead">Čtyři kroky od data po rozeslanou pozvánku. Co vyplníte, je hned vidět na stránce shromáždění, v prezenci i v zápisu. <?= help_link('svolat-shromazdeni', 'Jak na to?') ?></p></header>
  <ol class="st-progress svolani-steps" aria-label="Kroky svolání">
    <?php foreach (SVOLANI_STEPS as $k => $label): $cls = $k === $step ? 'is-current' : ($done[$k] ? 'is-done' : ''); ?>
      <li class="<?= $cls ?>"<?= $k === $step ? ' aria-current="step"' : '' ?>><?php if ($id && $k !== $step): ?><a href="<?= url($base . $k) ?>"><span><?= $done[$k] ? '✓' : $k ?></span> <?= e($label) ?></a><?php else: ?><span><?= $k ?></span> <?= e($label) ?><?php endif ?></li>
    <?php endforeach ?>
  </ol>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <?php if ($step === 1): $d = $deadline; ?>
  <form method="post" action="<?= $action ?>" class="card form">
    <?= csrf_field() ?>
    <h2>1. Kdy, kde a jak</h2>
    <label>Název <input type="text" name="title" value="<?= e($ev['title']) ?>" maxlength="200" required></label>
    <div class="form-row">
      <label>Datum <input type="date" name="event_date" value="<?= e($ev['event_date']) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></label>
      <label>Začátek <input type="time" name="event_time" value="<?= e($ev['event_time']) ?>" required></label>
    </div>
    <label>Místo <input type="text" name="place" value="<?= e($ev['place']) ?>" maxlength="200" placeholder="např. společenská místnost, vchod A"></label>
    <label>Poznámka <small class="muted">(nepovinné)</small> <input type="text" name="note" value="<?= e($ev['note']) ?>" maxlength="500" placeholder="např. vstup ze dvora"></label>
    <div class="form-row">
      <label>Lhůta pozvánky podle Vašich stanov (dní) <input type="number" name="notice_days" value="<?= e((string) $noticeDays) ?>" min="<?= SVOLANI_MIN_DAYS ?>" max="90" inputmode="numeric" required></label>
    </div>
    <p class="hint">Kolik dní předem se pozvánka posílá, určují stanovy (často 15 dní). Když je Vaše stanovy neurčují, platí přiměřeně <strong><?= SVOLANI_LAW_DAYS ?> dní</strong> (§ 1221 odst. 1 a § 249 odst. 1 občanského zákoníku) – pak sem napište <?= SVOLANI_LAW_DAYS ?>. Datum jsme proto předvyplnili <?= SVOLANI_LAW_DAYS ?> dní dopředu.</p>
    <?php if ($d && $d['days'] >= 0): ?>
      <p class="svolani-deadline<?= $d['short'] ? ' is-warn' : '' ?>">Pozvánka odeslaná dnes by odešla <strong><?= cz_plural($d['days'], 'den', 'dny', 'dní') ?></strong> před shromážděním<?= $d['short'] ? '' : '; podle stanov ji rozešlete nejpozději <strong>' . e(cz_date($d['latest'], true)) . '</strong>' ?>.
        <?= !$d['short'] && $d['law'] && $d['need'] < SVOLANI_LAW_DAYS ? 'Je to méně než ' . SVOLANI_LAW_DAYS . ' dní – v pořádku jen tehdy, když Vaše stanovy lhůtu ' . $d['need'] . ' dní opravdu určují.' : '' ?></p>
    <?php endif ?>
    <?php if ($warning !== ''): ?>
      <div class="flash flash-info svolani-warn" role="alert"><p><strong>Krátká lhůta.</strong> <?= e($warning) ?></p>
        <label class="check"><input type="checkbox" name="short_ok" value="1"> <span>Rozumím, datum chci ponechat</span></label></div>
    <?php endif ?>
    <?php if (function_exists('hybrid_form_fields')) { hybrid_form_fields($id); } ?>
    <?php if (function_exists('hybrid_available') && hybrid_available() && !hybrid_enabled()): ?><p class="hint">Shromáždění online nebo hybridně: zapněte ho v <a href="<?= url('/admin/shromazdeni-online') ?>">Shromáždění online</a> (jen když to stanovy umožňují). Jinak je shromáždění prezenční.</p><?php endif ?>
    <label class="check"><input type="checkbox" name="rsvp" value="1"<?= $ev['rsvp'] ? ' checked' : '' ?>> <span>Sbírat přihlášky vlastníků <small>Vlastníci na webu potvrdí účast nebo zastoupení a Vy uvidíte odhad usnášeníschopnosti.</small></span></label>
    <div class="actions"><button class="btn btn-big" type="submit">Uložit a pokračovat na program</button>
      <a class="btn btn-ghost" href="<?= url($id ? '/admin/shromazdeni/' . $id : '/admin/shromazdeni') ?>"><?= $id ? 'Zpět na shromáždění' : 'Zrušit' ?></a></div>
  </form>

  <?php elseif ($step === 2): ?>
  <form method="post" action="<?= url($base . 2) ?>" class="assembly-program svolani-program">
    <?= csrf_field() ?>
    <div class="card form">
      <h2>2. Program</h2>
      <p>Pozvánka musí uvést <strong>pořad zasedání</strong>. Obvyklé body jsme připravili – zaškrtněte, které zařadit, a upravte znění. U bodů, o kterých se hlasuje, napište návrh usnesení: z něj vznikne návrh k hlasování, hlasovací lístek i řádek zápisu.</p>
      <p class="hint">Účetní závěrku, zprávu o hospodaření, rozpočet a příspěvky i volbu výboru schvaluje shromáždění (§ 1208 občanského zákoníku). Potřebnou většinu určují zákon a stanovy.</p>
    </div>
    <?php $n = 0; foreach ($rows as $i => $pt): $empty = trim((string) $pt['title']) === ''; ?>
    <fieldset class="card form assembly-point<?= !$pt['on'] ? ' is-off' : '' ?>">
      <legend><?= !empty($pt['typical']) ? 'Obvyklý bod' : 'Bod ' . (++$n) ?></legend>
      <?php if (!empty($pt['typical'])): ?><input type="hidden" name="typical[<?= $i ?>]" value="1">
        <label class="check"><input type="checkbox" name="include[<?= $i ?>]" value="1"<?= $pt['on'] ? ' checked' : '' ?>> <span>Zařadit do programu</span></label><?php endif ?>
      <div class="form-row">
        <label class="point-order">Pořadí <input type="number" name="order[<?= $i ?>]" min="1" max="99" inputmode="numeric" placeholder="<?= $i + 1 ?>"></label>
        <label class="point-title">Název bodu <input type="text" name="title[<?= $i ?>]" value="<?= e($pt['title']) ?>" maxlength="300"></label>
      </div>
      <label class="check"><input type="checkbox" name="vote[<?= $i ?>]" value="1"<?= $pt['vote'] ? ' checked' : '' ?>> <span>O bodu se hlasuje</span></label>
      <details<?= $pt['vote'] && $pt['on'] && trim((string) $pt['motion']) !== '' ? ' open' : '' ?>><summary>Vysvětlení a návrh usnesení</summary>
        <label>Vysvětlení pro vlastníky <small class="muted">(nepovinné – objeví se v pozvánce)</small> <textarea name="body[<?= $i ?>]" rows="2" maxlength="4000"><?= e($pt['body']) ?></textarea></label>
        <label>Návrh usnesení <small class="muted">(znění, o kterém se hlasuje)</small> <input type="text" name="motion[<?= $i ?>]" value="<?= e($pt['motion']) ?>" maxlength="300"></label>
        <label>Potřebná většina <select name="majority[<?= $i ?>]"><?php foreach (MAJORITY as $k => $mj): ?><option value="<?= $k ?>"<?= ($pt['majority'] ?? 'half') === $k ? ' selected' : '' ?>><?= e($mj[0]) ?></option><?php endforeach ?></select></label>
      </details>
    </fieldset>
    <?php endforeach ?>
    <?php for ($j = count($rows); $j < count($rows) + 2; $j++): ?>
    <fieldset class="card form assembly-point is-empty">
      <legend>Vlastní bod</legend>
      <div class="form-row">
        <label class="point-order">Pořadí <input type="number" name="order[<?= $j ?>]" min="1" max="99" inputmode="numeric"></label>
        <label class="point-title">Název bodu <input type="text" name="title[<?= $j ?>]" maxlength="300" placeholder="např. Výměna oken ve společných prostorách"></label>
      </div>
      <label class="check"><input type="checkbox" name="vote[<?= $j ?>]" value="1"> <span>O bodu se hlasuje</span></label>
      <details><summary>Vysvětlení a návrh usnesení</summary>
        <label>Vysvětlení pro vlastníky <textarea name="body[<?= $j ?>]" rows="2" maxlength="4000"></textarea></label>
        <label>Návrh usnesení <input type="text" name="motion[<?= $j ?>]" maxlength="300" placeholder="Shromáždění schvaluje …"></label>
        <label>Potřebná většina <select name="majority[<?= $j ?>]"><?php foreach (MAJORITY as $k => $mj): ?><option value="<?= $k ?>"><?= e($mj[0]) ?></option><?php endforeach ?></select></label>
      </details>
    </fieldset>
    <?php endfor ?>
    <p class="hint">Bez čísla v poli Pořadí zůstane pořadí jako ve formuláři, vlastní body se zařadí před diskuzi a závěr; jinak pořadí určíte čísly. Bod vynecháte odškrtnutím „Zařadit“ nebo smazáním názvu. Potřebujete víc vlastních bodů? Uložte a vraťte se na tento krok.</p>
    <div class="actions"><button class="btn btn-big" type="submit" name="do" value="next">Uložit a pokračovat na podklady</button>
      <button class="btn btn-ghost" type="submit" name="do" value="back">Uložit a zpět</button></div>
    <details class="card form svolani-fromtext"<?= $programText !== '' ? ' open' : '' ?>><summary>Máte program napsaný? Vložte ho jako text</summary>
      <label>Program jako text <textarea name="program_text" rows="6" maxlength="4000" placeholder="- Zahájení&#10;- Schválení účetní závěrky za rok 2026&#10;- Výměna oken&#10;- Závěr"><?= e($programText) ?></textarea></label>
      <?php $aiTarget = 'textarea[name=program_text]'; $aiTasks = ['program']; $aiContext = 'Shromáždění vlastníků: ' . $ev['title'] . ', ' . cz_date((string) $ev['event_date']); require __DIR__ . '/../../admin/_ai.php'; ?>
      <p class="hint">Každý bod na samostatný řádek začínající pomlčkou. Tlačítko text rozdělí na body výše (nahradí je); uloží se až tlačítkem „Uložit a pokračovat“.</p>
      <button class="btn btn-ghost" type="submit" name="do" value="text" formnovalidate>Převést text na body</button>
    </details>
  </form>

  <?php elseif ($step === 3): ?>
  <form method="post" action="<?= url($base . 3) ?>" enctype="multipart/form-data" class="card form">
    <?= csrf_field() ?>
    <h2>3. Podklady</h2>
    <p>Podklady k bodům programu musí mít každý vlastník možnost včas si prohlédnout (§ 1207 odst. 2 občanského zákoníku) – typicky účetní závěrku, zprávu o hospodaření, nabídky nebo návrh stanov. Vlastníci je uvidí po přihlášení na stránce shromáždění a pozvánka na ně odkáže.</p>
    <?php $pickId = 'svolani-docs'; $pickLabel = 'Vyberte z dokumentů'; $pickSelected = $selected; require __DIR__ . '/../../admin/_doc_pick.php'; ?>
    <label>Nebo nahrajte nové soubory <input type="file" name="files[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.odt,.ods,.jpg,.jpeg,.png"></label>
    <label>Kdo nové soubory uvidí <select name="visibility"><?php foreach (VISIBILITY as $k => $l): ?><option value="<?= $k ?>"<?= $k === 'owners' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
    <p class="hint">Nové soubory se uloží i do Dokumentů; název a kategorii vezmeme z názvu souboru a v Dokumentech je můžete upravit.</p>
    <div class="actions"><button class="btn btn-big" type="submit" name="do" value="next">Uložit a pokračovat na pozvánku</button>
      <button class="btn btn-ghost" type="submit" name="do" value="back">Uložit a zpět</button></div>
  </form>

  <?php else: $d = $deadline; ?>
  <form method="post" action="<?= url($base . 4) ?>" class="card form">
    <?= csrf_field() ?><input type="hidden" name="nonce" value="<?= e($nonce) ?>">
    <h2>4. Pozvánka</h2>
    <?php if ($sentBefore): ?><p class="flash flash-info">Pozvánka už odešla <?= e(cz_date(substr((string) $sentBefore[0]['sent_at'], 0, 10))) ?> (<?= (int) $sentBefore[0]['sent_count'] ?> příjemců). Opětovným odesláním ji dostanou všichni znovu.</p><?php endif ?>
    <p><strong>Předmět:</strong> <?= e($subject) ?></p>
    <label>Text pozvánky <textarea name="body" rows="16" maxlength="20000" required><?= e($body) ?></textarea></label>
    <?php $tourPreview = function_exists('demo_tour_now') && !empty($_SESSION['demo_tour']) && demo_visitor();   /* průvodce ukázkou: náhled hned ze serveru, stránka pak neposkočí */ ?>
    <div class="text-preview" data-preview-for="body"<?= $tourPreview ? '' : ' hidden' ?>><p class="h-small">Náhled – takhle pozvánku uvidí vlastníci</p><div class="prose" aria-live="polite"><?= $tourPreview ? format_text($body) : '' ?></div></div>
    <?php $aiTarget = 'textarea[name=body]'; $aiTasks = ['invite', 'polish']; require __DIR__ . '/../../admin/_ai.php'; ?>
    <div class="svolani-check">
      <p class="h-small">Co pozvánka musí obsahovat (§ 249 odst. 1 občanského zákoníku, pro společenství přiměřeně podle § 1221)</p>
      <ul class="svolani-checklist"><?php foreach ($contains as $what => $ok): ?><li class="<?= $ok ? 'is-ok' : 'is-missing' ?>"><span aria-hidden="true"><?= $ok ? '✓' : '!' ?></span> <?= e($what) ?><?= $ok ? '' : ' – <strong>v textu chybí</strong>' ?></li><?php endforeach ?></ul>
      <p class="hint">Kontrola platí pro text, jak ho web předvyplnil nebo jak jste ho naposledy uložili. Co dalšího má pozvánka obsahovat, mohou určit stanovy.</p>
    </div>
    <p>Pozvánka odejde e-mailem <strong><?= cz_plural($recipients, 'vlastníkovi', 'vlastníkům', 'vlastníkům') ?></strong> s účtem na webu (stejně jako Zprávy e-mailem – uvidíte ji v historii E-mailů).
      <?php if ($missing): ?><br><span class="warn"><?= e(rcpt_no_email_text($missing)) ?></span> – těm pozvánku <a href="<?= url('/admin/terminy/' . $id . '/podklady?cast[]=program') ?>">vytiskněte</a> a doručte jinak; doručení zapíšete na stránce shromáždění.<?php if (beta_visible('dopisy')): ?> Nebo ji po odeslání e-mailů <a href="<?= url('/admin/dopisy/pozvanka/' . $id) ?>">pošlete dopisem</a>.<?php endif ?><?php endif ?></p>
    <p class="svolani-deadline<?= $d['short'] ? ' is-warn' : '' ?>">Pozvánka odejde <strong><?= cz_plural($d['days'], 'den', 'dny', 'dní') ?></strong> přede dnem konání (lhůta podle stanov <?= $d['need'] ?> dní<?= $d['law'] && $d['need'] < SVOLANI_LAW_DAYS ? '; když ji stanovy neurčují, platí ' . SVOLANI_LAW_DAYS . ' dní' : '' ?>).</p>
    <?php if ($warning !== '' || $d['short']): ?>
      <div class="flash flash-info svolani-warn" role="alert"><p><strong>Krátká lhůta.</strong> <?= e(svolani_deadline_warning($d)) ?></p>
        <label class="check"><input type="checkbox" name="short_ok" value="1"> <span>Rozumím, pozvánku chci přesto poslat</span></label></div>
    <?php endif ?>
    <label class="check"><input type="checkbox" name="publish" value="1"<?= $publish ? ' checked' : '' ?>> <span>Zveřejnit pozvánku i jako aktualitu na webu <small>Jen pro přihlášené, s podklady. Hodí se jako doklad, že pozvánka byla zveřejněna.</small></span></label>
    <div class="actions"><button class="btn btn-big" type="submit">Odeslat pozvánku</button>
      <a class="btn btn-ghost" href="<?= url($base . 3) ?>">Zpět</a>
      <a class="btn btn-ghost" href="<?= url('/admin/shromazdeni/' . $id) ?>">Odeslat později</a></div>
  </form>
  <?php endif ?>
</div>
