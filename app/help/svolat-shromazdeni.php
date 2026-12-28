<p><strong>Shromáždění → Svolat shromáždění</strong> (tlačítko je i v Termínech a u připomínky shromáždění v Co je potřeba) Vás provede čtyřmi kroky: <strong>Kdy a kde → Program → Podklady → Pozvánka</strong>. Průvodce zakládá stejné shromáždění jako dosavadní formulář – prezence, přihlášky, hlasování i zápis na stránce shromáždění fungují stejně. Postup níže je přesně ten, který jsme prošli na zkušebním webu.</p>
<p>Každý krok se ukládá tlačítkem <em>Uložit a pokračovat</em>. Ke kterémukoli kroku se vrátíte kliknutím na jeho název nahoře nebo tlačítkem <strong>Pokračovat ve svolání</strong> na stránce shromáždění – dokud pozvánka neodejde, je tam vidět.</p>

<h2>1. Kdy, kde a jak</h2>
<p>Datum je předvyplněné <strong>30 dní dopředu</strong>, začátek 18:00. Vyplňte místo – pozvánka musí uvést místo, čas a program. Do pole <em>Lhůta pozvánky podle Vašich stanov</em> napište, kolik dní předem stanovy pozvánku vyžadují (výchozí 15 dní; když je Vaše stanovy neurčují, napište 30). Když zvolíte datum, ke kterému by pozvánka odeslaná dnes nestihla tuto lhůtu, web shromáždění neuloží a zobrazí upozornění <strong>Krátká lhůta</strong>. Uložit ho jde, jen když zaškrtnete <em>Rozumím, datum chci ponechat</em>.</p>
<?= help_fig('svolat-1-kdy.jpg', 'Krok 1: datum, začátek, místo a lhůta pozvánky podle stanov.') ?>
<?= help_fig('svolat-1b-lhuta.jpg', 'Datum příliš brzy: web upozorní a chce potvrzení.') ?>
<p>Je-li pro dům zapnuté <a href="<?= url('/admin/napoveda/shromazdeni-online') ?>">Shromáždění online</a>, zvolíte tu i formu (prezenční, hybridní, online). Po uložení shromáždění vznikne a průvodce pokračuje programem.</p>

<h2>2. Program</h2>
<p>Web nabídne <strong>obvyklé body</strong>: zahájení, volbu předsedajícího, zapisovatele a ověřovatele, v první polovině roku účetní závěrku a zprávu o hospodaření, dále rozpočet a příspěvky, volbu výboru, diskuzi a závěr. Zaškrtnutím <em>Zařadit do programu</em> bod přidáte, odškrtnutím vynecháte. U bodů, o kterých se hlasuje, je předvyplněný <strong>návrh usnesení</strong> (pod <em>Vysvětlení a návrh usnesení</em>) – místa označená [doplnit] přepište. Vlastní body napíšete do prázdných polí – zařadí se před diskuzi a závěr; jiné pořadí určíte čísly v poli <em>Pořadí</em>.</p>
<?= help_fig('svolat-2-program.jpg', 'Krok 2: obvyklé body programu, které jde zařadit nebo vynechat.') ?>
<p>Máte program napsaný jinde? Rozbalte <em>Máte program napsaný? Vložte ho jako text</em>, vložte ho (každý bod na řádek s pomlčkou) a klikněte <strong>Převést text na body</strong>. Text Vám může uspořádat i AI pomocník – platí se z kreditu služeb (jedno použití stojí haléře až koruny<?= bez_dph() ?>).</p>

<h2>3. Podklady</h2>
<p>Zaškrtněte dokumenty, které ke shromáždění patří (účetní závěrka, nabídky, návrh stanov), nebo nahrajte nové soubory. Nové soubory se uloží i do Dokumentů – výchozí viditelnost je <strong>Jen vlastníci</strong>, název a kategorii web vezme z názvu souboru. Vlastníci podklady uvidí po přihlášení na stránce shromáždění.</p>
<?= help_fig('svolat-3-podklady.jpg', 'Krok 3: výběr dokumentů a nahrání nových podkladů.') ?>

<h2>4. Pozvánka</h2>
<p>Web složí pozvánku z předchozích kroků: kdy a kde (tučně), program po bodech s návrhy usnesení, seznam podkladů, odkaz na přihlášku a upozornění na plnou moc. Úvod a závěr jsou ze šablony <em>Pozvánka na shromáždění</em> v Textech automatických e-mailů. Text můžete upravit; AI pomocník ho umí napsat nebo uhladit.</p>
<p>Pod textem je kontrola <strong>Co pozvánka musí obsahovat</strong> – místo konání, datum a čas, program a že v textu nezůstalo žádné [doplnit]. Kontroluje text, jak ho web předvyplnil nebo jak jste ho naposledy odeslali do formuláře. Dále vidíte, kolika vlastníkům pozvánka e-mailem odejde, a jednotky bez e-mailu vlastníka – těm ji vytiskněte a doručte jinak.</p>
<?= help_fig('svolat-4-pozvanka.jpg', 'Krok 4: text pozvánky, kontrola obsahu a počet příjemců.') ?>
<p>Volitelně zaškrtněte <em>Zveřejnit pozvánku i jako aktualitu na webu</em> (jen pro přihlášené, s podklady). Tlačítko <strong>Odeslat pozvánku</strong> ji pošle všem vlastníkům s účtem stejně jako Zprávy e-mailem – zpráva je v historii E-mailů. Pak se otevře stránka shromáždění, kde je pozvánka zapsaná u kroku Svolání a lhůta zkontrolovaná.</p>
<?= help_fig('svolat-5-hotovo.jpg', 'Po odeslání: stránka shromáždění s rozeslanou pozvánkou a lhůtou.') ?>

<h2 id="lhuta">Lhůta pozvánky a co musí obsahovat</h2>
<p>Oddíl občanského zákoníku o společenství vlastníků (§ 1194–1222) počet dní neurčuje. Podle § 1221 odst. 1 se na společenství přiměřeně použijí ustanovení o spolku, „zejména ustanovení o svolání, zasedání a rozhodování kolektivních orgánů“. Pro spolek § 249 odst. 1 říká: <em>„Zasedání členské schůze se svolá vhodným způsobem ve lhůtě určené stanovami, jinak nejméně třicet dnů před jeho konáním. Z pozvánky musí být zřejmé místo, čas a pořad zasedání.“</em> Podklady k pořadu, které nejsou připojené k pozvánce, musí mít každý vlastník možnost včas poznat (§ 1207 odst. 2).</p>
<p class="callout">Proto: rozhodující je lhůta ve <strong>Vašich stanovách</strong> (často 15 dní); když ji stanovy neurčují, počítejte s 30 dny. Znění zákona jsme ověřili na zakonyprolidi.cz (zákon č. 89/2012 Sb., znění účinné od 1. 1. 2026) dne 20. 12. 2026. <strong>Neověřeno</strong> – ověřovací běh zkouší jen to, co dělá web; jak se ustanovení o spolku „přiměřeně“ použijí na Vaše společenství a co přesně stanovy vyžadují, neověřuje. V pochybnostech se poraďte s právníkem.</p>
