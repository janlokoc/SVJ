<p>Web může za výbor hlídat, jestli se u domu něco nezměnilo v <strong>katastru nemovitostí</strong>, jestli se některý vlastník neocitl v <strong>insolvenci</strong>, a na Vaše kliknutí ověří vlastníka v <strong>Centrální evidenci exekucí</strong>. Vše najdete v administraci v části <strong>Lidé a jednotky → Katastr a rejstříky</strong>. Kontroly katastru a lustrace exekucí jsou ve všech edicích a platí se z kreditu služeb; hlídání insolvencí je v edici Standard a Premium.</p>

<h2>1. Změny v katastru</h2>
<ol>
  <li>V <a href="https://nahlizenidokn.cuzk.gov.cz/" target="_blank" rel="noopener noreferrer">Nahlížení do katastru nemovitostí</a> vyhledejte <strong>stavbu</strong> (dům, ne byt). Na její stránce opište <strong>kód katastrálního území</strong> (šest číslic v hranaté závorce, např. „Veveří [610372]“) a <strong>číslo listu vlastnictví</strong>.</li>
  <li>V administraci otevřete <strong>Katastr a rejstříky → Změny v katastru</strong>, obojí vyplňte a uložte.</li>
  <li>Zvolte, <strong>jak často kontrolovat</strong>: každý měsíc, každé čtvrtletí, každého půl roku, jednou ročně, nebo <strong>jen na vyžádání</strong> tlačítkem. U každé volby web ukáže, kolik to zhruba dělá za rok.</li>
  <li>Potvrďte cenu a klikněte na <strong>Zapnout sledování</strong>. Žádný roční poplatek: každá kontrola stojí <strong>120 Kč<?= bez_dph() ?> za jeden list vlastnictví</strong> a strhne se z <strong>kreditu služeb</strong> (běžný dům má jeden list; má-li víc budov, platí se za každý). Ve výpisu kreditu je u každé kontroly, kdo ji spustil. Když kredit nestačí, kontrola neproběhne a správcům přijde e-mail; nepovedený výpis se do kreditu vrátí.</li>
  <li>Web pak podle zvolené četnosti stáhne výpis listu vlastnictví a porovná ho s minulým stavem (po prodeji bytu, o kterém víte, můžete kdykoli kliknout na <strong>Zkontrolovat teď</strong>). Napoprvé ho porovná s Vaší evidencí jednotek – uvidíte tak i starší rozdíly. Četnost jde kdykoli změnit.</li>
  <li>Každou změnu buď <strong>převezmete do evidence</strong> (u jednotky se přepíše vlastník nebo podíl), nebo ji <strong>vezmete na vědomí</strong>. Správcům přijde o nových změnách e-mail.</li>
</ol>
<p><strong>Plomba</strong> znamená, že katastr u budovy nebo jednotky právě vede řízení – typicky prodej bytu nebo zástavu. Nový vlastník se ve výpisu objeví až po skončení řízení.</p>
<?= help_fig('rejstriky-2-cetnost.jpg', 'Sledování: cena za kontrolu z kreditu služeb a volba, jak často kontrolovat.') ?>
<?= help_fig('rejstriky-1-katastr.jpg', 'Zjištěné změny: nový vlastník a probíhající řízení, převzetí do evidence nebo vzetí na vědomí.') ?>
<p class="callout">Stránky Nahlížení do katastru jsme nemohli ověřit automaticky – web katastru strojové procházení blokuje. Spojení s katastrem (dálkový přístup ČÚZK) zatím nebylo vyzkoušeno se skutečným účtem – ověřovací běh použil zkušební službu se vzorovým výpisem listu vlastnictví podle dokumentace ČÚZK. Kdyby výsledky nesouhlasily s Nahlížením do katastru, dejte nám prosím vědět přes Hlášení.</p>

<h2>2. Insolvence vlastníků</h2>
<p>Na stránce <strong>Insolvence vlastníků</strong> (v menu <em>Katastr a rejstříky</em> → u insolvencí <em>Otevřít</em>) web hlídá firmy podle IČO a nově i <strong>fyzické osoby podle jména a data narození</strong>. V části <em>Fyzické osoby</em> vyberte jednotku – web nabídne její vlastníky z katastru a vlastníky přihlášené na webu (nájemce ne – za dluhy vůči společenství odpovídá vlastník); klepnutím se doplní příjmení a jméno (jinou osobu vypíšete přes <em>Jiná osoba…</em>). Doplňte datum narození a klikněte na <strong>Hlídat</strong>. Datum narození není veřejný údaj – znáte ho od vlastníka; v tabulce se pak ukazuje jen rok narození. Rejstřík se kontroluje jednou týdně (hned tlačítkem <strong>Zkontrolovat teď</strong> pod tabulkou); výsledek se ukáže přímo v této části, a když se objeví řízení, správcům přijde e-mail. Na přihlášení pohledávky má společenství zpravidla jen dva měsíce od rozhodnutí o úpadku.</p>
<p>Insolvenční rejstřík je zdarma. Vyhledávání fyzických osob zatím nebylo vyzkoušeno proti skutečné službě rejstříku (neověřeno) – ověřovací běh použil zkušební službu se vzorovou odpovědí.</p>

<h2>3. Lustrace exekucí</h2>
<p>Na stránce <strong>Lustrace exekucí</strong> u vlastníka zaškrtněte cenu a klikněte na <strong>Lustrovat</strong>. Web se zeptá Centrální evidence exekucí a výsledek uloží s datem. Lustrovat jde firmy s IČO a osoby, u kterých jste zadali datum narození. Každý dotaz stojí <strong>99 Kč<?= bez_dph() ?></strong> a platí se z kreditu služeb (jen dotaz, který se povede), proto se nikdy nespouští sám. Když kredit nestačí, web lustraci nenabídne a odkáže na dobití kreditu. Spojení s evidencí exekucí zatím nebylo vyzkoušeno se skutečným účtem (neověřeno) – ověřovací běh použil zkušební službu se vzorovou odpovědí.</p>

<h2>Ochrana osobních údajů</h2>
<ul>
  <li><strong>Proč smíte:</strong> společenství má oprávněný zájem chránit své pohledávky – dlužné zálohy a příspěvky (čl. 6 odst. 1 písm. f GDPR). Hlídejte jen vlastníky, u kterých to dává smysl, např. dlužníky nebo vlastníky pronajímaných bytů, a uveďte to v informaci o zpracování osobních údajů pro členy.</li>
  <li><strong>Co se ukládá:</strong> jméno, datum narození a výsledky z rejstříků. Rodné číslo se nezadává ani neukládá. U exekucí se ukládá jen číslo a stav kauzy, ne údaje dalších dlužníků.</li>
  <li><strong>Kdo to vidí:</strong> jen správci webu. Obyvatelé ani jiní vlastníci tyto údaje nevidí.</li>
  <li><strong>Jak dlouho:</strong> když osobu přestanete hlídat (tlačítko <em>Nehlídat a smazat</em>), smažou se i její výsledky. Při převzetí nového vlastníka z katastru se údaje bývalého vlastníka smažou samy.</li>
  <li>Výsledky lustrací nesdělujte dalším lidem v domě a pro vymáhání se obraťte na právníka.</li>
</ul>
