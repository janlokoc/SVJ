<div class="wrap page">
  <header class="page-head row"><h1>Termíny</h1><span class="actions"><a class="btn" href="<?= url('/admin/terminy/novy') ?>">+ Nový termín</a><?php if ($events && function_exists('svolani_new')): ?> <a class="btn btn-ghost" href="<?= url('/admin/shromazdeni/svolat') ?>">Svolat shromáždění</a><?php endif ?></span></header>
  <?php if ($events): ?><p class="hint">Úklid, odečty, brigády, schůze a další akce v domě. Nejbližší budoucí termín se zobrazuje na úvodní stránce.
    Shromáždění vlastníků mají vlastní sekci <a href="<?= url('/admin/shromazdeni') ?>">Shromáždění</a><?= !empty($assemblies) ? ' (' . (int) $assemblies . ')' : '' ?>.</p><?php endif ?>
  <?php if (!$events): ?><?= empty_state(['icon' => 'calendar', 'title' => 'Tady budou termíny v domě', 'text' => 'Úklid, odečty, brigády i opravy. Nejbližší termín uvidí obyvatelé hned na úvodní stránce.', 'rows' => ['Za týden', 'Za měsíc', 'Proběhlo'], 'href' => '/admin/terminy/novy', 'label' => 'Přidat první termín', 'wait' => 'Termíny přidává výbor.', 'more' => '<a class="btn btn-ghost" href="' . url('/admin/shromazdeni') . '">Shromáždění vlastníků</a>']) ?><?php else: ?>
  <table class="table">
    <thead><tr><th>Název</th><th>Datum</th><th>Čas</th><th>Místo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($events as $ev): ?>
      <tr>
        <td data-label="Název"><a href="<?= url('/admin/terminy/' . $ev['id']) ?>"><strong><?= e($ev['title']) ?></strong></a><?= $ev['event_date'] < date('Y-m-d') ? ' <span class="tag">proběhlo</span>' : '' ?></td>
        <td data-label="Datum"><?= cz_date($ev['event_date']) ?></td><td data-label="Čas"><?= e($ev['event_time']) ?></td><td data-label="Místo"><?= e($ev['place']) ?></td>
        <td class="t-actions"><?php if ($ev['rsvp']): ?><a href="<?= url('/admin/terminy/' . $ev['id'] . '/ucast') ?>">Účast</a> <?php endif ?><a href="<?= url('/admin/zpravy/nova?termin=' . $ev['id']) ?>">Pozvat e-mailem</a>
          <form method="post" action="<?= url('/admin/terminy/' . $ev['id'] . '/smazat') ?>" data-confirm="Opravdu smazat termín?"><?= csrf_field() ?><button class="link-danger" type="submit">Smazat termín</button></form></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
  <?php if ($events): ?><details class="cal-feed">
    <summary>Odběr kalendáře domu</summary>
    <p class="hint">Obyvatelé si termíny mohou přidat do telefonu nebo Outlooku (stránka Termíny pro obyvatele). Adresa odběru je tajná – když se někdo odstěhuje, vytvořte novou. Dosavadní odběry pak přestanou fungovat a obyvatelé si kalendář přidají znovu.</p>
    <form method="post" action="<?= url('/admin/terminy/novy-odkaz-kalendare') ?>" data-confirm="Vytvořit novou adresu odběru? Všem, kdo mají kalendář domu přidaný v telefonu nebo Outlooku, přestane fungovat a musí si ho přidat znovu."><?= csrf_field() ?>
      <button class="btn btn-small btn-ghost" type="submit">Vytvořit novou adresu odběru</button></form>
  </details><?php endif ?>
</div>
