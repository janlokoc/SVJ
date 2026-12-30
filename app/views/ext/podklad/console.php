<?php /** Podklad pro účetní v konzoli. @var string $link @var array $sections @var array $answers @var array $p @var string $doneAt */ $n = 0; ?>
<div class="wrap page">
  <header class="page-head"><h1>Podklad pro účetní</h1></header>
  <p class="lead">Účetní projde na webu, jak účtujeme, a u každého bodu odpoví ano nebo ne. Co nepotvrdí, do produkce nepůjde.</p>
  <section class="card"><h2>Odkaz pro účetní</h2>
    <?php if ($link !== ''): ?>
    <p><input type="text" readonly value="<?= e($link) ?>" data-select-all aria-label="Odkaz pro účetní"></p>
    <p class="actions"><button class="btn" type="button" data-copy="<?= e($link) ?>">Zkopírovat odkaz</button> <a class="btn btn-ghost" href="<?= e($link) ?>" target="_blank" rel="noopener">Otevřít</a></p>
    <p class="hint">Bez přihlášení ho otevře každý, kdo ho má. Vyhledávače ho neukazují.</p>
    <form method="post" data-confirm="Zrušit odkaz? Účetní už stránku neotevře. Odpovědi zůstanou."><?= csrf_field() ?><button class="link-danger" name="do" value="zrusit">Zrušit odkaz</button></form>
    <?php else: ?><p>Vytvořte odkaz a pošlete ho účetní. Nic zakládat ani vyplňovat předem nemusí.</p>
    <form method="post"><?= csrf_field() ?><button class="btn" name="do" value="odkaz">Vytvořit odkaz</button></form><?php endif ?>
  </section>
  <ul class="stats-kpi udot-kpi"><li><strong><?= $p['done'] ?></strong> z <?= $p['total'] ?> zodpovězeno</li><li><strong><?= $p['ano'] ?></strong> ano</li><li><strong><?= $p['ne'] ?></strong> ne</li><li><strong><?= $p['note'] ?></strong> jen poznámka</li></ul>
  <?php if ($doneAt !== ''): ?><p>Účetní odeslala odpovědi <?= cz_datetime($doneAt) ?>.</p><?php endif ?>
  <?php if (($answers[UDOT_GENERAL]['note'] ?? '') !== ''): ?><section class="card"><h2>Poznámka k celku</h2><p><?= nl2br(e($answers[UDOT_GENERAL]['note'])) ?></p></section><?php endif ?>
  <?php foreach ($sections as $s): ?>
  <section class="card"><h2><?= e($s['title']) ?></h2>
    <table class="table" data-no-tools><thead><tr><th>Bod</th><th>Odpověď</th><th>Poznámka</th></tr></thead><tbody>
    <?php foreach ($s['items'] as $id => $it): $n++; $a = $answers[$id] ?? null; ?><tr>
      <td data-label="Bod"><details><summary><?= $n ?>. <?= e($it['title']) ?></summary><?php require __DIR__ . '/_bod.php'; ?></details></td>
      <td data-label="Odpověď"><?= $a === null || $a['answer'] === '' ? '<span class="muted">' . ($a === null ? 'čeká' : 'jen poznámka') . '</span>' : '<strong>' . ($a['answer'] === 'ano' ? 'Ano' : 'Ne') . '</strong>' ?></td>
      <td data-label="Poznámka"><?= $a !== null && $a['note'] !== '' ? nl2br(e($a['note'])) : '–' ?></td></tr><?php endforeach ?>
    </tbody></table></section>
  <?php endforeach ?>
</div>
