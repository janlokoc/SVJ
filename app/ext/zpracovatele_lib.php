<?php
declare(strict_types=1);

/*
 * Veřejný seznam dalších zpracovatelů (/zpracovatele), součást smlouvy o zpracování (PLATFORM_DPA, článek 4). Dům musí vědět, komu se údaje předávají,
 * jinak nemůže vznést námitku (čl. 28 odst. 2 GDPR, stanovisko EDPB 22/2024). Uvádí jen ty, kdo jsou na této instalaci opravdu zapojení:
 * bránu pro SMS podle nastavení v konzoli, úložiště záloh až od účinnosti změny smlouvy.
 * Nového zpracovatele domům oznámit 30 dní předem (app/ext/smlouva_ai_lib.php). Názvy a sídla firem v ČR jsou z ARES, ostatní z jejich smluvních podmínek (1. 1. 2027).
 */

const ZPRACOVATELE_SMS = [
    'gosms' => ['ZooControl s.r.o. (služba GoSMS)', 'Planá 67, 370 01 České Budějovice', 'Česko'],
    'bulkgate' => ['TOPefekt s.r.o. (služba BulkGate)', 'B. Němcové 767/13, 787 01 Šumperk', 'Česko'],
];

/** Zapojení zpracovatelé: [název, sídlo, země, účel, údaje a předání]. */
function zpracovatele(): array
{
    $out = [
        ['THINline s.r.o. (Český hosting)', 'Jeseniova 1196/52, 130 00 Praha 3', 'Česko', 'servery, noční zálohy a odesílání e-mailů', 'Všechna data webů a odeslané e-maily.'],
        ['Anthropic Ireland, Limited (služba Claude)', '6th Floor, South Bank House, Barrow Street, Dublin 4', 'Irsko, servery i mimo Evropskou unii', 'funkce s umělou inteligencí',
            'Jen obsah, který funkce potřebuje, a jen když ji někdo spustí. Předání mimo Evropskou unii se řídí standardními smluvními doložkami. Obsah se maže do 30 dnů, pokud předpisy nebo ochrana před zneužitím nevyžadují déle.'],
        ['Česká pošta, s.p. (služba DopisOnline)', 'Politických vězňů 909/4, 110 00 Praha 1', 'Česko', 'tisk a doručení dopisů', 'Jméno a adresa adresáta a obsah dopisu, jen když výbor dopis odešle. Objednávku si pošta může podle svých podmínek uchovat až 10 let.'],
    ];
    if (isset(ZPRACOVATELE_SMS[pset('sms_provider')])) {
        $out[] = [...ZPRACOVATELE_SMS[pset('sms_provider')], 'odesílání SMS', 'Telefonní číslo a text zprávy, jen když výbor SMS zapne.'];
    }
    if (dpaz_active('r2')) {
        $out[] = ['Cloudflare, Inc. (úložiště R2)', '101 Townsend Street, San Francisco, CA 94107', 'USA, data na serverech v Evropské unii', 'druhá kopie záloh',
            'Zálohu předem zašifrujeme a Cloudflare k ní nemá klíč. Maže se po 30 dnech. Případné předání do USA se řídí Rámcem EU–USA, a kdyby pozbyl platnosti, standardními smluvními doložkami.'];
    }
    return $out;
}
/** Text stránky /zpracovatele. */
function zpracovatele_text(): string
{
    $t = "Těmto firmám předáváme údaje z webů, když je k provozu potřebujeme. Seznam je součástí smlouvy o zpracování osobních údajů. Nového zpracovatele oznámíme správcům webů nejméně " . DPAZ_DAYS . " dní předem.\n";
    foreach (zpracovatele() as [$name, $seat, $country, $why, $note]) {
        $t .= "\n## $name\n**Účel:** $why\n**Sídlo:** $seat\n**Země:** $country\n$note\n";
    }
    return $t . "\n## Upozornění do telefonu a prohlížeče\nDoručuje je Apple, Google, Mozilla nebo Microsoft podle zařízení, na kterém si je člověk sám zapne. V prohlížeči jdou zašifrovaná a služba je nepřečte. " . APNS_PRIVACY
        . "\n\n## Kdo zpracovatelem není\nVeřejné rejstříky (insolvenční rejstřík, katastr nemovitostí, Centrální evidence exekucí) a přihlášení přes Google, Microsoft, Apple nebo Facebook. Jejich provozovatelé odpovídají za údaje sami.\n";
}
