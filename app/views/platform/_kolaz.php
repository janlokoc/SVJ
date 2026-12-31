<?php
/* Koláž funkcí na úvodu (12/2026, zadání provozovatele): na první pohled vidět, kolik toho web umí. Tři vrstvy: dvě velké dlaždice,
   dvanáct důležitých funkcí s ukázkou z obrazovky a pod nimi všechny ostatní z katalogu (app/catalog_data.php). Počet i výčet se berou
   z katalogu, takže funkce, která v provozu není, se tu neukáže. Údaje v ukázkách jsou ze smyšleného domu.
   S jinými službami se tu nesrovnáváme (rozhodnutí provozovatele 30. 12. 2026). */
$kAll = [];
foreach (catalog() as $kItems) {
    foreach ($kItems as $kIt) { $kAll[$kIt['key']] = $kIt; }
}
$kLink = fn(string $key) => url('/funkce') . '#funkce-' . $key;
// Dlaždice vedou rovnou na článek nebo celou stránku, když k funkci je; jinak na její popis v katalogu.
$kOpen = fn(string $key) => ($m = catalog_more($kAll[$key])) ? url($m[0]) : $kLink($key);
$kBig = [
    'preplatky' => ['Neplatíte za výtah moc?', 'Web porovná Vaše faktury se smlouvou a s loňskem. Servis výtahu i s cenami jiných budov. A připraví dopis dodavateli.', 'kolaz-preplatky.jpg', 'Hlídač přeplatků v telefonu: možná úspora 39 816 Kč ročně, servis výtahu patří k dražším'],
    'papiry' => ['Krabice papírů po minulém výboru?', 'Vyfotíte je telefonem. AI v nich najde smlouvy, pojištění, revize a termíny. Vy je potvrdíte a web je začne hlídat. Prvních 20 stránek je zdarma.', 'kolaz-papiry.jpg', 'Papíry domu v telefonu: z vyfocené smlouvy o úklidu web přečetl firmu, cenu a poslední den pro výpověď'],
];
// Pruh kreslí SVG: šířku ve stylu přímo v HTML zakazuje zásada zabezpečení webu (CSP).
$kBar = fn(float $pct) => '<svg class="uk-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="4"/><rect width="' . $pct . '" height="4"/></svg>';
$kBars = [62, 70, 66, 58, 49, 44, 40, 42, 50, 61, 72, 83];
$kTiles = [
    'shromazdeni' => ['Shromáždění', 'is-w', '<b>71,4 %</b><span>podílů přítomno</span>' . $kBar(71.4) . '<em class="uk-ok">Usnášeníschopné</em>'],
    'odecty' => ['Odečty a spotřeba', '', '<svg class="uk-chart" viewBox="0 0 120 50" aria-hidden="true">' . implode('', array_map(fn($i, $h) => '<rect x="' . ($i * 10 + 1) . '" y="' . (50 - $h * .55) . '" width="7" height="' . ($h * .55) . '" rx="1.5"/>', array_keys($kBars), $kBars)) . '</svg><span>Teplá voda 2,4 m³</span>'],
    'platby' => ['Platby', '', '<b>8 670 Kč</b><span>dluží 2 jednotky</span><em>Poslat upomínku</em>'],
    'revize' => ['Revize', 'is-w', '<ul><li><span>Hasicí přístroje</span><strong>14. 1.</strong></li><li><span>Výtah</span><strong>22. 1.</strong></li><li><span>Plyn</span><strong>24. 1.</strong></li></ul>'],
    'plan-oprav' => ['Fond oprav', 'is-dark', '<b>1,84 mil.</b><span>Kč, výhled na 10 let</span>'],
    'zavady' => ['Závady', '', '<strong>Kape radiátor v kočárkárně</strong><span>vchod A, přízemí</span><em class="uk-ok">Vyřešeno</em>'],
    'uredni-posta' => ['Úřední pošta', 'is-w', '<strong>Oznámení o zahájení řízení: nástavba sousedního domu</strong><span>Městský úřad Vzorov, stavební úřad</span><em>AI shrne dopis, web hlídá lhůtu</em>'],
    'jazyky' => ['Pět jazyků', '', '<strong>Dobrý den<br>Good day<br>Добрий день<br>Xin chào</strong>'],
    'hlasovani' => ['Hlasování per rollam', '', '<span>Pro</span>' . $kBar(78) . '<span>Proti</span>' . $kBar(14) . ''],
    // Účetnictví: jen to, co je v provozu. Další části (předpisy záloh, závěrka) doplnit, až budou v produkci.
    'ucetnictvi' => ['Účetnictví', 'is-w is-x', '<ul class="uk-two"><li><span>Účetní deník</span></li><li><span>Platby z banky</span></li><li><span>Faktury a výdaje</span></li><li><span>Výpočet vyúčtování</span></li><li><span>Rozpočet a hospodaření</span></li><li><span>Export pro účetní</span></li></ul>'],
    'cinnosti' => ['Úklid s QR kódem', '', '<strong>Schodiště, vchod&nbsp;A</strong><em class="uk-ok">Potvrzeno 8:42</em>'],
    'smlouvy' => ['Smlouvy', 'is-x2', '<strong>Úklid společných prostor</strong><span>Výpověď nejpozději 28. 2. Web připomene včas.</span>'],
];
// AI v celém webu: z čeho vychází a co z toho výbor dostane. Jen to, co web opravdu umí (stránka /umela-inteligence).
$kAi = isset($kAll['ai']) && function_exists('ai_configured') && ai_configured() ? [
    ['Pár poznámek', 'oznámení, pozvánka i zápis'],
    ['Fotka smlouvy', 'cena a výpovědní lhůta'],
    ['Dopis z úřadu', 'shrnutí a termín odpovědi'],
    ['Doklady za služby', 'podklad pro vyúčtování'],
    ['Dotaz souseda', 'odpověď podle stanov domu'],
    ['Zpráva pro dům', 'překlad pro cizince'],
] : [];
// Bezpečnost: jen to, co platí ve všech edicích a co je popsané na stránce /bezpecnost.
$kSafe = [
    ['Servery v Praze', 'běží na nich web i databáze domu'],
    ['Vlastní databáze', 'každý dům zvlášť'],
    // OAuth 2 sem nepatří: dlaždice mluví o všech edicích, napojení přes OAuth 2 v každé není. Je na /bezpecnost#standardy.
    ['Otevřené standardy', 'HTTPS, passkey, dvoufázové ověření'],
    ['Záloha každý den', 'zašifrovaná a mimo hosting'],
    // Bez výsledku: mění se každý den a je na stránce /bezpecnost#sken. Není to audit ani penetrační test, netvrdit to.
    ['Denní sken zranitelností', 'každý den projde web i knihovny'],
    ['Otisk prstu nebo obličej', 'přihlášení i bez hesla'],
    ['Kdo co změnil', 'záznam nikdo ve webu nepřepíše'],
    ['Data patří Vám', 'vše si můžete stáhnout'],
    // Bez čísla 99,5 %: cílová dostupnost platí jen pro placené edice, dlaždice mluví o všech.
    ['Dostupnost pod dohledem', 'měří ji nezávislá služba a čísla zveřejňujeme'],
];
$kBig = array_intersect_key($kBig, $kAll);
$kTiles = array_intersect_key($kTiles, $kAll);
$kRest = array_diff_key($kAll, $kBig, $kTiles, $kAi ? ['ai' => 1] : [], ['zaloha' => 1, 'zaznamy' => 1, 'prihlaseni' => 1]);
// Zákonné povinnosti jsou v dlaždicích i ve výčtu označené znakem § a ve výčtu stojí první (rozhodnutí provozovatele 31. 12. 2026).
$kDuty = array_intersect_key(LANDING_DUTY_FEATURES, $kAll);
$kRestDuty = array_intersect_key(array_replace($kDuty, $kAll), array_intersect_key($kRest, $kDuty));   // v pořadí povinností
$kRest = array_diff_key($kRest, $kDuty);
$kLaw = '<span class="uk-law"><span aria-hidden="true">§</span><span class="sr-only">Zákonná povinnost: </span></span>';
?>
<section class="uv-sec uv-grey uk" id="funkce">
  <div class="uk-in">
    <h2><?= count($kAll) ?> funkcí na jednom webu</h2>
    <p class="uv-sub uk-legend" id="povinnosti"><span class="uk-law" aria-hidden="true">§</span> označuje zákonné povinnosti výboru. Ty Vám web pohlídá zdarma. <a class="uv-link" href="<?= url('/povinnosti-vyboru') ?>">Lhůty a předpisy</a></p>
    <div class="uk-bigs">
      <?php foreach ($kBig as $kKey => [$kTitle, $kText, $kImg, $kAlt]): ?>
      <a class="uk-big" href="<?= $kOpen($kKey) ?>">
        <span class="uk-big-text"><strong><?= e($kAll[$kKey]['name']) ?></strong><b><?= e($kTitle) ?></b><span><?= e($kText) ?></span></span>
        <span class="uk-phone"><?= $anim($kKey, $kImg, $kAlt) ?></span>
      </a>
      <?php endforeach ?>
    </div>
    <?php if ($kAi): ?>
    <a class="uk-ai" href="<?= url('/umela-inteligence') ?>">
      <span class="uk-big-text"><strong>AI v celém webu</strong><b>Méně papírování po večerech</b><span>Zná dokumenty a termíny Vašeho domu. Návrhy schvalujete Vy.</span></span>
      <span class="uk-ai-list"><?php foreach ($kAi as [$kFrom, $kTo]): ?><span><small><?= e($kFrom) ?></small><strong><?= e($kTo) ?></strong></span><?php endforeach ?></span>
    </a>
    <?php endif ?>
    <div class="uk-grid">
      <?php foreach ($kTiles as $kKey => [$kName, $kCls, $kBody]): ?>
      <a class="uk-tile <?= $kCls ?>" href="<?= $kOpen($kKey) ?>"><h3><?= isset($kDuty[$kKey]) ? $kLaw : '' ?><?= e($kName) ?></h3><div class="uk-body"><?= $kBody ?></div></a>
      <?php endforeach ?>
    </div>
    <a class="uk-ai uk-safe" href="<?= url('/bezpecnost') ?>">
      <span class="uk-big-text"><strong>Bezpečnost</strong><b>V každé edici, i ve Zdarma</b><span>Jak data Vašeho domu chráníme a kdo k nim smí.</span></span>
      <span class="uk-ai-list"><?php foreach ($kSafe as [$kWhat, $kHow]): ?><span><strong><?= e($kWhat) ?></strong><small><?= e($kHow) ?></small></span><?php endforeach ?></span>
    </a>
    <ul class="uk-rest">
      <?php foreach ($kRestDuty as $kKey => $kIt): ?><li><a class="is-law" href="<?= $kOpen($kKey) ?>"><?= $kLaw ?><?= e($kIt['name']) ?></a></li><?php endforeach ?>
      <li><a class="is-law" href="<?= url(LANDING_DUTY_EXTRA[1]) ?>"><?= $kLaw ?><?= e(LANDING_DUTY_EXTRA[0]) ?></a></li>
      <?php foreach ($kRest as $kKey => $kIt): ?><li><a href="<?= $kLink($kKey) ?>"><?= e($kIt['name']) ?></a></li><?php endforeach ?>
    </ul>
    <p class="uv-center uk-all"><a class="uv-link" href="<?= url('/funkce') ?>">Všech <?= count($kAll) ?> funkcí a co přinesou</a></p>
    <p class="uv-fine">Ukázky jsou ze smyšleného domu. Povinnosti web hlídá, odpovídá za ně výbor. Co je v které edici, najdete <a href="<?= url('/cenik') ?>">v ceníku</a>.</p>
  </div>
</section>
