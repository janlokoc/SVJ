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
      <?php /* Hlavní sdělení (rozhodnutí provozovatele 12/2026): web je pro výbory zdarma a pohlídá zákonné povinnosti výboru.
         Povinnosti jsou vyjmenované hned pod úvodem (landing_free_duties()), placené edice až v ceníku níže. */ ?>
      <h1>Web pro výbor SVJ zdarma. Pohlídá zákonné povinnosti výboru.</h1>
      <?php if ($open): /* Náhled podle IČO: návštěvník uvidí svůj dům dřív, než cokoli vyplní (app/ext/nahled_lib.php, assets/app.js). Bez skriptu formulář vede do registrace. */ ?>
      <form class="lpx-try" method="get" action="<?= url('/registrace') ?>" data-try="<?= url('/registrace/nahled') ?>" data-try-search="<?= url('/registrace/ares') ?>">
        <label for="try-q">Najděte své SVJ a podívejte se, jak by mohl vypadat Váš web</label>
        <div class="lpx-try-row">
          <input type="search" id="try-q" name="ico" maxlength="120" placeholder="IČO, nebo ulice z názvu SVJ" autocomplete="off" enterkeyhint="search" data-try-q>
          <button class="btn" type="submit" data-try-go>Najít v rejstříku</button>
        </div>
        <p class="hint" data-try-status role="status" aria-live="polite">Název, sídlo a výbor načteme z veřejného rejstříku. Nic se tím nezakládá.</p>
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
        <?php /* Nejdřív ukázka s názvem domu; „připravíme za Vás“ nabízí až stránka Založení webu (rozhodnutí provozovatele 12/2026). */ ?>
        <?php if ($demo): ?><p class="lpx-try-next"><a class="btn btn-big" data-try-demo data-href="<?= e(tenant_url($demo, '/vstup')) ?>" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku s názvem Vašeho domu</a></p><?php endif ?>
      </div>
      <?php endif ?>
      <div class="actions" data-try-hide><?php if ($demo): ?><a class="btn btn-big" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?><?= $cta('btn btn-big btn-ghost') ?></div>
      <?php if ($refNote = referral_note()): ?><p class="lp-ref-banner" role="status"><?= $refNote ?></p><?php endif ?>
      <?php if ($open): /* Tři nejčastější obavy hned pod tlačítkem (12/2026). */ ?>
      <ul class="lpx-assure">
        <li>Bez platební karty, základ je zdarma bez časového omezení</li>
        <li>Web běží hned po založení, nic se neinstaluje</li>
        <li>Data si kdykoli stáhnete a web můžete zrušit</li>
      </ul>
      <p class="hint">Nejste ve výboru? <a href="<?= url('/registrace/pro-vybor') ?>">Pošlete výboru odkaz na ukázku</a></p>
      <?php else: ?><p class="lp-note">Nová společenství teď zakládáme po domluvě<?= pset('contact_email') !== '' ? ', napište na ' . e(pset('contact_email')) : '' ?>.</p><?php endif ?>
      <?php /* Kdo za službou stojí a jak se domluvit osobně (konzole → Obchod → Kdo za tím stojí); bez vyplněných údajů se nic neukáže. */
      $hName = trim(pset('about_story')) !== '' ? pset('about_name') : ''; $hPhone = pset('about_phone'); $hBook = pset('about_booking');
      if ($hName !== '' || $hPhone !== '' || $hBook !== ''): ?>
      <p class="lpx-hero-person"><?php if ($hName !== ''): ?>Za službou stojí <a href="#kdo-za-tim-stoji"><?= e($hName) ?></a><?= pset('about_role') !== '' ? ', ' . e(pset('about_role')) : '' ?>.<?php endif ?>
        <?php if ($hPhone !== ''): ?> Zavolejte: <a href="tel:<?= e(str_replace(' ', '', $hPhone)) ?>"><?= e($hPhone) ?></a><?php endif ?>
        <?php if ($hBook !== ''): ?> <a href="<?= e($hBook) ?>" target="_blank" rel="noopener">Domluvit ukázku na 15 minut</a><?php endif ?></p>
      <?php endif ?>
      <?php /* Proč je web zdarma (rozhodnutí provozovatele 12/2026): základ zůstává zdarma, provoz platí domy s vyšší edicí. O zálibě provozovatele se nepíše (nepůsobí věrohodně). O cenách placených edic až v ceníku níže. */ ?>
      <p class="lpx-hero-price"><strong>Proč je to zdarma?</strong> Zákonné povinnosti výboru jsou základ a zůstanou zdarma. Provoz platí domy, které si časem koupí vyšší edici kvůli pohodlí nebo napojení na banku a účetnictví. <a href="#cenik">Co je v ceně</a></p>
    </div>
    <div class="lpx-devices" aria-label="Ukázka webu na počítači, tabletu a telefonu">
      <?= $browser('web-obyvatel.jpg', 'Úvodní stránka webu domu po přihlášení obyvatele', $host) ?>
      <div class="lpx-tablet"><?= $img('tablet.jpg', 'Prezence na shromáždění na tabletu: součet podílů a usnášeníschopnost') ?></div>
      <div class="lpx-phone"><?= $img('telefon.jpg', 'Web domu v telefonu') ?></div>
    </div>
  </div>
