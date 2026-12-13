<p><strong>Kokpit výboru</strong> je horní část úvodní stránky administrace. Na jednom místě ukáže, co na výbor čeká, jak jsou na tom jednotlivé oblasti správy domu a co web hlídá sám. Kokpit, zvonek v horní liště i stránka <strong>Rok výboru</strong> údaje <strong>jen čtou</strong> – berou je ze stránky <a href="<?= url('/admin/autopilot') ?>">Co je potřeba</a> a z toho, co už na webu máte (úkoly, revize, shromáždění). Sami nic neodesílají, neukládají ani nemění; nic se v nich nenastavuje.</p>

<h2>Čeká na Vás</h2>
<p>První rámeček vypíše věci, které jsou <strong>po termínu</strong> nebo mají termín <strong>tento týden</strong> (do 7 dnů). To, co se teprve blíží, tu není – najdete to na stránce Co je potřeba.</p>
<ul>
  <li>Zobrazí se nejvýš <strong>šest položek</strong>, nejnaléhavější první. Je-li jich víc, pod seznamem stojí „A dalších …“ s odkazem na Co je potřeba.</li>
  <li>U každé položky je název (klepnutím otevřete místo, kde se věc řeší), krátké vysvětlení, stav a termín.</li>
  <li>Odkaz <em>Vše, co je potřeba</em> vpravo nahoře ukazuje v závorce počet všech položek včetně těch, které se teprve blíží.</li>
  <li>Když nic nespěchá, uvidíte „Tento týden nic nehoří.“ a případně počet věcí, které se blíží v příštích 30 dnech.</li>
</ul>
<?= help_fig('kokpit-1-prehled.jpg', 'Kokpit výboru: Čeká na Vás a čtyři oblasti se semaforem.') ?>

<h2>Čtyři oblasti a barvy semaforu</h2>
<p>Pod seznamem jsou čtyři karty: <strong>Finance</strong>, <strong>Technická správa</strong>, <strong>Rozhodování</strong> a <strong>Lidé a jednotky</strong>. Každá položka ze stránky Co je potřeba patří právě do jedné z nich – například faktury, nedoplatky a vyúčtování do Financí, revize, závady a smlouvy do Technické správy, úkoly, schůze výboru a shromáždění do Rozhodování, žádosti obyvatel do Lidí a jednotek.</p>
<p>Barva a nápis na kartě odpovídají nejnaléhavější položce v oblasti:</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Barva</th><th>Nápis</th><th>Co znamená</th></tr></thead><tbody>
  <tr><td>Červená</td><td><strong>Po termínu</strong></td><td>Aspoň jedna věc v oblasti má termín za sebou.</td></tr>
  <tr><td>Oranžová</td><td><strong>Tento týden</strong></td><td>Termín je do 7 dnů.</td></tr>
  <tr><td>Oranžová</td><td><strong>Brzy</strong></td><td>Termín se blíží, ale ne tento týden.</td></tr>
  <tr><td>Zelená</td><td><strong>V pořádku</strong></td><td>V oblasti teď web nic k řešení nevidí („Nic k řešení.“).</td></tr>
</tbody></table></div>
<p>Na kartě je název nejnaléhavější položky a případně „a další …“ s počtem ostatních. Klepnutím na kartu otevřete místo, kde se tato položka řeší; karta bez položek otevře příslušnou část administrace.</p>
<p class="hint">Zelená znamená, že web v oblasti nic k řešení nenašel mezi věcmi, které hlídá. Co nehlídá (viz níže), na kartě neuvidíte.</p>

<h2>Co web hlídá za Vás</h2>
<p>Řádek <strong>Co web hlídá za Vás</strong> pod kartami rozbalíte klepnutím. Je to seznam všeho, co web umí hlídat – revize, nálezy z revizí, závady, faktury, smlouvy, nedoplatky, vyúčtování služeb, shromáždění a účetní závěrka, neobvyklá spotřeba vody, úkoly a schůze výboru a další. U každého řádku je jeden ze čtyř stavů:</p>
<ul>
  <li><strong>hlídá</strong> – zelená tečka a popis, co přesně web sleduje (například „termíny do 30 dní a po termínu“),</li>
  <li><strong>není ve Vaší edici</strong> – funkce je v jiné edici, než jakou dům má,</li>
  <li><strong>vypnuto</strong> – příslušná sekce webu je vypnutá, nebo webu chybí údaj, podle kterého by hlídal (například nevyplněný profil domu nebo datum v pasportu domu),</li>
  <li><strong>netýká se Vašeho domu</strong> – v profilu domu jste uvedli, že se Vás věc netýká (hlášení o odměnách výboru, když je společenství nevyplácí).</li>
