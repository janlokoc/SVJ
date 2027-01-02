<?php
/*
 * Nápověda: jen pro věci, které web sám nevysvětlí – co si správce přináší zvenku (výpis z katastru,
 * nastavení u odečtové firmy) nebo postupy o několika krocích (shromáždění). Každý návod má snímky
 * a postup ověřený automatickým během (tools/napoveda), datum ověření je u článku.
 */

/** Články: slug => [název, krátký popis, veřejný?, adresy administrace, u kterých se nabízí, (volitelně) funkce beta programu – článek je vidět, jen když je vidět aspoň jedna z nich]. */
const HELP = [
    'import-z-katastru' => ['Jednotky domu a import z katastru', 'Jak založit byty podle počtu a z katastru doplnit vlastníky a podíly.', false, ['/admin/jednotky']],
    'shromazdeni' => ['Shromáždění od pozvánky po zápis', 'Svolání a program po bodech, přihlášky a plné moci, prezence, hlasování kartami po skupinách i mobilem v sále, zápis a jeho zveřejnění.', false, ['/admin/shromazdeni', '/admin/terminy']],
    'svolat-shromazdeni' => ['Svolat shromáždění ve čtyřech krocích', 'Průvodce od data po rozeslanou pozvánku: kdy a kde, program s obvyklými body, podklady a pozvánka e-mailem všem vlastníkům. Lhůta pozvánky a co musí pozvánka obsahovat.', false, ['/admin/shromazdeni/svolat']],
    'upozorneni-do-telefonu' => ['Web na ploše telefonu a upozornění', 'Jak si web přidat na plochu jako aplikaci a zapnout upozornění na displej (iPhone i Android).', true, ['/muj-ucet']],
    'fio-banka' => ['Fio banka: účty, faktury a příkazy k podpisu', 'Token Fio API, víc účtů a zůstatky, párování příchozích i odchozích plateb, faktury k podpisu v bance a automatické upomínky.', false, ['/admin/banka', '/admin/vydaje', '/admin/platby']],
    'ucet-jine-banky' => ['Účet u jiné banky a starší pohyby z Fio', 'Výpis z jiné banky (CAMT.053, MT940, GPC, CSV) do Bankovních účtů a stažení pohybů starších než 90 dní z Fio – třeba pro zprávu o hospodaření za celý rok.', false, ['/admin/banka']],
    'kontrola-dodavatelu' => ['Kontrola dodavatelů', 'Co web ověřuje u faktury s DIČ: nespolehlivý plátce a zveřejněné účty v registru DPH, zánik, likvidace a insolvence v ARES.', false, ['/admin/vydaje']],
    'kokpit-vyboru' => ['Co čeká, zvonek a Rok výboru', 'Jeden seznam úkolů výboru: Co čeká na přehledu, stránka Co je potřeba s nastavením webu a tím, co web hlídá, zvonek v horní liště a časová osa roku.', false, ['/admin', '/admin/autopilot', '/admin/autopilot/rok']],
    'hospodareni-za-rok' => ['Hospodaření za rok', 'Zpráva o hospodaření z údajů webu, kontrola před uzavřením roku, zveřejnění vlastníkům a body do programu shromáždění.', false, ['/admin/hospodareni']],
    'ucetni-denik' => ['Účetní deník pro účetní', 'Jak zařadit platby z banky, spárovat je s fakturami a předat účetní hotový deník.', false, ['/admin/vydaje/denik']],
    'parovani-plateb' => ['Párování plateb s bankou', 'Jak nahrát výpis z banky (nebo zapojit Fio API), aby se zálohy jednotek aktualizovaly samy.', false, ['/admin/platby']],
    'odecty-api' => ['Dálkové odečty: příjem dat od odečtové firmy', 'Technický popis pro odečtovou firmu – formát dat, ukázky a odpovědi.', true, ['/admin/odecty']],
    'hlasovani-per-rollam' => ['Hlasování mimo zasedání (per rollam)', 'Co říká zákon, ověření hlasu, papírové lístky a protokol s kontrolou neporušenosti.', false, ['/admin/hlasovani']],
    'hlasovani-v-zastoupeni' => ['Hlasování v zastoupení (plná moc)', 'Jak vlastník někoho zmocní, jak výbor plnou moc potvrdí a jak zmocněnec hlasuje ze svého účtu v sále, online i mimo zasedání.', false, ['/admin/hlasovani', '/admin/terminy', '/admin/shromazdeni']],
    'shromazdeni-online' => ['Shromáždění online a hybridně', 'Stanovy, zapnutí pro dům, připojení vlastníků přes videohovor, prezence a hlasování na dálku.', false, ['/admin/shromazdeni-online', '/admin/shromazdeni', '/admin/terminy'], ['shromazdeni-online']],
    'vyuctovani-sluzeb' => ['Vyúčtování služeb přes web', 'Doručení vyúčtování vlastníkům, potvrzení převzetí, námitky a zákonné lhůty.', false, ['/admin/vyuctovani']],
    'vypocet-vyuctovani' => ['Výpočet vyúčtování služeb', 'Jak z nákladů domu, záloh a odečtů spočítat roční vyúčtování a vytvořit ho každé jednotce v PDF.', false, ['/admin/vyuctovani']],
    'plan-oprav' => ['Plán oprav a fond oprav', 'Jak zadat stav fondu a plánované opravy a z výpočtu poznat, zda je třeba zvýšit příspěvky.', false, ['/admin/plan-oprav']],
    'hledani-ve-skenech' => ['Hledání v naskenovaných dokumentech', 'Jak nechat přečíst text ze skenů a fotek, aby je našlo hledání i AI pomocník.', false, ['/admin/dokumenty']],
    'papiry-domu' => ['Papíry domu: smlouvy a revize z fotek', 'Jak vyfotit staré papíry, zkontrolovat, co v nich AI našla, a uložit je do smluv, revizí a dokumentů.', false, ['/admin/papiry']],
    'velka-oprava' => ['Velká oprava od odhadu po záruku', 'Kdo o opravě rozhoduje, nabídky přečtené pomocí AI a jejich srovnání, schválení shromážděním, převzetí s vadami a hlídání záruky.', false, ['/admin/opravy']],
    'api-a-mcp' => ['API a MCP: AI asistent, napojení dodavatelů a převod obsahu', 'Připojení AI asistenta přihlášením (bez klíče), klíč pro odečtovou firmu nebo účetní; převod obsahu starého webu přes API nebo MCP.', true, ['/admin/api']],
    'konto-z-tabulky' => ['Konto bytu a kniha pohledávek z tabulky', 'Jak nahrát pohledávky a platby z jakéhokoli účetnictví tabulkou CSV a kde je kniha pohledávek domu a jednotky.', true, ['/admin/platby', '/admin/platby/kniha']],
    'pohoda-konto' => ['Konto bytu z POHODY', 'Jak z POHODY nahrát předpisy záloh, pohledávky a platby, aby je vlastníci viděli u svého bytu.', true, ['/admin/platby']],
    'ucetnictvi' => ['Propojení s účetnictvím (POHODA, Money, ABRA Flexi)', 'Export adresáře, předpisů a plateb do účetnictví a import z programu správy domů.', false, ['/admin/ucetnictvi']],
    'sms-zpravy' => ['SMS zprávy vlastníkům', 'Kredit, výběr příjemců a odeslání SMS při havárii nebo odstávce.', false, ['/admin/sms'], ['sms']],
    'dopisy-postou' => ['Dopisy poštou', 'Pozvánka na shromáždění nebo vyúčtování jako papírový dopis vlastníkům bez e-mailu: adresy, cena a odeslání.', false, ['/admin/dopisy'], ['dopisy']],
    'katastr-a-rejstriky' => ['Katastr, insolvence a exekuce', 'Hlídání změn v katastru, insolvencí vlastníků a ověření v Centrální evidenci exekucí.', false, ['/admin/rejstriky'], ['katastr', 'insolvence', 'exekuce']],
    'uredni-posta' => ['Úřední pošta a datová schránka', 'Jak nahrát zprávu z datové schránky nebo dopis od úřadu, nechat ji shrnout AI a hlídat lhůtu pro odpověď.', false, ['/admin/uredni-posta']],
    'data-a-smlouva' => ['Data domu a smlouva o zpracování', 'Export všech dat webu a smlouva o zpracování osobních údajů pro dokumentaci GDPR.', false, ['/admin/data-domu']],
    'pozvani-obyvatel' => ['Pozvání obyvatel na web', 'Import seznamu z tabulky s rozesláním pozvánek, odkaz s QR kódem pro přihlášení k jednotce, vlastník rovnou u jednotky, volba Kdo to je a výbor v Kontaktech.', false, ['/admin/uzivatele', '/admin/kontakty']],
    'kredit-sluzeb' => ['Kredit služeb: dobití a pohyby', 'Za co se kredit platí, jak ho dobít převodem s QR kódem a kde vidět, kdo a na co ho použil.', false, ['/admin/kredit']],
    'zadosti' => ['Žádosti obyvatel', 'Co obyvatelé vyplní, jak žádost schválit nebo vrátit a co se po schválení samo zapíše do evidence.', false, ['/admin/zadosti']],
    'uklid-a-udrzba-qr' => ['Práce dodavatelů s potvrzením QR', 'Úklid, údržba i jiná pravidelná práce: činnost s rozvrhem, PIN firmy, list s QR kódem, co uvidí pracovník a jak poznáte chybějící potvrzení.', false, ['/admin/cinnosti']],
    'sdileni-elektriny' => ['Sdílení elektřiny ze střechy', 'Jak stáhnout data z portálu EDC, nahrát je na web a ukázat každému bytu, kolik elektřiny dostal.', false, ['/admin/odecty/sdileni', '/admin/odecty']],
    'neobvykla-spotreba-vody' => ['Neobvyklá spotřeba vody', 'Podle jakého pravidla web pozná únik vody z odečtů, kde se nastavuje práh a kdo dostane upozornění.', false, ['/admin/odecty/upozorneni', '/admin/odecty']],
    'profil-a-pasport-domu' => ['Profil domu, pasport a revize pro vlastníky', 'Co změní odpovědi Ano, Ne a Nevím v profilu domu, která data z pasportu web hlídá a s jakým předstihem a co uvidí vlastníci na stránce Revize domu.', false, ['/admin/revize/profil-domu', '/admin/revize/pasport-domu']],
    'stitky-na-zvonky' => ['Štítky na zvonky a schránky', 'Šablona v milimetrech, načatý arch, ruční přepsání jmen, souhlas obyvatel a kalibrace tiskárny.', false, ['/admin/jednotky/stitky', '/admin/jednotky']],
    'prihlaseni-sso' => ['Přihlášení přes další účty', 'Přihlášení jedním kliknutím, například účtem Google, a jeho propojení s účtem na webu.', true, ['/muj-ucet'], ['sso']],
];
/** Je článek vidět? Články k funkcím beta programu jen tam, kde je funkce vidět. */
function help_visible(string $slug): bool
{
    $a = HELP[$slug] ?? null;
    if (!$a) {
        return false;
    }
    if (function_exists('obor') && obor() !== '') {   // návody jsou psané pro SVJ, weby spolků je nemají
        return false;
    }
    // Aplikace pro iPhone: bez návodu na dobití kreditu a na přidání webu na plochu (app/ext/app_shell_lib.php).
    if (($slug === 'kredit-sluzeb' && !shop_shown()) || (app_shell() !== '' && $slug === 'upozorneni-do-telefonu')) {
        return false;
    }
    if (empty($a[4]) || !function_exists('beta_visible')) {
        return true;
    }
    foreach ($a[4] as $key) {
        if (beta_visible($key)) {
            return true;
        }
    }
    return false;
}

