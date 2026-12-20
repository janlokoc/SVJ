<?php /* Průvodce: odečtová firma a měsíční data o spotřebě (ověřeno 20. 12. 2026 podle zákona č. 67/2013 Sb. ve znění od 1. 1. 2027, vyhlášky č. 269/2015 Sb. a výkladu MMR). */
$firmaText = "Věc: Měsíční data o spotřebě tepla a teplé vody – [název společenství], [adresa domu]\n\n"
    . "Dobrý den,\n\n"
    . "jako poskytovatel služeb musí naše společenství podle § 8a zákona č. 67/2013 Sb. doručovat vlastníkům jednotek informaci o zjištěné spotřebě tepla a o spotřebě společně připravované teplé vody za každý kalendářní měsíc, a to do konce následujícího kalendářního měsíce.\n\n"
    . "Prosíme Vás proto o:\n"
    . "1. potvrzení, která měřidla a indikátory v domě jsou dálkově odečitatelné a nastavené na odečet alespoň jednou měsíčně, a doložení technickou dokumentací (u přístrojů instalovaných před 1. 1. 2022);\n"
    . "2. zasílání dat za každý kalendářní měsíc nejpozději do [den] dne následujícího měsíce;\n"
    . "3. data po jednotkách a měřidlech: označení jednotky, číslo měřidla, druh (teplo, indikátor topných nákladů, teplá voda), stav nebo spotřebu za měsíc a datum odečtu; u tepla hodnoty upravené korekcemi a výpočtovými metodami, které používáte při rozúčtování;\n"
    . "4. formát [CSV / automatický přenos na adresu, kterou Vám sdělíme];\n"
    . "5. sdělení, zda je tato služba součástí naší smlouvy, případně za jakou cenu.\n\n"
    . "Data za [měsíc] zatím nemáme. Prosíme o jejich zaslání do [datum].\n\n"
    . "Děkujeme\n[jméno], za výbor [název společenství]";
?>
<h2>Kdo za měsíční informaci odpovídá</h2>
<p>Povinnost doručovat vlastníkům informaci o spotřebě má <strong>poskytovatel služeb</strong>, v domě se společenstvím tedy <strong>společenství vlastníků</strong> (§ 2 odst. 1 písm. a) bod 2 a § 8a odst. 1 a 2). Odečtová firma je jen dodavatel, se kterým má společenství smlouvu. Když data nepošle, povinnost vůči vlastníkům se tím nemění – proto je dobré firmu řídit, ne na ni čekat.</p>
<p>Také odečty měřidel u příjemců služeb podle vyhlášky č. 269/2015 Sb. provádí poskytovatel služeb (u tepla § 3 odst. 4, u teplé vody § 4 odst. 2 vyhlášky); firma je dělá za společenství.</p>

<h2>Do kdy data potřebujete</h2>
<ul>
  <li>Nerozhodne-li společenství jinak, poskytuje se informace za <strong>kalendářní měsíc</strong> a doručuje se <strong>do konce následujícího kalendářního měsíce</strong> (§ 8a odst. 1 a 2). Informaci za leden tedy vlastníci musí mít do konce února.</li>
  <li>Společenství může rozhodnout o jiné lhůtě, ale ne pozdější než <strong>25 pracovních dnů</strong> od konce období. Kdo o tom rozhoduje, zda shromáždění, nebo výbor, zkontrolujte ve stanovách.</li>
  <li>Informaci o spotřebě tepla není nutné doručovat za období, kdy teplo nebylo dodáváno (§ 8a odst. 3).</li>
</ul>
<p>Data od firmy proto potřebujete s rezervou několika dnů – na kontrolu, zveřejnění a upozornění vlastníků.</p>

<h2>Nejdřív zjistěte, proč data nechodí</h2>
<ol>
  <li><strong>Jsou měřidla opravdu dálkově odečitatelná?</strong> Od 1. 1. 2027 je dálkově odečitatelné takové měřidlo nebo zařízení pro rozdělování nákladů na vytápění, k jehož odečtu není nutný přístup do bytů. Přístroj instalovaný před 1. 1. 2022, který není nastaven na dálkový odečet alespoň jednou měsíčně, se za dálkově odečitatelný nepovažuje; prokazuje se to jeho technickou dokumentací (§ 2 odst. 2 až 4).</li>
  <li><strong>Mají měřidla dálkový odečet mít?</strong> Podle § 7 odst. 11 zákona č. 406/2000 Sb. musí být stávající místa osazená měřidly a přístroji registrujícími dodávku tepelné energie osazena dálkově odečitatelnými přístroji <strong>do 1. ledna 2027</strong>. Pokud v domě takové přístroje zatím nejsou, nejde jen o data, ale o výměnu měřidel – viz článek <a href="<?= url('/pruvodce/dalkove-odecty-kontrola-a-pokuty') ?>">Dálkové odečty a měsíční informace o spotřebě: kdo kontroluje a co hrozí</a>.</li>
  <li><strong>Je měsíční předávání dat ve smlouvě?</strong> Projděte smlouvu s odečtovou firmou: zda zahrnuje měsíční data, v jaké podobě, do kdy a za jakou cenu. Pokud ne, jde o změnu smlouvy, o které rozhoduje orgán určený stanovami.</li>
  <li><strong>Chybí data jen u některých bytů?</strong> Často jde o vybitou baterii, vadný nebo vyměněný přístroj nebo jednotku, kam se technik nedostal. Firmu požádejte o seznam měřidel, ze kterých data nepřišla, a o termín nápravy.</li>
