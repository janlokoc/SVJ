<?php
$cta = fn(string $class = 'btn btn-big') => $open ? '<a class="' . $class . '" href="' . url('/registrace') . '">Založit web zdarma</a>' : '';
$ai = ai_configured();
// Čím se web liší: věci, které výbor jinde skládá z několika nástrojů.
$unique = [
    ['Skutečný web domu, ne jen přihlašovací portál', 'Veřejná část s aktualitami, dokumenty a kontakty, kterou najde i vyhledávač. Až deset šablon a deset barevných variant a vlastní logo.'],
    ['Shromáždění bez počítání na papíře', 'Vlastníci potvrdí účast na webu a Vy předem vidíte, zda bude shromáždění usnášeníschopné. Plná moc a prezenční listina k tisku, po schůzi se zápis sestaví sám z účasti a hlasování.'],
    ['E-maily, u kterých víte, kdo je četl', 'Pozvánku rozešlete jedním kliknutím a u každého vlastníka vidíte, zda ji otevřel a zda se proklikl na web.'],
    ['Platby s QR kódem', 'Výbor nahraje z účetnictví zálohy a stav účtu. Každý vlastník vidí jen svou jednotku a nedoplatek uhradí načtením QR kódu; dlužníkům pošlete upomínku jedním tlačítkem.'],
    ['Pět jazyků pro sousedy', 'Čeština, slovenština, angličtina, ukrajinština a vietnamština. Každý obyvatel si jazyk přepne sám.'],
    $ai ? ['AI pomocník ve všech edicích', 'Z pár poznámek napíše oznámení nebo e-mail vlastníkům, uhladí text a navrhne odpověď na nahlášenou závadu. Text vždy schvaluje výbor. Platí se podle spotřeby z kreditu služeb (1 kredit = 1 Kč bez DPH).']
        : ['Vývěska u vchodu', 'Veřejná stránka s oznámeními, termíny a havarijními čísly. Cedulku s QR kódem vytisknete ke vchodu, nebo stránku pustíte na obrazovce v hale.'],
];
$templates = ['klasik' => 'les', 'modern' => 'more', 'vecna' => 'cihla'];
$premiumTemplates = ['noviny' => 'grafit', 'vlidna' => 'svestka', 'cedule' => 'pulnoc', 'panelak' => 'petrolej', 'cinzak' => 'oliva', 'citelna' => 'nebe', 'vyveska' => 'malina'];
?>
<section class="wrap lp-section lp-page-head">
  <h1>Co web umí</h1>
  <p class="lead">Všechno, co výbor potřebuje ke komunikaci se sousedy a ke správě domu, na jednom místě.</p>
</section>
<section class="wrap lp-section" id="oblasti">
  <h2>Podle oblasti</h2>
  <ul class="area-links">
    <?php foreach (SERVICE_AREAS as $os => $oa): ?><li><a href="<?= url('/funkce/' . $os) ?>"><?= icon(ADMIN_AREAS[$oa[0]][1]) ?><span><strong><?= e($oa[1]) ?></strong><small><?= e(mb_strimwidth($oa[3], 0, 110, '…')) ?></small></span></a></li><?php endforeach ?>
  </ul>
</section>
<section class="wrap lp-section" id="funkce">
  <h2>Šest věcí, které tu máte pohromadě</h2>
  <ol class="lp-unique">
    <?php foreach ($unique as [$h, $p]): ?><li><h3><?= e($h) ?></h3><p><?= e($p) ?></p></li><?php endforeach ?>
  </ol>
</section>