</section>

<?php /* Zákonné povinnosti výboru v edici Zdarma, vyjmenované výslovně (12/2026). Znění předpisů: LANDING_DUTIES_VERIFIED. */ ?>
<section class="lpx-section lpx-freeduties" id="povinnosti">
  <div class="wrap">
    <h2>Zákonné povinnosti výboru, které web pohlídá. Zdarma.</h2>
    <p class="lpx-intro">Všechno níže je v edici <?= e(EDITIONS['free']) ?>, bez časového omezení. U každé povinnosti je předpis a to, co za Vás udělá web.</p>
    <ol class="lpx-freeduty-list">
      <?php foreach (landing_free_duties() as [$dWhat, $dWhen, $dLaw, $dWeb, $dLink]): ?>
      <li><h3><?= e($dWhat) ?></h3>
        <p class="lpx-duty-when"><?= e($dWhen) ?> <span class="lpx-duty-law">(<?= e($dLaw) ?>)</span></p>
        <p><?= e($dWeb) ?><?php if ($dLink !== ''): ?> <a href="<?= url($dLink) ?>">Co říká zákon</a><?php endif ?></p></li>
      <?php endforeach ?>
    </ol>
    <p>K tomu web domu s aktualitami a dokumenty pro vlastníky, hlášení závad, úkoly a usnesení výboru a úplná záloha dat ke stažení. I to je zdarma.</p>
    <p class="lpx-duty-note">Web povinnosti hlídá a připravuje, odpovědnost zůstává na výboru. Účetnictví a daně za Vás nevede. Znění předpisů jsme ověřili k <?= cz_date(LANDING_DUTIES_VERIFIED) ?>; přehled není právní rada, platí i stanovy Vašeho společenství. <a href="<?= url('/povinnosti-vyboru') ?>">Povinnosti a lhůty výboru během roku</a></p>
    <?php if ($open): ?><div class="actions"><?= $cta() ?><?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?></div><?php endif ?>
  </div>
</section>

<section class="lpx-section lpx-meters" id="odecty">
  <div class="wrap">
    <div class="lpx-row">
      <div class="lpx-row-text">
        <p class="lpx-eyebrow lpx-law">Povinné od 1. 1. 2027</p>
        <h2>Dálkové odečty a měsíční informace o spotřebě</h2>
        <p>Od 1. ledna 2027 se teplo a teplá voda musí odečítat na dálku, bez vstupu do bytu (zákon č. 406/2000 Sb., § 7 odst. 11 a 12). Kde se tak odečítá, musí obyvatelé <strong>každý měsíc prokazatelně dostat informaci o své spotřebě</strong> (zákon č. 67/2013 Sb., § 8a). Web to zařídí za Vás.</p>
        <ol class="lpx-auto">
          <li><strong>Data od odečtové firmy</strong> Firma posílá stavy měřidel rovnou na adresu Vašeho webu. Nebo jednou za měsíc nahrajete její soubor.</li>
          <li><strong>Spotřeba po měsících</strong> Každý obyvatel ji vidí v telefonu u svých měřidel.</li>
          <li><strong>Upozornění každý měsíc</strong> Obyvatelé dostanou e-mail a web si zapíše, komu a kdy odešel.</li>
        </ol>
        <p>V edici Zdarma soubor nahráváte sami. Standard přidá automatický příjem dat a upozorní na neobvyklou spotřebu, třeba když někde teče voda.</p>
        <p class="lpx-fineprint">Jde o shrnutí povinností, ne o právní radu. Studená voda povinná není. Data o spotřebě dodává odečtová firma, web je přijme, ukáže a obyvatele upozorní.</p>
        <p class="lp-more"><a href="<?= url('/mesicni-informace-o-spotrebe') ?>">Co přesně musí SVJ splnit</a></p>
      </div>
      <div class="lpx-row-media lpx-meter-media">
        <?= $browser('odecty-sprava.jpg', 'Dálkové odečty v administraci: stav za minulý měsíc a nastavení', '') ?>
        <div class="lpx-phone"><?= $img('odecty-telefon.jpg', 'Spotřeba po měsících v telefonu obyvatele') ?></div>
      </div>
    </div>
  </div>
