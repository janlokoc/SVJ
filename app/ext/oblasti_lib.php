<?php
declare(strict_types=1);

/*
 * Web služby: stránky oblastí (/funkce/{oblast}), O nás a Jak začít (12/2026).
 * Oblasti jsou stejné jako v administraci domu (ADMIN_AREAS): kdo si na webu přečte „Finance“, najde v aplikaci totéž.
 * Funkce na stránce oblasti se berou z katalogu (app/catalog_data.php) podle stránky administrace, kde se funkce používá –
 * nová funkce v katalogu se tak sama objeví na správné stránce. Texty jsou vlastní; nic z cizích webů.
 */

/**
 * slug => [oblast administrace, nadpis, krátký název do menu, úvodní věta, snímek z ověřovacího běhu nápovědy, popis snímku];
 * popis pro vyhledávače je v PLATFORM_SEO_PAGES ('/funkce/{slug}').
 * Přehled (Co je potřeba, legislativa) a Nastavení (AI, napojení, zálohy) mají na webu služby vlastní stránku „AI, napojení a bezpečnost“
 * a Co je potřeba patří k technické správě, protože hlídá hlavně lhůty revizí, smluv a oprav.
 */
const SERVICE_AREAS = [
    'komunikace' => ['komunikace', 'Komunikace s domem', 'Komunikace',
        'Aktuality, e-maily, dokumenty a vývěska na jednom místě. Výbor napíše zprávu jednou a web ji doručí e-mailem, do telefonu i na nástěnku ve vchodu – a u každé zprávy ukáže, kdo ji četl.',
        'push-2-zapnuto.jpg', 'Upozornění do telefonu zapnuté na webu domu'],
    'rozhodovani' => ['rozhodovani', 'Shromáždění a rozhodování', 'Rozhodování',
        'Pozvánka, prezence podle podílů, hlasování v sále i mobilem, per rollam a zápis. Web spočítá kvórum a výsledek každého bodu a rovnou ho propíše do zápisu a úkolů výboru.',
        'shrom-3-prezence-soucet.jpg', 'Prezence na shromáždění se součtem podílů přítomných'],
    'finance' => ['finance', 'Finance domu', 'Finance',
        'Předpisy záloh, platby na jednotku, faktury, fond oprav, odečty a vyúčtování a hospodaření za rok. Platby se párují z Fio banky nebo z výpisu jakékoli banky a každý vlastník vidí stav svého účtu s QR kódem pro platbu.',
        'hospodareni-1-kontrola.jpg', 'Kontrola hospodaření před uzavřením roku'],
    'technicka-sprava' => ['technika', 'Technická správa domu', 'Technická správa',
        'Závady a žádosti obyvatel, revize se zákonnými lhůtami, opravy, dodavatelé, smlouvy, prostory a klíče. Co se blíží, web hlídá sám a výboru včas připomene.',
        'uklid-6-prehled.jpg', 'Přehled prací dodavatelů potvrzených QR kódem'],
    'lide-a-jednotky' => ['lide', 'Lidé a jednotky', 'Lidé a jednotky',
        'Jednotky a podíly načtené z katastru, účty obyvatel, žádosti a hlídání změn v katastru a rejstřících. Evidence, ze které vychází hlasování, platby i rozesílání.',
        'katastr-2-nahled.jpg', 'Náhled jednotek a podílů před načtením z katastru'],
    'ai-a-napojeni' => ['nastaveni', 'AI, napojení a bezpečnost', 'AI a napojení',
        'AI pomocník v celé agendě výboru, napojení na účetnictví a vlastní nástroje přes API, převod ze starého webu, zálohy a záznamy o tom, kdo co v administraci udělal.',
        'api-4-pripojene.jpg', 'Napojení vlastního AI asistenta k webu domu'],
];

/** Funkce katalogu bez vlastní stránky administrace (používají ji obyvatelé nebo je ve více místech): kam patří na webu služby. */
const SERVICE_AREA_OVERRIDE = ['push' => 'komunikace', 'diskuze' => 'komunikace', 'zapis' => 'rozhodovani', 'stitky' => 'lide-a-jednotky',
    'vzhled' => 'ai-a-napojeni', 'prihlaseni' => 'ai-a-napojeni'];