</ol>

<h2>Co si od firmy vyžádat</h2>
<ul>
  <li><strong>Data po jednotkách a měřidlech</strong> za každý kalendářní měsíc: označení jednotky, číslo měřidla, druh, stav nebo spotřebu a datum odečtu.</li>
  <li><strong>U tepla hodnoty upravené korekcemi.</strong> Zákon za zjištěnou spotřebu tepla považuje rozdíl odečtů na konci a na začátku období <strong>upravený korekcemi a výpočtovými metodami</strong>, které se používají při rozúčtování (§ 2 odst. 1 písm. h). Holá čísla z indikátorů bez korekcí tomu nemusí odpovídat; zeptejte se firmy, co přesně dodává.</li>
  <li><strong>Pevný termín</strong> dodání v každém měsíci a <strong>strojově čitelný formát</strong> (CSV nebo automatický přenos), aby se data nemusela přepisovat ručně.</li>
  <li><strong>Doložení technickou dokumentací</strong>, že přístroje instalované před 1. 1. 2022 jsou nastavené na odečet alespoň jednou měsíčně.</li>
</ul>
<p>Náklady na poskytování měsíčních informací <strong>nelze zahrnout do nákladů na služby</strong> (§ 8a odst. 4), tedy do vyúčtování tepla a teplé vody. Podle výkladu Ministerstva pro místní rozvoj patří do nákladů spojených se správou domu.</p>

<h2>Vzor žádosti odečtové firmě</h2>
<div class="card card-soft">
  <label for="vzor-firma">Text žádosti – doplňte údaje v hranatých závorkách</label>
  <textarea id="vzor-firma" rows="16" readonly data-select-all><?= e($firmaText) ?></textarea>
  <p class="actions"><button class="btn btn-small" type="button" data-copy="<?= e($firmaText) ?>">Zkopírovat text</button></p>
</div>
<p>Žádost pošlete písemně (e-mailem nebo datovou schránkou) a uložte si ji i s odpovědí. Kdyby vlastník později namítal, že informaci nedostal včas, doložíte, co výbor udělal.</p>

<h2>Když data nepřijdou ani po urgenci</h2>
<ol>
  <li>Urgujte znovu písemně s konkrétním termínem a odkazem na smlouvu.</li>
  <li>Jakmile data přijdou, informaci vlastníkům doručte hned – i se zpožděním je to lepší než vůbec.</li>
  <li>Vlastníky stručně informujte, za který měsíc informace chybí a proč.</li>
  <li>Pokud firma neplní smlouvu opakovaně, zvažte výpověď nebo jiného dodavatele. Postup se řídí smlouvou a stanovami; u sporu se vyplatí porada s právníkem.</li>
</ol>
<p>Proč na tom záleží: za nesplnění povinnosti podle zákona o službách může vlastník po společenství žádat pokutu podle § 13. Podrobnosti v článku <a href="<?= url('/pruvodce/dalkove-odecty-kontrola-a-pokuty') ?>">Dálkové odečty a měsíční informace o spotřebě: kdo kontroluje a co hrozí</a>. Co informace obsahuje a jak často se poskytuje, shrnuje článek <a href="<?= url('/pruvodce/informace-o-spotrebe-tepla-a-vody') ?>">Měsíční informace o spotřebě tepla a teplé vody od 1. 1. 2027</a>, text pro vlastníky najdete ve <a href="<?= url('/pruvodce/vzor-oznameni-o-informaci-o-spotrebe') ?>">vzoru oznámení</a>.</p>
<p class="muted">Obecné vysvětlení, ne právní rada. Smluvní vztah s odečtovou firmou zákon o službách neupravuje; co můžete po firmě požadovat, určuje Vaše smlouva.</p>

<h2>Jak s tím pomůže web domu</h2>
<p>Web domu hlídá, jestli data přišla: od 3. dne v měsíci porovná, která měřidla posílala data minulý měsíc, a když některá chybí, pošle správcům webu e-mail se seznamem. Odečtovou firmu pak jedním tlačítkem, nebo automaticky, požádá o doplnění konkrétních měřidel. Až data dorazí, vlastníci dostanou upozornění dodatečně. Nahrání souboru od odečtové firmy, měsíční spotřeba pro vlastníky a upozornění jsou ve všech edicích, i ve Zdarma – je to zákonná povinnost výboru. Automatický příjem dat přímo od firmy je v edici Standard.</p>
<p class="actions"><a class="btn" href="<?= url('/registrace') ?>">Založit web zdarma</a> <a class="btn btn-ghost" href="<?= url('/mesicni-informace-o-spotrebe') ?>">Jak to funguje</a></p>