</section>

<?php if (function_exists('ai_configured') && ai_configured()): ?>
<section class="lpx-section lpx-ai" id="ai">
  <div class="wrap">
    <h2>Umělá inteligence pro běžnou agendu</h2>
    <p class="lpx-intro">Připomene termíny, z pár poznámek napíše oznámení a sousedům odpoví na běžné otázky. Sama ale nic neodešle ani nezaplatí. Vždy to schvaluje výbor.</p>
    <ul class="lp-check lpx-check lpx-ai-short">
      <li><strong>Autopilot: co je potřeba.</strong> Revize, závady, faktury a končící smlouvy na jedné obrazovce. Jednou měsíčně k tomu přijde doporučení, co řešit nejdřív.</li>
      <li><strong>Texty a zápisy z poznámek.</strong> Pozvánku, oznámení nebo průběh schůze napíše podle Vašich stanov.</li>
      <li><strong>Odpovědi podle dokumentů domu.</strong> Sousedům odpoví na běžné otázky s odkazem na zdroj, i v jejich jazyce.</li>
    </ul>
    <p class="lpx-fineprint">AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb (1 kredit = 1 Kč bez DPH), orientačně: <?= e(ai_price_examples()) ?>. Přehled autopilota se sestavuje bez AI a měsíční doporučení od AI je zdarma a kredit nečerpá. Text zpracuje služba Claude od společnosti Anthropic, nepoužívá se k trénování a AI jde v nastavení webu vypnout. <a href="<?= url('/umela-inteligence') ?>">Vše o AI ve webu domu</a></p>
  </div>
</section>
<?php endif ?>

