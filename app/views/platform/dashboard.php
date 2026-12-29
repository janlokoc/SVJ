<div class="wrap page">
  <header class="page-head row"><h1>Weby domů</h1><span class="actions"><form method="post" action="<?= url('/demo') ?>"<?= $hasDemo ? ' data-confirm="Ukázkový web smazat a založit znovu s čerstvými daty?"' : '' ?>><?= csrf_field() ?><button class="btn btn-ghost" type="submit"><?= $hasDemo ? 'Obnovit ukázkový web' : 'Založit ukázkový web' ?></button></form>
    <a class="btn" href="<?= url('/svj/nove') ?>">+ Nový web domu</a></span></header>
  <?php $todo = launch_checklist(); if ($todo): ?><div class="flash flash-info">Před spuštěním zbývá v nastavení doplnit <?= count($todo) ?> <?= count($todo) === 1 ? 'věc' : (count($todo) < 5 ? 'věci' : 'věcí') ?> (<?= e(mb_strtolower($todo[0][0])) ?><?= count($todo) > 1 ? ' a další' : '' ?>). <a href="<?= url('/nastaveni') ?>#spusteni">Zobrazit seznam</a></div><?php endif ?>
  <?php if (($prepN = function_exists('prep_pending_count') ? prep_pending_count() : 0) > 0): ?><div class="flash flash-info" role="status"><strong>Čeká <?= $prepN ?> <?= $prepN === 1 ? 'web' : ($prepN < 5 ? 'weby' : 'webů') ?> na přípravu za výbor.</strong> <a href="<?= url('/priprava') ?>">Otevřít Přípravu webů</a></div><?php endif ?>
  <p class="lead">Každý web domu má vlastní adresu, vlastní oddělená data a vlastní správce. Celkem: <?= $total - ($showDemo ? $demoCount : 0) ?>.
    <?php if ($demoCount): ?><a href="<?= url('/') ?><?= $showDemo ? '' : '?ukazky=1' ?>"><?= $showDemo ? 'Skrýt ukázkové weby' : 'Zobrazit ukázkové weby (' . $demoCount . ')' ?></a><?php endif ?></p>
  <?php if (!$total): ?><p class="empty">Zatím tu není žádný web domu. Založte první.</p><?php else:
    $keep = array_filter(['hledat' => $list['q'], 'razeni' => $list['razeni'] === 'nazev' ? '' : $list['razeni'], 'ukazky' => $showDemo ? '1' : ''], fn($v) => $v !== '');
    $pickUrl = fn(string $k) => url('/') . (($qs = http_build_query($keep + ($k !== '' ? ['vyber' => $k] : []))) !== '' ? '?' . $qs : ''); ?>
  <form class="domy-hledat" method="get" action="<?= url('/') ?>" role="search">
    <label>Najít dům <input type="search" name="hledat" value="<?= e($list['q']) ?>" maxlength="100" placeholder="Název, adresa, kontakt nebo e-mail"></label>
    <label>Řadit <select name="razeni"><?php foreach (DOMY_RAZENI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $list['razeni'] ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
    <?php if ($list['vyber'] !== ''): ?><input type="hidden" name="vyber" value="<?= e($list['vyber']) ?>"><?php endif ?><?php if ($showDemo): ?><input type="hidden" name="ukazky" value="1"><?php endif ?>
    <button class="btn" type="submit">Hledat</button>
  </form>
  <p class="chips"><?php foreach (DOMY_VYBER as $k => $l): if ($list['counts'][$k] || $k === '' || $k === $list['vyber']): ?><a href="<?= e($pickUrl($k)) ?>"<?= $k === $list['vyber'] ? ' aria-current="page"' : '' ?>><?= e($l) ?> <?= $list['counts'][$k] ?></a> <?php endif; endforeach ?></p>
  <?php if (!$tenants): ?><p class="empty">Nic neodpovídá. <a href="<?= url('/') ?>">Zobrazit všechny weby</a></p><?php else: ?>
  <table class="table" id="tenants" data-no-tools>
    <thead><tr><th>Dům</th><th>Adresa webu</th><th>Účty</th><th>Jednotky</th><th>Poslední přihlášení</th><th>Předplatné</th><th>Stav</th></tr></thead>
    <tbody><?php foreach ($tenants as $t): $s = $t['stats']; ?>
      <tr<?= $t['active'] ? '' : ' class="is-off"' ?>>
        <td data-label="Dům"><a href="<?= url('/svj/' . $t['slug']) ?>"><strong><?= e($t['name']) ?></strong></a><?= $t['demo'] ? ' <span class="tag tag-lock">ukázka</span>' : '' ?><?= ($t['domain_status'] ?? '') === 'requested' ? ' <span class="tag tag-pin">žádá o doménu</span>' : '' ?><?= $t['note'] ? '<br><small class="muted">' . e($t['note']) . '</small>' : '' ?></td>
        <td data-label="Adresa webu"><a href="<?= e(tenant_url($t)) ?>"><?= e(preg_replace('~^https?://~', '', rtrim(tenant_url($t), '/'))) ?></a></td>
        <td data-label="Účty"><?= $s['ready'] && $t['ai_used'] ? '<small class="muted">AI ' . $t['ai_used'] . '× tento měsíc' . '</small><br>' : '' ?><?= $s['ready'] ? '<a href="' . url('/svj/' . $t['slug']) . '#uzivatele" title="Uživatelé webu a poslední přihlášení">' . $s['users'] . '</a>' . ($s['admins'] ? '' : ' <span class="tag tag-pin">bez správce</span>') : '—' ?></td>
        <td data-label="Jednotky"><?= $s['ready'] ? $s['units'] : '—' ?></td>
        <td data-label="Poslední přihlášení"><?= $s['ready'] && $s['last_login'] ? cz_datetime($s['last_login']) : '—' ?></td>
        <td data-label="Předplatné"><?php $b = $t['billing_state']; echo match ($b['mode']) { 'free' => '<span class="muted">bez placení a omezení</span>', 'basic' => 'Zdarma', 'trial' => e(EDITIONS[$b['edition']] ?? 'Standard') . ' na zkoušku do ' . cz_date($b['until']), 'paid' => '<strong>' . EDITIONS[$b['edition']] . '</strong> do ' . cz_date($b['until']),
          'grace' => '<span class="tag tag-pin">' . EDITIONS[$b['edition']] . ' po splatnosti ' . -$b['days'] . ' d</span>', default => '' }; ?><?php if (in_array($b['mode'], ['paid', 'grace'], true)): $rn = billing_renewal($t); ?><br><small class="<?= $rn['on'] ? 'muted' : 'renew-off' ?>"><?= e($rn['text']) ?></small><?php endif ?><?= !empty($t['trials']) ? '<br><small class="muted">zkouší ' . $t['trials'] . ' ' . ($t['trials'] === 1 ? 'funkci' : ($t['trials'] < 5 ? 'funkce' : 'funkcí')) . '</small>' : '' ?>
          <?php if (($t['delete_at'] ?? '') !== ''): ?><br><span class="tag tag-pin">správce žádá smazání <?= cz_date($t['delete_at']) ?></span><?php endif ?>
          <?php if ($t['delete_on'] && $t['delete_on'] <= date('Y-m-d', strtotime('+30 day'))): ?><br><small class="muted">smazání <?= cz_date($t['delete_on']) ?></small><?php endif ?>
          <?php if ($t['last_notice']): ?><br><small class="muted">upozornění <?= cz_date($t['last_notice']['at']) ?>: <?= e(NOTICE_KINDS[$t['last_notice']['kind']] ?? '') ?><?= $t['last_notice']['sent'] ? '' : ' (neodesláno)' ?></small><?php endif ?></td>
        <td data-label="Stav"><span class="status status-<?= $t['active'] ? 'done' : 'new' ?>"><?= $t['active'] ? 'běží' : 'pozastaveno' ?></span></td>
      </tr>
    <?php endforeach ?></tbody>
  </table>
  <?= strankovani($list, '/', $keep + ['vyber' => $list['vyber']]) ?>
  <?php endif; endif ?>
</div>
