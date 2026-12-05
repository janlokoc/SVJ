<?php /* GDPR balíček pro SVJ: záznamy o činnostech zpracování, informace pro obyvatele, kamerový systém. $acts */
$name = site('full'); $ico = setting('ico'); $addr = setting('address'); ?>
<div class="wrap page print-doc">
  <p class="no-print"><a class="btn btn-small btn-ghost" href="<?= url('/admin/data-domu') ?>">← Data a smlouva</a> <button class="btn btn-small" type="button" data-print>Vytisknout</button></p>
  <p class="hint no-print"><strong>Vzor.</strong> Sestavený z částí webu, které Váš dům používá. Právní tituly a doby uložení jsou obecné – před schválením výborem si text nechte zkontrolovat (např. pověřencem nebo právníkem) a doplňte, co web neeviduje (papírové archivy, kamery, klíče…).</p>

  <h1>Záznamy o činnostech zpracování osobních údajů</h1>
  <p>podle čl. 30 nařízení (EU) 2016/679 (GDPR)</p>
  <p><strong>Správce:</strong> <?= e($name) ?><?= $ico !== '' ? ', IČO ' . e($ico) : '' ?><?= $addr !== '' ? ', ' . e($addr) : '' ?>, zastoupené výborem. Kontakt pro ochranu osobních údajů: .......................................</p>
  <?php foreach ($acts as $i => [$title, $purpose, $data, $subjects, $basis, $recipients, $retention]): ?>
  <h2><?= $i + 1 ?>. <?= e($title) ?></h2>
  <table class="table print-table"><tbody>
    <tr><th>Účel</th><td><?= e($purpose) ?></td></tr><tr><th>Kategorie údajů</th><td><?= e($data) ?></td></tr><tr><th>Subjekty údajů</th><td><?= e($subjects) ?></td></tr>
    <tr><th>Právní titul</th><td><?= e($basis) ?></td></tr><tr><th>Příjemci</th><td><?= e($recipients) ?></td></tr><tr><th>Doba uložení</th><td><?= e($retention) ?></td></tr>
    <tr><th>Předávání mimo EU</th><td>ne<?= str_contains($recipients, 'Anthropic') ? ' (u pomocníka s AI podle smluvních doložek poskytovatele – ověřte ve smlouvě o zpracování)' : '' ?></td></tr>
  </tbody></table>
  <?php endforeach ?>
  <p><strong>Technická a organizační opatření:</strong> šifrované spojení (HTTPS), přístup jen přes osobní účty s rolemi, dvoufázové ověření pro správce, záznam změn, pravidelné zálohy; další podle stránky Bezpečnost a ochrana dat služby.</p>
  <p>Schváleno výborem dne ...................... · podpisy ..............................................................</p>

  <h1 class="page-break">Informace o zpracování osobních údajů</h1>
  <p><?= e($name) ?> zpracovává osobní údaje vlastníků a uživatelů jednotek, aby mohlo spravovat dům: vést seznam členů, svolávat shromáždění, vybírat zálohy a příspěvky, rozúčtovávat služby, vyřizovat závady a žádosti a provozovat web domu. Údaje zpracovává jen v nezbytném rozsahu a předává je pouze tomu, kdo pro společenství pracuje (provozovatel webu, účetní či správcovská firma, odečtová firma, dodavatelé oprav).</p>
  <p>Máte právo na přístup ke svým údajům, jejich opravu, výmaz (pokud je společenství nepotřebuje k plnění povinností), omezení zpracování a vznést námitku. Stížnost můžete podat u Úřadu pro ochranu osobních údajů (uoou.gov.cz). Dotazy směřujte na výbor: .......................................</p>

  <h1 class="page-break">Kamerový systém – postup</h1>
  <p>Pokud dům má nebo chce kamery ve společných prostorách:</p>
  <ol>
    <li>Určete účel (ochrana majetku a bezpečnosti) a zvažte, zda nestačí mírnější prostředek (lepší zámky, osvětlení).</li>
    <li>Sepište balanční test: proč zájem domu převáží soukromí obyvatel, které prostory kamera snímá (ne vstupy do bytů), jak dlouho se záznam uchovává (obvykle jen několik dní) a kdo k němu má přístup.</li>
    <li>Nechte kamery schválit shromážděním podle stanov.</li>
    <li>Umístěte informační cedule u vstupů (kdo je správce, účel, kontakt).</li>
    <li>Doplňte kamerový systém jako další činnost do záznamů o zpracování výše.</li>
  </ol>
  <p class="hint">Postup vychází z obecných doporučení Úřadu pro ochranu osobních údajů; konkrétní metodiku najdete na uoou.gov.cz. Neověřeno pro Váš dům – nejde o právní radu.</p>
</div>
