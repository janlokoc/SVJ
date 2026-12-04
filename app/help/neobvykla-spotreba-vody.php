<p>Z odečtů vodoměrů web pozná neobvykle vysokou spotřebu vody v jednotce – typicky protékající splachovač, kapající kohoutek nebo prasklé potrubí – a upozorní vlastníka jednotky i správce webu. Funkce potřebuje odečty, které na web chodí často (ideálně dálkové odečty od odečtové firmy, viz <a href="<?= url('/admin/napoveda/odecty-api') ?>">Dálkové odečty: příjem dat</a>); z ročního odečtu nic nepozná.</p>

<h2>1. Jaké pravidlo web používá</h2>
<ol>
  <li>U každého vodoměru studené a teplé vody (zvlášť podle jednotky a čísla vodoměru) web vezme po sobě jdoucí odečty a pro každý úsek mezi dvěma odečty spočítá <strong>průměrnou spotřebu za den</strong> (rozdíl stavů děleno počtem dní). Když stav klesne (výměna vodoměru), počítá se úsek jako nulová spotřeba.</li>
  <li><strong>Nejnovější úsek</strong> porovná s <strong>mediánem</strong> (prostřední hodnotou) denní spotřeby předchozích úseků, které skončily v posledních 30 dnech před jeho začátkem. Když jsou takové úseky méně než 3 (odečty chodí jen jednou za měsíc), vezme medián posledních 6 předchozích úseků.</li>
  <li>Upozorní, když je denní spotřeba v nejnovějším úseku <strong>zároveň</strong>
    <ul>
      <li>aspoň <strong>3× vyšší</strong> než medián (násobek lze změnit, 1,5 až 20), a</li>
      <li>aspoň <strong>0,3 m³ (300 litrů) za den</strong> (lze změnit, nejvýš 50 m³).</li>
    </ul>
    Druhá podmínka zabrání upozorněním na drobné výkyvy; díky ní se trvale protékající voda pozná i v prázdném bytě, kde je medián nulový.</li>
  <li>Potřeba je aspoň <strong>5 odečtů</strong> jednoho vodoměru (nejnovější úsek a aspoň 3 předchozí). Při menším počtu web nic neposuzuje.</li>
  <li>Kontrola běží <strong>jednou denně</strong> u vodoměrů, které mají odečet z posledních 7 dní. Každý úsek se ohlásí <strong>jen jednou</strong>.</li>
</ol>
<p class="callout">Příklad z ověření: vodoměr měl 40 dní spotřebu 0,1 m³ za den, v posledním úseku 0,75 m³ za den → upozornění. Jiný vodoměr měl 0,05 m³ a pak 0,25 m³ za den – je to 5× víc, ale méně než 0,3 m³ za den → bez upozornění. Třetí měl 0,2 m³ a pak 0,5 m³ za den – víc než 0,3 m³, ale jen 2,5× víc → bez upozornění.</p>

<h2>2. Kde se nastavuje</h2>
<p>V administraci otevřete <strong>Provoz domu → Odečty a vyúčtování</strong> a nahoře klikněte na <strong>Neobvyklá spotřeba</strong>. Tam je pravidlo popsané i s aktuálními hodnotami a pod ním <strong>Nastavení</strong>:</p>
<ul>
  <li><strong>Hlídat neobvyklou spotřebu vody</strong> – vypnutím se kontrola zastaví úplně.</li>
  <li><strong>Kolikrát víc než obvykle</strong> a <strong>Nejméně m³ za den</strong> – obě podmínky z bodu 1. Desetinná čísla pište s čárkou (např. 0,3).</li>
  <li><strong>Upozornit i vlastníka jednotky</strong> – vypnutím půjde upozornění jen správcům webu.</li>
</ul>
<?= help_fig('spotreba-1-nastaveni.jpg', 'Pravidlo a nastavení prahu.') ?>
<p>Hlídání je ve výchozím stavu zapnuté (3× víc než obvykle a aspoň 0,3 m³ za den, s upozorněním vlastníka). Hlídání je v edicích Standard a Premium; odečty a měsíční spotřeba jsou ve všech edicích.</p>

<h2>3. Kdo dostane upozornění</h2>
<ul>
  <li><strong>Vlastník jednotky</strong> dostane e-mail s obdobím, průměrnou a obvyklou spotřebou a doporučením zkontrolovat byt – jen když má na webu aktivní účet (nastavené heslo), je u jednotky veden jako vlastník a v Můj účet má zapnuté zprávy e-mailem. Má-li zapnutá upozornění do telefonu, pošle mu web i krátké upozornění na displej (tuto část ověřovací běh nezkoušel). Nájemník jednotky upozornění nedostává.</li>
  <li><strong>Správci webu</strong> dostanou souhrnný e-mail vždy – i s poznámkou, zda vlastník upozornění dostal.</li>
</ul>
<p>Všechna upozornění najdete na stejné stránce v tabulce <strong>Poslední upozornění</strong> (jednotka, vodoměr, období, spotřeba za den, obvyklá spotřeba a zda byl vlastník upozorněn).</p>
<?= help_fig('spotreba-2-upozorneni.jpg', 'Poslední upozornění: vlastník dostal e-mail.') ?>
<p class="callout">Upozornění je jen signál – vysoká spotřeba může mít i běžný důvod (návštěva, napouštění bazénu). Vlastníkovi to e-mail výslovně uvádí.</p>
