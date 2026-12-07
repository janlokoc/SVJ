<?php
/* Úvodní stránka služby (varianta A „Produkt“): hlavní je úspora času při shromáždění. S videem (tools/video) je shromáždění
   v úvodu – video a pod ním tři kroky; bez videa samostatná sekce se snímky. */
$cta = fn(string $class = 'btn btn-big') => $open ? '<a class="' . $class . '" href="' . url('/registrace') . '">Založit web zdarma</a>' : '';
$img = fn(string $f, string $alt, string $cls = '') => is_file(__DIR__ . '/../../../assets/landing/' . $f)
    ? '<img class="' . $cls . '" src="' . asset('landing/' . $f) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">' : '';
$browser = fn(string $f, string $alt, string $addr = '') => '<div class="lpx-browser"><div class="lpx-bar" aria-hidden="true"><i></i><i></i><i></i>' . ($addr !== '' ? '<span>' . e($addr) . '</span>' : '') . '</div>' . $img($f, $alt) . '</div>';
$lim = fn(string $ed, string $k) => function_exists('pset_int') ? pset_int('lim_' . $ed . '_' . $k, 0, 10000000) : 0;
$num = fn(int $n, string $unit) => $n === 0 ? 'bez omezení' : number_format($n, 0, ',', "\u{a0}") . "\u{a0}" . $unit;
$editions = [
    'free' => ['Pro malý dům, který chce začít.', ['Veřejný web a část pro obyvatele', 'Měsíční informace o spotřebě z odečtů', $num($lim('free', 'users'), 'účtů') . ', ' . $num($lim('free', 'mails'), 'e-mailů měsíčně'), 'Jeden pevný vzhled', 'AI z kreditu služeb (1 kredit = 1 Kč)']],
    'standard' => ['Pro běžné společenství.', ['Autopilot výboru, AI podle spotřeby', 'Prezence, hlasování a zápis ze shromáždění', 'Automatické odečty s hlídáním úniku vody, upozornění do telefonu', 'Revize, úkoly, opravy a dodavatelé', 'Plán oprav a fond oprav, rezervace']],
    'premium' => ['Pro velké domy a správu plateb.', ['Neomezená hlasování, převod obsahu za Vás zdarma', 'Aktuality automaticky v 5 jazycích', 'Platby na jednotku s upomínkami, faktury a výdaje', 'Jazykové verze, všech 10 šablon a 10 barev']],
];
$host = $demo ? (string) parse_url(tenant_url($demo, '/'), PHP_URL_HOST) : '';
?>
<section class="lpx-hero">
  <div class="wrap lpx-hero-grid">
    <div class="lpx-hero-text">
      <p class="lpx-eyebrow">Pro společenství vlastníků jednotek</p>
      <h1>Web pro Vaše SVJ, který za výbor myslí dopředu.</h1>
      <p class="lpx-lead">Veřejný web domu, část pro obyvatele a administrace pro výbor – s umělou inteligencí, která hlídá termíny, píše texty a odpovídá sousedům. Výbor jen schvaluje.</p>
      <div class="actions"><?= $cta() ?><?php if ($demo): ?><a class="btn btn-big btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout ukázku</a><?php endif ?></div>
      <?php if ($refNote = referral_note()): ?><p class="lp-ref-banner" role="status"><?= $refNote ?></p><?php endif ?>
      <?php if ($open): ?><p class="lp-note">Bez platební karty a bez časového omezení.</p>
      <?php else: ?><p class="lp-note">Nová společenství teď zakládáme po domluvě<?= pset('contact_email') !== '' ? ' – napište na ' . e(pset('contact_email')) : '' ?>.</p><?php endif ?>
    </div>
    <?php if (promo_video_ready()): ?>
    <?php include __DIR__ . '/_video.php'; ?>
    <?php else: ?>
    <div class="lpx-devices" aria-label="Ukázka webu na počítači, tabletu a telefonu">
      <?= $browser('web-obyvatel.jpg', 'Úvodní stránka webu domu po přihlášení obyvatele', $host) ?>
      <div class="lpx-tablet"><?= $img('tablet.jpg', 'Prezence na shromáždění na tabletu: součet podílů a usnášeníschopnost') ?></div>
      <div class="lpx-phone"><?= $img('telefon.jpg', 'Web domu v telefonu') ?></div>
    </div>
    <?php endif ?>
  </div>
  <?php if (promo_video_ready()): ?>
  <div class="wrap lpx-hero-steps" id="shromazdeni">
    <p class="lpx-eyebrow">Nejvíc času ušetří</p>
    <h2>Shromáždění bez kalkulačky a bez přepisování</h2>
    <ol class="lpx-auto lpx-auto-row">
      <li><strong>Usnášeníschopnost hned.</strong> U příchozích klepnete „osobně“ nebo „zmocněnec“, spoluvlastnické podíly se sčítají samy.</li>
      <li><strong>Hlasování mobilem i kartami.</strong> Označíte jen, kdo je proti nebo se zdržel. Výsledek podle podílů je vidět hned.</li>
      <li><strong>Zápis se napíše sám.</strong> Účast a výsledky všech návrhů se propíšou do zápisu i na web domu.</li>
    </ol>
  </div>
  <?php endif ?>
