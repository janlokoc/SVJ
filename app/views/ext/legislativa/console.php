<?php
/** Konzole: legislativní novinky. @var array $notices @var array $stats @var array $candidates @var bool $watchOn @var array $sources @var array $keywords @var string $lastRun @var string $lastResult @var bool $aiOk */
?>
<div class="wrap page law-console">
  <header class="page-head"><h1>Legislativní novinky</h1>
    <p class="lead">Změny zákonů a vyhlášek pro výbory domů. Koncept domy nevidí; zveřejněná novinka se ukáže v administraci domů, kterých se týká (karta na Přehledu a stránka Legislativní novinky). E-maily se neposílají.</p>
    <p><a class="btn" href="<?= url('/legislativa/nova') ?>">+ Nová novinka</a></p></header>

  <h2>Novinky</h2>
  <?php if (!$notices): ?><p class="empty">Zatím žádná novinka.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Novinka</th><th>Pro koho</th><th>Účinnost / termín</th><th>Stav</th><th>Vyřídilo domů</th></tr></thead>
    <tbody>
    <?php foreach ($notices as $n): $s = $stats[(int) $n['id']] ?? null; ?>
      <tr>
        <td data-label="Novinka"><a href="<?= url('/legislativa/' . (int) $n['id']) ?>"><?= e($n['title'] !== '' ? $n['title'] : '(bez nadpisu)') ?></a><?php if ($n['severity'] === 'duty'): ?> <span class="law-tag law-tag-duty">Povinnost</span><?php endif ?></td>
        <td data-label="Pro koho"><?= e(law_audience_label((string) $n['audience'])) ?></td>
        <td data-label="Účinnost / termín"><?= $n['effective'] !== '' ? e(cz_date($n['effective'])) : '–' ?><?= $n['severity'] === 'duty' && $n['due'] !== '' ? '<br><small class="muted">termín ' . e(cz_date($n['due'])) . '</small>' : '' ?></td>
        <td data-label="Stav"><span class="status status-<?= $n['status'] === 'published' ? 'done' : 'in_progress' ?>"><?= e(LAW_STATUS[$n['status']] ?? $n['status']) ?></span></td>
        <td data-label="Vyřídilo domů"><?php if ($s): ?><strong><?= $s['done'] + $s['na'] ?></strong> z <?= $s['houses'] ?><br><small class="muted">vyřízeno <?= $s['done'] ?> · netýká se <?= $s['na'] ?></small><?php else: ?>–<?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>

  <h2 id="kandidati">Kandidáti z hlídaných zdrojů</h2>
  <p class="muted">Položky ze zdrojů, které obsahují klíčové slovo. Jde o obsah cizích webů – domům se z něj nic neukáže, dokud z něj nepřipravíte a nezveřejníte novinku.<?= $lastRun !== '' ? ' Poslední kontrola ' . e($lastRun) . ($lastResult !== '' ? ': ' . e($lastResult) : '') . '.' : '' ?></p>
  <?php if (!$candidates): ?><p class="empty">Žádný kandidát nečeká.</p><?php else: ?>
  <ul class="law-cands">
    <?php foreach ($candidates as $c): ?>
    <li class="card">
      <p class="law-cand-title"><strong><?= e($c['title']) ?></strong></p>
      <p class="muted law-cand-meta"><?= e($c['source']) ?><?= $c['pub_date'] !== '' ? ' · ' . e(cz_date($c['pub_date'])) : '' ?> · klíčová slova: <?= e($c['keywords']) ?><?php if ($c['link'] !== ''): ?> · <a href="<?= e($c['link']) ?>" rel="noopener noreferrer nofollow">otevřít zdroj</a><?php endif ?></p>
      <?php if ($c['summary'] !== ''): ?><p class="law-cand-sum"><?= e(mb_strimwidth((string) $c['summary'], 0, 400, '…')) ?></p><?php endif ?>
      <div class="law-actions">
        <form method="post" action="<?= url('/legislativa') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="prepare"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <?php if ($aiOk): ?><label class="check"><input type="checkbox" name="ai" value="1"> Navrhnout text pomocí AI</label><?php endif ?>
          <button class="btn btn-small" type="submit">Připravit novinku</button></form>
        <form method="post" action="<?= url('/legislativa') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="dismiss"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <button class="btn btn-small btn-ghost" type="submit">Zahodit</button></form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>

  <h2 id="hlidani">Hlídání zdrojů</h2>
  <form method="post" action="<?= url('/legislativa') ?>" class="card form"><?= csrf_field() ?><input type="hidden" name="action" value="watch">
    <label class="check"><input type="checkbox" name="law_watch_on" value="1"<?= $watchOn ? ' checked' : '' ?>> Jednou denně projít zdroje a vybrat kandidáty</label>
    <label>Zdroje (RSS nebo Atom, jeden na řádek ve tvaru „Název | https://adresa“)
      <textarea name="law_sources" rows="4"><?= e(implode("\n", array_map(fn($s) => $s['label'] . ' | ' . $s['url'], $sources))) ?></textarea></label>
    <p class="hint">Ověřeno 11/2026: RSS vrací Zákony pro lidi (nově vyhlášené předpisy Sbírky zákonů), MMR (novinky, tiskové zprávy) a ERÚ. Oficiální e-Sbírka veřejný kanál RSS nenabízí (adresa e-sbirka.gov.cz/rss/ odmítá přístup) a její strojové rozhraní se nepodařilo ověřit – až ho budete mít, zadejte adresu jako další zdroj.</p>
    <label>Klíčová slova (jedno na řádek; nezáleží na velikosti písmen ani diakritice, víceslovné musí obsahovat všechna slova)
      <textarea name="law_keywords" rows="6"><?= e(implode("\n", $keywords)) ?></textarea></label>
    <div class="actions"><button class="btn" type="submit">Uložit zdroje</button></div>
  </form>
  <form method="post" action="<?= url('/legislativa') ?>" class="law-scan"><?= csrf_field() ?><input type="hidden" name="action" value="scan">
    <button class="btn btn-ghost" type="submit">Projít zdroje teď</button> <small class="muted">Stáhne nastavené zdroje hned (i když je denní hlídání vypnuté).</small></form>
</div>
