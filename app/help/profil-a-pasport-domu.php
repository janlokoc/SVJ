<p>V administraci <strong>Technická správa → Revize a údržba</strong> jsou nahoře tři tlačítka: <em>Z katalogu zákonných revizí</em>, <em>Profil domu</em> a <em>Pasport domu</em>. Dokud v seznamu žádná revize není, vede ke katalogu tlačítko <em>Vybrat revize pro Váš dům</em> a zbylé dvě jsou pod <em>Další možnosti</em>. V <strong>profilu</strong> jednou odpovíte, co v domě je – web podle toho nabízí jen revize, které se Vás týkají, a upozorní, když některá chybí. Do <strong>pasportu</strong> zapíšete základní technické údaje o domě a tři data, která pak web hlídá za Vás. Na stránce profilu také rozhodnete, zda přehled revizí uvidí <strong>vlastníci</strong>. Revize a údržba včetně profilu a pasportu jsou ve všech edicích, i ve Zdarma.</p>

<h2>1. Profil domu: osm otázek</h2>
<p>Na každou otázku odpovíte <strong>Ano</strong>, <strong>Ne</strong>, nebo <strong>Nevím</strong> a dole kliknete na <em>Uložit profil domu</em>. Odpovědi můžete kdykoli změnit.</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Otázka</th><th>Čeho se odpověď týká</th></tr></thead><tbody>
  <tr><td>Je v domě výtah?</td><td>Skupina <em>Výtah</em> v katalogu revizí: odborná prohlídka, odborná zkouška a inspekční prohlídka výtahu.</td></tr>
  <tr><td>Je v domě plyn?</td><td>Skupina <em>Plyn</em>: kontrola a revize domovního plynovodu, revize plynových spotřebičů. Spolu s otázkou na komín i kontrola spalinové cesty od plynových spotřebičů.</td></tr>
  <tr><td>Má dům komín nebo spalinové cesty?</td><td>Skupina <em>Komín a spalinové cesty</em>.</td></tr>
  <tr><td>Jsou na komín napojené spotřebiče na pevná paliva?</td><td>Jen položka <em>Kontrola spalinové cesty (pevná paliva do 50 kW)</em>.</td></tr>
  <tr><td>Má dům vlastní kotelnu?</td><td>Skupina <em>Kotelna</em>: kontrola účinnosti kotle.</td></tr>
  <tr><td>Má systém vytápění výkon nad 70 kW?</td><td>Jen položka <em>Kontrola systému vytápění nad 70 kW</em>.</td></tr>
  <tr><td>Má dům hromosvod?</td><td>Skupina <em>Hromosvod</em>: vizuální kontrola a revize hromosvodu.</td></tr>
  <tr><td>Vyplácí společenství odměny členům výboru?</td><td>Připomínka jednotného měsíčního hlášení (JMHZ), viz níže. Katalogu revizí se netýká.</td></tr>
</tbody></table></div>
<p>Skupiny <em>Elektřina</em> a <em>Požární ochrana</em> otázku nemají – web je bere jako věc každého domu.</p>
<?= help_fig('profil-1-otazky.jpg', 'Profil domu: otázky s odpověďmi Ano, Ne a Nevím.') ?>

<h3>Co která odpověď změní</h3>
<ul>
  <li><strong>Ano</strong> – revize toho zařízení zůstanou v katalogu. Když některá z nich v evidenci revizí chybí, web to ohlásí:
    <ul>
      <li>hned po uložení profilu Vás přesměruje do katalogu a napíše, kolik revizí chybí;</li>
      <li>na stránce profilu přibude rámeček <em>V evidenci revizí chybí</em> s tlačítkem <em>Přidat z katalogu</em>;</li>
      <li>v přehledu <strong>Co je potřeba</strong> přibude za každé zařízení jedna položka, například <em>Nehlídá se: Výtah (3×)</em>. Nemá termín, proto je v části <em>Brzy</em>;</li>
      <li>na stránce Co je potřeba je v seznamu <em>Co web hlídá za Vás</em> řádek <em>Úplnost revizí podle profilu domu</em>.</li>
    </ul></li>
  <li><strong>Ne</strong> – revize toho zařízení se v katalogu skryjí a web je nevyžaduje. Pod katalogem je věta, co se podle profilu skrylo. Revize, kterou už v evidenci máte, se neskryje.</li>
  <li><strong>Nevím</strong> – u té věci se nic nemění: revize jsou v katalogu vidět a web na jejich chybění neupozorňuje.</li>
