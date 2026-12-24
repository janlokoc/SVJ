<p>Výbor má na webu <strong>jeden seznam toho, co čeká</strong>: stránku <a href="<?= url('/admin/autopilot') ?>">Co je potřeba</a>. Přehled administrace z ní ukáže pět nejnaléhavějších věcí, zvonek v horní liště (na telefonu číslo u položky <strong>Přehled</strong> ve spodní liště) ty po termínu a na tento týden a <strong>Rok výboru</strong> totéž na časové ose. Všechna tato místa údaje <strong>jen čtou</strong> – berou je z toho, co už na webu máte (revize, závady, faktury, úkoly, shromáždění…). Sama nic neodesílají, neukládají ani nemění.</p>
<p>Kde přesně co čeká, poznáte i v <strong>menu</strong>: u každé stránky, na které je něco k vyřízení, je číslo. U Přehledu je jejich součet.</p>

<h2>Přehled: rychlé akce a Co čeká</h2>
<p>Úvodní stránka administrace začíná <strong>rychlými akcemi</strong> (nová aktualita, zpráva e-mailem, nahrát dokument, přidat obyvatele, stáhnout zálohu); na telefonu je nahrazuje tlačítko <strong>+</strong> ve spodní liště. Pod nimi je rámeček <strong>Co čeká</strong>:</p>
<ul>
  <li>Zobrazí se nejvýš <strong>pět položek</strong>, nejnaléhavější první: nejdřív věci <strong>po termínu</strong>, pak s termínem <strong>tento týden</strong> (do 7 dnů), a zbývá-li místo, i ty, které přijdou <strong>brzy</strong>.</li>
  <li>U každé položky je název (klepnutím otevřete místo, kde se věc řeší), krátké vysvětlení, stav a termín.</li>
  <li>Tlačítko <em>Vše v Co je potřeba</em> ukazuje v závorce počet všech položek; je-li jich víc než pět, vedle stojí „a dalších …“.</li>
  <li>Když nic nečeká, uvidíte „Nic nečeká – výbor má hotovo.“</li>
</ul>
<p>Barva tečky u položky: červená = <strong>Po termínu</strong>, oranžová = <strong>Tento týden</strong> nebo <strong>Brzy</strong>. Když nic nečeká, je u věty zelená tečka.</p>
<?= help_fig('kokpit-1-prehled.jpg', 'Přehled administrace: rychlé akce a Co čeká s pěti nejnaléhavějšími položkami.') ?>
<p>Pod rámečkem je <strong>stav domu v číslech</strong> (závady, nedoplatky, faktury, revize, grafy plateb, výdajů a spotřeby). Co už je v rámečku Co čeká, se v číslech neopakuje – je-li například mezi pěti položkami faktura po splatnosti, ukazatel Neuhrazené faktury se nezobrazí.</p>

<h2>Stránka Co je potřeba</h2>
<p>Na stránce Co je potřeba jsou všechny položky, rozdělené na Po termínu, Tento týden a Brzy. Nahoře jsou záložky <strong>Co je potřeba</strong>, <strong>Rok výboru</strong> a <strong>Statistiky správy</strong>; na telefonu je otevře šipka u nadpisu. Pod seznamem jsou ještě:</p>
<ul>
  <li><strong>Nastavení webu</strong> – dokud nemáte hotové nebo přeskočené všechny kroky průvodce nastavením, je tu přehled, kolik kroků je hotovo, nejvýš pět čekajících kroků a tlačítko <em>Celý průvodce nastavením</em>. Až budou všechny kroky hotové, tato část zmizí.</li>
  <li><strong>Co web hlídá za Vás</strong> – řádek rozbalíte klepnutím.</li>
  <li><strong>Nastavení upozornění</strong> – týdenní e-mail správcům, měsíční doporučení od AI a další volby.</li>
</ul>

<h2>Co web hlídá za Vás</h2>
<p>Seznam <strong>Co web hlídá za Vás</strong> vypíše všechno, co web umí hlídat – revize, nálezy z revizí, závady, faktury, smlouvy, nedoplatky, vyúčtování služeb, shromáždění a účetní závěrka, neobvyklá spotřeba vody, úkoly a schůze výboru a další. U každého řádku je jeden ze čtyř stavů:</p>
<ul>
  <li><strong>hlídá</strong> – zelená tečka a popis, co přesně web sleduje (například „termíny do 30 dní a po termínu“),</li>
  <li><strong>není ve Vaší edici</strong> – funkce je v jiné edici, než jakou dům má,</li>
  <li><strong>vypnuto</strong> – příslušná sekce webu je vypnutá, nebo webu chybí údaj, podle kterého by hlídal (například nevyplněný profil domu nebo datum v pasportu domu),</li>
  <li><strong>netýká se Vašeho domu</strong> – v profilu domu jste uvedli, že se Vás věc netýká (hlášení o odměnách výboru, když je společenství nevyplácí).</li>
</ul>
<p>Stavy, které web nehlídá, mají prázdnou tečku. Pod seznamem je odkaz na profil domu a věta o týdenním e-mailu správcům (zda je zapnutý).</p>

<h2>Zvonek v horní liště</h2>
<p>V horní liště administrace je odkaz <strong>Upozornění</strong> se zvonkem. Je vidět na všech stránkách administrace, takže o naléhavých věcech víte, i když zrovna nejste na úvodní stránce.</p>
<ul>
  <li>Číslo u zvonku je počet věcí po termínu a s termínem tento týden (věci, které přijdou až brzy, nepočítá). Je červené, když je aspoň jedna po termínu, jinak oranžové. Když nic nečeká, číslo se nezobrazí.</li>
  <li>Klepnutím se otevře rámeček <em>Čeká na výbor</em> s nejvýš <strong>pěti položkami</strong> (název, stav Po termínu nebo Tento týden a termín). Klepnutím na položku otevřete místo, kde se řeší.</li>
  <li>Dole je odkaz <em>Vše, co je potřeba</em> s počtem všech položek; je-li naléhavých víc než pět, začíná slovy „A dalších …“. Vede na stránku Co je potřeba.</li>
  <li>Rámeček zavřete klepnutím mimo něj nebo klávesou Esc.</li>
</ul>
<?= help_fig('kokpit-2-zvonek.jpg', 'Rámeček zvonku: nejvýš pět naléhavých položek a odkaz na Co je potřeba.') ?>
<p class="hint">Na úvodní stránce administrace a na stránce Co je potřeba se číslo přepočítá hned. Na ostatních stránkách si ho web nejvýš 3 minuty pamatuje, takže se po vyřízení věci může změnit s malým zpožděním.</p>

<h2>Rok výboru na časové ose</h2>
<p>Záložkou <strong>Rok výboru</strong> na stránce Co je potřeba otevřete jeden pohled na celý rok. Web na něj skládá to, co už má: úkoly s termínem, povinnosti z ročního kalendáře, revize, shromáždění, měsíční hlášení o odměnách výboru (je-li zapnuté) a z pasportu domu konec platnosti energetického průkazu a výročí pojištění. Stránka je ve všech edicích, i ve Zdarma.</p>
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
<p class="callout">Údaje na snímcích jsou smyšlené. Co čeká, zvonek i Rok výboru jsou jen přehled: web sám nic neodesílá vlastníkům ani dodavatelům, neplatí a nerozhoduje – vše potvrzuje výbor.</p>
