<?php
declare(strict_types=1);

/*
 * Nápověda na stránkách pro obyvatele (rámeček „Nápověda k této stránce“, app/views/_page_help.php): adresa => [co tu
 * najdete a jak na to, veřejné návody]. Texty pro vlastníky a nájemníky, krátce a bez řeči výboru. Odkazovat jen na
 * veřejné návody (HELP[slug][2] = true) – obyvatel nemá přístup do administrace. Test PageHelpTest hlídá, že každá
 * stránka pro obyvatele z menu má záznam.
 */
return [
    '/aktuality' => ['Oznámení výboru a zprávy z domu. Nové aktuality Vám přijdou e-mailem, a když si web přidáte na plochu telefonu, i jako upozornění na displej.', ['upozorneni-do-telefonu']],
    '/dokumenty' => ['Stanovy, domovní řád, zápisy a další dokumenty domu. Některé vidí jen přihlášení, některé jen Vaše jednotka.', []],
    '/kontakty' => ['Kontakty na výbor a další důležitá čísla domu.', []],
    '/diskuze' => ['Diskuze sousedů – vidí ji jen přihlášení obyvatelé domu.', []],
    '/zavady' => ['Nahlaste závadu (s fotkou). Ve společných prostorách ji řeší výbor; máte-li na webu i druhou stranu svého bytu, můžete ji poslat vlastníkovi nebo nájemníkovi – tu výbor neuvidí. Pod formulářem vidíte stav svých hlášení a dostanete zprávu, když se něco změní.', ['upozorneni-do-telefonu']],
    '/hlasovani' => ['Hlasování vlastníků mimo shromáždění (per rollam). Hlasuje se za jednotku a po odeslání už hlas na webu nezměníte; výsledek se počítá podle spoluvlastnických podílů.', []],
    '/ankety' => ['Rychlé dotazy výboru na sousedy, třeba termín brigády. Nejde o hlasování s právní váhou.', []],
    '/platby' => ['Měsíční zálohy Vaší jednotky a jejich platba QR kódem v aplikaci banky. Platíte-li z telefonu, uložte si QR kód tlačítkem „Uložit QR kód do telefonu“ a v aplikaci banky ho načtěte z galerie. Vlastník tu vidí i stav plateb a nedoplatek.', []],
    '/shromazdeni' => ['Shromáždění vlastníků: program a podklady, potvrďte účast nebo plnou moc předem. Na shromáždění můžete hlasovat mobilem (řekněte to u prezence), po něm tu najdete výsledky a zápis.', []],
    '/terminy' => ['Brigády, odečty, odstávky a další akce v domě; termín si přidáte do kalendáře v telefonu. Shromáždění mají vlastní stránku Shromáždění.', []],
    '/zpravy' => ['Zprávy mezi sousedy a s výborem – vidí je jen účastníci konverzace.', []],
    '/odecty' => ['Stavy měřidel a měsíční spotřeba tepla a vody Vaší jednotky. Při neobvykle vysoké spotřebě (možný únik vody) dostane vlastník e-mail. Když dům sdílí elektřinu ze střechy, je tu i Váš podíl.', []],
    '/rezervace' => ['Rezervace společných prostor (sušárna, společenská místnost, parkování). Vidíte, kdy je volno, a rezervaci můžete zrušit.', []],
    '/zadosti' => ['Žádost výboru: změna telefonu, doručovací adresy, počtu osob, podnájem nebo účet pro přeplatek. Uvidíte, v jakém je stavu; po schválení se změna zapíše sama.', []],
    '/vyuctovani' => ['Vyúčtování služeb Vaší jednotky. Potvrďte převzetí; námitku podáte přímo tady, ve lhůtě uvedené u vyúčtování.', []],
    '/plan-oprav' => ['Plánované opravy domu a výhled fondu oprav – na co se šetří a kdy.', []],
    '/opravy' => ['Opravy, které výbor sousedům ukazuje: v jakém kroku oprava je, kdy se o ní hlasuje a která firma ji provede.', []],
    '/inzeraty' => ['Nabídky sousedů: prodej nebo pronájem bytu, garáže či sklepa. Vlastní inzerát přidáte tady.', []],
    '/uklid' => ['Kdy firmy naposledy uklízely nebo dělaly údržbu a kdy přijdou příště.', []],
    '/revize-domu' => ['Přehled revizí a kontrol, které výbor pro dům hlídá: kdy proběhly naposledy a kdy je další termín.', []],
    '/muj-byt' => ['Přehled za Vaši jednotku: záloha a stav plateb, poslední odečty, vyúčtování a závady. Odtud se dostanete na podrobnosti.', []],
    '/byt' => ['Závady uvnitř Vašeho bytu (ne ve společných prostorách): píšete si o nich s vlastníkem nebo nájemníkem bytu. Výbor je nevidí.', []],
    '/muj-ucet' => ['Jméno, e-mail, heslo, jazyk webu a upozornění. Tady si také zapnete přihlášení přes Google a upozornění do telefonu.', ['upozorneni-do-telefonu', 'prihlaseni-sso']],
    '/hlaseni' => ['Vaše hlášení podpoře webu (něco nefunguje nebo nápad). Odpověď uvidíte tady a přijde Vám e-mailem.', []],
];
