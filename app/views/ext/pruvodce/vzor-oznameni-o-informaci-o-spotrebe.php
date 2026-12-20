<?php /* Průvodce: vzory oznámení k měsíční informaci o spotřebě (ověřeno 20. 12. 2026 podle § 2 a § 8a zákona č. 67/2013 Sb. ve znění od 1. 1. 2027 a výkladu MMR). */
$vzory = [
    'vzor-oznameni' => ['Oznámení vlastníkům (na nástěnku, do schránek nebo e-mailem)', 22,
        "Oznámení o měsíčních informacích o spotřebě tepla a teplé vody\n\n"
        . "Vážení vlastníci,\n\n"
        . "v našem domě jsou instalována dálkově odečitatelná měřidla [tepla / indikátory topných nákladů / vodoměry teplé vody]. Podle § 8a zákona č. 67/2013 Sb. Vám proto společenství poskytuje informaci o zjištěné spotřebě tepla a o spotřebě teplé vody ve Vaší jednotce za každý kalendářní měsíc.\n\n"
        . "Kde informaci najdete: na webu domu [adresa webu] po přihlášení, v části [Odečty měřidel]. Každý vidí jen svou jednotku.\n\n"
        . "Kdy: informaci za každý měsíc zpřístupníme nejpozději do konce následujícího kalendářního měsíce. Za období, kdy se netopí, informace o spotřebě tepla nevzniká.\n\n"
        . "Jak se to dozvíte: pokaždé, když bude nová informace k dispozici, pošleme Vám upozornění na e-mail, který jste nám pro tento účel sdělili.\n\n"
        . "Nemáte přístup nebo jste nám e-mail nesdělili? Ozvěte se prosím [komu, kontakt] do [datum].\n\n"
        . "Listinná podoba: můžete nás písemně požádat o zasílání informací v listinné podobě po dobu aktuálního zúčtovacího období. Náklady s tím spojené pak hradíte Vy a společenství může žádat zálohu.\n\n"
        . "Pronajímáte byt? Vůči nájemci jste poskytovatelem služeb Vy (§ 2 odst. 1 písm. a) zákona č. 67/2013 Sb.), proto mu informaci o spotřebě zajišťujete Vy. [Nájemci můžete zřídit přístup na webu domu.]\n\n"
        . "Údaje o spotřebě jednotlivých bytů ostatním vlastníkům nezpřístupňujeme.\n\n"
        . "Děkujeme\nvýbor [název společenství]"],
    'vzor-email' => ['Sdělení e-mailové adresy pro informace o spotřebě (vyplní vlastník)', 12,
        "Sdělení e-mailové adresy pro informace o spotřebě tepla a teplé vody\n\n"
        . "Vlastník jednotky: [jméno a příjmení], jednotka č. [číslo]\n\n"
        . "Žádám, aby mi [název společenství] upozornění na zpřístupnění měsíční informace o spotřebě tepla a teplé vody (a případně informaci samotnou) zasílalo na e-mailovou adresu:\n\n"
        . "[e-mail]\n\n"
        . "Potvrzuji, že k této adrese mám přístup jen já. Změnu adresy společenství písemně oznámím.\n\n"
        . "V [místo] dne [datum]\n\npodpis: ______________________"],
    'vzor-listinna' => ['Žádost o zasílání v listinné podobě (vyplní vlastník)', 11,
        "Žádost o zasílání informací o spotřebě v listinné podobě\n\n"
        . "Vlastník jednotky: [jméno a příjmení], jednotka č. [číslo], adresa pro doručování: [adresa]\n\n"
        . "Podle § 8a odst. 5 zákona č. 67/2013 Sb. žádám o zasílání informací o spotřebě tepla a teplé vody v listinné podobě po dobu aktuálního zúčtovacího období. Beru na vědomí, že náklady s tím spojené hradím já a že společenství může žádat zálohu.\n\n"
        . "V [místo] dne [datum]\n\npodpis: ______________________"],
];
?>
<h2>Co musí oznámení splnit</h2>
<p>Společenství může povinnost splnit tak, že informace o spotřebě <strong>zpřístupní způsobem umožňujícím dálkový přístup</strong> (například na webu domu) a vlastníka o tomto zpřístupnění <strong>prokazatelně vyrozumí</strong> (§ 8a odst. 5). Obě části platí zároveň: samotné vystavení dat nestačí, vlastník se o nich musí dozvědět a vy musíte umět doložit, že se to stalo.</p>
<p>Výklad Ministerstva pro místní rozvoj k tomu uvádí:</p>
<ul>
  <li>pouhé odeslání informace e-mailem <strong>nestačí, pokud nebylo předem dohodnuto</strong>; při zasílání do e-mailu má být předem písemně sjednáno, že jde o adresu, ke které má přístup jen příjemce;</li>
  <li>doručení do <strong>datové schránky</strong> příjemce je vyhovující;</li>
  <li>vyhovuje i <strong>chráněný přístup na web nebo do aplikace</strong>, kde má každý příjemce vlastní přístup; příjemce musí být o zpřístupnění aktivně vyrozuměn a společenství už nemusí ověřovat, zda si data každý měsíc prohlédl;</li>
  <li>údaje o spotřebě tepla a zejména teplé vody jsou podle stanoviska Úřadu pro ochranu osobních údajů, na které výklad odkazuje, <strong>citlivé údaje</strong> – tabulka všech bytů na nástěnku ani do hromadného e-mailu nepatří.</li>