</section>

<section class="lpx-section lpx-meters" id="odecty">
  <div class="wrap">
    <div class="lpx-row">
      <div class="lpx-row-text">
        <p class="lpx-eyebrow lpx-law">Povinné od 1. 1. 2027</p>
        <h2>Dálkové odečty a měsíční informace o spotřebě – automaticky</h2>
        <p>Od 1. ledna 2027 musí jít měřiče tepla, teplé vody a indikátory topných nákladů odečíst na dálku, bez vstupu do bytu (zákon č. 406/2000 Sb., o hospodaření energií, § 7 odst. 11 a 12). Kde se odečítá na dálku, musí obyvatelé <strong>každý měsíc prokazatelně dostat informaci o své spotřebě</strong> (zákon č. 67/2013 Sb., § 8a).</p>
        <ol class="lpx-auto">
          <li><strong>Data přijdou sama.</strong> Odečtová firma posílá stavy měřidel na adresu Vašeho webu – nebo nahrajete její soubor.</li>
          <li><strong>Spotřeba se spočítá sama.</strong> Obyvatel vidí v telefonu spotřebu po měsících u každého měřidla.</li>
          <li><strong>Upozornění odejde samo.</strong> Každý měsíc dostanou obyvatelé e-mail a web si zaznamená, komu a kdy odešel.</li>
        </ol>
        <p>V edici Zdarma nahrajete soubor od odečtové firmy a web obyvatelům ukáže spotřebu a každý měsíc je upozorní, včetně dokladu o doručení. Edice Standard přidává automatický příjem dat a upozornění na neobvyklou spotřebu (únik vody).</p>
        <p class="lpx-fineprint">Shrnutí povinností, ne právní rada. Studená voda povinná není. Data o spotřebě dodává odečtová firma – web je přijme, ukáže a obyvatele upozorní.</p>
        <p class="lp-more"><a href="<?= url('/mesicni-informace-o-spotrebe') ?>">Co přesně musí SVJ splnit a jak to web zařídí</a></p>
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
    <p class="lpx-eyebrow">Co jinde nemají</p>
    <h2>Umělá inteligence, která výboru ušetří večery</h2>
    <p class="lpx-intro">Web sám hlídá, co je v domě potřeba, připraví texty a odpoví sousedům na běžné otázky. Nic neodejde, nezaplatí se ani nerozhodne bez výboru – AI navrhuje, výbor schvaluje.</p>
    <p class="lp-more"><a href="<?= url('/umela-inteligence') ?>">Vše o umělé inteligenci ve webu domu</a></p>
    <div class="lpx-ai-cols">
      <div><h3 class="lpx-ai-col">Pro výbor</h3>
        <ul class="lpx-ai-grid">
          <li><span class="lpx-ai-tag is-all">Standard i Premium</span><h3>Autopilot: co je potřeba</h3>
            <p>Revize před termínem, nálezy, nevyřízené závady, faktury ke splatnosti, končící smlouvy, nedoplatky i zákonné lhůty na jedné obrazovce. AI k tomu každý týden napíše doporučení, co řešit nejdřív a proč. U každé položky hotová akce na klepnutí a jednou týdně souhrn e-mailem.</p></li>
          <li><span class="lpx-ai-tag is-all">Všechny edice</span><h3>Pomocník, který zná Váš dům</h3>
            <p>Oznámení, pozvánky, program i návrhy usnesení z pár poznámek – s názvem domu, funkcemi výboru a pravidly hlasování z Vašich stanov. Upozorní, když věc potřebuje kvalifikovanou většinu.</p></li>
          <li><span class="lpx-ai-tag is-all">Všechny edice</span><h3>Dokumenty se vyplní samy</h3>
            <p>Z nahraného protokolu revize navrhne příští termín a nálezy, ze smlouvy výpovědní lhůtu, z faktury dodavatele a splatnost. Stanovy a domovní řád zařadí na správné místo.</p></li>
          <li><span class="lpx-ai-tag is-all">Všechny edice</span><h3>Zápis a úkoly ze schůze</h3>
            <p>Z poznámek nebo přepisu napíše průběh jednání a ze zápisu navrhne úkoly s řešitelem a termínem. Účast a výsledky hlasování doplní web sám.</p></li>
        </ul></div>
      <div><h3 class="lpx-ai-col">Pro obyvatele</h3>
        <ul class="lpx-ai-grid">
          <li><span class="lpx-ai-tag is-all">Všechny edice</span><h3>Asistent, který ví, jak to u Vás chodí</h3>
            <p>„Od kolika je noční klid?“ „Kolik jsem letos spotřeboval vody?“ „Jak je na tom moje hlášení?“ Odpoví podle stanov a dokumentů domu i podle údajů jejich bytu – vždy s odkazem na zdroj, nikdy z údajů sousedů.</p></li>
          <li><span class="lpx-ai-tag">Premium</span><h3>Aktuality v jejich jazyce</h3>
            <p>Oznámení o odstávce vody si soused z Ukrajiny nebo Vietnamu přečte ve své řeči. Překlad vznikne jednou při zveřejnění a výbor ho může opravit.</p></li>
          <li><span class="lpx-ai-tag is-all">Všechny edice</span><h3>Havárie poznáme hned</h3>
            <p>Když obyvatel píše „teče voda“ nebo „cítím plyn“, ještě před odesláním uvidí, co udělat a kam volat. Výboru jde hned e-mail HAVÁRIE i s navrženým instalatérem.</p></li>
          <li><span class="lpx-ai-tag is-all">Všechny edice</span><h3>Uhladit a zkrátit</h3>
            <p>Hlášení závady nebo příspěvek do diskuse si obyvatel nechá uhladit jedním klepnutím.</p></li>
        </ul></div>
      <div id="vlastni-ai"><h3 class="lpx-ai-col">Máte vlastní AI? Připojte ji k webu domu</h3>
        <ul class="lpx-ai-grid">
          <li><span class="lpx-ai-tag">Standard i Premium</span><h3>Claude nebo ChatGPT přímo nad daty domu</h3>
            <p>Web domu má vlastní MCP server – otevřený standard, kterým se AI asistenti připojují k aplikacím. Asistentovi dáte jednu adresu, přihlásíte se jako správce webu a zaškrtnete, co smí. Žádný klíč se nikam nekopíruje – přihlášení běží přes moderní standard OAuth 2.1, stejný princip jako „Přihlásit se účtem Google“ – a připojení jedním tlačítkem zrušíte. Zda jde vlastní konektor přidat, záleží na asistentovi a jeho tarifu.</p></li>
          <li><span class="lpx-ai-tag">Standard i Premium</span><h3>Ptejte se své AI na svůj dům</h3>
            <p>„Co říkají stanovy o svolání shromáždění?“ „Které revize nás čekají do léta?“ Asistent čte aktuality, termíny, dokumenty domu včetně textu, revize, úkoly výboru a spotřeby. Osobní údaje obyvatel nedostane a zapisovat smí jen to, co mu výslovně povolíte.</p></li>
          <li><span class="lpx-ai-tag">Standard i Premium</span><h3>Otevřené API místo uzavřené krabice</h3>
            <p>Odečtová firma posílá stavy měřidel, účetní program předpisy a platby, správcovská firma si čte závady – bez přepisování. Stejné rozhraní použijete pro vlastní automatizace. <a href="<?= url('/api') ?>">Dokumentace API a MCP</a></p></li>
        </ul></div>
    </div>
    <p class="lpx-fineprint">AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb – 1 kredit = 1 Kč bez DPH. Výbor si zvolí model podle kvality a ceny; orientačně za běžné použití: <?= e(ai_price_examples()) ?>, delší texty úměrně víc. Přehled autopilota se sestavuje bez AI; týdenní doporučení od AI je zdarma a kredit nečerpá. Text se zpracuje službou Claude od společnosti Anthropic, nepoužívá se k trénování a AI lze v nastavení webu vypnout celou i po funkcích. Rozpoznání havárie funguje bez AI ve všech edicích.</p>
  </div>
