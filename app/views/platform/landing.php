<?php
/* Úvodní stránka služby. Psát obyčejnou češtinou (krátké věty, bez odborných termínů a malých nadpisů nad sekcemi),
   aby nepůsobila jako vygenerovaná šablona (rozhodnutí provozovatele 12/2026). Video o shromáždění je od 12/2026
   na stránce Shromáždění a rozhodování (/funkce/rozhodovani), na úvodu jsou snímky. */
/* Úvod (12/2026): hlavní je ukázka; „Založit web zdarma“ vede do registrace a teprve tam se nabízí „Připravíme web za Vás“. */
$cta = fn(string $class = 'btn btn-big') => $open ? '<a class="' . $class . '" href="' . url('/registrace') . '">Založit web zdarma</a>' : '';
$img = fn(string $f, string $alt, string $cls = '') => is_file(__DIR__ . '/../../../assets/landing/' . $f)
    ? '<img class="' . $cls . '" src="' . asset('landing/' . $f) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">' : '';
$browser = fn(string $f, string $alt, string $addr = '') => '<div class="lpx-browser"><div class="lpx-bar" aria-hidden="true"><i></i><i></i><i></i>' . ($addr !== '' ? '<span>' . e($addr) . '</span>' : '') . '</div>' . $img($f, $alt) . '</div>';
$lim = fn(string $ed, string $k) => function_exists('pset_int') ? pset_int('lim_' . $ed . '_' . $k, 0, 10000000) : 0;
$num = fn(int $n, string $unit) => $n === 0 ? 'bez omezení' : number_format($n, 0, ',', "\u{a0}") . "\u{a0}" . $unit;
$editions = [
    'free' => ['Web domu a zákonné povinnosti výboru.', ['Veřejný web a část pro obyvatele', 'Kokpit výboru, revize, úkoly a zápis ze shromáždění', 'Měsíční informace o spotřebě z odečtů', $num($lim('free', 'users'), 'účtů') . ', ' . $num($lim('free', 'mails'), 'e-mailů měsíčně'), 'AI a další služby z kreditu (1 kredit = 1 Kč)']],
    'standard' => ['Pro výbor, který chce pohodlí.', ['Upozornění do telefonu, autopilot výboru', 'Schůze výboru, smlouvy, opravy a plán oprav', 'Automatické odečty s hlídáním úniku vody', 'Rezervace, skupiny příjemců, naplánované zprávy', 'Aktuality automaticky v 5 jazycích']],
    'premium' => ['Napojení a peníze.', ['Neomezená hlasování', 'Platby na jednotku s upomínkami, napojení na Fio banku, faktury a výdaje', 'Účetnictví, API, MCP a webhooky', 'Všech 10 šablon a 10 barev']],
];
$host = $demo ? (string) parse_url(tenant_url($demo, '/'), PHP_URL_HOST) : '';
?>
<section class="lpx-hero">
  <div class="wrap lpx-hero-grid">
    <div class="lpx-hero-text">
      <?php /* Úvod (12/2026, návrh schválený provozovatelem): jedno sdělení a jedna akce. Sdělení: web pro výbory je zdarma.
         Akce: najít své SVJ a založit web; hledání domu je první krok registrace. Ukázka je vedlejší odkaz. */ ?>
      <h1>Web pro výbor SVJ. Zdarma.</h1>
      <p class="lpx-lead">Pohlídá zákonné povinnosti výboru: shromáždění, vyúčtování služeb, měsíční informaci o spotřebě, revize a další. Bez platební karty a bez časového omezení.</p>
      <?php if ($open): /* Náhled podle IČO: návštěvník uvidí svůj dům dřív, než cokoli vyplní (app/ext/nahled_lib.php, assets/app.js). Bez skriptu formulář vede do registrace. */ ?>
      <form class="lpx-try" method="get" action="<?= url('/registrace') ?>" data-try="<?= url('/registrace/nahled') ?>" data-try-search="<?= url('/registrace/ares') ?>" data-hero-form>
        <label for="try-q">Začněte svým domem: zadejte IČO, nebo ulici a obec</label>
        <div class="lpx-try-row">
          <input type="search" id="try-q" name="ico" maxlength="120" placeholder="IČO, nebo ulice a obec, např. Zahradní Brno" autocomplete="off" enterkeyhint="search" data-try-q>
          <button class="btn" type="submit" data-try-go>Založit web zdarma</button>
        </div>
        <p class="hint" data-try-status role="status" aria-live="polite">Název, sídlo a výbor načteme z veřejného rejstříku. Nejdřív uvidíte náhled, nic se tím nezakládá.</p>
        <ul class="ares-results" data-try-results hidden></ul>
      </form>
      <div class="lpx-try-preview" data-try-preview hidden aria-live="polite">
        <div class="lpx-browser">
          <div class="lpx-bar" aria-hidden="true"><i></i><i></i><i></i><span data-try-web></span></div>
          <div class="lpx-try-site">
            <p class="lpx-try-name" data-try-name></p>
            <p class="lpx-try-address" data-try-address></p>
            <p class="lpx-try-nav" aria-hidden="true"><span>Aktuality</span><span>Dokumenty</span><span>Odečty</span><span>Shromáždění</span><span>Kontakty</span></p>
            <div data-try-officers-box hidden><p class="lpx-try-label">Výbor podle veřejného rejstříku</p><ul class="lpx-try-officers" data-try-officers></ul></div>
          </div>
        </div>
        <?php /* Hlavní akce je založení webu pro nalezený dům (odkaz nastaví skript z odpovědi náhledu), ukázka s názvem domu je vedle (12/2026). */ ?>
        <p class="lpx-try-next"><a class="btn btn-big" data-try-signup href="<?= url('/registrace') ?>">Založit web pro tento dům zdarma</a>
          <?php if ($demo): ?><a class="btn btn-big btn-ghost" data-try-demo data-href="<?= e(tenant_url($demo, '/vstup')) ?>" href="<?= e(tenant_url($demo, '/vstup')) ?>">Ukázka s názvem Vašeho domu</a><?php endif ?></p>
      </div>
      <ul class="lpx-assure lpx-assure-row">
        <li>Zdarma pro dům jakékoli velikosti</li>
        <li>Bez platební karty</li>
        <li>Hotovo za pár minut</li>
        <li>Data si kdykoli stáhnete</li>
      </ul>
      <p class="lpx-hero-links" data-try-hide><?php if ($demo): ?><a href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku webu</a> · <?php endif ?>Nejste ve výboru? <a href="<?= url('/registrace/pro-vybor') ?>">Pošlete výboru odkaz na ukázku</a></p>
      <?php /* Kdo za službou stojí a jak se domluvit osobně (konzole → Obchod → Kdo za tím stojí); bez vyplněných údajů se nic neukáže. */
      $hName = trim(pset('about_story')) !== '' ? pset('about_name') : ''; $hPhone = pset('about_phone'); $hBook = pset('about_booking');
      if ($hName !== '' || $hPhone !== '' || $hBook !== ''): ?>
      <p class="lpx-hero-person"><?php if ($hName !== ''): ?>Za službou stojí <a href="#kdo-za-tim-stoji"><?= e($hName) ?></a><?= pset('about_role') !== '' ? ', ' . e(pset('about_role')) : '' ?>.<?php endif ?>
        <?php if ($hPhone !== ''): ?> Zavolejte: <a href="tel:<?= e(str_replace(' ', '', $hPhone)) ?>"><?= e($hPhone) ?></a><?php endif ?>
        <?php if ($hBook !== ''): ?> <a href="<?= e($hBook) ?>" target="_blank" rel="noopener">Domluvit ukázku na 15 minut</a><?php endif ?></p>
      <?php endif ?>
      <?php if ($refNote = referral_note()): ?><p class="lp-ref-banner" role="status"><?= $refNote ?></p><?php endif ?>
      <?php else: ?><p class="lp-note">Nová společenství teď zakládáme po domluvě<?= pset('contact_email') !== '' ? ', napište na ' . e(pset('contact_email')) : '' ?>.</p><?php endif ?>
    </div>
    <div class="lpx-devices" aria-label="Ukázka webu na počítači, tabletu a telefonu">
      <?= $browser('web-obyvatel.jpg', 'Úvodní stránka webu domu po přihlášení obyvatele', $host) ?>
      <div class="lpx-tablet"><?= $img('tablet.jpg', 'Prezence na shromáždění na tabletu: součet podílů a usnášeníschopnost') ?></div>
      <div class="lpx-phone"><?= $img('telefon.jpg', 'Web domu v telefonu') ?></div>
    </div>
  </div>