</ul>
<p>Dokud neodpovíte Ano nebo Ne aspoň na jednu otázku o zařízení (otázka na odměny se nepočítá), web na chybějící revize neupozorňuje vůbec a katalog ukazuje všechno. Po první odpovědi začne hlídat i skupiny Elektřina a Požární ochrana, které se týkají každého domu.</p>
<p class="callout">Web pozná revizi v evidenci <strong>podle názvu shodného s katalogem</strong> (na velikosti písmen nezáleží). Revizi zapsanou ručně pod jiným názvem, například „Revize výtahu“, za položku katalogu nepovažuje a dál hlásí, že chybí. Nejjednodušší je přidat revize z katalogu a doplnit u nich datum posledního provedení.</p>
<p>Dvě otázky jsou podřízené jiným: když odpovíte, že dům <strong>nemá vlastní kotelnu</strong>, uloží se u výkonu nad 70 kW Ne; když <strong>nemá komín</strong>, uloží se Ne u spotřebičů na pevná paliva. Kontrola spalinové cesty od plynových spotřebičů se Vás týká, když odpovíte Ano na komín i na plyn; v domě bez plynu se skryje.</p>

<h3>Odměny výboru a hlášení JMHZ</h3>
<p>Odpověď <strong>Ano</strong> zapne připomínku: každý měsíc se v <strong>Co je potřeba</strong> objeví položka <em>Podat jednotné měsíční hlášení (JMHZ)</em> za předchozí měsíc s termínem 20. dne v měsíci. Odpověď <strong>Ne</strong> připomínku vypne a na stránce Co je potřeba je u ní v seznamu <em>Co web hlídá za Vás</em> „netýká se Vašeho domu“. <strong>Nevím</strong> ponechá připomínku tak, jak je nastavená. Stejný přepínač je i v nastavení na stránce Co je potřeba. Web hlášení nepodává, jen připomíná termín.</p>
<p class="hint">Termín 20. dne web přebírá ze zákona č. 323/2025 Sb. Ověřovací běh zkouší jen to, že se připomínka zapne a ukáže – právní lhůtu samu <strong>neověřuje</strong>; potvrďte si ji u účetní nebo mzdové kanceláře.</p>

<h2>2. Pasport domu</h2>
<p>Pasport je jeden formulář s 24 údaji v pěti oddílech. Nic není povinné; vyplňte, co víte, a klikněte na <em>Uložit pasport</em>. Nahoře web píše, kolik údajů je vyplněno. Pasport vytisknete nebo uložíte jako PDF přes tisk v prohlížeči – hodí se při předání agendy novému výboru, pro projektanta, pojišťovnu nebo banku.</p>
<ul>
  <li><strong>Stavba</strong> – rok výstavby, konstrukce, počet nadzemních a podzemních podlaží, počet vchodů, parcela a katastrální území.</li>
  <li><strong>Obálka domu</strong> – střecha a rok její poslední opravy, fasáda a zateplení s rokem, rok výměny oken ve společných částech.</li>
  <li><strong>Technická zařízení</strong> – vytápění a ohřev vody, výtahy, roky výměny rozvodů vody, kanalizace, elektroinstalace společných částí a rozvodů plynu.</li>
  <li><strong>Energetický průkaz a pojištění</strong> – třída průkazu, datum, do kdy průkaz platí, pojišťovna a číslo smlouvy, výročí pojistné smlouvy, pojistná částka a rok, od kterého platí.</li>
  <li><strong>Poznámky</strong> – co se jinam nevešlo (uzávěry vody a plynu, kde jsou klíče od technických místností).</li>
</ul>
<p>Rok pište čtyřmi číslicemi (1500 až 2099), počty jako celé číslo do tří číslic. Údaj v jiném tvaru se uloží jako prázdný.</p>
<?= help_fig('profil-2-pasport.jpg', 'Pasport domu: oddíl Energetický průkaz a pojištění se dvěma daty, která web hlídá.') ?>

<h3>Odpovídá ještě pojistná částka?</h3>
<p>V edici Standard a Premium web po uložení částky a roku spočítá, o kolik od té doby vzrostly ceny staveb podle Českého statistického úřadu, a jaká částka by dnes znamenala stejné krytí. Pod výsledkem je připravený <strong>Dotaz pojišťovně</strong>, který zkopírujete do e-mailu. Stejná věta je i v připomínce výročí. Částku pište číslem (231 000 000) nebo v milionech (231 mil. Kč). Srovnání začíná rokem 2012.</p>
<p class="callout">Je to orientační přepočet, <strong>ne ocenění domu</strong>. Skutečnou hodnotu určí pojišťovna nebo znalec.</p>