</section>
<?php endif ?>

<?php if (!promo_video_ready()): ?>
<section class="lpx-section lpx-meeting" id="shromazdeni">
  <div class="wrap">
    <p class="lpx-eyebrow">Nejvíc času ušetří</p>
    <h2>Shromáždění bez kalkulačky a bez přepisování.</h2>
    <p class="lpx-intro">Výbor na místě jen odklikává. Web sám sečte podíly, spočítá výsledky hlasování a připraví zápis – nic se nepočítá ručně a nic se nepřepisuje z papírů.</p>
    <ol class="lpx-steps">
      <li><div class="lpx-shot"><?= $img('prezence-soucet.jpg', 'Prezence: přítomno 74 % hlasů, shromáždění je usnášeníschopné') ?></div>
        <h3>Usnášeníschopnost hned</h3><p>U příchozích kliknete „osobně“ nebo „zmocněnec“ a web průběžně sčítá spoluvlastnické podíly. Plné moci vlastníci nahrají předem.</p></li>
      <li><div class="lpx-shot"><?= $img('hlasovani.jpg', 'Hlasování o návrhu: pro, proti a zdrželo se v procentech přítomných') ?></div>
        <h3>Hlasování na pár kliknutí</h3><p>Návrhy vzniknou z programu. Kdo je proti nebo se zdržel, označíte – ostatní přítomní hlasují pro. Výsledek podle podílů je hned vidět.</p></li>
      <li><div class="lpx-shot"><?= $img('zapis.jpg', 'Výsledky hlasování v zápisu ze shromáždění') ?></div>
        <h3>Zápis se napíše sám</h3><p>Účast i výsledky všech návrhů se propíšou do zápisu. Doplníte průběh jednání a uložíte jako PDF do dokumentů.</p></li>
    </ol>
  </div>
