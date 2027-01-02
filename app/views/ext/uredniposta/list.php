<?php /* Úřední pošta. $open, $done (upo_list), $today */
$ro = is_audit();
$isObor = obor_live(); $askL = $isObor ? 'Termín' : 'Odpovědět do';
$note = ai_budget_note($isObor ? 'AI dopis shrne, u smlouvy vypíše cenu, dobu a výpověď a najde termíny.' : 'AI zprávu shrne, napíše, co má výbor udělat, a najde lhůtu pro odpověď.');
$ai = $note === '' && rzd_on() && !aif_demo();
// Co čeká, je nahoře; na telefonu na formulář sjede tlačítko + (data-create).
$upoForm = function () use ($ro, $note, $ai, $today): void {
    if ($ro) {
        return;
    } ?>
  <form method="post" enctype="multipart/form-data" action="<?= url('/admin/uredni-posta') ?>" class="card form" id="nova" data-create="<?= obor_live() ? 'Nahrát dopis nebo smlouvu' : 'Nahrát zprávu' ?>"><?= csrf_field() ?>
    <h2><?= obor_live() ? 'Nahrát dopis nebo smlouvu' : 'Nahrát zprávu' ?></h2>
    <label>Zpráva z datové schránky, PDF nebo fotka dopisu <input type="file" name="soubor[]" multiple required>
      <small>Z datové schránky stáhněte celou zprávu (soubor .zfo). Odesílatele, předmět, den doručení i přílohy z ní web přečte sám. Víc stran jednoho dopisu vyberte najednou.</small></label>
    <details><summary>Papírový dopis: den doručení a odesílatel</summary>
      <div class="form-row">
        <label>Doručeno <input type="date" name="delivered_on" max="<?= e($today) ?>"><small>Od tohoto dne běží lhůta.</small></label>
        <label>Odesílatel <input type="text" name="sender" maxlength="190"></label>
      </div>
      <label>Čeho se týká <input type="text" name="subject" maxlength="250"></label>
    </details>
    <?php if ($ai): ?>
    <label class="check"><input type="checkbox" name="ai" value="1" checked> <span>Přečíst pomocí AI <small>Claude od firmy Anthropic zprávu shrne a najde lhůtu.<?= credit_shown() ? ' Platí se z kreditu služeb podle počtu stran.' : '' ?> Zprávu, kterou nechcete AI poslat, nahrajte bez zaškrtnutí.</small></span></label>
    <?php endif ?>
    <?= $note ?>
    <div class="actions"><button class="btn" type="submit">Nahrát zprávu</button></div>
  </form>
<?php }; ?>
<div class="wrap page">
  <header class="page-head"><h1>Úřední pošta</h1>
    <p class="lead">Zprávy z datové schránky a dopisy od úřadů pro celý výbor. Web hlídá, do kdy odpovědět.</p><?= help_link('uredni-posta') ?></header>

  <?php if (!$open) { $upoForm(); } ?>
  <section class="card" aria-labelledby="upo-open-h">
    <h2 id="upo-open-h">Nevyřízené</h2>
    <?php if (!$open): ?><p class="muted"><?= $isObor ? 'Nic tu nečeká.' : 'Žádná zpráva nečeká na odpověď.' ?></p><?php endif ?>
    <?php foreach ($open as $m): $late = $m['deadline'] !== '' && $m['deadline'] < $today; ?>
      <article class="stav-item">
        <h3><a href="<?= url('/admin/uredni-posta/' . (int) $m['id']) ?>"><?= e($m['subject']) ?></a></h3>
        <p><?php if ($m['deadline'] !== ''): ?><span class="tag<?= $late ? ' tag-late' : '' ?>"><?= $late ? 'Po termínu' : $askL ?> <?= e(cz_date($m['deadline'])) ?></span><?php else: ?><span class="tag">Bez termínu</span><?php endif ?>
          <?= e(implode(' · ', array_filter([$m['sender'], $m['delivered_on'] !== '' ? 'doručeno ' . cz_date($m['delivered_on']) : '']))) ?></p>
        <?php if (!empty($m['ai']['summary'])): ?><p class="muted"><?= e(mb_strimwidth($m['ai']['summary'], 0, 220, '…')) ?></p><?php endif ?>
      </article>
    <?php endforeach ?>
  </section>

  <?php if ($open) { $upoForm(); } ?>

  <?php if ($done): ?>
  <details class="card"><summary>Vyřízené (<?= count($done) ?>)</summary>
    <ul class="plain-list">
      <?php foreach ($done as $m): ?><li><a href="<?= url('/admin/uredni-posta/' . (int) $m['id']) ?>"><?= e($m['subject']) ?></a> <small class="muted"><?= e(implode(' · ', array_filter([$m['sender'], $m['delivered_on'] !== '' ? 'doručeno ' . cz_date($m['delivered_on']) : '']))) ?></small></li><?php endforeach ?>
    </ul>
  </details>
  <?php endif ?>
</div>