<h3>Tři data, která web hlídá</h3>
<div class="table-wrap"><table class="table"><thead><tr><th>Co</th><th>Kde datum zadáte</th><th>Kdy se objeví v Co je potřeba</th></tr></thead><tbody>
  <tr><td><strong>Konec platnosti energetického průkazu</strong></td><td>Pasport domu → <em>Energetický průkaz platí do</em></td><td><strong>180 dní</strong> před datem. Po datu zůstává jako „po termínu“, dokud datum v pasportu neupravíte.</td></tr>
  <tr><td><strong>Výročí pojistné smlouvy</strong></td><td>Pasport domu → <em>Výročí pojistné smlouvy</em></td><td><strong>60 dní</strong> před nejbližším výročím, každý rok znovu. Stačí zadat jedno datum; web bere den a měsíc.</td></tr>
  <tr><td><strong>Konec ověření (cejchu) měřidel</strong></td><td>Odečty měřidel → <em>Dálkové odečty a import</em> → <em>Připravenost na rok 2027</em>, sloupec <em>Ověření platí do</em></td><td><strong>180 dní</strong> před datem a po něm. Jedna souhrnná položka <em>Končí ověření měřidel</em> s počtem měřidel; počítají se jen měřidla, ke kterým je na webu aspoň jeden odečet. Tabulka v Připravenosti obsahuje druhy měřidel, které máte zvolené v Dálkových odečtech.</td></tr>
</tbody></table></div>
<p>Položky jsou v Co je potřeba ve zdroji <em>Pasport domu</em> a <em>Měřidla</em>. Položka s termínem do 7 dní je v části <em>Tento týden</em>, po termínu v části <em>Po termínu</em>, jinak v části <em>Brzy</em>. Hlídání ověření měřidel potřebuje zapnutou sekci Odečty.</p>
<p class="callout">Předstih 180 a 60 dní je <strong>volba webu, ne zákonná lhůta</strong> – má Vám dát čas objednat nový průkaz, projít pojistnou smlouvu nebo domluvit výměnu měřidel. Web za Vás nic neobjedná ani nevypoví.</p>
<p class="hint">Na obrazovce pasportu a v textu upozornění web uvádí, že průkaz platí 10 let a že pojistnou smlouvu lze obvykle vypovědět nejpozději 6 týdnů před výročím. Tyto údaje jsme <strong>neověřovali</strong>, berte je jako orientační: rozhoduje datum na Vašem průkazu a znění Vaší pojistné smlouvy. Totéž platí pro dobu platnosti ověření měřidel – datum opište ze štítku měřidla nebo z podkladů odečtové firmy.</p>

<h2>3. Revize domu pro vlastníky</h2>
<p>Na stránce <strong>Profil domu</strong> je pod otázkami samostatný rámeček <em>Ukázat revize vlastníkům</em>. Zaškrtněte <em>Obyvatelé vidí přehled revizí</em> a klikněte na <em>Uložit</em> (tlačítko v tomto rámečku, ne Uložit profil domu). Ve výchozím stavu je přehled <strong>vypnutý</strong>.</p>
<p>Po zapnutí přibude přihlášeným obyvatelům v menu ve skupině <em>Dům</em> stránka <strong>Revize domu</strong>. U každé revize z Vaší evidence na ní je:</p>
<ul>
  <li><strong>název revize</strong> – přesně tak, jak ho máte v evidenci, proto do názvu nepište nic interního;</li>
  <li>datum, kdy proběhla <strong>naposledy</strong>, a <strong>další termín</strong>;</li>
  <li>stav: <em>V pořádku</em>, <em>Blíží se</em> (termín do 30 dní), <em>Po termínu</em>, nebo <em>Bez termínu</em>.</li>
</ul>
<p>Obyvatelé <strong>nevidí</strong> dodavatele, poznámky, protokoly ani nálezy z revizí. Nepřihlášený návštěvník stránku neotevře – web ho pošle na přihlášení. Když přehled vypnete, stránka přestane existovat a z nabídky zmizí.</p>
<?= help_fig('profil-3-vlastnik.jpg', 'Revize domu u vlastníka: jen název, data a stav.') ?>
<p class="hint">Stránka ukazuje i revize po termínu. Než přehled zapnete, projděte si evidenci a doplňte data posledního provedení.</p>
