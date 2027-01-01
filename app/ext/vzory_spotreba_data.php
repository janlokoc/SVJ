<?php
declare(strict_types=1);

// Texty oznámení o měsíční informaci o spotřebě pro článek průvodce i soubor ve Wordu (ověřeno 20. 12. 2026, znění zákona č. 67/2013 Sb. od 1. 1. 2027).
return [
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