</section>

<?php /* Zákonné povinnosti výboru v edici Zdarma jako odškrtávací seznam (12/2026). Znění předpisů: LANDING_DUTIES_VERIFIED. */ ?>
<section class="lpx-section lpx-freeduties" id="povinnosti">
  <div class="wrap">
    <h2>Zákonné povinnosti výboru, které web pohlídá. Zdarma.</h2>
    <ul class="lpx-dutylist">
      <?php foreach (landing_free_duties() as [$dWhat, $dWhen, $dLaw, $dWeb, $dLink]): ?>
      <li><strong><?= e($dWhat) ?></strong>
        <span><?= e($dWeb) ?></span>
        <small><?= e($dWhen) ?> · <?php if ($dLink !== ''): ?><a href="<?= url($dLink) ?>"><?= e($dLaw) ?></a><?php else: ?><?= e($dLaw) ?><?php endif ?></small></li>
      <?php endforeach ?>
    </ul>
    <p>K tomu web domu s aktualitami a dokumenty pro vlastníky, hlášení závad, úkoly a usnesení výboru a úplná záloha dat ke stažení. I to je zdarma.</p>
    <p class="lpx-duty-note">Web povinnosti hlídá a připravuje, odpovědnost zůstává na výboru. Účetnictví a daně za Vás nevede. Znění předpisů jsme ověřili k <?= cz_date(LANDING_DUTIES_VERIFIED) ?>; přehled není právní rada, platí i stanovy Vašeho společenství. <a href="<?= url('/povinnosti-vyboru') ?>">Povinnosti a lhůty výboru během roku</a></p>
  </div>