</section>
<?php endif ?>

<section class="lpx-section">
  <div class="wrap">
    <div class="lpx-row">
      <div class="lpx-row-text"><p class="lpx-eyebrow">Pro obyvatele</p><h2>Všechno o domě na jednom místě</h2>
        <p>Každý vlastník a nájemník vidí to, co se týká jeho: aktuality, dokumenty, termíny, odečty své jednotky a hlášení závad.</p>
        <ul class="lp-check lpx-check"><li>Veřejná část pro návštěvníky, zbytek jen po přihlášení</li><li><strong>Upozornění přímo na displej telefonu</strong> – nová aktualita, zpráva od výboru, vyřízená závada nebo spotřeba za měsíc</li><li>Web na ploše telefonu jako aplikace, bez obchodu s aplikacemi (iPhone i Android)</li><li>Přihlášení na shromáždění a plná moc online</li></ul></div>
      <div class="lpx-row-media lpx-row-phone"><div class="lpx-phone lpx-phone-big"><?= $img('telefon.jpg', 'Web domu v telefonu obyvatele') ?></div></div>
    </div>
    <div class="lpx-row lpx-flip">
      <div class="lpx-row-text"><p class="lpx-eyebrow">Pro výbor</p><h2>Administrace bez školení</h2>
        <p>Průvodce nastavením, import jednotek z katastru a hromadné e-maily vlastníkům. Co není zřejmé na první pohled, má návod ověřený na skutečném webu.</p>
        <ul class="lp-check lpx-check"><li>Jednotky, vlastníci a podíly z katastru naráz</li><li>Odečty, revize, úkoly a dodavatelé</li><li>Záznam o tom, kdo co změnil</li></ul></div>
      <div class="lpx-row-media"><?= $browser('administrace.jpg', 'Přehled administrace pro výbor') ?></div>
    </div>
    <p class="lp-more"><a href="<?= url('/funkce') ?>">Všechny funkce a šablony vzhledu</a></p>
  </div>
