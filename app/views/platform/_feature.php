<?php /** Detail připravované funkce. Vstup: $key, $back (adresa zpět), $notifyUrl, $notified (bool), $askEmail (bool) */
[[$name, $short, $price], $d] = dopis_price_fill([PLANNED_FEATURES[$key], PLANNED_DETAILS[$key]]); $price = price_text($price); ?>
<header class="page-head ds-pruh"><p class="crumbs"><a href="<?= e($back) ?>">← Zpět na přehled</a></p>
<span class="tag"><?= e($d['state'][0] ?? 'zvažujeme') ?></span><h1><?= e($name) ?></h1><p class="lead"><?= e($d['lead']) ?></p></header>
<div class="feature-detail">
  <section><h2>Jaký problém to řeší</h2><p><?= e($d['problem']) ?></p></section>
  <section><h2>Co přesně to bude dělat</h2><ol><?php foreach ($d['how'] as $step): ?><li><?= e(price_text($step)) ?></li><?php endforeach ?></ol></section>
  <?php if (!empty($d['links'])): ?>
  <section><h2>Podívejte se</h2><ul><?php foreach ($d['links'] as $path => $label): ?><li><a href="<?= e(platform_url($path)) ?>"><?= e($label) ?></a></li><?php endforeach ?></ul></section>
  <?php endif ?>
  <?php if (!empty($d['areas'])): ?>
  <section class="ai-areas"><h2><?= e($d['areas_head'][0] ?? 'Kde všude může AI na webu pomoci') ?></h2>
    <p><?= e($d['areas_head'][1] ?? 'Umělá inteligence se hodí všude, kde se na webu píše, třídí, hledá nebo shrnuje. Rozhodnutí vždy zůstává na člověku.') ?></p>
    <?php foreach ($d['areas'] as $group => $rows): ?>
    <h3><?= e($group) ?></h3>
    <dl class="area-list">
      <?php foreach ($rows as [$where, $what, $why, $state]): ?>
      <div><dt><?= e($where) ?><?= $state === 'hotovo' ? ' <span class="tag tag-ok">už funguje</span>' : ($state === 'první' ? ' <span class="tag">začneme tímto</span>' : '') ?></dt>
        <dd><?= e($what) ?> <span class="area-why"><?= e($why) ?></span></dd></div>
      <?php endforeach ?>
    </dl>
    <?php endforeach ?>
  </section>
  <?php endif ?>
  <?php if (!empty($d['examples'])): ?>
  <section class="ai-examples"><h2>Příklady, na co se můžete zeptat</h2>
    <p>Píšete běžnou řečí, jako byste psali kolegovi. Asistent vidí jen to, co Váš účet na webu.</p>
    <?php foreach ($d['examples'] as $group => $rows): ?>
    <h3><?= e($group) ?></h3>
    <ul class="prompt-list">
      <?php foreach ($rows as [$prompt, $result]): ?><li><q><?= e($prompt) ?></q><span><?= e($result) ?></span></li><?php endforeach ?>
    </ul>
    <?php endforeach ?>
  </section>
  <?php endif ?>
  <section><h2>Edice a cena</h2><p><strong><?= e($price) ?></strong></p><p><?= e(price_text($d['note'])) ?></p><p class="hint">Edice i cena jsou předběžné a mohou se do spuštění změnit.</p></section>
</div>
<div class="card card-soft feature-notify">
  <?php if (!empty($GLOBALS['DEMO'])): ?><p><?php if (empty($d['state'])): ?><strong>Tuto funkci zvažujeme.</strong> <?php endif ?>Ve vlastním webu si tady necháte poslat zprávu, pokud ji spustíme.</p>
  <?php elseif ($notified): ?><p><strong>Dáme Vám vědět, pokud funkci spustíme.</strong></p>
  <?php else: ?>
  <form method="post" action="<?= e($notifyUrl) ?>" class="feature-notify-form"><?= csrf_field() ?><input type="hidden" name="feature" value="<?= e($key) ?>">
    <?php if ($askEmail): ?><span class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></span>
    <label>Chcete zprávu, pokud funkci spustíme? <input type="email" name="email" required placeholder="vas@e-mail.cz"></label>
    <?php else: ?><span>Chcete zprávu, pokud funkci spustíme?</span><?php endif ?>
    <button class="btn btn-small" type="submit">Dejte mi vědět</button></form>
    <?php if ($askEmail): ?><p class="hint">E-mail použijeme jen k této jedné zprávě. Podrobnosti: <a href="<?= e(platform_url('/ochrana-udaju')) ?>">ochrana osobních údajů</a>.</p><?php endif ?>
  <?php endif ?>
  <p class="hint"><?= e($d['state'][1] ?? 'Funkci zatím jen zvažujeme: není hotová a termín neslibujeme. Rozhodujeme podle toho, o které funkce je největší zájem.') ?></p>
  <?php if (empty($GLOBALS['DEMO']) && $askEmail && filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL)): ?><p class="feature-decide"><strong>Rozhodla by právě tato funkce o tom, že si web založíte?</strong> Napište nám na <a href="mailto:<?= e(pset('contact_email')) ?>"><?= e(pset('contact_email')) ?></a>, co přesně potřebujete.</p><?php endif ?>
</div>