</section>

<?php /* Jak málo práce založení dá (12/2026): nejvíc lidí odchází před otevřením registrace. Každý krok říká jen to, co web opravdu dělá. */ ?>
<?php /* Důvěra hned za povinnostmi (srovnání s konkurencí 12/2026): kdo za službou stojí a jak jsou chráněná data. */ ?>
<?php require __DIR__ . '/_about.php'; ?>
<section class="lpx-section lpx-trust" id="duvera">
  <div class="wrap">
    <ul class="lpx-assure lpx-assure-row">
      <li>Data uložená v EU</li>
      <li>Každé SVJ má vlastní oddělenou databázi</li>
      <li>Úplnou zálohu webu stáhnete v každé edici, i ve Zdarma</li>
    </ul>
  </div>
</section>

<section class="lpx-section lpx-start" id="zacatek">
  <div class="wrap">
    <h2>Založení zabere pár minut</h2>
    <ol class="lpx-auto lpx-auto-row">
      <li><strong>Najdete své SVJ</strong> Zadáte IČO nebo ulici a obec. Název, sídlo a výbor načteme z veřejného rejstříku.</li>
      <li><strong>Web hned běží</strong> Nic se neinstaluje. Jednotky, vlastníky a podíly načtete z katastru najednou.</li>
      <li><strong>Pozvete sousedy</strong> Pozvánku pošlete e-mailem, každý si nastaví vlastní heslo.</li>
    </ol>
    <?php if ($demo): ?><div class="actions"><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a></div><?php endif ?>
  </div>
</section>