</section>

<section class="lpx-section" id="cenik">
  <div class="wrap">
    <h2>Kolik to stojí</h2>
    <p class="lpx-intro">Ceny jsou bez DPH. Placené edice se platí ročně převodem a jejich funkce si můžete <?= PLAN_TRIAL_DAYS ?> dní zdarma vyzkoušet.</p>
    <div class="lpx-prices">
      <?php foreach (EDITIONS as $ek => $en): $price = edition_price($ek); [$who, $points] = $editions[$ek] ?? ['', []]; ?>
        <div class="lpx-price<?= $ek === 'standard' ? ' is-main' : '' ?>">
          <h3><?= e($en) ?></h3>
          <p class="lpx-amount"><?= $price > 0 ? money_czk($price) . ' <small>/ rok</small> <b class="vat-tag">bez DPH</b>' : '0 Kč <small>navždy</small>' ?></p>
          <?php if ($price > 0 && function_exists('price_vat_html')): ?><p class="edition-vat"><?= price_vat_html($price) ?></p><?php endif ?>
          <?php [$wAmt, $wWho] = session_welcome($ek); echo welcome_price_html($price, $wAmt, $wWho); ?>
          <p class="muted"><?= e($who) ?></p>
          <ul class="lp-check"><?php foreach ($points as $pt): ?><li><?= e($pt) ?></li><?php endforeach ?></ul>
          <?php if ($open): ?><a class="btn<?= $ek === 'standard' ? '' : ' btn-ghost' ?>" href="<?= url('/registrace' . ($ek !== 'free' ? '?edice=' . $ek : '?edice=free')) ?>"><?= $ek === 'free' ? 'Založit zdarma' : 'Vyzkoušet ' . PLAN_TRIAL_DAYS . ' dní' ?></a><?php endif ?>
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
      <details class="lp-faq"><summary>Je web opravdu zdarma?</summary><p>Ano. Edice Zdarma nemá časové omezení a nechceme po Vás platební kartu. Má limity (počet účtů, hromadných e-mailů a místa na dokumenty) a jeden pevný vzhled. Když limit vyčerpáte, web běží dál.</p></details>
      <details class="lp-faq"><summary>Kdo uvidí data našeho společenství?</summary><p>Každé společenství má vlastní oddělenou databázi, soubory i přihlašování. Co je veřejné a co jen pro přihlášené obyvatele, určuje Váš výbor.</p></details>
      <details class="lp-faq"><summary>Můžeme web přestat používat a data si odnést?</summary><p>Ano. V placené edici si správce webu stáhne úplnou zálohu webu včetně dokumentů; v edici Zdarma si zálohu může jednou na 30 dní zdarma zapnout. Každý uživatel si své údaje stáhne kdykoli a web lze v administraci zrušit.</p></details>
      <details class="lp-faq"><summary>Máme starý web. Půjde obsah převést?</summary><p>Ano. Dokumenty a aktuality přenesete sami, nebo si převod objednáte. Soubory se stáhnou na nový web, nezůstanou jen odkazy na ten starý.</p></details>
    </div>
  </div>
</section>

<?php if ($open): ?>
<section class="lpx-cta">
  <div class="wrap"><h2>Založte web svého domu ještě dnes.</h2><?= $cta('btn btn-big lpx-cta-btn') ?></div>
</section>
<?php endif ?>