<section class="lp-band" id="vzhledy"><div class="wrap lp-section">
  <h2>Tři šablony a tři barvy, v Premium deset a deset</h2>
  <p class="lead">Edice Standard má tři šablony a tři barvy, edice Premium nabízí všech deset šablon a deset barev. Zkuste si přepnout barvy; ve vlastním webu je změníte kdykoli jedním kliknutím, včetně loga. Edice Zdarma má jeden pevný vzhled.</p>
  <form class="lp-style-form">
    <?php $lookGroup = function (bool $premium) { ?>
      <div class="look-picker" role="radiogroup" aria-label="<?= $premium ? 'Barvy navíc v edici Premium' : 'Barvy v edici Standard' ?>">
        <?php foreach (LOOKS as $k => $label): if (in_array($k, PREMIUM_LOOKS, true) !== $premium) { continue; } ?><label class="look look-<?= $k ?>"><input type="radio" name="look" value="<?= $k ?>"><span class="look-swatch" aria-hidden="true"><i></i><i></i><i></i></span><span><?= e(explode(' – ', $label)[0]) ?></span></label><?php endforeach ?>
      </div>
    <?php }; ?>
    <h3 class="lp-sub">Edice Standard: 3 barvy a 3 šablony</h3>
    <?php $lookGroup(false); ?>
    <div class="lp-looks look-cards">
      <?php foreach ($templates as $style => $look): $miniName = null; ?><figure><?php require __DIR__ . '/_mini.php'; ?><figcaption><strong><?= e(explode(' – ', STYLES[$style])[0]) ?></strong><span><?= e(explode(' – ', STYLES[$style])[1] ?? '') ?></span></figcaption></figure><?php endforeach ?>
    </div>
    <h3 class="lp-sub lp-sub-premium">Navíc v edici Premium: dalších 7 barev a 7 šablon</h3>
    <?php $lookGroup(true); ?>
    <div class="lp-looks look-cards">
      <?php foreach ($premiumTemplates as $style => $look): $miniName = null; ?><figure><?php require __DIR__ . '/_mini.php'; ?><figcaption><strong><?= e(explode(' – ', STYLES[$style])[0]) ?></strong><span><?= e(explode(' – ', STYLES[$style])[1] ?? '') ?></span></figcaption></figure><?php endforeach ?>
    </div>
  </form>
  <?php if ($demo): ?><div class="actions"><a class="btn btn-ghost" href="<?= e(tenant_url($demo, '/vstup')) ?>">Prohlédnout si hotový web v ukázce</a></div><?php endif ?>
</div></section>

<section class="wrap lp-section" id="vse">
  <h2>Katalog funkcí: co která funkce domu přinese</h2>
  <p class="lead">U každé funkce najdete, jaký problém řeší a co s ní dům získá. Ceny jednotlivých edic a služeb jsou v <a href="<?= url('/cenik') ?>">ceníku</a>.</p>
  <div class="cat-filter" role="group" aria-label="Zobrazit funkce pro">
    <button type="button" class="btn btn-small" data-cat-for="" aria-pressed="true">Vše</button>
    <?php foreach (CATALOG_FOR as $k => $label): ?><button type="button" class="btn btn-small btn-ghost" data-cat-for="<?= $k ?>" aria-pressed="false"><?= e($label) ?></button><?php endforeach ?>
  </div>
  <?php foreach (catalog() as $group => $items): ?>
    <h3 class="cat-group"><?= e($group) ?></h3>
    <div class="cat-grid">
      <?php foreach ($items as $it): ?>
        <article class="cat-card" id="funkce-<?= e($it['key']) ?>" data-for="<?= e(implode(' ', $it['for'])) ?>">
          <header><h4><?= e($it['name']) ?></h4><span class="cat-ed cat-ed-<?= e($it['edition']) ?>"><?= e($it['edition_label']) ?></span></header>
          <p class="cat-problem"><strong>Bez webu:</strong> <?= e($it['problem']) ?></p>
          <p class="cat-gain"><strong>S webem:</strong> <?= e($it['gain']) ?></p>
          <footer><span class="muted">Pro: <?= e(implode(', ', array_map(fn($f) => mb_strtolower(CATALOG_FOR[$f]), $it['for']))) ?></span></footer>
        </article>
      <?php endforeach ?>
    </div>
  <?php endforeach ?>
</section>

<?php require __DIR__ . '/_integrations.php'; ?>
<section class="wrap lp-section narrow" id="ai-stranka"><p class="lpx-partner-note"><strong>Umělá inteligence</strong> – texty, zápisy, dokumenty a asistent pro obyvatele. Výbor schvaluje, ve všech edicích. <a href="<?= url('/umela-inteligence') ?>">Co AI umí</a></p></section>
<section class="wrap lp-section narrow" id="spotreba"><p class="lpx-partner-note"><strong>Měsíční informace o spotřebě tepla a teplé vody</strong> – povinná nejpozději od ledna 2027. Web ji obyvatelům zpřístupní z dálkových odečtů a upozorní je. <a href="<?= url('/mesicni-informace-o-spotrebe') ?>">Jak to funguje</a></p></section>
<section class="wrap lp-section narrow"><div class="actions lp-final"><?= $cta() ?><a class="btn btn-big btn-ghost" href="<?= url('/cenik') ?>">Ceník</a></div></section>