</ul>
<p>Stavy, které web nehlídá, mají prázdnou tečku. Pod seznamem je odkaz na profil domu, věta o týdenním e-mailu správcům (zda je zapnutý) a odkaz <em>Nastavení a roční kalendář povinností</em> na stránku Co je potřeba – tam se hlídání nastavuje, v kokpitu ne.</p>

<h2>Zvonek v horní liště</h2>
<p>V horní liště administrace je odkaz <strong>Upozornění</strong> se zvonkem. Je vidět na všech stránkách administrace, takže o naléhavých věcech víte, i když zrovna nejste na úvodní stránce.</p>
<ul>
  <li>Číslo u zvonku je počet věcí po termínu a s termínem tento týden – stejných, jaké počítá rámeček Čeká na Vás. Je červené, když je aspoň jedna po termínu, jinak oranžové. Když nic nečeká, číslo se nezobrazí.</li>
  <li>Klepnutím se otevře rámeček <em>Čeká na výbor</em> s nejvýš <strong>pěti položkami</strong> (název, stav Po termínu nebo Tento týden a termín). Klepnutím na položku otevřete místo, kde se řeší.</li>
  <li>Dole je odkaz <em>Vše, co je potřeba</em> s počtem všech položek; je-li naléhavých víc než pět, začíná slovy „A dalších …“. Vede na stránku Co je potřeba.</li>
  <li>Rámeček zavřete klepnutím mimo něj nebo klávesou Esc.</li>
</ul>
<?= help_fig('kokpit-2-zvonek.jpg', 'Rámeček zvonku: nejvýš pět naléhavých položek a odkaz na Co je potřeba.') ?>
<p class="hint">Na úvodní stránce administrace a na stránce Co je potřeba se číslo přepočítá hned. Na ostatních stránkách si ho web nejvýš 3 minuty pamatuje, takže se po vyřízení věci může změnit s malým zpožděním.</p>

<h2>Rok výboru na časové ose</h2>
<p>Tlačítkem <strong>Rok výboru na časové ose</strong> pod kokpitem (je i na stránce Co je potřeba) otevřete jeden pohled na celý rok. Web na něj skládá to, co už má: úkoly s termínem, povinnosti z ročního kalendáře, revize, shromáždění, měsíční hlášení o odměnách výboru (je-li zapnuté) a z pasportu domu konec platnosti energetického průkazu a výročí pojištění. Stránka patří k funkci Autopilot výboru (od edice Standard).</p>
<?= help_fig('kokpit-3-rok.jpg', 'Rok výboru: tečky na ose podle data a stavu, pod osou seznam po měsících.') ?>
<ul>
  <li><strong>Osa</strong> – každá tečka je jedna položka, umístěná podle data. Položky se stejným nebo blízkým datem se skládají nad sebe. Svislá čárka s nápisem „dnes“ ukazuje dnešní den. Po najetí myší na tečku se zobrazí datum, název a stav.</li>
  <li><strong>Klepnutí na tečku</strong> přeskočí na tuto položku v seznamu pod osou; klepnutí na zkratku měsíce přeskočí na daný měsíc.</li>
  <li><strong>Seznam po měsících</strong> – u každé položky je datum, druh (Úkol, Revize, Shromáždění, Roční povinnost…) a stav. Klepnutím na název otevřete místo, kde se věc řeší. Aktuální měsíc má štítek „teď“.</li>
  <li>Tlačítky nad osou přejdete na předchozí nebo další rok a zpět na letošek.</li>
</ul>
<p>Barva tečky říká stav:</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Barva</th><th>Stav</th><th>Co znamená</th></tr></thead><tbody>
  <tr><td>Zelená</td><td><strong>Hotovo</strong></td><td>Splněný úkol nebo provedená revize. Zeleně jsou i věci, které už proběhly (například shromáždění) – v seznamu mají stav „Proběhlo“ a v počtech nad osou se sčítají s Hotovo.</td></tr>
  <tr><td>Oranžová</td><td><strong>Plánováno</strong></td><td>Termín je teprve před Vámi.</td></tr>
  <tr><td>Červená</td><td><strong>Po termínu</strong></td><td>Termín uplynul a věc není hotová.</td></tr>
  <tr><td>Prázdná tečka</td><td><strong>Nehlídá se</strong></td><td>Povinnost z ročního kalendáře, kterou jste nezaložili jako úkol. Web ji nepřipomene, dokud ji jako úkol z ročního kalendáře nezaložíte.</td></tr>
</tbody></table></div>
<p class="callout">Údaje na snímcích jsou smyšlené. Kokpit, zvonek i Rok výboru jsou jen přehled: web sám nic neodesílá vlastníkům ani dodavatelům, neplatí a nerozhoduje – vše potvrzuje výbor.</p>
