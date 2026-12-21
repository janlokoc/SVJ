<?php /* Stránka služby „Umělá inteligence pro SVJ“ (/umela-inteligence). Jen pravdivá tvrzení o funkcích, které web má
 * (katalog funkcí, landing); ceny a limity z nastavení služby. */
$open = pset('signup_open') === '1';
$lim = fn(string $ed, string $k) => function_exists('pset_int') ? pset_int('lim_' . $ed . '_' . $k, 0, 10000000) : 0;
$shot = is_file(__DIR__ . '/../../../../assets/landing/zapis.jpg');
?>
<section class="lpx-hero ds-pruh<?= $shot ? '' : ' lpx-hero-plain' ?>">
  <div class="wrap<?= $shot ? ' lpx-hero-grid' : '' ?>">
    <div class="lpx-hero-text">
      <p class="lpx-eyebrow">Umělá inteligence pro SVJ</p>
      <h1>AI, která výboru ušetří večery – a nic nerozhodne za něj</h1>
      <p class="lpx-lead">Web domu sám hlídá termíny, z pár poznámek napíše oznámení a zápis, přečte nahraný dokument a sousedům odpoví na běžné otázky podle stanov a domovního řádu. <strong>AI navrhuje, výbor schvaluje.</strong> Ve všech edicích, i v té zdarma.</p>
      <div class="actions"><?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?><a class="btn btn-big btn-ghost" href="#co-umi">Co AI umí</a></div>
    </div>
    <?php if ($shot): ?>
    <div class="lpx-row-media"><div class="lpx-browser"><div class="lpx-bar" aria-hidden="true"><i></i><i></i><i></i></div><img src="<?= asset('landing/zapis.jpg') ?>" alt="Zápis ze shromáždění, který AI připravila z poznámek výboru" decoding="async"></div></div>
    <?php endif ?>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <h2>Proč to výbor potřebuje</h2>
    <p>Výbor SVJ pracuje ve volném čase. Pozvánka na shromáždění, zápis, odpověď sousedovi, hlídání revizí a smluv – to jsou desítky hodin ročně, které nikdo nezaplatí. Obecné chatboty neznají Váš dům, jeho stanovy ani lhůty. AI ve webu domu je zná: pracuje s dokumenty, termíny a údaji, které už ve webu máte.</p>
  </div>
</section>

