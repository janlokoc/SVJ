<?php /* Administrace: jedno shromáždění po krocích. $ev, $o (assembly_overview), $qr (QR kód stránky pro vlastníky), $errors */
$id = (int) $ev['id'];
$t = '/admin/terminy/' . $id;
$n = $o['notice'];
$att = $o['att'];
$p = $o['presence'];
$step = function (bool $done, string $title, string $body, array $links = [], string $problem = '', string $key = ''): void {
    echo '<li class="st-step' . ($done ? ' is-done' : '') . ($problem !== '' ? ' has-problem' : '') . '"' . ($key !== '' ? ' id="' . e($key) . '"' : '') . '><span class="st-mark" aria-hidden="true">' . ($done ? '✓' : '') . '</span><div>'
        . '<h3>' . e($title) . '</h3>' . ($body !== '' ? '<p>' . $body . '</p>' : '') . ($problem !== '' ? '<p class="st-problem">' . $problem . '</p>' : '');
    if ($links) {
        echo '<p class="st-actions">';
        foreach ($links as $i => [$label, $href]) {
            echo '<a class="btn btn-small' . ($i ? ' btn-ghost' : '') . '" href="' . e(url($href)) . '">' . e($label) . '</a> ';
        }
        echo '</p>';
    }
    echo '</div></li>';
};
$phases = ASSEMBLY_STEPS;
$order = array_keys($phases);
$cur = array_search($o['step'], $order, true);
$numUnits = fn(int $x) => $x === 1 ? 'jednotka' : ($x >= 2 && $x <= 4 ? 'jednotky' : 'jednotek');
?>
<div class="wrap page assembly-detail">
  <p class="crumbs"><a href="<?= url('/admin/shromazdeni') ?>">← Shromáždění</a></p>
  <header class="page-head"><h1><?= e($ev['title']) ?></h1>
    <p class="lead"><?= weekday_name((int) date('w', strtotime($ev['event_date']))) ?> <?= cz_date($ev['event_date'], true) ?><?= $ev['event_time'] ? ' v ' . e($ev['event_time']) : '' ?><?= $ev['place'] ? ' · ' . e($ev['place']) : '' ?>.
      <?= help_link('shromazdeni', 'Celý postup shromáždění') ?></p>
    <p class="actions"><?php if ($ev['event_date'] > date('Y-m-d') && $n['sent'] === ''): ?><a class="btn btn-small" href="<?= url('/admin/shromazdeni/' . $id . '/svolat/' . ($o['points'] ? 4 : 2)) ?>">Pokračovat ve svolání</a> <?php endif ?><a class="btn btn-small btn-ghost" href="<?= url($t) ?>">Upravit datum, místo a podklady</a> <a class="btn btn-small btn-ghost" href="<?= url('/shromazdeni/' . $id) ?>">Jak to vidí vlastníci</a></p></header>
  <?php require __DIR__ . '/../../_errors.php'; ?>

  <?php if ($o['substituteOf']): ?>
  <p class="flash flash-info">Toto je <strong>náhradní shromáždění</strong>: usnášet se může, když jsou přítomni vlastníci s alespoň <?= ASSEMBLY_SUBSTITUTE_PERCENT ?> % všech hlasů (§ 1210 občanského zákoníku). <a href="<?= url('/admin/shromazdeni/' . (int) $o['substituteOf']) ?>">Původní shromáždění</a></p>
  <?php endif ?>
  <?php if ($o['failed']): $votePts = $o['votePoints']; ?>
  <section class="card assembly-next" id="co-dal">
    <h2>Shromáždění nebylo usnášeníschopné. Co dál?</h2>
    <p>Přítomno bylo <strong><?= percent_cz($p['percent']) ?></strong> všech hlasů, potřeba je <?= $o['substituteOf'] ? 'alespoň ' . (int) $p['threshold'] . ' %' : 'víc než ' . (int) $p['threshold'] . ' %' ?>. Usnesení proto přijmout nešlo. Zákon nabízí tyto cesty:</p>
    <div class="assembly-next-grid">
      <div>
        <h3>Rozhodnout mimo zasedání (per rollam)</h3>
        <p>Kdo shromáždění svolal, může písemně navrhnout, aby vlastníci o týchž záležitostech rozhodli mimo zasedání – i když to stanovy výslovně neupravují (§ 1211 odst. 1). Lhůta pro vyjádření je 15 dnů, pokud stanovy neurčí delší, a většina se počítá ze všech hlasů v domě (§ 1214).</p>
        <?php if ($votePts): ?>
        <p class="st-actions"><a class="btn btn-small" href="<?= url('/admin/hlasovani/nove') ?>?ze-shromazdeni=<?= $id ?>">Připravit hlasování z programu (<?= $votePts ?> <?= $votePts === 1 ? 'bod' : ($votePts <= 4 ? 'body' : 'bodů') ?>)</a></p>
        <p class="hint">Hlasování se předvyplní body programu, o kterých se mělo hlasovat. Před zveřejněním ho zkontrolujete a upravíte.</p>
        <?php else: ?><p class="hint">V programu není žádný bod, o kterém se hlasuje. <a href="<?= url('/admin/shromazdeni/' . $id . '/program') ?>">Upravit program</a></p><?php endif ?>
        <?php foreach ($o['polls'] as $pl): ?><p>Už založeno: <a href="<?= url('/admin/hlasovani/' . $pl['id']) ?>"><?= e($pl['title']) ?></a></p><?php endforeach ?>
      </div>
      <?php if (!$o['substituteOf']): ?>
      <div>
        <h3>Svolat náhradní shromáždění</h3>
        <p>Jen když ho připouštějí Vaše stanovy. Náhradní shromáždění se může usnášet už při účasti vlastníků s alespoň <?= ASSEMBLY_SUBSTITUTE_PERCENT ?> % všech hlasů (§ 1210). Kdo a v jaké lhůtě ho svolává, určují stanovy.</p>
        <?php if ($o['substitute']): ?>
        <p>Založeno: <a href="<?= url('/admin/shromazdeni/' . (int) $o['substitute']['id']) ?>"><?= e($o['substitute']['title']) ?></a> (<?= cz_date($o['substitute']['event_date']) ?>)</p>
        <?php else: ?>
        <form method="post" action="<?= url('/admin/shromazdeni/' . $id) ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="substitute">
          <label>Datum <input type="date" name="date" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>"></label>
          <label>Začátek <input type="time" name="time" value="<?= e($ev['event_time']) ?>"></label>
          <label class="check"><input type="checkbox" name="statutes" value="1" required> Stanovy našeho společenství náhradní shromáždění připouštějí</label>
          <button class="btn btn-small" type="submit">Založit náhradní shromáždění</button></form>
        <p class="hint">Založí se nový termín se stejným programem a návrhy usnesení. Pozvánku rozešlete podle stanov.</p>
        <?php endif ?>
      </div>
      <?php endif ?>
      <div>
        <h3>Krajní možnost: soud</h3>
        <p>Byla-li záležitost shromáždění řádně předložena a nerozhodlo o ní, protože nebylo usnášeníschopné, může kterýkoli vlastník z důležitého důvodu navrhnout, aby rozhodl soud (§ 1209 odst. 3). Web v tom nepomůže – poraďte se s právníkem.</p>
      </div>
    </div>
    <p class="hint">Přehled není právní rada; rozhodující jsou Vaše stanovy a zákon. <?= help_link('shromazdeni', 'Návod: co přesně web připraví', 'neusnasenischopne') ?></p>
  </section>
  <?php endif ?>

  <ol class="st-progress" aria-label="Kroky shromáždění">
    <?php foreach ($order as $i => $k): ?><li class="<?= $i < $cur ? 'is-done' : ($i === $cur ? 'is-current' : '') ?>"<?= $i === $cur ? ' aria-current="step"' : '' ?>><a href="#<?= $k ?>"><span><?= $i + 1 ?></span> <?= e($phases[$k]) ?></a></li><?php endforeach ?>
  </ol>

  <details class="card st-phase<?= $cur > 0 ? ' is-done' : '' ?>" id="svolani"<?= $o['step'] === 'svolani' || $o['step'] === 'pred' ? ' open' : '' ?>>
    <summary><span class="st-num">1</span> Svolání <small class="muted">program, pozvánka a lhůta</small></summary>
    <ul class="st-steps">
      <?php $step($ev['place'] !== '', 'Datum a místo', e(cz_date($ev['event_date'], true) . ($ev['event_time'] ? ' v ' . $ev['event_time'] : '') . ($ev['place'] !== '' ? ', ' . $ev['place'] : '')) . '.',
          [['Upravit', $t]], $ev['place'] === '' ? 'Chybí místo konání – pozvánka ho musí uvést.' : ''); ?>
      <li class="st-step<?= $o['points'] ? ' is-done' : ' has-problem' ?>" id="program"><span class="st-mark" aria-hidden="true"><?= $o['points'] ? '✓' : '' ?></span><div>
        <h3>Program po bodech</h3>
        <?php if ($o['pointList']): ?><ol class="assembly-points"><?php foreach ($o['pointList'] as $pt): ?><li><?= e($pt['title']) ?><?= $pt['vote'] ? ' <span class="tag">hlasuje se</span>' : '' ?><?php if ($pt['vote'] && $pt['motion'] !== ''): ?><br><small class="muted">Návrh usnesení: <?= e($pt['motion']) ?></small><?php endif ?></li><?php endforeach ?></ol>
        <?php else: ?><p class="st-problem">Program zatím chybí. Pozvánka musí obsahovat program.</p><?php endif ?>
        <p class="st-actions"><a class="btn btn-small" href="<?= url('/admin/shromazdeni/' . $id . '/program') ?>"><?= $o['points'] ? 'Upravit program' : 'Napsat program' ?></a></p></div></li>
      <?php
        $mailText = '';
        foreach ($o['mailings'] as $ml) {
            $mailText .= 'E-mailem ' . cz_date(substr((string) $ml['sent_at'], 0, 10)) . ' – ' . (int) $ml['sent_count'] . ' příjemcům' . ((int) $ml['tracked'] ? ', otevřelo ' . (int) $ml['opened'] : '') . '. ';
        }
        // Jednotky bez e-mailu vlastníka: pozvánka není hotová, dokud výbor nezapíše doručení jinak (vyvěšení, schránky).
        $reach = $o['reach'];
        $gap = $reach['missing'] && $o['meta']['notice_date'] === '';
        $toUnits = $reach['reached'] . ($reach['reached'] === 1 ? ' jednotce' : ' jednotkám') . ' z ' . $reach['total'];
        if ($o['mailings'] && $reach['missing']) {
            $mailText .= 'Odesláno e-mailem ' . $toUnits . '. ';
        }
        if ($o['meta']['notice_date'] !== '') {
            $mailText .= 'Vyvěšeno / doručeno ' . cz_date($o['meta']['notice_date']) . ($o['meta']['notice_how'] !== '' ? ' (' . $o['meta']['notice_how'] . ')' : '') . '. ';
        }
        // Dopisy poštou (app/ext/dopisy_lib.php): jednotka, které dopis odešel, už mezi chybějící nepatří.
        $post = beta_visible('dopisy') && $ev['event_date'] > date('Y-m-d');
        if ($post && ($byPost = dopisy_by_unit('pozvanka', $id))) {
            $mailText .= dopisy_summary('pozvanka', $id);
            $reach['missing'] = array_values(array_filter($reach['missing'], fn($u) => ($byPost[(int) $u['id']]['status'] ?? '') !== 'sent'));
            $gap = $reach['missing'] && $o['meta']['notice_date'] === '';
        }
        $step($n['sent'] !== '' && !$gap, 'Pozvánka', e(trim($mailText)) ?: 'Pozvánku pošlete e-mailem všem vlastníkům a vyvěste v domě. E-mail se předvyplní z údajů shromáždění a obsahuje odkaz na přihlášku.',
            [['Poslat pozvánku e-mailem', '/admin/zpravy/nova?termin=' . $id], ['Program k vyvěšení (tisk)', $t . '/podklady?cast[]=program'], ...($post ? [['Poslat dopisem', '/admin/dopisy/pozvanka/' . $id]] : [])],
            $gap ? e(rcpt_no_email_text($reach['missing'])) . ' – ' . ($post ? 'těmto vlastníkům pozvánku pošlete dopisem, nebo ji doručte jinak a doručení zapište níže.' : 'těmto vlastníkům pozvánku vytiskněte a doručte jinak a doručení zapište níže.') : '', 'pozvanka');
        $step($n['ok'] === true && !$gap, 'Lhůta ' . $n['need'] . ' dní',
            'Pozvánku je třeba rozeslat nejméně ' . $n['need'] . ' dní přede dnem konání (lhůta podle stanov nastavená v <a href="' . e(url('/admin/shromazdeni/' . $id . '/svolat/1')) . '">průvodci svoláním</a>) – nejpozději <strong>' . cz_date($n['deadline'], true) . '</strong>. Když stanovy lhůtu neurčují, platí ' . SVOLANI_LAW_DAYS . ' dní.'
            . ($n['ok'] === true ? ' Pozvánka odešla ' . $n['days'] . ' dní předem' . ($gap ? ', e-mailem ale jen ' . $toUnits : '') . '.' : ''),
            [], $n['ok'] === false ? 'Pozvánka odešla jen ' . $n['days'] . ' dní předem. Shromáždění svolané pozdě může být napadnutelné – zvažte nový termín.' : ($n['sent'] === '' && $n['deadline'] < date('Y-m-d') && $ev['event_date'] >= date('Y-m-d') ? 'Lhůta už uplynula a pozvánka není zapsaná. Pokud jste ji vyvěsili nebo doručili jinak, zapište to níže.' : ''));
      ?>
      <li class="st-step"><span class="st-mark" aria-hidden="true"></span><div>
        <h3>Pozvánka vyvěšená v domě nebo doručená jinak</h3>
        <form method="post" action="<?= url('/admin/shromazdeni/' . $id) ?>" class="form-row assembly-notice"><?= csrf_field() ?><input type="hidden" name="do" value="notice">
          <label>Dne <input type="date" name="notice_date" value="<?= e($o['meta']['notice_date']) ?>"></label>
          <label>Jak <input type="text" name="notice_how" value="<?= e($o['meta']['notice_how']) ?>" maxlength="200" placeholder="např. vyvěšeno na nástěnce, do schránek"></label>
          <button class="btn btn-small btn-ghost" type="submit">Uložit doručení</button></form>
        <p class="hint">E-mail odeslaný přes web se sem zapíše sám. Zápis slouží jako doklad o svolání.</p></div></li>
      <?php if ($o['hybrid']): ?>
        <?php $step(true, 'Forma shromáždění', e(HYBRID_FORMS[$o['hybrid']['form']] ?? 'Prezenční') . '. Online nebo hybridní formu nastavíte v úpravě shromáždění, pokud ji stanovy umožňují.', [['Upravit formu', $t]]); ?>
      <?php endif ?>
    </ul>
  </details>

  <details class="card st-phase<?= $cur > 1 ? ' is-done' : '' ?>" id="pred"<?= $o['step'] === 'pred' || $o['step'] === 'svolani' ? ' open' : '' ?>>
    <summary><span class="st-num">2</span> Před shromážděním <small class="muted">přihlášky, plné moci, podklady k tisku</small></summary>
    <ul class="st-steps">
      <?php $step($o['sharesReady'], 'Spoluvlastnické podíly', $o['sharesReady'] ? 'Všechny jednotky mají podíl – web podle nich počítá usnášeníschopnost a výsledky.' : '',
          $o['sharesReady'] ? [] : [['Doplnit podíly', '/admin/jednotky']], $o['sharesReady'] ? '' : 'Podíl chybí u ' . $o['sharesGap']['missing'] . ' z ' . $o['sharesGap']['units'] . ' jednotek. Bez podílů nejde zahájit prezenci ani hlasování.'); ?>
      <?php if ($ev['rsvp']): $c = $att['counts']; ?>
        <?php $step($c['none'] < $att['units'], 'Přihlášky vlastníků', 'Přihlášeno <strong>' . percent_cz($att['percent']) . '</strong> hlasů – osobně ' . $c['yes'] . ', v zastoupení ' . $c['proxy'] . ', nepřijde ' . $c['no'] . ', bez odpovědi ' . $c['none'] . '. '
            . ($att['quorate'] ? 'Podle přihlášek bude shromáždění usnášeníschopné.' : 'Podle přihlášek zatím nebude usnášeníschopné (potřeba víc než ' . (int) $att['threshold'] . ' %).'),
            [['Přihlášky', $t . '/ucast']]); ?>
      <?php else: ?>
        <?php $step(false, 'Přihlášky vlastníků', 'Sběr účasti je vypnutý – vlastníci na webu nedají vědět, zda přijdou.', [['Zapnout v úpravě', $t]]); ?>
      <?php endif ?>
      <?php $step($att['counts']['proxy'] === 0 || $o['proxyFiles'] >= $att['counts']['proxy'], 'Plné moci předem', 'Zastoupení ohlášeno u ' . (int) $att['counts']['proxy'] . ' ' . $numUnits((int) $att['counts']['proxy']) . ', podepsaných plných mocí nahráno ' . $o['proxyFiles'] . '. Zmocněnec stejně přinese originál.', [['Přihlášky a plné moci', $t . '/ucast']]); ?>
      <?php $step((bool) $o['docs'], 'Podklady pro vlastníky', $o['docs'] ? e(implode(', ', array_column($o['docs'], 'title'))) . '.' : 'K shromáždění nejsou připojené dokumenty (účetní závěrka, nabídky, návrhy).', [['Připojit dokumenty', $t]]); ?>
      <li class="st-step<?= $o['groups'] ? ' is-done' : '' ?>"><span class="st-mark" aria-hidden="true"><?= $o['groups'] ? '✓' : '' ?></span><div>
        <h3>Hlasovací karty a tisk</h3>
        <p>Jednotky se stejným podílem mají kartu stejné barvy:
          <?php foreach ($o['groups'] as $g): ?><?= card_badge($g['label'], $g['color']) ?> <small class="muted"><?= e($g['share']) ?> · <?= count($g['units']) ?></small> <?php endforeach ?></p>
        <p class="st-actions"><a class="btn btn-small" href="<?= url($t . '/podklady') ?>">Podklady k tisku</a> <a class="btn btn-small btn-ghost" href="<?= url('/admin/shromazdeni/skupiny') ?>">Barvy a názvy skupin</a> <a class="btn btn-small btn-ghost" href="<?= url('/admin/shromazdeni/slouceni') ?>">Sloučení jednotek (byt + garáž)</a></p></div></li>
    </ul>
  </details>

  <details class="card st-phase<?= $cur > 2 ? ' is-done' : '' ?>" id="na-miste"<?= $o['step'] === 'na-miste' ? ' open' : '' ?>>
    <summary><span class="st-num">3</span> Na místě <small class="muted">prezence, usnášeníschopnost, hlasování</small></summary>
    <ul class="st-steps">
      <?php $step($p !== null && $p['quorate'], 'Prezence a usnášeníschopnost', $p ? 'Přítomno <strong>' . percent_cz($p['percent']) . '</strong> hlasů – shromáždění ' . ($p['quorate'] ? 'je' : 'není') . ' usnášeníschopné. Osobně ' . $p['counts']['yes'] . ', zmocněnci ' . $p['counts']['proxy'] . ($p['counts']['online'] ? ', online ' . $p['counts']['online'] : '') . ($o['phone'] ? ' (z toho mobilem hlasuje ' . $o['phone'] . ')' : '') . '.'
          : 'U vchodu odklikáte přítomné na tabletu nebo telefonu; web hned sečte podíly.', [['Prezence a hlasování', $t . '/prezence-na-miste']]); ?>
      <?php $step($o['motions'] > 0 && $o['closed'] === $o['motions'], 'Hlasování o návrzích', $o['motions'] ? 'Návrhů ' . $o['motions'] . ', uzavřeno ' . $o['closed'] . '.' : 'Návrhy k hlasování web nabídne z bodů programu.',
          [['Návrhy a hlasování', $t . '/prezence-na-miste#navrhy']]); ?>
      <li class="st-step"><span class="st-mark" aria-hidden="true"></span><div>
        <h3>Jak se v sále hlasuje</h3>
        <ul class="assembly-methods">
          <li><strong>Kartami po skupinách:</strong> každá jednotka má kartu v barvě své skupiny (zmocněnec za 3 jednotky zvedá 3 karty). U návrhu zapíšete jen počty zvednutých karet každé barvy.</li>
          <li><strong>Mobilem:</strong> kdo je osobně a má telefon, u prezence zaškrtněte „hlasuje mobilem“. Vlastník otevře stránku shromáždění (QR kód) a hlasuje tam; do karet se nepočítá.</li>
          <li><strong>Jmenovitě:</strong> u každé jednotky kliknete její hlas (vhodné pro malý dům nebo tajné sčítání nevyžadované).</li>
        </ul>
        <div class="assembly-qr"><?= $qr ?><p class="hint">Stránka shromáždění pro vlastníky:<br><code><?= e(absolute_url('/shromazdeni/' . $id)) ?></code><br>Vytiskněte nebo ukažte na plátně – vlastník se přihlásí na webu a v den shromáždění tu najde hlasování.</p></div>
      </div></li>
    </ul>
  </details>

  <details class="card st-phase<?= $o['minutes'] ? ' is-done' : '' ?>" id="po"<?= $o['step'] === 'po' ? ' open' : '' ?>>
    <summary><span class="st-num">4</span> Po shromáždění <small class="muted">zápis, výsledky, zveřejnění</small></summary>
    <ul class="st-steps">
      <li class="st-step<?= $o['results']['motions'] ? ' is-done' : '' ?>"><span class="st-mark" aria-hidden="true"><?= $o['results']['motions'] ? '✓' : '' ?></span><div>
        <h3>Výsledky usnesení</h3>
        <?php if ($o['results']['motions']): ?><ul class="result-list"><?php foreach ($o['results']['motions'] as $r): ?><li class="<?= $r['passed'] ? 'is-passed' : 'is-failed' ?>"><strong><?= $r['passed'] ? 'Přijato' : 'Nepřijato' ?>:</strong> <?= e($r['title']) ?> <small class="muted">– pro <?= percent_cz($r['basis'] === 'all' ? $r['yesOfAll'] : $r['yes']) ?> <?= $r['basis'] === 'all' ? 'všech hlasů' : 'přítomných' ?></small></li><?php endforeach ?></ul><?php else: ?><p>Zatím žádné uzavřené hlasování.</p><?php endif ?>
        <?php if ($o['results']['open']): ?><p class="st-problem">Neuzavřených návrhů: <?= $o['results']['open'] ?>. Uzavřete je v Prezenci a hlasování – výsledek se tím zafixuje.</p><?php endif ?>
        <?php foreach ($o['polls'] as $pl): ?><p>Hlasování mimo zasedání: <a href="<?= url('/admin/hlasovani/' . $pl['id'] . '/vysledky') ?>"><?= e($pl['title']) ?></a></p><?php endforeach ?>
      </div></li>
      <?php $step(false, 'Zápis a přílohy', 'Zápis se sestaví z prezence, programu a výsledků. Doplňte předsedajícího, zapisovatele a průběh, pak ho vytiskněte nebo uložte jako PDF. Lhůtu pro vyhotovení zápisu určují stanovy.',
          [['Zápis ze shromáždění', $t . '/zapis'], ['Protokol hlasování', $t . '/protokol-hlasovani'], ['Prezenční listina', $t . '/prezence']]); ?>
      <li class="st-step<?= $o['minutes'] ? ' is-done' : '' ?>"><span class="st-mark" aria-hidden="true"><?= $o['minutes'] ? '✓' : '' ?></span><div>
        <h3>Zveřejnění zápisu</h3>
        <?php if ($o['minutes']): ?><p>Zveřejněno: <?php foreach ($o['minutes'] as $d): ?><a href="<?= url('/admin/dokumenty/' . $d['id']) ?>"><?= e($d['title']) ?></a> <small class="muted">(<?= e(VISIBILITY[$d['visibility']] ?? '') ?>)</small> <?php endforeach ?></p><?php endif ?>
        <form method="post" action="<?= url('/admin/shromazdeni/' . $id) ?>" enctype="multipart/form-data" class="form assembly-publish"><?= csrf_field() ?><input type="hidden" name="do" value="minutes">
          <label>Podepsaný zápis (PDF nebo sken) <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.odt" required></label>
          <label>Kdo ho uvidí <select name="visibility"><option value="residents">Jen přihlášení obyvatelé</option><option value="public">Veřejné</option></select></label>
          <button class="btn btn-small" type="submit"><?= $o['minutes'] ? 'Nahrát další verzi' : 'Zveřejnit zápis' ?></button></form>
        <p class="hint">Zápis se uloží do Dokumentů (Zápisy ze shromáždění) a vlastníci ho uvidí u shromáždění spolu s výsledky.</p></div></li>
    </ul>
  </details>
</div>
