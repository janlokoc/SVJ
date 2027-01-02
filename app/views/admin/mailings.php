<div class="wrap page">
  <header class="page-head row"><h1>E-maily</h1><a class="btn" href="<?= url('/admin/zpravy/nova') ?>">+ Nová zpráva</a></header>
  <?php if ($mailings): ?><p class="lead">Důležité zprávy výboru rozeslané na e-maily obyvatel, kteří mají na webu účet. Aktualitu rozešlete také přímo ze seznamu aktualit odkazem „Poslat e-mailem“.</p><?php endif ?>
  <?php if (sched_on() && ($schedWaiting = sched_list()[0])): ?><p class="callout">Naplánované k odeslání: <strong><?= count($schedWaiting) ?></strong> – nejbližší <?= e(cz_datetime($schedWaiting[0]['run_at'])) ?>. <a href="<?= url('/admin/naplanovano') ?>">Upravit nebo zrušit</a></p><?php endif ?>
  <?php if (!$mailings): ?><?= empty_state(['icon' => 'mail', 'title' => 'Tady budou odeslané zprávy', 'text' => 'Napíšete jednou a e-mail dostane celý dům, nebo jen vchod, který si vyberete.', 'rows' => ['Celý dům', 'Vchod', 'Vlastníci'], 'href' => '/admin/zpravy/nova', 'label' => 'Napsat první zprávu', 'wait' => 'Zprávy rozesílá výbor.']) ?><?php else: ?>
  <table class="table">
    <thead><tr><th>Předmět</th><th>Komu</th><th>Odesláno</th><th>Kdy</th><th>Kdo</th></tr></thead>
    <tbody>
    <?php foreach ($mailings as $m): ?>
      <tr>
        <td data-label="Předmět"><a href="<?= url('/admin/zpravy/' . $m['id']) ?>"><strong><?= e($m['subject']) ?></strong></a><details class="details-action"><summary>Text zprávy</summary><div class="prose mail-body"><?= format_text($m['body']) ?></div>
          <?php if ($m['failed_list']): ?><p class="hint">Nepodařilo se odeslat: <?= e(str_replace("\n", ', ', $m['failed_list'])) ?></p><?php endif ?></details></td>
        <td data-label="Komu"><?= e(rcpt_mailing_label($m)) ?></td>
        <td data-label="Odesláno"><?= (int) $m['sent_count'] ?><?= $m['failed_count'] ? ' <span class="tag tag-pin">' . (int) $m['failed_count'] . ' selhalo</span>' : '' ?></td>
        <td data-label="Kdy"><?= cz_datetime($m['sent_at']) ?></td>
        <td data-label="Kdo"><?= e($m['author_name'] ?? '') ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
