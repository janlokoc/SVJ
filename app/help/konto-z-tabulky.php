<p>Vlastníci mohou u svého bytu vidět <strong>předpis záloh po položkách</strong>, <strong>knihu pohledávek</strong> (co bylo předepsáno, do kdy, kolik je uhrazeno a kolik zbývá) a přijaté platby. Výbor k tomu dostane <strong>knihu pohledávek domu</strong>: kdo dluží, kolik je po splatnosti a jak dlouho. Data jdou z účetnictví společenství – web sám nic nepočítá ani nepáruje. Tento návod je pro domy, jejichž správce <strong>nepoužívá POHODU</strong>; pro POHODU je jednodušší <?= help_link('pohoda-konto', 'export XML') ?>.</p>

<h2>Co si vyžádat od správce nebo účetní</h2>
<p>Tabulku (CSV) s pohledávkami za jednotkami a s přijatými platbami, každý doklad na jednom řádku. Většina účetních programů umí saldokonto nebo knihu pohledávek uložit do Excelu; z něj se tabulka uloží jako <em>CSV UTF-8 (s oddělovači)</em>. Vzorovou tabulku si stáhnete na stránce <strong>Účetnictví – export a import</strong> (z Plateb na jednotku: <strong>Aktualizovat stav plateb → Z účetnictví</strong>) v části <em>Konto bytu z jiného účetnictví (tabulka)</em>.</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Sloupec</th><th>Co obsahuje</th></tr></thead><tbody>
  <tr><td><strong>Typ</strong></td><td><code>pohledávka</code> (předpis záloh, vyúčtování) nebo <code>platba</code>. Řádky jiného typu web přeskočí.</td></tr>
  <tr><td><strong>VS</strong></td><td>Variabilní symbol jednotky – podle něj se doklad přiřadí. Úvodní nuly nevadí.</td></tr>
  <tr><td><strong>Datum</strong></td><td>Datum dokladu, např. <code>1.3.2026</code> nebo <code>2026-03-01</code>.</td></tr>
  <tr><td><strong>Částka</strong></td><td>V korunách, např. <code>3200</code> nebo <code>3 200,50</code>.</td></tr>
  <tr><td>Doklad</td><td>Číslo dokladu z účetnictví. Doporučujeme: podle něj se při dalším nahrání doklad přepíše (např. když mezitím přišla úhrada).</td></tr>
  <tr><td>Splatnost</td><td>Datum splatnosti pohledávky. Bez něj se bere datum dokladu.</td></tr>
  <tr><td>Uhrazeno</td><td>Kolik je z pohledávky už uhrazeno. Bez něj 0.</td></tr>
  <tr><td>Text</td><td>Např. „Předpis záloh 03/2026“.</td></tr>
  <tr><td>Položky</td><td>Rozpis pohledávky: <code>Fond oprav=1200|Teplo=1000|Voda=600</code>. Z nejnovějšího předpisu web vlastníkovi ukáže, z čeho se záloha skládá.</td></tr>
</tbody></table></div>
<p>Povinné jsou první čtyři sloupce. Na pořadí sloupců nezáleží, oddělovač může být středník, čárka nebo tabulátor.</p>
<p class="hint">Jak tabulku vytvořit ve Vašem účetním programu, jsme <strong>neověřovali</strong> – každý program to dělá jinak a ověřovací běh je nemá. Ověřené je nahrání vzorové tabulky podle popisu výše.</p>

<h2>Nahrání na webu</h2>
<ol>
  <li>V administraci <strong>Platby na jednotku</strong> klepněte na <strong>Aktualizovat stav plateb → Z účetnictví</strong>. Na stránce <strong>Účetnictví – export a import</strong> nejdřív doplňte u jednotek <strong>variabilní symboly</strong> (část <em>Řádky z tabulky</em>, řádky <code>jednotka ; záloha ; stav ; VS</code>).</li>
  <li>Na téže stránce v části <em>Konto bytu z jiného účetnictví (tabulka)</em> vyberte soubor a klikněte na <em>Zkontrolovat tabulku</em>.</li>
  <li>Web ukáže, kolik našel pohledávek a plateb, ke kolika jednotkám je přiřadí, které variabilní symboly nezná a které řádky mají chybu (s číslem řádku a důvodem). Řádky s chybou se neuloží, ostatní ano.</li>
  <li>Klikněte na <em>Uložit doklady</em>.</li>
</ol>
<?= help_fig('tabulka-1-nahled.jpg', 'Náhled tabulky: počty dokladů, neznámý variabilní symbol a řádek s chybou.') ?>
<p>Tabulku můžete nahrávat opakovaně, třeba jednou měsíčně. Doklady se stejným číslem se přepíšou, nic se nezdvojí.</p>

<h2>Kniha pohledávek domu</h2>
<p>Na stránce <strong>Platby na jednotku</strong> otevřete <em>Kniha pohledávek domu</em>. U každé jednotky vidíte, kolik zbývá uhradit, kolik z toho je po splatnosti a jak staré dluhy jsou (do 30 dnů, 31–90 dnů, přes 90 dnů). Nejvyšší dluh po splatnosti je nahoře. Přehled jde stáhnout jako tabulku nebo vytisknout pro schůzi výboru; klepnutím na jednotku otevřete její knihu.</p>
<?= help_fig('tabulka-2-dum.jpg', 'Kniha pohledávek domu: dluh po splatnosti podle stáří.') ?>

<h2>Co uvidí vlastník</h2>
<p>V části <strong>Platby a zálohy</strong> u svého bytu předpis po položkách a poslední pohledávky; odkaz <em>Celá kniha pohledávek po letech</em> otevře všechny doklady za zvolený rok, neuhrazené z dřívějších let a přijaté platby. Každý vidí jen své jednotky.</p>
<?= help_fig('tabulka-3-vlastnik.jpg', 'Kniha pohledávek jednotky u vlastníka.') ?>
