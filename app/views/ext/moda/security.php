<?php /* Veřejná stránka služby: Bezpečnost a ochrana dat. $s (moda_security_facts()) */
$op = $s['operator']; ?>
<?php $shot = is_file(__DIR__ . '/../../../../assets/landing/data-domu.jpg'); ?>
<section class="lpx-hero ds-pruh<?= $shot ? '' : ' lpx-hero-plain' ?>">
  <div class="wrap<?= $shot ? ' lpx-hero-grid' : '' ?>">
    <div class="lpx-hero-text">
    <p class="lpx-eyebrow">Bezpečnost a ochrana dat</p>
    <h1>Data Vašeho domu jsou v bezpečí – a patří Vám.</h1>
    <p class="lpx-lead">Stručně a konkrétně: kde data leží, jak je chráníme, kdo k nim má přístup a jak si je kdykoli odnesete.</p>
    </div>
    <?php if ($shot): ?>
    <div class="lpx-browser"><div class="lpx-bar" aria-hidden="true"><i></i><i></i><i></i></div><img src="<?= asset('landing/data-domu.jpg') ?>" alt="Administrace domu: export všech dat jedním kliknutím a smlouva o zpracování osobních údajů" width="1280" height="800" decoding="async"></div>
    <?php endif ?>
  </div>
</section>
<section class="lpx-section">
  <div class="wrap">
    <div class="mgr-grid">
      <div class="card"><h3>Kde jsou data uložena</h3><p><?= e($s['hosting']) ?> Data se neprodávají, nepoužívají k reklamě ani k profilování.</p></div>
      <div class="card"><h3>Zálohy</h3><?php if ($s['kopie']): ?><p>Hosting zálohuje data každou noc. Druhou kopii náš server <strong>zašifruje</strong> a uloží mimo hosting, do úložiště Cloudflare v Evropské unii. Rozšifrovat ji může jen provozovatel svým soukromým klíčem. Drží se 30 dní.</p><?php endif; if ($s['backup']): ?><p>Každý den se pořizuje úplná záloha všech dat. Hned po stažení se <strong>zašifruje</strong> a uloží mimo hosting, u služby GitHub, jejíž servery mohou být mimo Evropskou unii. Rozšifrovat ji může jen provozovatel svým soukromým klíčem. Zálohy se drží 30 dní.</p><?php elseif (!$s['kopie']): ?><p>Data se zálohují v rámci hostingu. Výbor si navíc může kdykoli stáhnout vlastní export všech dat (viz níže).</p><?php endif ?></div>
      <div class="card"><h3>Každé SVJ odděleně</h3><p>Každé společenství má <strong>vlastní databázi</strong>, vlastní složku se soubory a vlastní přihlašování. Přihlášení platí jen pro web jednoho domu – účtem z jednoho SVJ se do jiného nedostanete.</p></div>
      <div class="card"><h3>Přihlášení a hesla</h3><p>Šifrované spojení (HTTPS), hesla uložená jen jako otisk, ochrana proti hádání hesel, dvoufázové ověření kódem z telefonu a přihlášení jednorázovým odkazem z e-mailu. Po nečinnosti se uživatel sám odhlásí.</p></div>
      <div class="card"><h3>Kdo co udělal</h3><p>Změny v administraci se zapisují do záznamů, které ve webu nejde upravit ani smazat. Každý záznam navazuje otiskem na předchozí, takže úprava staršího záznamu přímo v databázi je poznat. Výbor je vidí v administraci.</p></div>
      <div class="card"><h3>Dostupnost a údržba</h3><p>Dostupnost měří nezávislá služba a čísla najdete na stránce <a href="<?= url('/stav') ?>">Stav služby</a>. Cílová dostupnost placených edic je <strong>99,5 % v každém měsíci</strong> (hosting sám garantuje 99,9 %). Běžné úpravy nasazujeme bez výpadku a nikdy během probíhajícího online shromáždění; větší změny jen v servisním okně (úterý nebo čtvrtek 21–23 h), oznámeném v administraci nejméně 24 hodin předem. Co se změnilo, najdete v <a href="<?= url('/novinky') ?>">Novinkách</a>.</p></div>
      <div class="card"><h3>Podpora jen pro čtení</h3><p>Do webu domu vstupujeme jen při řešení podpory, a to v režimu, ve kterém nejde nic změnit ani odeslat. Každý vstup se zapíše do záznamů webu.</p></div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/_standardy.php'; ?>
