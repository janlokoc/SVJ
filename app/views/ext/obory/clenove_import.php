<?php /* Skutečný web oboru: vložení celého seznamu členů. $kind, $text, $rows, $errors */
$unit = ['honebni' => 'výměra v ha', 'zahradky' => 'výměra v m²; číslo parcely', 'spolek' => ''][$kind];
$bad = array_filter($rows, fn($r) => $r[2] !== []); ?>
<div class="wrap page">
  <p class="crumbs"><a href="<?= url('/admin/clenove') ?>">← Seznam členů</a></p>
  <header class="page-head"><h1>Vložit seznam členů</h1><p class="lead">Jeden člen na řádek. Zkopírujte ho třeba z Excelu.</p></header>
  <?php require dirname(__DIR__, 2) . '/_errors.php'; ?>
  <?php $aiNote = ai_budget_note('AI opíše členy z fotky starého seznamu, PDF nebo tabulky a Vy je jen zkontrolujete.'); ?>
  <?php if ($aiNote !== ''): ?><?= $aiNote ?><?php elseif (obor_ai_on()): ?>
  <form method="post" enctype="multipart/form-data" action="<?= url('/admin/clenove/precist') ?>" class="card form" data-ai-files="textarea[name=text]" data-ai-max="<?= OBOR_AI_FILES ?>"><?= csrf_field() ?><h2 class="h3">Máte seznam na papíře nebo v souboru?</h2>
    <label>Fotka, PDF, Word nebo tabulka <input type="file" name="soubor[]" multiple required accept="image/jpeg,image/png,image/webp,.pdf,.docx,.odt,.xlsx,.ods,.csv,.txt"><small>Nejvýš <?= OBOR_AI_FILES ?> souborů najednou.</small></label>
    <div class="actions"><button class="btn btn-ghost" type="submit">Přečíst pomocí AI</button></div>
    <p class="ai-status" role="status"></p>
    <p class="hint">Soubor pošleme službě Claude (Anthropic) a na webu ho neukládáme. Než ho nahrajete, zakryjte rodná čísla. <?= credit_shown() ? 'Platí se z kreditu služeb.' : '' ?></p></form>
  <?php endif ?>
  <form method="post" action="<?= url('/admin/clenove/vlozit') ?>" class="card form"><?= csrf_field() ?>
    <label>jméno; adresa; e-mail<?= $unit !== '' ? '; ' . $unit : '' ?>
      <textarea name="text" rows="8" required placeholder="<?= e(['honebni' => "Jana Lesní; Ukázková Lhota 11; jana@example.cz; 41,6\nPetr Polák; Ukázková Lhota 12; ; 18,35", 'zahradky' => "Jana Hrušková; Ukázková Lhota 11; jana@example.cz; 320; 1\nPetr Záhonek; Ukázková Lhota 12; ; 285; 2", 'spolek' => "Jana Nová; Ukázková Lhota 11; jana@example.cz\nPetr Novotný; Ukázková Lhota 12;"][$kind]) ?>"><?= e($text) ?></textarea></label>
    <p class="hint">Co nevíte, nechte prázdné, jen středník ponechte. Kdo má e-mail, dostane po uložení pozvánku na web.</p>
    <?php if ($rows): ?>
    <table class="table"><thead><tr><th>Č.</th><th>Člen</th><th>Adresa</th><th>E-mail</th><?php if ($kind !== 'spolek'): ?><th>Výměra</th><?php endif ?><th>Kontrola</th></tr></thead><tbody>
      <?php foreach ($rows as [$line, $m, $err]): ?><tr><td data-label="Č."><?= e($m['number']) ?></td><td data-label="Člen"><?= e($m['name']) ?></td><td data-label="Adresa"><?= e($m['address']) ?></td><td data-label="E-mail"><?= e($m['email']) ?></td>
        <?php if ($kind !== 'spolek'): ?><td data-label="Výměra"><?= $m['area'] === null ? '' : e(str_replace('.', ',', (string) $m['area'])) . ($kind === 'honebni' ? ' ha' : ' m²') ?></td><?php endif ?>
        <td data-label="Kontrola"><?= $err ? '<strong>Řádek ' . $line . ':</strong> ' . e(implode(' ', $err)) : 'v pořádku' ?></td></tr><?php endforeach ?>
    </tbody></table>
    <?php endif ?>
    <div class="actions"><?php if ($rows && !$bad && !$errors): ?><button class="btn btn-big" type="submit" name="ulozit" value="1">Uložit <?= cz_plural(count($rows), 'člena', 'členy', 'členů') ?></button><button class="btn btn-ghost" type="submit">Zkontrolovat znovu</button>
      <?php else: ?><button class="btn btn-big" type="submit">Zkontrolovat</button><?php endif ?></div>
  </form>
</div>