<section class="lpx-section lpx-meeting" id="shromazdeni">
  <div class="wrap">
    <h2>Shromáždění bez počítání na papíře</h2>
    <p class="lpx-intro">Web sám sečte podíly, spočítá výsledky hlasování a připraví zápis.</p>
    <ol class="lpx-steps">
      <li><div class="lpx-shot"><?= $img('prezence-soucet.jpg', 'Prezence: přítomno 74 % hlasů, shromáždění je usnášeníschopné') ?></div>
        <h3>Usnášeníschopnost hned</h3><p>U příchozích kliknete „osobně“ nebo „zmocněnec“ a web průběžně sčítá spoluvlastnické podíly. Plné moci vlastníci nahrají předem.</p></li>
      <li><div class="lpx-shot"><?= $img('hlasovani.jpg', 'Hlasování o návrhu: pro, proti a zdrželo se v procentech přítomných') ?></div>
        <h3>Hlasování na pár kliknutí</h3><p>Označíte, kdo je proti nebo se zdržel, ostatní přítomní hlasují pro. Výsledek podle podílů je hned vidět.</p></li>
      <li><div class="lpx-shot"><?= $img('zapis.jpg', 'Výsledky hlasování v zápisu ze shromáždění') ?></div>
        <h3>Zápis se napíše sám</h3><p>Účast i výsledky všech návrhů se propíšou do zápisu. Doplníte průběh jednání a uložíte ho jako PDF.</p></li>
    </ol>
    <p class="lpx-intro lpx-after-steps">Když se vlastníků nesejde dost, web nabídne další postup: náhradní shromáždění se stejným programem, nebo hlasování mimo zasedání (per rollam) s předvyplněnými návrhy a lhůtou.</p>
    <p class="lp-more"><a href="<?= url('/funkce/rozhodovani') ?>">Shromáždění a rozhodování podrobně<?= promo_video_ready() ? ', s krátkým videem' : '' ?></a></p>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap">
    <div class="lpx-row">
      <div class="lpx-row-text"><h2>Pro obyvatele</h2>
        <p>Každý vlastník a nájemník vidí to, co se týká jeho: aktuality, dokumenty, termíny, odečty své jednotky a svá hlášení závad.</p>
        <ul class="lp-check lpx-check"><li><strong>Můj byt:</strong> záloha, stav plateb, poslední odečty, vyúčtování a závady k vlastní jednotce na jedné stránce</li><li>Návštěvníci vidí jen veřejnou část, zbytek je po přihlášení</li><li>Upozornění na displej telefonu, když přibude aktualita nebo se vyřeší závada</li><li>Web jde dát na plochu telefonu jako aplikace, bez obchodu s aplikacemi</li><li>Přihláška na shromáždění a plná moc online</li></ul></div>
      <div class="lpx-row-media lpx-row-phone"><div class="lpx-phone lpx-phone-big"><?= $img(is_file(__DIR__ . '/../../../assets/landing/muj-byt.jpg') ? 'muj-byt.jpg' : 'telefon.jpg', 'Stránka Můj byt v telefonu obyvatele: záloha, platby a odečty jeho jednotky') ?></div></div>
    </div>
    <div class="lpx-row lpx-flip">
      <div class="lpx-row-text"><h2>Pro výbor</h2>
        <p>Po přihlášení vidíte kokpit: co na Vás čeká tento týden, jak jsou na tom finance, technická správa, rozhodování a lidé, a co web hlídá sám. Jednotky, vlastníky a podíly načtete z katastru najednou a u věcí, které nejsou zřejmé na první pohled, je návod se snímky.</p>
        <ul class="lp-check lpx-check"><li><strong>Kokpit výboru:</strong> věci po termínu a na tento týden s odkazem tam, kde se řeší</li><li><strong>Rok výboru na časové ose:</strong> závěrka, vyúčtování, shromáždění a revize v jednom roce</li><li><strong>Profil domu:</strong> web hlídá jen revize a povinnosti, které se Vašeho domu týkají</li><li>Hromadné e-maily vlastníkům</li><li>Odečty, revize, úkoly a dodavatelé</li><li>Záznam o tom, kdo co změnil</li></ul></div>
      <div class="lpx-row-media lpx-stack"><?= $browser('administrace.jpg', 'Kokpit výboru v administraci: co čeká na výbor a čtyři oblasti se semaforem') ?><?= is_file(__DIR__ . '/../../../assets/landing/rok-vyboru.jpg') ? $browser('rok-vyboru.jpg', 'Rok výboru na časové ose: povinnosti a termíny po měsících') : '' ?></div>
    </div>
    <p class="lp-more"><a href="<?= url('/funkce') ?>">Všechny funkce a šablony vzhledu</a> · <a href="<?= url('/povinnosti-vyboru') ?>">Povinnosti a lhůty výboru během roku</a></p>
  </div>
</section>



<?php if (LANDING_SHOW_SAVINGS) { include __DIR__ . '/_savings.php'; } ?>