/** Odkaz „Jak na to?“ na článek nápovědy. */
function help_link(string $slug, string $label = 'Jak na to?', string $anchor = ''): string
{
    if (!help_visible($slug)) {
        return '';
    }
    // Kotva vede na oddíl článku (id nadpisu); jiné znaky než malá písmena, číslice a pomlčky se zahodí.
    $anchor = preg_match('/^[a-z0-9-]+$/', $anchor) ? '#' . $anchor : '';
    return '<a class="help-link" href="' . url('/admin/napoveda/' . $slug) . $anchor . '">' . icon('doc') . ' ' . e($label) . '</a>';
}
/**
 * Nápověda k obrazovce administrace („?“ u nadpisu – Nápověda k této stránce – a odkaz u chybového hlášení):
 * funkce z katalogu (k čemu obrazovka je) a viditelné návody, které se k adrese vážou. Rozhoduje nejdelší shoda adresy.
 * @return array{feature: ?array, articles: list<string>}
 */
function help_for_path(string $path): array
{
    $path = '/' . trim(strtok($path, '?') ?: '/', '/');
    // Úvod administrace (/admin) platí jen přesně – jinak by se jeho návod nabízel na každé obrazovce.
    $match = fn(string $p) => $p === $path || ($p !== '/admin' && str_starts_with($path, rtrim($p, '/') . '/'));
    $feature = null;
    $best = 0;
    if (function_exists('catalog_flat')) {
        foreach (catalog_flat() as $it) {
            foreach ($it['admin'] as $p) {
                if ($match($p) && strlen($p) > $best) {
                    [$feature, $best] = [$it, strlen($p)];
                }
            }
        }
    }
    $scored = [];
    foreach (HELP as $slug => $a) {
        $len = max(array_map(fn($p) => $match($p) ? strlen($p) : 0, $a[3] ?? []) ?: [0]);
        if ($len > 0 && help_visible($slug)) {
            $scored[$slug] = $len;
        }
    }
    arsort($scored);   // nejpřesnější shoda první
    // Návod uvedený u funkce v katalogu patří k ní, i když se k adrese neváže.
    if ($feature && !empty($feature['help']) && help_visible($feature['help']) && !isset($scored[$feature['help']])) {
        $scored[$feature['help']] = 0;
    }
    return ['feature' => $feature, 'articles' => array_keys($scored)];
}
/**
 * Nápověda na stránce pro obyvatele: [text, veřejné viditelné návody], nebo null. Nejdelší shoda adresy.
 * @return array{text: string, articles: list<string>}|null
 */
