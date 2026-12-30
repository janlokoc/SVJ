<?php
/* Koláž funkcí na úvodu (12/2026, zadání provozovatele): na první pohled vidět, kolik toho web umí. Tři vrstvy: dvě věci, které jsme
   u jiných služeb pro SVJ nenašli, dvanáct nejdůležitějších s ukázkou z obrazovky a pod nimi všechny ostatní z katalogu (app/catalog_data.php).
   Počet i výčet se berou z katalogu, takže funkce, která v provozu není, se tu neukáže. Údaje v ukázkách jsou ze smyšleného domu.
   „Nenašli jsme“ platí k datu KOLAZ_OVERENO: před změnou textu projít veřejné popisy jiných služeb znovu; nikoho nejmenovat. */
$kAll = [];
foreach (catalog() as $kItems) {
    foreach ($kItems as $kIt) { $kAll[$kIt['key']] = $kIt; }
}
$kLink = fn(string $key) => url('/funkce') . '#funkce-' . $key;
$kOnly = [
    'preplatky' => ['Neplatíte za výtah moc?', 'Web porovná Vaše faktury se smlouvou a s loňskem. Servis výtahu i se skutečnými cenami ze státního registru smluv. A připraví dopis dodavateli.', 'kolaz-preplatky.jpg', 'Hlídač přeplatků v telefonu: možná úspora 39 816 Kč ročně, servis výtahu patří k dražším'],
    'papiry' => ['Krabice papírů po minulém výboru?', 'Vyfotíte je telefonem. AI v nich najde smlouvy, pojištění, revize a termíny. Vy je potvrdíte a web je začne hlídat.', 'kolaz-papiry.jpg', 'Papíry domu v telefonu: z vyfocené smlouvy o úklidu web přečetl firmu, cenu a poslední den pro výpověď'],
];
// Pruh kreslí SVG: šířku ve stylu přímo v HTML zakazuje zásada zabezpečení webu (CSP).
$kBar = fn(float $pct) => '<svg class="uk-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="4"/><rect width="' . $pct . '" height="4"/></svg>';
$kBars = [62, 70, 66, 58, 49, 44, 40, 42, 50, 61, 72, 83];
$kTiles = [
    'shromazdeni' => ['Shromáždění', 'is-w', '<b>71,4 %</b><span>podílů přítomno</span>' . $kBar(71.4) . '<em class="uk-ok">Usnášeníschopné</em>'],
    'odecty' => ['Odečty a spotřeba', '', '<svg class="uk-chart" viewBox="0 0 120 50" aria-hidden="true">' . implode('', array_map(fn($i, $h) => '<rect x="' . ($i * 10 + 1) . '" y="' . (50 - $h * .55) . '" width="7" height="' . ($h * .55) . '" rx="1.5"/>', array_keys($kBars), $kBars)) . '</svg><span>Teplá voda 2,4 m³</span>'],
    'platby' => ['Platby', '', '<b>8 670 Kč</b><span>dluží 2 jednotky</span><em>Poslat upomínku</em>'],
    'revize' => ['Revize', 'is-w', '<ul><li><span>Hasicí přístroje</span><strong>14. 1.</strong></li><li><span>Výtah</span><strong>22. 1.</strong></li><li><span>Plyn</span><strong>24. 1.</strong></li></ul>'],
    'plan-oprav' => ['Fond oprav', 'is-dark', '<b>1,84 mil. Kč</b><span>výhled na 10 let</span>'],
    'zavady' => ['Závady', '', '<strong>Kape radiátor v kočárkárně</strong><span>vchod A, přízemí</span><em class="uk-ok">Vyřešeno</em>'],
    'uredni-posta' => ['Úřední pošta', 'is-w', '<strong>Oznámení o zahájení řízení: nástavba sousedního domu</strong><span>Městský úřad Vzorov, stavební úřad</span><em>AI shrne dopis, web hlídá lhůtu</em>'],
    'jazyky' => ['Pět jazyků', '', '<strong>Dobrý den<br>Good day<br>Добрий день<br>Xin chào</strong>'],
    'hlasovani' => ['Hlasování per rollam', '', '<span>Pro</span>' . $kBar(78) . '<span>Proti</span>' . $kBar(14) . ''],
    'ai' => ['AI napíše oznámení', 'is-w is-x is-dark', '<strong>„Zítra 8 až 12 nepoteče voda, vchod A.“</strong><span>Z jedné věty je hotová zpráva pro sousedy. Odešlete ji Vy.</span>'],
    'cinnosti' => ['Úklid s QR kódem', '', '<strong>Schodiště, vchod&nbsp;A</strong><em class="uk-ok">Potvrzeno 8:42</em>'],
    'ucetnictvi' => ['Účetní deník', 'is-x2', '<b>125 z 125</b><span>plateb zařazeno jako podklad pro účetní</span>'],
];
$kOnly = array_intersect_key($kOnly, $kAll);
$kTiles = array_intersect_key($kTiles, $kAll);
$kRest = array_diff_key($kAll, $kOnly, $kTiles);
?>
<section class="uv-sec uv-grey uk" id="funkce">
  <div class="uk-in">
    <h2><?= count($kAll) ?> funkcí na jednom webu</h2>
    <div class="uk-only">
      <?php foreach ($kOnly as $kKey => [$kTitle, $kText, $kImg, $kAlt]): ?>
      <a class="uk-big" href="<?= $kLink($kKey) ?>">
        <span class="uk-big-text"><small>Jinde jsme nenašli</small><strong><?= e($kAll[$kKey]['name']) ?></strong><b><?= e($kTitle) ?></b><span><?= e($kText) ?></span></span>
        <span class="uk-phone"><?= $img($kImg, $kAlt) ?></span>
      </a>
      <?php endforeach ?>
    </div>
    <div class="uk-grid">
      <?php foreach ($kTiles as $kKey => [$kName, $kCls, $kBody]): ?>
      <a class="uk-tile <?= $kCls ?>" href="<?= $kLink($kKey) ?>"><h3><?= e($kName) ?></h3><div class="uk-body"><?= $kBody ?></div></a>
      <?php endforeach ?>
    </div>
    <ul class="uk-rest">
      <?php foreach ($kRest as $kKey => $kIt): ?><li><a href="<?= $kLink($kKey) ?>"><?= e($kIt['name']) ?></a></li><?php endforeach ?>
    </ul>
    <p class="uv-center uk-all"><a class="uv-link" href="<?= url('/funkce') ?>">Všech <?= count($kAll) ?> funkcí a co přinesou</a></p>
    <p class="uv-fine">„Jinde jsme nenašli“ znamená, že jsme <?= cz_date(KOLAZ_OVERENO) ?> prošli veřejné popisy víc než dvaceti služeb pro SVJ. Ukázky jsou ze smyšleného domu. Co je v které edici, najdete <a href="<?= url('/cenik') ?>">v ceníku</a>.</p>
  </div>
</section>
