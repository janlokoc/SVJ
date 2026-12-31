<?php /* Web služby: stránka oboru mimo SVJ. $kind, $o (OBORY), $p (app/obory_data.php), $demo, $error */ $gift = obor_gift(); ?>
<section class="wrap lp-section lp-page-head ds-pruh">
  <h1><?= e($p['h1']) ?></h1>
  <p class="lead"><?= e($p['lead']) ?></p>
  <div class="actions">
    <a class="btn btn-big" href="<?= url('/registrace') ?>?druh=<?= e($kind) ?>">Založit web zdarma</a>
    <?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?>
  </div>
</section>
<section class="lpx-section obor-page">
  <div class="wrap">
    <p class="note"><strong>Web je zdarma.</strong> Napište IČO nebo název, údaje načteme z rejstříku a web je hotový za pár minut. Nic se samo neobjedná. Kdo chce, může si dobít kredit na umělou inteligenci.<?php if ($gift): ?> <a href="#prispevek">Dobrovolný příspěvek</a> na provoz je vítaný.<?php endif ?></p>
    <h2>Co po Vás chtějí předpisy a s čím web pomůže</h2>
    <table class="table">
      <thead><tr><th>Co je potřeba</th><th>Předpis</th><th>Co udělá web</th></tr></thead>
      <tbody><?php foreach ($p['duties'] as [$what, $law, $web]): ?>
        <tr><td data-label="Co je potřeba"><strong><?= e($what) ?></strong></td><td data-label="Předpis"><?= e(strtr($law, ['§ ' => "§\u{a0}", 'odst. ' => "odst.\u{a0}"])) ?></td><td data-label="Co udělá web"><?= e($web) ?></td></tr><?php endforeach ?></tbody>
    </table>
    <p class="muted obor-after"><?= e($p['law']) ?> Odpovědnost zůstává na Vás, web lhůty připomíná a počítá hlasy.</p>
  </div>
</section>
<section class="lpx-section">
  <div class="wrap">
    <h2>Podívejte se očima každého z nich</h2>
    <div class="mgr-grid">
      <?php foreach (obor_roles($kind) as [$name, $text]): ?><div class="card"><h3><?= e($name) ?></h3><p><?= e($text) ?></p></div><?php endforeach ?>
    </div>
  </div>
</section>
<?php if ($articles = pruvodce_poradi($kind)): /* bez článků se nadpis neukáže */ ?>
<section class="lpx-section" id="clanky">
  <div class="wrap">
    <h2>Články pro <?= e($o['for']) ?></h2>
    <ul class="area-links guide-list">
      <?php foreach ($articles as $ps): $foto = pruvodce_foto($ps); ?>
      <li><a href="<?= url('/pruvodce/' . $ps) ?>"><?php if ($foto): ?><img class="guide-thumb" src="<?= e(asset($foto['src'])) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= icon('doc') ?><?php endif ?><span><strong><?= e(PRUVODCE[$ps][0]) ?></strong><small><?= e(PRUVODCE[$ps][1]) ?></small></span></a></li>
      <?php endforeach ?>
    </ul>
  </div>
</section>
<?php endif ?>
<section class="lpx-section">
  <div class="wrap">
    <h2>Časté otázky</h2>
    <?php foreach ($p['faq'] as [$q, $a]): ?><details class="lp-faq"><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details><?php endforeach ?>
  </div>
</section>
<section class="lpx-section" id="ai">
  <div class="wrap">
    <h2>S čím pomůže umělá inteligence</h2>
    <ul><?php foreach ($p['ai'] as $x): ?><li><?= e($x) ?></li><?php endforeach ?></ul>
    <p>AI jen navrhne, vedení zkontroluje a uloží. Je dobrovolná a platí se z předem dobitého kreditu, jen když ji použijete.<?php if (credit_shown()): ?> Jeden krátký text stojí<?= bez_dph() ?>: <?= e(ai_price_examples()) ?>. Fotky a delší dokumenty stojí víc, podle délky.<?php endif ?></p>
  </div>
</section>
<?php if ($gift): ?>
<section class="lpx-section" id="prispevek">
  <div class="wrap">
    <h2>Dobrovolný příspěvek na provoz</h2>
    <p>Web je zdarma. Když Vám pomáhá, přispějte na provoz služby, kolik chcete. Bez příspěvku o nic nepřijdete a s ním nic navíc nezískáte.</p>
    <div class="card pay-how">
      <div class="pay pay-how-body">
        <div class="pay-qr"><?= $gift['qr'] ?><small>Částku zadáte v bankovní aplikaci</small></div>
        <dl class="pay-data"><dt>Číslo účtu</dt><dd><?= e($gift['account']) ?></dd><?php if ($gift['recipient'] !== ''): ?><dt>Příjemce</dt><dd><?= e($gift['recipient']) ?></dd><?php endif ?><dt>Zpráva</dt><dd>Příspěvek na provoz webu</dd></dl>
      </div>
      <div class="pay-phone"><button class="btn" type="button" data-pay-qr-save="qr-prispevek.png">Uložit QR kód do telefonu</button>
        <button class="btn btn-ghost" type="button" data-copy="<?= e($gift['account']) ?>">Zkopírovat číslo účtu</button></div>
    </div>
  </div>
</section>
<?php endif ?>
<section class="lpx-section" id="ozveme-se">
  <div class="wrap">
    <h2>Chybí Vám něco?</h2>
    <form method="post" action="<?= url($o['path']) ?>#ozveme-se" class="card form">
      <?= csrf_field() ?>
      <?php if ($error !== ''): ?><p class="flash flash-error" role="alert"><?= e($error) ?></p><?php endif ?>
      <p>Napište nám, co by web pro <?= e($o['for']) ?> měl ještě umět. Ozveme se Vám.</p>
      <div class="form-row">
        <label>Jméno (nepovinné) <input type="text" name="lead_name" value="<?= e(post('lead_name')) ?>" maxlength="80" autocomplete="name"></label>
        <label>E-mail nebo telefon <input type="text" name="lead_contact" value="<?= e(post('lead_contact')) ?>" maxlength="120" required autocomplete="email"></label>
      </div>
      <label>Název (nepovinné) <input type="text" name="lead_house" value="<?= e(post('lead_house')) ?>" maxlength="120"></label>
      <label>Co Vám dnes zabírá nejvíc času? (nepovinné) <textarea name="lead_note" rows="2" maxlength="400"><?= e(post('lead_note')) ?></textarea></label>
      <p class="hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
      <p class="hint">Kontakt použijeme jen k tomu, abychom se Vám ozvali (<a href="<?= url('/ochrana-udaju') ?>" target="_blank" rel="noopener">ochrana osobních údajů</a>).</p>
      <div class="actions"><button class="btn" type="submit">Ozvěte se mi</button></div>
    </form>
    <p class="muted obor-after">Web už máme pro <a href="<?= url('/') ?>">společenství vlastníků</a>. Ukázky: <?php $links = []; foreach (OBORY as $k => $other) { if ($k !== $kind) { $links[] = '<a href="' . url($other['path']) . '">' . e(mb_strtolower($other['nav'])) . '</a>'; } } echo implode(', ', $links); ?>.</p>
  </div>
</section>