<?php require __DIR__ . '/../sken/_verejne.php'; ?>
<section class="lpx-section" id="protokol">
  <div class="wrap">
    <h2>Zkouška zabezpečení</h2>
    <p>Ukázkový web zvenku vyzkoušel 31. prosince 2026 AI nástroj ChatGPT. Kritickou zranitelnost v omezeném rozsahu neprokázal. <a href="<?= url('/bezpecnost/protokol') ?>">Protokol: co se zkoušelo, co ne a co jsme po zkoušce udělali</a></p>
  </div>
</section>
<section class="lpx-section">
  <div class="wrap">
    <h2>Role podle GDPR</h2>
    <ul class="mgr-flow">
      <li><strong>Správcem</strong> osobních údajů je společenství vlastníků (výbor rozhoduje, co se na web vloží a kdo co vidí).</li>
      <li><strong>Zpracovatelem</strong> je provozovatel služby<?= $op['name'] !== '' ? ' – ' . e($op['name']) . ($op['ico'] !== '' ? ', IČO ' . e($op['ico']) : '') : '' ?>. Vztah upravuje <a href="<?= url('/zpracovani-udaju') ?>">smlouva o zpracování osobních údajů</a>; výbor si ji v administraci stáhne předvyplněnou údaji svého společenství (Nastavení → Data a záloha).</li>
      <li><strong>Další zpracovatelé:</strong> poskytovatel serverů a služba pro odesílání e-mailů<?= $s['kopie'] ? '; zašifrovanou druhou kopii záloh ukládá Cloudflare v Evropské unii' : '' ?><?= $s['backup'] ? '; zašifrované zálohy leží u služby GitHub' : '' ?>. Texty a dokumenty vložené do funkcí s umělou inteligencí (jen pokud je výbor používá) zpracuje poskytovatel AI, jehož servery mohou být mimo Evropskou unii; upozornění do telefonu doručují push služby prohlížečů v zašifrované podobě.<?= apns_config() ? ' ' . e(APNS_PRIVACY) : '' ?></li>
    </ul>
  </div>
</section>
<section class="lpx-section">
  <div class="wrap">
    <h2>Vaše data si kdykoli odnesete</h2>
    <ul class="mgr-flow">
      <li><strong>Export všech dat domu:</strong> správce webu v administraci (Nastavení → Data a záloha) stáhne ZIP se všemi daty v otevřeném formátu JSON a se všemi nahranými soubory – kdykoli a v každé edici.</li>
      <li><strong>Vlastní údaje:</strong> každý uživatel si v Můj účet → Moje údaje a soukromí stáhne vše, co o něm web ukládá, a může účet zrušit.</li>
      <li><strong>Konec služby:</strong> web lze v administraci zrušit; před smazáním dostanete možnost stáhnout zálohu.</li>
    </ul>
    <p class="muted">Podrobnosti: <a href="<?= url('/ochrana-udaju') ?>">Ochrana osobních údajů</a> · <a href="<?= url('/zpracovani-udaju') ?>">Smlouva o zpracování údajů</a> · <a href="<?= url('/podminky') ?>">Obchodní podmínky</a><?= $op['email'] !== '' ? ' · dotazy: <a href="mailto:' . e($op['email']) . '">' . e($op['email']) . '</a>' : '' ?></p>
  </div>
</section>
<section class="lpx-section" id="nahlasit">
  <div class="wrap">
    <h2>Našli jste bezpečnostní problém?</h2>
    <p>Napište nám<?= $op['email'] !== '' ? ' na <a href="mailto:' . e($op['email']) . '">' . e($op['email']) . '</a> nebo' : '' ?> přes <a href="<?= url('/hlaseni') ?>">formulář pro hlášení</a>. Popište, co jste zjistili a jak to zopakovat; ozveme se a dáme vědět, až bude problém opravený. Prosíme, nezkoušejte přistupovat k datům jiných domů.</p>
    <p class="muted">Pro automatické nástroje je kontakt i ve standardním souboru <a href="<?= url('/.well-known/security.txt') ?>">security.txt</a>.</p>
  </div>
</section>