<section class="lpx-section lpx-ai" id="co-umi">
  <div class="wrap">
    <h2>Co AI ve webu domu umí</h2>
    <div class="lpx-ai-cols">
      <div><h3 class="lpx-ai-col">Pro výbor</h3>
        <ul class="lpx-ai-grid">
          <li><h3>Autopilot: co je potřeba</h3><p>Revize před termínem, nevyřízené závady, faktury ke splatnosti, končící smlouvy, nedoplatky a zákonné lhůty na jedné obrazovce. Jednou měsíčně AI napíše, co řešit nejdřív a proč – to doporučení kredit nečerpá.</p></li>
          <li><h3>Texty z pár poznámek</h3><p>Oznámení, pozvánky, program shromáždění a návrhy usnesení s názvem domu a pravidly hlasování z Vašich stanov. Upozorní, když věc potřebuje kvalifikovanou většinu.</p></li>
          <li><h3>Dokumenty se vyplní samy</h3><p>Z protokolu revize navrhne příští termín a nálezy, ze smlouvy výpovědní lhůtu, z faktury dodavatele a splatnost. Shrne dlouhý dokument do pár vět.</p></li>
          <li><h3>Zápis a úkoly ze schůze</h3><p>Z poznámek nebo přepisu napíše průběh jednání a navrhne úkoly s řešitelem a termínem. Účast a výsledky hlasování doplní web sám.</p></li>
        </ul></div>
      <div><h3 class="lpx-ai-col">Pro obyvatele</h3>
        <ul class="lpx-ai-grid">
          <li><h3>Asistent, který zná dům</h3><p>„Od kolika je noční klid?“ „Kolik jsem letos spotřeboval vody?“ „Jak je na tom moje hlášení?“ Odpoví podle dokumentů domu a údajů vlastního bytu – s odkazem na zdroj, nikdy z údajů sousedů.</p></li>
          <li><h3>Aktuality v jejich jazyce</h3><p>S jazykovými verzemi webu (edice Standard a Premium) si soused přečte každou aktualitu slovensky, anglicky, ukrajinsky nebo vietnamsky; výbor může překlad opravit. V každé edici, i ve Zdarma, přidá AI pomocník k jednotlivému oznámení překlad do ukrajinštiny, angličtiny nebo vietnamštiny.</p></li>
          <li><h3>Uhladit a zkrátit</h3><p>Hlášení závady nebo příspěvek do diskuse si obyvatel nechá jedním klepnutím uhladit.</p></li>
          <li><h3>Havárie poznáme hned</h3><p>Když obyvatel píše „teče voda“ nebo „cítím plyn“, ještě před odesláním uvidí, co udělat a kam volat. Rozpoznání havárie funguje i bez AI.</p></li>
        </ul></div>
    </div>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <h2>Bezpečně a pod kontrolou výboru</h2>
    <ul class="lp-check">
      <li><strong>Nic neodejde samo.</strong> AI připraví návrh; zveřejnit, odeslat nebo zapsat ho musí člověk.</li>
      <li><strong>Data domu zůstávají domu.</strong> Text se zpracuje službou Claude od společnosti Anthropic a nepoužívá se k trénování modelů. Asistent obyvatele pracuje jen s dokumenty, které ten obyvatel na webu smí vidět, a s údaji jeho vlastní jednotky.</li>
      <li><strong>Vypnout jde kdykoli.</strong> AI lze v nastavení webu vypnout celou nebo jen jednotlivé funkce (asistent pro obyvatele, čtení dokumentů…).</li>
      <li><strong>Přehled spotřeby.</strong> Výbor vidí, kdo, kdy a na co AI použil.</li>
      <li><strong>Vlastní AI asistent.</strong> Kdo používá ChatGPT, Claude nebo jiného asistenta, může ho připojit k webu domu přes API a MCP s klíčem jen pro potřebná oprávnění – například k převodu obsahu ze starého webu.</li>
    </ul>
    <p class="lpx-ai-own" id="vlastni-ai"><strong>Máte vlastní Claude nebo ChatGPT?</strong> Web domu se k nim umí připojit (MCP server, přihlášení přes OAuth 2.1). Asistent pak čte dokumenty, termíny a revize domu. Osobní údaje obyvatel nedostane. Stejným rozhraním posílá odečtová firma stavy měřidel a správcovská firma si čte závady. <a href="<?= url('/api') ?>">Jak připojení funguje</a></p>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <h2>Kolik to stojí</h2>
    <p>AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb (1 kredit = 1 Kč bez DPH) – dům platí jen to, co opravdu použije. Výbor si zvolí model podle kvality a ceny; orientačně za běžné použití (krátký text): <?= e(ai_price_examples()) ?>. Delší texty, například zápis ze shromáždění, stojí úměrně víc. <a href="<?= url('/cenik') ?>">Celý ceník</a></p>
  </div>
</section>

<section class="lpx-section">
  <div class="wrap narrow">
    <h2>Časté otázky</h2>
    <details class="lp-faq"><summary>Nahradí AI výbor nebo správcovskou firmu?</summary><p>Ne. Připraví návrhy, upozorní na termíny a odpoví na běžné dotazy. Rozhodnutí, podpisy a odeslání zůstávají na lidech.</p></details>
    <details class="lp-faq"><summary>Co když AI napíše něco špatně?</summary><p>Každý text před zveřejněním vidí člověk a může ho upravit. Asistent obyvatelům odpovídá s odkazem na zdroj, takže si odpověď mohou ověřit.</p></details>
    <details class="lp-faq"><summary>Uvidí AI údaje o sousedech?</summary><p>Asistent pracuje jen s dokumenty, které obyvatel na webu smí vidět, a s údaji jeho vlastní jednotky. Údaje jiných bytů do odpovědi nedostane.</p></details>
    <details class="lp-faq"><summary>Musíme AI používat?</summary><p>Ne. Celý web funguje i bez ní a výbor ji může v nastavení vypnout celou nebo jen některé funkce.</p></details>
  </div>
</section>

<?php if ($open): ?>
<section class="lpx-cta"><div class="wrap"><h2>Vyzkoušejte AI na svém domě – zdarma.</h2><a class="btn btn-big lpx-cta-btn" href="<?= url('/registrace') ?>">Založit web zdarma</a></div></section>
<?php endif ?>
