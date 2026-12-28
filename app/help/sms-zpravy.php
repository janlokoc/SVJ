<p>Při havárii, odstávce vody nebo uzavřeném vchodu se vyplatí, aby se to vlastníci dozvěděli hned – i ti, kdo e-maily nečtou. Web jim pošle zprávu jako <strong>SMS na mobil</strong>, který mají vyplněný ve svém účtu.</p>

<h2>1. Kolik to stojí a z čeho se platí</h2>
<ul>
  <li>Jedna SMS stojí <strong>1,50 Kč<?= bez_dph() ?></strong> a platí se z <strong>kreditu služeb</strong> domu (Administrace → Kredit služeb).</li>
  <li>Edice Premium má <strong>100 SMS ročně v ceně</strong> – čerpají se jako první, teprve potom se platí z kreditu.</li>
  <li>V části <strong>Placení</strong> na stránce SMS zprávy vidíte, kolik SMS teď můžete poslat (SMS v ceně edice a zůstatek kreditu).</li>
</ul>
<?php if (shop_shown()): ?><p>Kredit dobijete na stránce <strong>Kredit služeb</strong>: zvolte částku a klikněte na <strong>Objednat dobití</strong>. Dostanete zálohovou fakturu s QR kódem; po zaplacení klikněte na <strong>Platbu jsem odeslal(a)</strong>. Kredit se připíše, jakmile provozovatel platbu potvrdí, a platí 24 měsíců od dobití.</p><?php else: ?><p><?= e(SHOP_NOTE) ?></p><?php endif ?>

<h2>2. Napište zprávu a podívejte se na náhled</h2>
<ol>
  <li>Do pole <strong>Text zprávy</strong> napište krátké sdělení a na konec připište, kdo ho posílá (např. „Výbor SVJ Zahradní 12“).</li>
  <li>Nechte zaškrtnuté <strong>Odstranit diakritiku</strong>: zpráva bez háčků a čárek se vejde do 160 znaků, s nimi jen do 70 – a delší zpráva se rozdělí na více SMS, z nichž se každá platí.</li>
  <li>Klikněte na <strong>Náhled a cena</strong>. Uvidíte text tak, jak odejde, počet SMS na jednoho příjemce, počet příjemců a celkovou cenu<?= bez_dph() ?>.</li>
</ol>
<?= help_fig('sms-1-nahled.jpg', 'Náhled: text bez diakritiky, 1 SMS na příjemce a cena pro 4 vlastníky.') ?>

<h2>3. Odešlete</h2>
<p>Tlačítkem <strong>Odeslat … vlastníkům</strong> zprávu pošlete. Pokud by kredit nestačil na všechny příjemce, web odeslání nenabídne<?= shop_shown() ? ' a u náhledu nabídne <strong>Dobít kredit</strong>' : '' ?>. Za zprávu, kterou brána odmítne, se peníze do kreditu vrátí. Přehled odeslaných zpráv je dole na stránce.</p>

<h2>Dobré vědět</h2>
<ul>
  <li><strong>Komu SMS přijde:</strong> vlastníkům s aktivním účtem na webu, kteří mají vyplněný mobil (české nebo slovenské číslo). Pevné linky a neplatná čísla web vynechá a napíše, kolik jich je – opravíte je v části Uživatelé.</li>
  <li><strong>Odpověď</strong> na SMS na web nepřijde. Pro delší sdělení pošlete e-mail nebo oznámení a SMS použijte jen jako upozornění.</li>
  <li>SMS posílá web přes smluvní SMS bránu provozovatele služby; čísla vlastníků se jí předávají jen kvůli doručení zprávy.</li>
</ul>
<p class="hint">Doručení SMS do skutečného telefonu ověřovací běh nezkouší – nesmí posílat skutečné SMS. Zprávy v něm přijala zkušební brána se stejným rozhraním, jaké má smluvní brána; ověřeno je vše na straně webu (cena, kredit, příjemci, odeslání a vrácení peněz).</p>
