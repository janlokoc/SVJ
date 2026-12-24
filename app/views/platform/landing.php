<?php
/* Úvodní stránka služby. Psát obyčejnou češtinou (krátké věty, bez odborných termínů a malých nadpisů nad sekcemi),
   aby nepůsobila jako vygenerovaná šablona (rozhodnutí provozovatele 12/2026). Video o shromáždění je od 12/2026
   na stránce Shromáždění a rozhodování (/funkce/rozhodovani), na úvodu jsou snímky. */
/* Vzhled „Velká typografie“ (12/2026, maketa schválená provozovatelem): jedno sdělení na obrazovku, produkt jako hlavní obraz,
   střídání bílé, šedé a černé plochy. Styly: assets/ds-sluzba.css (třídy uv-*). Texty, ceny a limity se berou odsud a z funkcí. */
$img = fn(string $f, string $alt, string $cls = '') => is_file(__DIR__ . '/../../../assets/landing/' . $f)
    ? '<img class="' . $cls . '" src="' . asset('landing/' . $f) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">' : '';
// Krátká animace dlaždice (tools/napoveda/overit.js ji natáčí z ukázkového domu): hraje ve smyčce, dokud je dlaždice vidět
// (assets/app.js, data-tile-anim). Pod videem je vždy obrázek posledního snímku: video se přes něj ukáže až ve chvíli, kdy
// opravdu hraje – na iPhonu byl jinak rámeček při načítání prázdný (12/2026). Jen MP4 (H.264), které přehraje každý prohlížeč.
// Bez skriptu a při omezeném pohybu zůstane obrázek. Když animace chybí, zůstane dosavadní snímek.
$anim = function (string $name, string $fallback, string $alt, bool $eager = false) use ($img): string {
    $dir = __DIR__ . '/../../../assets/landing/anim/';
    $m = json_decode((string) @file_get_contents($dir . $name . '.json'), true);
    if (!is_array($m) || !is_file($dir . $name . '.mp4') || !is_file($dir . $name . '.jpg')) {
        return $img($fallback, $alt);
    }
    $src = fn(string $ext) => asset('landing/anim/' . $name . '.' . $ext);
    $size = ' width="' . (int) ($m['w'] ?? 0) . '" height="' . (int) ($m['h'] ?? 0) . '"';
    return '<div class="uv-anim"><img src="' . $src('jpg') . '" alt="' . e($alt) . '"' . $size . ($eager ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">'
        . '<video data-tile-anim muted loop playsinline preload="none" aria-hidden="true" tabindex="-1"' . $size . '><source src="' . $src('mp4') . '" type="video/mp4"></video></div>';
};
$tileAnim = ['shromazdeni' => 'shromazdeni', 'odecty' => 'odecty', 'pro-obyvatele' => 'muj-byt', 'pro-vybor' => 'rok-vyboru'];
$lim = fn(string $ed, string $k) => function_exists('pset_int') ? pset_int('lim_' . $ed . '_' . $k, 0, 10000000) : 0;
$num = fn(int $n, string $unit) => $n === 0 ? 'bez omezení' : number_format($n, 0, ',', "\u{a0}") . "\u{a0}" . $unit;
$editions = [
    'free' => ['Web domu a zákonné povinnosti výboru.', ['Veřejný web a část pro obyvatele', 'Kokpit výboru, revize, úkoly a zápis ze shromáždění', 'Měsíční informace o spotřebě z odečtů', $num($lim('free', 'users'), 'účtů') . ', ' . $num($lim('free', 'mails'), 'e-mailů měsíčně'), 'AI a další služby z kreditu (1 kredit = 1 Kč)']],
    'standard' => ['Pro výbor, který chce pohodlí.', ['Upozornění do telefonu, autopilot výboru', 'Schůze výboru, smlouvy, opravy a plán oprav', 'Automatické odečty s hlídáním úniku vody', 'Rezervace, skupiny příjemců, naplánované zprávy', 'Aktuality automaticky v 5 jazycích']],
    'premium' => ['Napojení a peníze.', ['Neomezená hlasování', 'Platby na jednotku s upomínkami, napojení na Fio banku, faktury a výdaje', 'Účetnictví, API, MCP a webhooky']],
];
$host = $demo ? (string) parse_url(tenant_url($demo, '/'), PHP_URL_HOST) : '';
$cap = fn(string $t) => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
?>
<div class="uv">
<section class="uv-hero">
  <div class="uv-in">
    <?php /* Úvod (12/2026, návrh schválený provozovatelem): jedno sdělení a jedna akce. Sdělení: web pro výbory je zdarma. Od 24. 12. 2026 (zadání provozovatele) je první věta o člověku
       ve výboru, ne o nás, a dlaždice níž začínají situací z domu, ne názvem funkce. Situace jsou typické, nikdy vymyšlený citát ani reference.
       Akce: najít své SVJ a založit web; hledání domu je první krok registrace. Ukázka je vedlejší odkaz. */ ?>
    <h1>Výbor děláte po práci. <span>Web Vám pomůže zdarma.</span></h1>
    <p class="uv-lead"><strong>Proč je to zdarma?</strong> Zákonné povinnosti výboru jsou základ a zůstanou zdarma. Provoz platí domy, které si časem koupí vyšší edici.</p>
    <?php if ($open): /* Náhled podle IČO: návštěvník uvidí svůj dům dřív, než cokoli vyplní (app/ext/nahled_lib.php, assets/app.js). Bez skriptu formulář vede do registrace. */ ?>
    <form class="uv-try" method="get" action="<?= url('/registrace') ?>" data-try="<?= url('/registrace/nahled') ?>" data-try-search="<?= url('/registrace/ares') ?>" data-hero-form>
      <label for="try-q">Začněte svým domem: zadejte IČO, nebo ulici a obec</label>
      <div class="uv-try-row">
        <input type="search" id="try-q" name="ico" maxlength="120" placeholder="např. Zahradní Brno" autocomplete="off" enterkeyhint="search" data-try-q>
        <button class="uv-btn" type="submit" data-try-go>Založit web zdarma</button>
      </div>
      <p class="uv-tiny" data-try-status role="status" aria-live="polite">Název, sídlo a výbor načteme z veřejného rejstříku. Nejdřív uvidíte náhled, nic se tím nezakládá.</p>
      <ul class="ares-results" data-try-results hidden></ul>
    </form>
    <?php if ($demo): /* rozhodnutí provozovatele 24. 12. 2026: ukázka jedním klepnutím hned pod hledáním domu */ ?><p class="uv-try-demo" data-try-hide><a class="uv-btn is-line" href="<?= e(tenant_url($demo, '/vstup')) ?>?jako=vybor" rel="nofollow">Vyzkoušet bez registrace</a></p><?php endif ?>
    <div class="uv-try-preview" data-try-preview hidden aria-live="polite">
      <div class="uv-win">
        <div class="uv-win-bar" aria-hidden="true"><i></i><i></i><i></i><span data-try-web></span></div>
        <div class="uv-try-site">
          <p class="uv-try-name" data-try-name></p>
          <p class="uv-try-address" data-try-address></p>
          <p class="uv-try-nav" aria-hidden="true"><span>Aktuality</span><span>Dokumenty</span><span>Odečty</span><span>Shromáždění</span><span>Kontakty</span></p>
          <div data-try-officers-box hidden><p class="uv-try-label">Výbor podle veřejného rejstříku</p><ul class="uv-try-officers" data-try-officers></ul></div>
        </div>
      </div>
      <?php /* Hlavní akce je založení webu pro nalezený dům (odkaz nastaví skript z odpovědi náhledu), ukázka s názvem domu je vedle (12/2026). */ ?>
      <p class="uv-try-next"><a class="uv-btn" data-try-signup href="<?= url('/registrace') ?>">Založit web pro tento dům zdarma</a>
        <?php if ($demo): ?><a class="uv-link" data-try-demo data-href="<?= e(tenant_url($demo, '/vstup')) ?>" href="<?= e(tenant_url($demo, '/vstup')) ?>">Ukázka s názvem Vašeho domu</a><?php endif ?></p>
    </div>
    <?php if ($refNote = referral_note()): ?><p class="lp-ref-banner" role="status"><?= $refNote ?></p><?php endif ?>
    <?php else: ?><p class="uv-tiny">Nová společenství teď zakládáme po domluvě<?= pset('contact_email') !== '' ? ', napište na ' . e(pset('contact_email')) : '' ?>.</p><?php endif ?>
    <?php if (promo_video_ready('zalozeni')): /* Hlavní obraz úvodu (rozhodnutí provozovatele 23. 12. 2026): video o založení webu místo okna s Přehledem. */ ?>
    <div class="uv-video uv-video-hero"><?php $videoName = 'zalozeni'; $videoLazy = true; include __DIR__ . '/_video.php'; ?></div>
    <?php else: /* Bez videa: kokpit výboru v rámečku okna prohlížeče. Snímek pořizuje tools/napoveda/overit.js. */ ?>
    <div class="uv-win uv-hero-shot">
      <div class="uv-win-bar" aria-hidden="true"><i></i><i></i><i></i><?php if ($host !== ''): ?><span><?= e($host) ?></span><?php endif ?></div>
      <?= $anim('prehled', 'administrace.jpg', 'Přehled v administraci: stav domu v číslech – otevřené závady, fond oprav, platby a výdaje za rok', true) ?>
    </div>
    <?php endif ?>
    <?php if ($open): /* odkaz pro výbor a kdo za službou stojí až pod videem (rozhodnutí provozovatele 23. 12. 2026) */ ?>
    <p class="uv-hero-links" data-try-hide><span>Nejste ve výboru? <a href="<?= url('/registrace/pro-vybor') ?>">Pošlete výboru odkaz na ukázku</a></span></p>
    <?php /* Kdo za službou stojí a jak se domluvit osobně (konzole → Obchod → Kdo za tím stojí); bez vyplněných údajů se nic neukáže. */
    $hName = trim(pset('about_story')) !== '' ? pset('about_name') : ''; $hPhone = pset('about_phone'); $hBook = pset('about_booking');
    if ($hName !== '' || $hPhone !== '' || $hBook !== ''): ?>
    <p class="uv-hero-person"><?php if ($hName !== ''): ?>Za službou stojí <a href="#kdo-za-tim-stoji"><?= e($hName) ?></a><?= pset('about_role') !== '' ? ', ' . e(pset('about_role')) : '' ?>.<?php endif ?>
      <?php if ($hPhone !== ''): ?> Zavolejte: <a href="tel:<?= e(str_replace(' ', '', $hPhone)) ?>"><?= e($hPhone) ?></a><?php endif ?>
      <?php if ($hBook !== ''): ?> <a href="<?= e($hBook) ?>" target="_blank" rel="noopener">Domluvit ukázku na 15 minut</a><?php endif ?></p>
    <?php endif ?>
    <?php endif ?>
  </div>
</section>

<?php /* Situace z domu jsou hned pod úvodem, povinnosti až za nimi (rozhodnutí provozovatele 24. 12. 2026).
   Co web umí v dlaždicích (maketa 12/2026): dvě široké se snímkem z počítače, dvě úzké se snímkem telefonu a tmavá dlaždice AI.
   Odečty jsou v první řadě kvůli termínu 1. 1. 2027. Pole: id, štítek, nadpis, snímek, popis snímku, text, odkaz, text odkazu, šířka. */
$tiles = [
    ['shromazdeni', '', 'Úterý večer, plná sušárna a podíly na kalkulačce', 'shromazdeni-postup.jpg', 'Přehled shromáždění ve čtyřech krocích: svolání, před shromážděním, na místě a po shromáždění',
        'Tentokrát kalkulačku nepotřebujete. Odškrtnete, kdo přišel, web sečte podíly, spočítá výsledky hlasování a připraví zápis. Když se vlastníků nesejde dost, nabídne náhradní shromáždění nebo hlasování per rollam.', '/funkce/rozhodovani', 'Shromáždění a rozhodování podrobně' . (promo_video_ready() ? ', s krátkým videem' : ''), 'wide'],
    ['odecty', 'Povinné od 1. 1. 2027', 'Soused se ptá, proč platí za teplou vodu tolik', 'odecty-telefon.jpg', 'Odečty jednotky v telefonu obyvatele',
        'Svou spotřebu najde v telefonu, měsíc po měsíci. Vy jen jednou za měsíc nahrajete soubor od odečtové firmy. Obyvatelé dostanou e-mail se svou spotřebou a web si zapíše, komu a kdy odešel.', '/mesicni-informace-o-spotrebe', 'Co přesně musí SVJ splnit', 'phone'],
    ['pro-obyvatele', '', '„Kde najdu ten zápis z loňska?“', 'muj-byt.jpg', 'Stránka Můj byt v telefonu obyvatele: záloha, platby a odečty jeho jednotky',
        'Soused se podívá sám a Vám nikdo nevolá. Každý vidí to, co se týká jeho: aktuality, dokumenty, odečty své jednotky a svá hlášení závad. Web jde dát na plochu telefonu jako aplikace.', '/funkce/komunikace', 'Komunikace se sousedy', 'phone'],
    ['pro-vybor', '', 'Předseda se odstěhoval a termíny revizí měl v hlavě', 'rok-vyboru.jpg', 'Rok výboru: závěrka, vyúčtování, shromáždění a revize na časové ose',
        'Nový výbor naváže tam, kde minulý skončil. Po přihlášení vidíte kokpit: co na Vás čeká tento týden a co web hlídá sám. Rok výboru ukáže závěrku, vyúčtování, shromáždění a revize na časové ose.', '/funkce', 'Všechny funkce a barvy webu', 'wide'],
]; ?>
<section class="uv-sec uv-grey" id="ukazka">
  <div class="uv-in">
    <h2>Znáte to z výboru?</h2>
    <?php if (promo_video_ready()): /* video o shromáždění zpět na úvod (rozhodnutí provozovatele 20. 12. 2026), přehrává se bez zvuku */ ?>
    <div class="uv-video"><?php include __DIR__ . '/_video.php'; ?></div>
    <?php endif ?>
    <div class="uv-bento">
      <?php foreach ($tiles as [$tId, $tTag, $tTitle, $tImg, $tAlt, $tText, $tLink, $tMore, $tKind]): ?>
      <article class="uv-tile is-<?= $tKind ?>" id="<?= e($tId) ?>">
        <?php if ($tTag !== ''): ?><p class="uv-eyebrow"><?= e($tTag) ?></p><?php endif ?>
        <h3><?= e($tTitle) ?></h3>
        <p><?= e($tText) ?></p>
        <p class="uv-more"><a class="uv-link" href="<?= url($tLink) ?>"><?= e($tMore) ?></a></p>
        <div class="uv-tile-shot"><?= isset($tileAnim[$tId]) ? $anim($tileAnim[$tId], $tImg, $tAlt) : $img($tImg, $tAlt) ?></div>
      </article>
      <?php endforeach ?>
      <?php if (function_exists('ai_configured') && ai_configured()): /* AI v jedné tmavé dlaždici: je z kreditu, hlavní sdělení úvodu je „zdarma“. */ ?>
      <article class="uv-tile is-ai" id="ai">
        <h3>Zítra nepoteče voda a oznámení ještě nikdo nenapsal</h3>
        <p>Umělá inteligence z pár poznámek napíše oznámení, pozvánku nebo zápis a sousedům odpoví podle dokumentů domu. Nic sama neodešle, vždy to schvaluje výbor. AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb (1 kredit = 1 Kč bez DPH), orientačně: <?= e(ai_price_examples()) ?>. Přehled autopilota se sestavuje bez AI a měsíční doporučení od AI je zdarma a kredit nečerpá. Text zpracuje služba Claude od společnosti Anthropic, nepoužívá se k trénování a AI jde v nastavení webu vypnout. <a href="<?= url('/umela-inteligence') ?>">Vše o AI ve webu domu</a></p>
      </article>
      <?php endif ?>
    </div>
  </div>
</section>

<?php /* Zákonné povinnosti výboru v edici Zdarma (12/2026), na černé ploše. Znění předpisů: LANDING_DUTIES_VERIFIED. */ ?>
<section class="uv-sec uv-dark" id="povinnosti">
  <div class="uv-in">
    <h2>Zákonné povinnosti výboru, které web pohlídá</h2>
    <p class="uv-sub">Lhůty běží, i když nikdo z výboru nemá čas. Web je připomene předem. K tomu web domu s aktualitami a dokumenty pro vlastníky, hlášení závad, úkoly a usnesení výboru a úplná záloha dat ke stažení.</p>
    <ul class="uv-duties">
      <?php foreach (landing_free_duties() as [$dWhat, $dWhen, $dLaw, $dWeb, $dLink]): ?>
      <li><p class="uv-when"><?= e($cap($dWhen)) ?></p>
        <h3><?= e($dWhat) ?></h3>
        <p><?= e($dWeb) ?></p>
        <small><?php if ($dLink !== ''): ?><a href="<?= url($dLink) ?>"><?= e($dLaw) ?></a><?php else: ?><?= e($dLaw) ?><?php endif ?></small></li>
      <?php endforeach ?>
    </ul>
    <p class="uv-fine">Web povinnosti hlídá a připravuje, odpovědnost zůstává na výboru. Účetnictví a daně za Vás nevede. Znění předpisů jsme ověřili k <?= cz_date(LANDING_DUTIES_VERIFIED) ?>; přehled není právní rada, platí i stanovy Vašeho společenství. <a href="<?= url('/povinnosti-vyboru') ?>">Povinnosti a lhůty výboru během roku</a></p>
  </div>
</section>

<?php /* Kdo za službou stojí (konzole → Obchod); bez vyplněných údajů se oddíl nezobrazí. */ ?>
<?php require __DIR__ . '/_about.php'; ?>

<?php /* Jak málo práce založení dá (12/2026): nejvíc lidí odchází před otevřením registrace. Každý krok říká jen to, co web opravdu dělá. */ ?>
<section class="uv-sec uv-grey" id="zacatek">
  <div class="uv-in">
    <h2>Založení zabere pár minut</h2>
    <ol class="uv-steps">
      <li><h3>Najdete své SVJ</h3><p>Zadáte IČO nebo ulici a obec. Název, sídlo a výbor načteme z veřejného rejstříku.</p></li>
      <li><h3>Web hned běží</h3><p>Nic se neinstaluje. Jednotky, vlastníky a podíly načtete z katastru najednou.</p></li>
      <li><h3>Pozvete sousedy</h3><p>Pozvánku pošlete e-mailem, každý si nastaví vlastní heslo.</p></li>
    </ol>
    <?php if ($demo): ?><p class="uv-center"><a class="uv-link" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a></p><?php endif ?>
  </div>
</section>

<?php if (LANDING_SHOW_SAVINGS) { include __DIR__ . '/_savings.php'; } ?>

<?php /* Ceník na úvodu (maketa 12/2026): tmavá karta Zdarma se seznamem, vedle Standard a Premium; podrobnosti jsou na stránce Ceník.
   Částky z edition_price(), bez DPH. */
[$freeWho, $freePoints] = $editions['free']; ?>
<section class="uv-sec" id="cenik">
  <div class="uv-in">
    <h2>Kolik to stojí</h2>
    <div class="uv-prices">
      <div class="uv-price is-free">
        <h3><?= e(EDITIONS['free']) ?></h3>
        <p class="uv-amount">0 Kč <small>bez časového omezení</small></p>
        <p><?= e($freeWho) ?></p>
        <ul class="uv-check"><?php foreach ($freePoints as $pt): ?><li><?= e($pt) ?></li><?php endforeach ?></ul>
        <?php if ($open): ?><p class="uv-go"><a class="uv-btn is-light" href="<?= url('/registrace') ?>">Založit web zdarma</a></p><?php endif ?>
      </div>
      <?php foreach (['standard', 'premium'] as $ek): ?>
      <div class="uv-price">
        <h3><?= e(EDITIONS[$ek]) ?></h3>
        <p class="uv-amount"><?= money_czk(edition_price($ek)) ?> <small>ročně bez DPH</small></p>
        <p><?= e($editions[$ek][0]) ?> <?= e(implode(', ', array_slice($editions[$ek][1], 0, 2))) ?>.</p>
        <?php [$wAmt, $wWho] = session_welcome($ek); echo welcome_price_html(edition_price($ek), $wAmt, $wWho); ?>
        <p class="uv-go"><a class="uv-link" href="<?= url('/cenik') ?>">Podrobné porovnání edic, limity a doplňky</a></p>
      </div>
      <?php endforeach ?>
    </div>
    <div class="uv-why">
      <?php /* Cena placených edic: do N jednotek paušál, nad to přirážka za jednotku (konzole → Ceník a edice). Úvod říká totéž co ceník. */
      $sizeNote = function_exists('price_size_note') ? price_size_note('standard') : ''; ?>
      <div><h3>Co je v edici Zdarma</h3>
        <p>Pohlídá zákonné povinnosti výboru: shromáždění, vyúčtování služeb, měsíční informaci o spotřebě, revize a další. Bez platební karty a bez časového omezení.</p></div>
      <div><h3><?= $sizeNote !== '' ? 'Cena podle velikosti domu' : 'Jedna cena pro celý dům' ?></h3>
        <p><strong>Příklad: dům se 30 byty.</strong> U nás Zdarma 0 Kč, nebo Standard <?= money_czk(edition_price('standard', 30)) ?> ročně.<?= $sizeNote !== '' ? ' Standard: ' . e($sizeNote) . '.' : '' ?></p></div>
    </div>
    <p class="uv-fine">Web začne v edici Zdarma; placenou edici si pak v administraci <?= PLAN_TRIAL_DAYS ?> dní vyzkoušíte bez platby. <?= $sizeNote !== '' ? 'Do ' . price_flat_units() . ' jednotek je cena pro celý dům stejná' : 'Cena je pro celý dům stejná' ?><?= landing_price_per_unit('standard') !== '' ? ': ' . e(EDITIONS['standard']) . ' vyjde dům s ' . LANDING_SAMPLE_UNITS . ' byty na ' . landing_price_per_unit('standard') . ' za byt měsíčně' : '' ?>.</p>
    <p class="uv-fine uv-partner-note"><strong>Spravujete víc domů?</strong> Partnerský portál pro správcovské firmy je zdarma – platíte jen za weby domů, a ty Vám platí jednotlivá SVJ. <a href="<?= url('/pro-spravce') ?>">Jak to funguje</a></p>
    <?php if (vat_payer()): ?><p class="vat-note"><?= e(vat_note()) ?></p><?php endif ?>
  </div>
</section>

<section class="uv-sec uv-grey" id="otazky">
  <div class="uv-in">
    <h2>Časté otázky</h2>
    <div class="uv-faq">
      <details class="lp-faq"><summary>Je web opravdu zdarma?</summary><p>Ano. Zákonné povinnosti výboru jsou základ a zůstanou zdarma. Edice Zdarma nemá časové omezení a nechceme po Vás platební kartu. Provoz platí domy, které si koupí Standard nebo Premium. Má limity (počet účtů, hromadných e-mailů a místa na dokumenty) a jeden pevný vzhled. Když limit vyčerpáte, web běží dál.</p></details>
      <details class="lp-faq"><summary>Kdo uvidí data našeho společenství?</summary><p>Každé společenství má vlastní oddělenou databázi, soubory i přihlašování. Co je veřejné a co jen pro přihlášené obyvatele, určuje Váš výbor.</p></details>
      <details class="lp-faq"><summary>Můžeme web přestat používat a data si odnést?</summary><p>Ano. V každé edici, i ve Zdarma, si správce webu kdykoli stáhne úplnou zálohu webu včetně dokumentů. Každý uživatel si své údaje stáhne kdykoli a web lze v administraci zrušit.</p></details>
      <details class="lp-faq"><summary>Máme starý web. Půjde obsah převést?</summary><p>Ano. V edici Zdarma obsah přenesete sami s AI asistentem podle návodu. V zaplacené edici Standard nebo Premium ho převedeme za Vás. Soubory se stáhnou na nový web, nezůstanou jen odkazy na ten starý.</p></details>
    </div>
    <p class="uv-fine">Další odpovědi najdete <a href="<?= url('/cenik') ?>">u ceníku</a>.<?= pset('contact_email') !== '' ? ' Nebo napište na <a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>.' : '' ?></p>
  </div>
</section>

<?php /* Černý závěr: jedna akce a pod ní ujištění; řádek o datech (důvěra) uzavírá stránku jako v maketě. */ ?>
<section class="uv-sec uv-dark uv-end"<?= $open ? ' data-final-cta' : '' ?>>
  <div class="uv-in">
    <?php if ($open): ?>
    <h2>Web Vašeho domu založíte za pár minut. Zdarma.</h2>
    <form class="uv-try-row" method="get" action="<?= url('/registrace') ?>">
      <label class="sr-only" for="cta-ico">IČO Vašeho SVJ</label>
      <input type="text" id="cta-ico" name="ico" inputmode="numeric" maxlength="8" pattern="[0-9]{6,8}" placeholder="IČO Vašeho SVJ (nepovinné)" autocomplete="off">
      <button class="uv-btn" type="submit">Založit web zdarma</button>
    </form>
    <ul class="uv-assure">
      <li><?php if (function_exists('free_max_units') && free_max_units() > 0): ?>Zdarma pro domy do <?= free_max_units() ?> jednotek<?php else: ?>Zdarma pro dům jakékoli velikosti<?php endif ?></li>
      <li>Bez platební karty</li>
      <li>Hotovo za pár minut</li>
      <li>Data si kdykoli stáhnete</li>
    </ul>
    <?php endif ?>
    <ul class="uv-assure uv-trust" id="duvera">
      <li>Data uložená v EU</li>
      <li>Každé SVJ má vlastní oddělenou databázi</li>
      <li>Úplnou zálohu webu stáhnete v každé edici, i ve Zdarma</li>
    </ul>
  </div>
</section>
<?php if ($open): /* Telefon: tlačítko přichycené dole, jakmile úvodní formulář zmizí z obrazovky (assets/app.js). */ ?>
<div class="uv-sticky" data-sticky-cta hidden><a class="uv-btn" href="<?= url('/registrace') ?>">Založit web zdarma</a></div>
<?php endif ?>
</div>