<?php /* Jedna ukázka místo čtyř oddílů (12/2026): čtyři dlaždice se snímkem a odkazem na podrobnosti. Odečty první kvůli termínu 1. 1. 2027. */
$tiles = [
    ['odecty', 'Povinné od 1. 1. 2027', 'Odečty a měsíční informace o spotřebě', 'odecty-sprava.jpg', 'Dálkové odečty v administraci: stav za minulý měsíc a nastavení',
        'Soubor od odečtové firmy nahrajete jednou za měsíc. Obyvatelé dostanou e-mail se svou spotřebou a web si zapíše, komu a kdy odešel.', '/mesicni-informace-o-spotrebe', 'Co přesně musí SVJ splnit'],
    ['shromazdeni', '', 'Shromáždění bez počítání na papíře', 'prezence-soucet.jpg', 'Prezence: přítomno 74 % hlasů, shromáždění je usnášeníschopné',
        'Web sečte podíly, spočítá výsledky hlasování a připraví zápis. Když se vlastníků nesejde dost, nabídne náhradní shromáždění nebo hlasování per rollam.', '/funkce/rozhodovani', 'Shromáždění a rozhodování podrobně' . (promo_video_ready() ? ', s krátkým videem' : '')],
    ['pro-vybor', '', 'Pro výbor', 'administrace.jpg', 'Kokpit výboru v administraci: co čeká na výbor a čtyři oblasti se semaforem',
        'Po přihlášení vidíte kokpit: co na Vás čeká tento týden a co web hlídá sám. Rok výboru ukáže závěrku, vyúčtování, shromáždění a revize na časové ose.', '/funkce', 'Všechny funkce a šablony vzhledu'],
    ['pro-obyvatele', '', 'Pro obyvatele', is_file(__DIR__ . '/../../../assets/landing/muj-byt.jpg') ? 'muj-byt.jpg' : 'telefon.jpg', 'Stránka Můj byt v telefonu obyvatele: záloha, platby a odečty jeho jednotky',
        'Každý vidí to, co se týká jeho: aktuality, dokumenty, odečty své jednotky a svá hlášení závad. Web jde dát na plochu telefonu jako aplikace.', '/funkce/komunikace', 'Komunikace se sousedy'],
]; ?>
<section class="lpx-section lpx-show" id="ukazka">
  <div class="wrap">
    <h2>Co web umí</h2>
    <?php if (promo_video_ready()): /* video o shromáždění zpět na úvod (rozhodnutí provozovatele 20. 12. 2026), přehrává se bez zvuku */ ?>
    <div class="lpx-video-wrap lpx-video-home"><?php include __DIR__ . '/_video.php'; ?></div>
    <?php endif ?>
    <div class="lpx-tiles">
      <?php foreach ($tiles as [$tId, $tTag, $tTitle, $tImg, $tAlt, $tText, $tLink, $tMore]): ?>
      <article class="lpx-tile" id="<?= e($tId) ?>">
        <div class="lpx-tile-shot<?= str_starts_with($tImg, 'muj-byt') || $tImg === 'telefon.jpg' ? ' is-phone' : '' ?>"><?= $img($tImg, $tAlt) ?></div>
        <?php if ($tTag !== ''): ?><p class="lpx-eyebrow lpx-law"><?= e($tTag) ?></p><?php endif ?>
        <h3><?= e($tTitle) ?></h3>
        <p><?= e($tText) ?></p>
        <p class="lp-more"><a href="<?= url($tLink) ?>"><?= e($tMore) ?></a></p>
      </article>
      <?php endforeach ?>
    </div>
    <?php if (function_exists('ai_configured') && ai_configured()): /* AI jednou větou: je z kreditu, hlavní sdělení úvodu je „zdarma“. */ ?>
    <p class="lpx-ai-line" id="ai"><strong>Umělá inteligence</strong> z pár poznámek napíše oznámení, pozvánku nebo zápis a sousedům odpoví podle dokumentů domu. Nic sama neodešle, vždy to schvaluje výbor. AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb (1 kredit = 1 Kč bez DPH), orientačně: <?= e(ai_price_examples()) ?>. Přehled autopilota se sestavuje bez AI a měsíční doporučení od AI je zdarma a kredit nečerpá. Text zpracuje služba Claude od společnosti Anthropic, nepoužívá se k trénování a AI jde v nastavení webu vypnout. <a href="<?= url('/umela-inteligence') ?>">Vše o AI ve webu domu</a></p>
    <?php endif ?>
  </div>
</section>

<?php if (LANDING_SHOW_SAVINGS) { include __DIR__ . '/_savings.php'; } ?>