<section class="lpx-section" id="cenik">
  <div class="wrap">
    <h2>Kolik to stojí</h2>
    <p class="lpx-intro">Ceny jsou bez DPH a nezávisí na počtu bytů<?= landing_price_per_unit('standard') !== '' ? ': ' . e(EDITIONS['standard']) . ' vyjde dům s ' . LANDING_SAMPLE_UNITS . ' byty na ' . landing_price_per_unit('standard') . ' za byt měsíčně' : '' ?>. Každý web začíná v edici Zdarma; placené edice se platí ročně převodem a v administraci si je <?= PLAN_TRIAL_DAYS ?> dní vyzkoušíte bez platby.</p>
    <div class="lpx-prices">
      <?php foreach (EDITIONS as $ek => $en): $price = edition_price($ek); [$who, $points] = $editions[$ek] ?? ['', []]; ?>
        <div class="lpx-price<?= $ek === 'standard' ? ' is-main' : '' ?>">
          <h3><?= e($en) ?></h3>
          <p class="lpx-amount"><?= $price > 0 ? money_czk($price) . ' <small>/ rok</small> <b class="vat-tag">bez DPH</b>' : '0 Kč <small>navždy</small>' ?></p>
          <?php if ($price > 0 && function_exists('price_vat_html')): ?><p class="edition-vat"><?= price_vat_html($price) ?></p><?php endif ?>
          <?php [$wAmt, $wWho] = session_welcome($ek); echo welcome_price_html($price, $wAmt, $wWho); ?>
          <p class="muted"><?= e($who) ?></p>
          <ul class="lp-check"><?php foreach ($points as $pt): ?><li><?= e($pt) ?></li><?php endforeach ?></ul>
          <?php if ($open): ?><a class="btn<?= $ek === 'free' ? '' : ' btn-ghost' ?>" href="<?= url('/registrace') ?>"><?= $ek === 'free' ? 'Založit web zdarma' : 'Začít zdarma' ?></a><?php if ($ek !== 'free'): ?><p class="hint">Web začne v edici Zdarma; edici <?= e($en) ?> si pak v administraci <?= PLAN_TRIAL_DAYS ?> dní vyzkoušíte bez platby.</p><?php endif ?><?php endif ?>
        </div>
      <?php endforeach ?>
    </div>
    <p class="lp-more"><a href="<?= url('/cenik') ?>">Podrobné porovnání edic, limity a doplňky</a></p>
    <p class="lpx-partner-note"><strong>Spravujete víc domů?</strong> Partnerský portál pro správcovské firmy je zdarma – platíte jen za weby domů, a ty Vám platí jednotlivá SVJ. <a href="<?= url('/pro-spravce') ?>">Jak to funguje</a></p>
    <?php if (vat_payer()): ?><p class="vat-note"><?= e(vat_note()) ?></p><?php endif ?>
  </div>
</section>

<?php require __DIR__ . '/_about.php'; ?>

<section class="lpx-section" id="otazky">
  <div class="wrap lpx-faq">
    <div><h2>Časté otázky</h2><p class="lpx-intro">Další odpovědi najdete <a href="<?= url('/cenik') ?>">u ceníku</a>.<?= pset('contact_email') !== '' ? ' Nebo napište na <a href="mailto:' . e(pset('contact_email')) . '">' . e(pset('contact_email')) . '</a>.' : '' ?></p></div>
    <div>
      <details class="lp-faq"><summary>Je web opravdu zdarma?</summary><p>Ano. Zákonné povinnosti výboru jsou základ a zůstanou zdarma. Edice Zdarma nemá časové omezení a nechceme po Vás platební kartu. Provoz platí domy, které si koupí Standard nebo Premium. Má limity (počet účtů, hromadných e-mailů a místa na dokumenty) a jeden pevný vzhled. Když limit vyčerpáte, web běží dál.</p></details>
      <details class="lp-faq"><summary>Kdo uvidí data našeho společenství?</summary><p>Každé společenství má vlastní oddělenou databázi, soubory i přihlašování. Co je veřejné a co jen pro přihlášené obyvatele, určuje Váš výbor.</p></details>
      <details class="lp-faq"><summary>Můžeme web přestat používat a data si odnést?</summary><p>Ano. V každé edici, i ve Zdarma, si správce webu kdykoli stáhne úplnou zálohu webu včetně dokumentů. Každý uživatel si své údaje stáhne kdykoli a web lze v administraci zrušit.</p></details>
      <details class="lp-faq"><summary>Máme starý web. Půjde obsah převést?</summary><p>Ano, zdarma. Při registraci zadejte adresu starého webu a dokumenty převedeme za Vás; aktuality přenesete sami s AI asistentem, nebo o převod požádáte v administraci. Soubory se stáhnou na nový web, nezůstanou jen odkazy na ten starý.</p></details>
    </div>
  </div>
</section>

<?php if ($open): ?>
<section class="lpx-cta">
  <div class="wrap"><h2>Web Vašeho domu založíte za pár minut. Zdarma.</h2><?= $cta('btn btn-big lpx-cta-btn') ?></div>
</section>
<?php endif ?>
