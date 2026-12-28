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
      <div class="actions"><?php if ($open): ?><a class="btn btn-big" href="<?= url('/registrace') ?>">Založit web zdarma</a><?php endif ?><a class="btn btn-big btn-ghost" href="#s-cim-pomuze">S čím AI pomůže</a></div>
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

<section class="lpx-section lpx-ai" id="s-cim-pomuze">
  <div class="wrap">
    <h2>Jaké problémy AI řeší a s čím pomůže</h2>
    <div class="lpx-ai-cols">
      <div><h3 class="lpx-ai-col">Pro výbor</h3>
        <ul class="lpx-ai-grid">
          <li><h3>Na něco se zapomene</h3><p>Termín revize, výpověď smlouvy i splatnost faktury drží v hlavě jeden člověk.</p><p><strong>S čím pomůže:</strong> Web hlídá revize, závady, faktury, smlouvy, nedoplatky a zákonné lhůty na jedné obrazovce. Jednou měsíčně AI napíše, co řešit nejdřív a proč. Toto doporučení kredit nečerpá.</p></li>
          <li><h3>Psaní zabere celý večer</h3><p>Oznámení, pozvánka i návrh usnesení musí být srozumitelné a podle stanov.</p><p><strong>S čím pomůže:</strong> Napíšete pár poznámek a AI připraví text s názvem domu a pravidly hlasování z Vašich stanov. Upozorní, když věc potřebuje kvalifikovanou většinu.</p></li>
          <li><h3>Údaje se opisují z papírů</h3><p>Z revizních zpráv, smluv a faktur někdo ručně vypisuje termíny a částky.</p><p><strong>S čím pomůže:</strong> Z protokolu revize navrhne příští termín a nálezy, ze smlouvy výpovědní lhůtu, z faktury dodavatele a splatnost. Dlouhý dokument shrne do pár vět.</p></li>
          <li><h3>Zápis ze schůze nikdo nechce psát</h3><p>Vzniká dlouho po schůzi a na domluvené úkoly se mezitím zapomene.</p><p><strong>S čím pomůže:</strong> Z poznámek nebo přepisu napíše průběh jednání a navrhne úkoly s řešitelem a termínem. Účast a výsledky hlasování doplní web sám.</p></li>
        </ul></div>
      <div><h3 class="lpx-ai-col">Pro obyvatele</h3>
        <ul class="lpx-ai-grid">
          <li><h3>Sousedé se ptají pořád na totéž</h3><p>„Od kolika je noční klid?“ „Kolik jsem letos spotřeboval vody?“ „Jak je na tom moje hlášení?“</p><p><strong>S čím pomůže:</strong> Odpoví hned podle dokumentů domu a údajů vlastního bytu, s odkazem na zdroj. Údaje sousedů neprozradí.</p></li>
          <li><h3>Soused nerozumí česky</h3><p>O odstávce vody nebo schůzi se pak dozví pozdě, nebo vůbec.</p><p><strong>S čím pomůže:</strong> V každé edici přidá k oznámení překlad do ukrajinštiny, angličtiny nebo vietnamštiny. S jazykovými verzemi webu (Standard a Premium) si soused přečte každou aktualitu i slovensky a výbor může překlad opravit.</p></li>
          <li><h3>Z hlášení není jasné, co se stalo</h3><p>Zpráva psaná ve spěchu nebo v rozčilení se těžko čte a snadno vyvolá hádku.</p><p><strong>S čím pomůže:</strong> Hlášení závady nebo příspěvek do diskuse si obyvatel nechá jedním klepnutím uhladit nebo zkrátit.</p></li>
          <li><h3>Teče voda a nikdo neví, kam volat</h3><p>Obyvatel píše hlášení, ale u havárie rozhodují minuty.</p><p><strong>S čím pomůže:</strong> Když napíše „teče voda“ nebo „cítím plyn“, ještě před odesláním uvidí, co udělat a kam volat. Rozpoznání havárie funguje i bez AI.</p></li>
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
    <p>AI je ve všech edicích a platí se podle spotřeby z předplaceného kreditu služeb (1 kredit = 1 Kč<?= bez_dph() ?>) – dům platí jen to, co opravdu použije. Výbor si zvolí model podle kvality a ceny; orientačně za běžné použití (krátký text): <?= e(ai_price_examples()) ?>. Delší texty, například zápis ze shromáždění, stojí úměrně víc. <a href="<?= url('/cenik') ?>">Celý ceník</a></p>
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