</ul>
<p>Zákon neříká, jak často vyrozumění posílat. Bezpečné je upozornit vlastníky pokaždé, když přibude nová měsíční informace, a mít o tom záznam.</p>

<h2>Komu oznámení patří</h2>
<ul>
  <li><strong>Vlastníkům jednotek.</strong> Ve vztahu ke společenství jsou příjemci služeb vlastníci (§ 2 odst. 1 písm. b) bod 2).</li>
  <li><strong>Nájemníkům prostřednictvím pronajímatele.</strong> Pronajímá-li vlastník byt, je vůči nájemci poskytovatelem služeb on (§ 2 odst. 1 písm. a) bod 1) a informaci o spotřebě nájemci zajišťuje on. Ve vzoru je na to věta, aby to pronajímající vlastníci věděli.</li>
</ul>

<h2>Listinná podoba na žádost</h2>
<p>Vlastník může <strong>písemně</strong> požádat o zasílání informací v listinné podobě po dobu aktuálního zúčtovacího období. Náklady s tím spojené pak hradí on a společenství může žádat zálohu (§ 8a odst. 5). Podle výkladu MMR je vhodné, aby žádost na každé další zúčtovací období obnovil nebo potvrdil.</p>

<h2>Vzory ke zkopírování</h2>
<p>Údaje v hranatých závorkách doplňte. Pokud Vaše společenství rozhodlo o jiném období nebo lhůtě (nejpozději do 25 pracovních dnů od konce období, § 8a odst. 1 a 2), upravte větu „Kdy“. Kdo o tom rozhoduje, zkontrolujte ve stanovách.</p>
<?php foreach ($vzory as $vid => [$vLabel, $vRows, $vText]): ?>
<div class="card card-soft">
  <label for="<?= $vid ?>"><strong><?= e($vLabel) ?></strong></label>
  <textarea id="<?= $vid ?>" rows="<?= (int) $vRows ?>" readonly data-select-all><?= e($vText) ?></textarea>
  <p class="actions"><button class="btn btn-small" type="button" data-copy="<?= e($vText) ?>">Zkopírovat text</button></p>
</div>
<?php endforeach ?>

<h2>Jak oznámení doložit</h2>
<ol>
  <li>Oznámení rozešlete tak, abyste doručení mohli doložit – například datovou schránkou, proti podpisu, nebo e-mailem na adresu, kterou Vám vlastník písemně sdělil.</li>
  <li>Vyplněná sdělení e-mailových adres a žádosti o listinnou podobu uložte k dokumentaci domu.</li>
  <li>Evidujte, komu a kdy upozornění na novou informaci odešlo. Proč na dokladech záleží, vysvětluje článek <a href="<?= url('/pruvodce/dalkove-odecty-kontrola-a-pokuty') ?>">Dálkové odečty a měsíční informace o spotřebě: kdo kontroluje a co hrozí</a>.</li>
</ol>
<p>Co informace obsahuje a do kdy se doručuje, vysvětluje článek <a href="<?= url('/pruvodce/informace-o-spotrebe-tepla-a-vody') ?>">Měsíční informace o spotřebě tepla a teplé vody od 1. 1. 2027</a>. Když data nedodává odečtová firma, pomůže článek <a href="<?= url('/pruvodce/odectova-firma-neposila-data') ?>">Odečtová firma neposílá data o spotřebě</a>. Obecně o osobních údajích ve společenství píšeme v článku <a href="<?= url('/pruvodce/osobni-udaje-v-svj') ?>">Osobní údaje ve společenství vlastníků</a>.</p>

<h2>Jak s tím pomůže web domu</h2>
<p>Na webu domu vidí každý vlastník po přihlášení jen spotřebu své jednotky po měsících. Když zapnete automatické upozorňování, web od 5. dne v měsíci pošle vlastníkům e-mail, že je informace za minulý měsíc na webu, a zapíše si, komu a kdy upozornění odešlo a kdo si informaci otevřel. Vlastník může na web pozvat i svého nájemníka. Je to ve všech edicích, i ve Zdarma – jde o zákonnou povinnost výboru.</p>
<p class="actions"><a class="btn" href="<?= url('/registrace') ?>">Založit web zdarma</a> <a class="btn btn-ghost" href="<?= url('/mesicni-informace-o-spotrebe') ?>">Jak to funguje</a></p>
