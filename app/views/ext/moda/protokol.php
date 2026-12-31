<?php /* Veřejný protokol o zkoušce zabezpečení ukázky z 31. 12. 2026 (/bezpecnost/protokol). Kdo ji provedl a co nepokryla, musí zůstat vidět:
nejde o penetrační test provozu, audit ani certifikaci. Podrobnosti užitečné útočníkovi (adresy, čísla záznamů) sem nepatří. */ ?>
<div class="wrap page narrow">
  <header class="page-head"><h1>Protokol o zkoušce zabezpečení</h1>
    <p class="lead">Omezená zkouška ukázkového webu zvenku, 31. prosince 2026. Provedl ji AI nástroj ChatGPT na naše zadání.</p></header>
  <section class="card">
    <h2>Výsledek</h2>
    <p><strong>V dokončených kontrolách se neukázala žádná kritická zranitelnost.</strong> Zkouška není úplný penetrační test provozu, audit ani certifikace a neprovedla ji odborná firma.</p>
  </section>
  <section class="card">
    <h2>Co se zkoušelo a jak to dopadlo</h2>
    <ul>
      <li><strong>Přístupová práva:</strong> 27 pokusů otevřít stránku nebo dokument bez oprávnění, jako nepřihlášený návštěvník, vlastník a nájemník. Web odmítl všechny.</li>
      <li><strong>Přihlášení:</strong> po odhlášení staré přihlášení neplatí a při změně role vznikne nové. Přihlašovací cookie má zapnuté ochrany prohlížeče.</li>
      <li><strong>Formuláře:</strong> přihlášení do ukázky bez bezpečnostního tokenu neprošlo. Vyhledávání zobrazilo zvláštní znaky bezpečně.</li>
      <li><strong>Spojení:</strong> HTTPS s platným certifikátem, automatické přepnutí na šifrovanou adresu a ochranné hlavičky na webu služby i v ukázce.</li>
      <li><strong>Doporučení k nápravě:</strong> neveřejný dokument si prohlížeč směl hodinu pamatovat. Únik to nebyl, na společném počítači to ale vadit může.</li>
      <li><strong>Nedokončeno:</strong> dvě kontroly skončily časovým limitem, několik dalších pak už neproběhlo.</li>
    </ul>
  </section>
  <section class="card">
    <h2>Co jsme po zkoušce udělali</h2>
    <ul>
      <li><strong>Neveřejné soubory se do prohlížeče neukládají.</strong> Platí to pro dokumenty, přílohy i fotky jen pro obyvatele. Po odhlášení je web znovu nevydá.</li>
      <li><strong>Vyzkoušeli jsme oddělení domů.</strong> Na dvou smyšlených domech přihlášení, klíče ani odkazy z jednoho domu v druhém nic neotevřely a nic nezměnily. Uvnitř domu se vlastník ani nájemník nedostal k cizím souborům, hlasům, odečtům a platbám.</li>
      <li><strong>Kontrola se opakuje sama.</strong> Oddělení domů i ukládání souborů ověřuje automatický test před každým nasazením nové verze.</li>
      <li><strong>Nedokončené kontroly jsme zopakovali.</strong> Obě stránky odpověděly do jedné sekundy a nájemníka do administrace nepustily. Příčinu původního zdržení se doložit nepodařilo.</li>
    </ul>
  </section>
  <section class="card">
    <h2>Co zkouška nepokryla</h2>
    <ul>
      <li>Weby skutečných domů. Zkoušela se jen ukázka se smyšlenými údaji, na webu služby jen spojení a hlavičky.</li>
      <li>Nastavení serverů hostingu, všechny verze šifrování a odolnost proti zahlcení.</li>
      <li>Úplnou kontrolu všech formulářů a nahrávání souborů.</li>
      <li>Posouzení odbornou bezpečnostní firmou. To zatím neproběhlo.</li>
    </ul>
  </section>
  <p class="muted">Zpět na <a href="<?= url('/bezpecnost') ?>">Bezpečnost a ochrana dat</a>. Našli jste problém? <a href="<?= url('/bezpecnost') ?>#nahlasit">Napište nám</a>.</p>
</div>