function help_for_resident(string $path): ?array
{
    static $data = null;
    $data ??= (array) require __DIR__ . '/resident_help_data.php';
    $path = '/' . trim(strtok($path, '?') ?: '/', '/');
    $best = null;
    foreach ($data as $p => $row) {
        if (($p === $path || str_starts_with($path, $p . '/')) && ($best === null || strlen($p) > strlen($best))) {
            $best = $p;
        }
    }
    if ($best === null) {
        return null;
    }
    [$text, $slugs] = $data[$best];
    if (app_shell() !== '') {   // v aplikaci se přidání na plochu nenabízí
        $text = str_replace(', a když si web přidáte na plochu telefonu, i jako upozornění na displej.', '.', $text);
    }
    return ['text' => $text, 'articles' => array_values(array_filter($slugs, fn($s) => !empty(HELP[$s][2]) && help_visible($s)))];
}
/** Kdy a čím byl postup naposledy ověřen (zapisuje tools/napoveda/overit.js). */
function help_verified(string $slug): ?array
{
    static $all = null;
    if ($all === null) {
        $f = __DIR__ . '/../assets/help/overeno.json';
        $all = is_file($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
    }
    return $all[$slug] ?? null;
}
/** Obrázek do návodu: snímek obrazovky s popiskem. Nad ním je napsáno, že je to ukázka – tlačítka na snímku vypadají jako skutečná. */
function help_fig(string $file, string $caption): string
{
    $path = __DIR__ . '/../assets/help/' . $file;
    if (!preg_match('/^[a-z0-9-]+\.(png|jpg)$/', $file) || !is_file($path)) {
        return '';
    }
    [$w, $h] = getimagesize($path) ?: [0, 0];
    return '<figure class="help-fig"><span class="help-fig-tag">Ukázka obrazovky</span><img src="' . e(asset('help/' . $file)) . '" alt="' . e($caption) . '" width="' . (int) ($w / 2) . '" height="' . (int) ($h / 2) . '" loading="lazy"><figcaption>' . e($caption) . '</figcaption></figure>';
}
/** Skutečná adresa domu pro AI asistenta s funkčním tlačítkem přímo v návodu (na snímku je jen smyšlená). Kde napojení není, nic. */
function help_mcp_address(bool $personal = false): string
{
    if (!function_exists('api_available') || !($personal ? api_personal_on() : api_available())) {
        return '';
    }
    $url = absolute_url('/mcp');
    return '<div class="help-copy"><p><strong>Adresa Vašeho domu pro AI asistenta</strong></p>'
        . '<input type="text" class="join-url" value="' . e($url) . '" readonly data-select-all aria-label="Adresa Vašeho domu pro AI asistenta">'
        . ' <button class="btn btn-small" type="button" data-copy="' . e($url) . '">Zkopírovat adresu</button></div>';
}

$helpRender = function (string $slug, bool $public) {
    $a = HELP[$slug] ?? null;
    if (!$a || ($public && !$a[2]) || !help_visible($slug)) {
        not_found();
    }
    render('help/article', ['title' => $a[0], 'slug' => $slug, 'a' => $a, 'public' => $public, 'verified' => help_verified($slug)]);
};
$route('GET', '/admin/napoveda', function () {
    require_admin();
    render('help/index', ['title' => 'Nápověda']);
});
$route('GET', '/admin/napoveda/([a-z0-9-]+)', function (string|int $slug) use ($helpRender) {
    require_admin();
    $helpRender((string) $slug, false);
});
// Veřejné články (technický popis pro odečtovou firmu) jdou poslat odkazem i lidem bez účtu.
$route('GET', '/napoveda/([a-z0-9-]+)', function (string|int $slug) use ($helpRender) {
    $helpRender((string) $slug, true);
});