/** Oblast webu služby pro položku katalogu: podle první stránky administrace, kde se funkce používá. */
function service_area_for_item(array $it): string
{
    if (isset(SERVICE_AREA_OVERRIDE[$it['key'] ?? ''])) {
        return SERVICE_AREA_OVERRIDE[$it['key']];
    }
    $admin = (array) ($it['admin'] ?? []);
    $area = $admin ? admin_area_of((string) $admin[0]) : '';
    $area = match ($area) {
        'prehled' => ($it['key'] ?? '') === 'legislativa' ? 'rozhodovani' : 'technika',
        '' => 'nastaveni',
        default => $area,
    };
    foreach (SERVICE_AREAS as $slug => $a) {
        if ($a[0] === $area) {
            return $slug;
        }
    }
    return 'ai-a-napojeni';
}

/** Funkce z katalogu, které patří na stránku oblasti (v pořadí katalogu). */
function service_area_items(string $slug): array
{
    return array_values(array_filter(catalog_flat(), fn($it) => service_area_for_item($it) === $slug));
}

/** Kroky „Jak začít“: [nadpis, text]. Platí pro obě cesty registrace (sám / připravíme za Vás). */
function service_start_steps(): array
{
    return [
        ['Najděte své SVJ', 'Zadáte IČO nebo název společenství. Název a adresu doplníme z veřejného rejstříku a navrhneme adresu webu, kterou můžete změnit.'],
        ['Vyberte si cestu', 'Buď si web založíte hned sami a za pár minut se přihlásíte, nebo nám necháte e-mail a web připravíme za Vás – obvykle do jednoho pracovního dne.'],
        ['Načtěte jednotky', 'Jednotky, vlastníky a podíly vložíte z výpisu katastru jedním zkopírováním. Z nich pak vychází hlasování, platby i rozesílání.'],
        ['Pozvěte sousedy', 'Web připraví pozvánky e-mailem i plakát s QR kódem do vchodu. Kdo se přihlásí, uvidí dokumenty, aktuality a svou jednotku.'],
        ['Předejte výboru agendu', 'Revize, smlouvy, shromáždění a platby si web pohlídá sám. Na přehledu administrace výbor vždy uvidí, co je potřeba udělat.'],
    ];
}

/**
 * Důvody na stránce „Proč my“: [nadpis, text, odkaz k ověření, popis odkazu]. Jen to, co si návštěvník ověří na webu služby –
 * žádné reference, počty zákazníků ani srovnání s konkrétní konkurencí.
 */
function service_why_reasons(): array
{
    $demo = demo_tenant();
    $r = [
        ['Základ je zdarma bez časového omezení', 'Edice Zdarma nemá časový limit ani skryté poplatky. Placené edice si ' . PLAN_TRIAL_DAYS . ' dní vyzkoušíte bez platby.', url('/cenik'), 'Ceník a srovnání edic'],
        ['Ceny znáte předem', ucfirst(platform_price_line()) . '. Cena nezávisí na počtu plateb ani na tom, kolik vlastníků web používá, a z plateb vlastníků si nic nebereme.', url('/cenik'), 'Ceník'],
        ['Web připravíme za Vás', 'Stačí IČO a e-mail. Název, adresu a členy výboru načteme z veřejného rejstříku a odkaz k prvnímu přihlášení pošleme obvykle do jednoho pracovního dne. Obsah starého webu si převedete sami s AI asistentem; v zaplacených edicích ho převedeme za Vás.', url('/jak-zacit'), 'Jak začít'],
        ['Data jsou Vaše', 'Každý dům má data oddělená od ostatních. Výbor si je může kdykoli stáhnout a při odchodu si je odnese; nikomu je neprodáváme.', url('/bezpecnost'), 'Bezpečnost a ochrana dat'],
        ['Web pro sousedy i nástroj pro výbor', 'Veřejný web domu s aktualitami a dokumenty a k němu administrace: shromáždění s hlasováním podle podílů, platby, revize, závady a měsíční informace o spotřebě.', url('/funkce'), 'Přehled všech funkcí'],
        ['Vidíte, co se mění', 'Každou novou funkci a opravu zapisujeme s datem. Plánované odstávky ohlašujeme předem a cílíme na dostupnost 99,5 % měsíčně.', url('/novinky'), 'Novinky a stav služby'],
        ['Víte, kdo za službou stojí', 'Provozovatel je uvedený jménem a IČO a můžete mu napsat přímo. Když něco nefunguje, hlášení jde rovnou tomu, kdo to opraví.', url('/o-nas'), 'O nás'],
    ];
    if ($demo) {
        $r[] = ['Vyzkoušíte si to bez registrace', 'Ukázkový dům si projdete jako návštěvník, obyvatel i člen výboru. Uvidíte přesně to, co dostane Vaše společenství.', tenant_url($demo, '/vstup'), 'Ukázkový web'];
    }
    return $r;
}