<?php /* Ceník na úvodu (12/2026): jedna karta Zdarma a placené edice jedním řádkem; tři sloupce jsou na stránce Ceník. Částky z edition_price(), bez DPH. */
[$freeWho, $freePoints] = $editions['free']; ?>
<section class="lpx-section" id="cenik">
  <div class="wrap">
    <h2>Kolik to stojí</h2>
    <div class="lpx-pricing">
      <div class="lpx-price is-main">
        <h3><?= e(EDITIONS['free']) ?></h3>
        <p class="lpx-amount">0 Kč <small>bez časového omezení</small></p>
        <p class="muted"><?= e($freeWho) ?></p>
        <ul class="lp-check"><?php foreach ($freePoints as $pt): ?><li><?= e($pt) ?></li><?php endforeach ?></ul>
        <?php if ($open): ?><a class="btn" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?>
      </div>
      <div class="lpx-paid">
        <h3>Proč je to zdarma?</h3>
        <p>Zákonné povinnosti výboru jsou základ a zůstanou zdarma. Provoz platí domy, které si časem koupí vyšší edici.</p>
        <h3>Až budete chtít víc</h3>
        <ul class="lpx-paid-list">
          <?php foreach (['standard', 'premium'] as $ek): ?>
          <li><strong><?= e(EDITIONS[$ek]) ?> <?= money_czk(edition_price($ek)) ?> ročně <b class="vat-tag">bez DPH</b></strong> <?= e($editions[$ek][0]) ?> <?= e(implode(', ', array_slice($editions[$ek][1], 0, 2))) ?>.
            <?php [$wAmt, $wWho] = session_welcome($ek); echo welcome_price_html(edition_price($ek), $wAmt, $wWho); ?></li>
          <?php endforeach ?>
        </ul>
        <p class="hint">Web začne v edici Zdarma; placenou edici si pak v administraci <?= PLAN_TRIAL_DAYS ?> dní vyzkoušíte bez platby. Cena nezávisí na počtu bytů<?= landing_price_per_unit('standard') !== '' ? ': ' . e(EDITIONS['standard']) . ' vyjde dům s ' . LANDING_SAMPLE_UNITS . ' byty na ' . landing_price_per_unit('standard') . ' za byt měsíčně' : '' ?>.</p>
        <p class="lpx-compare"><strong>Příklad: dům se 30 byty.</strong> U nás Zdarma 0 Kč, nebo Standard <?= money_czk(edition_price('standard')) ?> ročně. Služby pro SVJ s cenou za byt stojí pro stejný dům obvykle 290 až 870 Kč měsíčně.
          <small class="muted">Podle veřejných ceníků poskytovatelů k 20. 12. 2026; bez DPH, kde ji uvádějí.</small></p>
        <p class="lp-more"><a href="<?= url('/cenik') ?>">Podrobné porovnání edic, limity a doplňky</a></p>
      </div>
    </div>
    <p class="lpx-partner-note"><strong>Spravujete víc domů?</strong> Partnerský portál pro správcovské firmy je zdarma – platíte jen za weby domů, a ty Vám platí jednotlivá SVJ. <a href="<?= url('/pro-spravce') ?>">Jak to funguje</a></p>
    <?php if (vat_payer()): ?><p class="vat-note"><?= e(vat_note()) ?></p><?php endif ?>
  </div>
</section>

<section class="lpx-section" id="otazky">
  <div class="wrap lpx-faq">
    <div><h2>Časté otázky</h2><p class="lpx-intro">Další odpovědi najdete <a href="<?= url('/cenik') ?>">u ceníku</a>.<?= pset('contact_email') !== '' ? ' Nebo napište na <a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>.' : '' ?></p></div>
    <div>
      <details class="lp-faq"><summary>Je web opravdu zdarma?</summary><p>Ano. Zákonné povinnosti výboru jsou základ a zůstanou zdarma. Edice Zdarma nemá časové omezení a nechceme po Vás platební kartu. Provoz platí domy, které si koupí Standard nebo Premium. Má limity (počet účtů, hromadných e-mailů a místa na dokumenty) a jeden pevný vzhled. Když limit vyčerpáte, web běží dál.</p></details>
      <details class="lp-faq"><summary>Kdo uvidí data našeho společenství?</summary><p>Každé společenství má vlastní oddělenou databázi, soubory i přihlašování. Co je veřejné a co jen pro přihlášené obyvatele, určuje Váš výbor.</p></details>
      <details class="lp-faq"><summary>Můžeme web přestat používat a data si odnést?</summary><p>Ano. V každé edici, i ve Zdarma, si správce webu kdykoli stáhne úplnou zálohu webu včetně dokumentů. Každý uživatel si své údaje stáhne kdykoli a web lze v administraci zrušit.</p></details>
      <details class="lp-faq"><summary>Máme starý web. Půjde obsah převést?</summary><p>Ano. V edici Zdarma obsah přenesete sami s AI asistentem podle návodu. V zaplacené edici Standard nebo Premium ho převedeme za Vás. Soubory se stáhnou na nový web, nezůstanou jen odkazy na ten starý.</p></details>
    </div>
  </div>
</section>

<?php if ($open): ?>
<section class="lpx-cta" data-final-cta>
  <div class="wrap"><h2>Web Vašeho domu založíte za pár minut. Zdarma.</h2>
    <form class="lpx-cta-form" method="get" action="<?= url('/registrace') ?>">
      <label class="sr-only" for="cta-ico">IČO Vašeho SVJ</label>
      <input type="text" id="cta-ico" name="ico" inputmode="numeric" maxlength="8" pattern="[0-9]{6,8}" placeholder="IČO Vašeho SVJ (nepovinné)" autocomplete="off">
      <button class="btn btn-big lpx-cta-btn" type="submit">Založit web zdarma</button>
    </form>
  </div>
</section>
<?php /* Telefon: tlačítko přichycené dole, jakmile úvodní formulář zmizí z obrazovky (assets/app.js). */ ?>
<div class="lpx-sticky" data-sticky-cta hidden><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a></div>
<?php endif ?>
