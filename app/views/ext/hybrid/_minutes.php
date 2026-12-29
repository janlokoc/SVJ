<?php /* Modul H: forma shromáždění a online účast v zápisu. $ev, $h, $log */
$byUnit = [];
foreach ($log as $a) {
    $byUnit[unit_name($a)][] = $a;
} ?>
<h2 class="hybrid-minutes-h">Forma shromáždění</h2>
<p>Shromáždění se konalo jako <strong><?= e(mb_strtolower(HYBRID_FORMS[$h['form']] ?? HYBRID_FORMS['prezencni'])) ?></strong><?php if ($h['form'] !== 'prezencni' && $h['video_url'] !== ''): ?>;
  vlastníci se mohli účastnit a hlasovat technickými prostředky (<?= e(hybrid_provider($h['video_url'])) ?>), jak to umožňují stanovy<?= ($h['statutes_ref'] ?? '') !== '' ? ' (' . e($h['statutes_ref']) . ')' : '' ?>. Vlastníci účastnící se online byli ověřeni přihlášením do webu společenství<?= setting('hybrid_email_code') === '1' ? ' a jednorázovým kódem zaslaným e-mailem' : '' ?> a hlasovali na webu: hlasování o každém návrhu spustil předsedající s vyhlášeným časovým limitem, předvybraný souhlas platil jen po potvrzení a kdo hlas nepotvrdil, byl započten jako „zdržel se“<?php endif ?>.</p>
<p>Způsob hlasování v sále: <?= function_exists('meeting_negative') && meeting_negative() ? 'negativní podle stanov (' . e(setting('meeting_negative_ref')) . ') – kdo se nepřihlásil jako proti nebo zdržel se, hlasoval pro' : 'aktivní – u každé přítomné jednotky byl zapsán hlas pro, proti, nebo zdržel se; bez zapsaného hlasu zdržel se' ?>. Jmenovitý přehled hlasů s časy je v příloze Protokol hlasování (uchovává se u společenství; obsahuje osobní údaje, proto se nezveřejňuje).</p>
<?php if ($byUnit): ?>
<p>Online se účastnili vlastníci těchto jednotek nebo jejich zmocněnci (čas připojení – odchodu):</p>
<ul class="hybrid-minutes-list">
  <?php foreach ($byUnit as $unit => $rows): ?>
    <li><strong><?= e($unit) ?></strong> <?= e($rows[0]['owner_note'] ?: ($rows[0]['user_name'] ?? '')) ?><?= ($rows[0]['proxy_name'] ?? '') !== '' && $rows[0]['proxy_name'] !== null ? ', zmocněnec ' . e($rows[0]['proxy_name']) : '' ?> –
      <?= e(implode(', ', array_map(fn($a) => substr($a['joined_at'], 11, 5) . '–' . ($a['left_at'] !== '' ? substr($a['left_at'], 11, 5) : 'konec'), $rows))) ?></li>
  <?php endforeach ?>
</ul>
<?php elseif ($h['form'] !== 'prezencni'): ?>
<p>Online se nikdo neúčastnil.</p>
<?php endif ?>
