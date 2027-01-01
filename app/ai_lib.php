<?php
declare(strict_types=1);

// AI pomocník pro výbor: z poznámek napíše návrh oznámení, uhladí nebo zkrátí text, navrhne odpověď na hlášení.
// Je volitelný – funguje jen s nainstalovanou knihovnou Anthropic (composer install) a klíčem v storage/config.php.
// Text, který správce pomocníkovi zadá, se odesílá ke zpracování službě Claude (Anthropic); nic se neposílá samo.

const AI_TASKS = [
    'draft' => ['Napsat z poznámek', 'Z poznámek níže napiš oznámení výboru pro obyvatele domu.'],
    'polish' => ['Uhladit text', 'Uprav text níže: oprav pravopis a překlepy, zjednoduš kostrbaté věty a sjednoť tón. Význam, fakta, čísla ani data neměň a nic nepřidávej – ani úvodní řádek, datum, čas či místo; zachovej členění textu (odstavce, odrážky).'],
    'shorten' => ['Zkrátit', 'Zkrať text níže zhruba na polovinu. Zachovej všechna data, časy, místa, částky a to, co mají lidé udělat.'],
    'sms' => ['Zkrátit na SMS', 'Přepiš text níže na SMS pro vlastníky: nejvýše 160 znaků, bez oslovení a podpisu, jen to nejdůležitější (co, kdy, kde, co mají udělat). Data, časy a částky zachovej přesně. Vrať jen text SMS.'],
    'objection' => ['Navrhnout vyřízení', 'Na námitku vlastníka k vyúčtování služeb níže (je v kontextu) napiš návrh odpovědi výboru: věcně, zdvořile, krátce. Uveď, zda se námitce vyhovuje, nebo proč ne – ale co v podkladech není, nedomýšlej: místo chybějících údajů napiš [doplnit: …]. Pokud je v poli už rozepsaná odpověď, uhlaď ji.'],
    'minutes' => ['Napsat zápis z poznámek', 'Z poznámek (nebo přepisu) ze shromáždění vlastníků níže napiš část zápisu „Průběh jednání“. Je to úřední záznam, ne oznámení: piš ve třetí osobě, minulým časem, věcně a úplně. '
        . 'Postupuj podle bodů programu z kontextu; u každého bodu shrň, co zaznělo, kdo co přednesl nebo navrhl (jména jen tak, jak jsou v poznámkách) a k čemu se dospělo. '
        . 'Výsledky hlasování a účast neopisuj – jsou v zápisu uvedeny zvlášť; jen na příslušném místě napiš, že se hlasovalo. Diskuzi shrň, nepřepisuj doslova. '
        . 'Co v poznámkách není, nedoplňuj; nejasné místo označ [ověřit: …]. Každý bod programu začni jeho názvem na samostatném řádku.'],
    'program' => ['Uspořádat program', 'Z textu níže udělej přehledný program akce v domě (shromáždění vlastníků, schůze výboru, brigáda…), jejíž údaje jsou v kontextu. '
        . 'Každý bod na samostatný řádek začínající „- “; upřesnění k bodu (co se schvaluje, kdo předkládá, co si přinést) dej na další řádek bez pomlčky. '
        . 'U shromáždění drž obvyklé pořadí: zahájení a kontrola usnášeníschopnosti na začátku, body k hlasování, diskuze a závěr na konci; jinak pořadí neměň. '
        . 'U bodu, o kterém se hlasuje, stručně a jednoznačně napiš, co se schvaluje. Oprav pravopis a zjednoduš kostrbaté formulace. '
        . 'Tučně (**…**) zvýrazni jen několik opravdu důležitých míst – např. co si mají vlastníci přinést, termín, „Účast nutná“. '
        . 'Datum, čas ani místo do programu nepiš (web je u termínu ukazuje zvlášť) a nezačínej úvodním řádkem – první řádek je první bod. '
        . 'Obecné pokyny, které se netýkají jednoho bodu (např. „Účast nutná“, plná moc), dej až na úplný konec jako samostatný řádek bez pomlčky. '
        . 'Nepřidávej body, čísla, částky ani jména, které v textu nejsou; když je vstup jen pár poznámek, udělej z nich body programu.'],
    'resolution' => ['Formulovat návrhy usnesení', 'Z poznámek níže formuluj návrhy usnesení, o kterých budou vlastníci hlasovat (pro / proti / zdržuji se). '
        . 'Každý návrh napiš na jeden samostatný řádek – bez odrážek, číslování a bez jakéhokoli formátování (žádné hvězdičky). '
        . 'Každý začni podle povahy věci „Shromáždění vlastníků schvaluje …“, „… volí …“ nebo „… bere na vědomí …“ a formuluj ho jednoznačně a úplně, aby se dal přijmout nebo odmítnout jako celek: co přesně, s kým, za kolik a do kdy – ale jen to, co je v poznámkách. '
        . 'Různé věci dej do samostatných návrhů. Chybějící podstatný údaj (částka, dodavatel, termín) označ [doplnit: …]. Nic nevymýšlej.'],
    'rationale' => ['Napsat odůvodnění', 'Napiš pro vlastníky úvodní text a odůvodnění k hlasování, jehož název a návrhy usnesení jsou v kontextu: proč se o věci rozhoduje, co návrh obnáší (náklady, termíny, dopady) '
        . 'a co se stane při přijetí a při nepřijetí. Vycházej jen z poznámek níže a z kontextu, nic nedomýšlej. Když jsou v kontextu data hlasování, na konci jednou větou napiš, do kdy hlasovat.'],
    'invite' => ['Napsat pozvánku', 'Napiš e-mailovou pozvánku vlastníkům na akci, jejíž údaje jsou v kontextu (název, datum, čas, místo, program, podklady, odkaz). '
        . 'Datum, čas a místo dej hned na začátek tučně. Je-li v kontextu program, uveď všechny jeho body jako výčet ve stejném pořadí a znění (můžeš jen opravit pravopis). '
        . 'U shromáždění vlastníků připomeň, že kdo nemůže přijít, může se nechat zastoupit na základě plné moci, a že pro usnášeníschopnost je potřeba přítomnost vlastníků s potřebným podílem hlasů. '
        . 'Na podklady a potvrzení účasti odkaž přesně adresou z kontextu – jiné adresy nevymýšlej. Text níže jsou poznámky nebo koncept výboru; co v nich je navíc, zapracuj.'],
    // Inzerát vlastníka bytu (app/ext/listing_lib.php): údaje z formuláře přicházejí jako kontext.
    'listing' => ['Napsat inzerát', 'Z poznámek vlastníka níže a z údajů v kontextu (typ inzerátu, dispozice, podlahová plocha bytu, balkon / lodžie a jejich plocha – uveď je zvlášť, nesčítej je, patro, cena, energetická třída, lokalita, vybavení a příslušenství – sklep, parkování, výtah, stav, zařízení a spotřebiče, vytápění, internet, u pronájmu kauce, minimální doba nájmu, domácí zvířata a termín nastěhování) napiš text inzerátu na prodej nebo pronájem bytu. '
        . 'Tento text nepíše výbor, ale vlastník bytu, a čtou ho zájemci o byt – piš poutavě, ale věcně a pravdivě, česky, bez superlativů a bez emoji. '
        . 'Začni krátkým shrnutím (co, kde, jak velké), pak popis bytu, domu a okolí, nakonec praktické informace (dostupnost, k nastěhování, vybavení). '
        . 'Použij jen fakta z poznámek a kontextu; nic nevymýšlej (žádné vybavení, rekonstrukce, výhled, parkování, sklep ani MHD, pokud nejsou uvedené). '
        . 'Když chybí důležitý údaj, který zájemci obvykle hledají (stav bytu, vybavení, sklep, kdy je volný), napiš na jeho místo [doplnit: …]. Číslo bytu, vchod ani jména sousedů neuváděj. Cenu a kontakt do textu nepiš – web je ukazuje zvlášť.'],
    'fb' => ['Zkrátit pro Facebook', 'Z textu inzerátu v kontextu (a z rozepsaného příspěvku níže, je-li nějaký) napiš krátký příspěvek do facebookové skupiny nebo na Bazoš: nejvýše 600 znaků, bez emoji, bez hashtagů. '
        . 'První řádek: typ, dispozice, plocha a lokalita. Pak 2–4 krátké věty s tím nejdůležitějším z inzerátu. Cenu uveď přesně podle kontextu. Nic nepřidávej, co v textu ani kontextu není. Odkaz nepiš – připojí se sám.'],
    // Autopilot výboru (app/ext/autopilot_lib.php): jen po klepnutí výboru, text se nikam sám neodesílá.
    'supplier' => ['Připravit text pomocí AI', 'Uprav níže e-mail výboru dodavateli (objednávka revize nebo opravy, poptávka nabídky): zdvořile, věcně a stručně. Zachovej všechny údaje – adresu, názvy, popis závady či nálezu, termíny – a oslovení i podpis z textu; nic nepřidávej (žádné ceny, termíny ani jména, která v textu nejsou). Vrať jen text e-mailu.'],
    // Výběr dodavatele opravy (app/ext/opravy_lib.php): text poptávky, kterou výbor pošle osloveným firmám. Oprava je v kontextu.
    'inquiry' => ['Navrhnout text poptávky', 'Napiš e-mailovou poptávku, kterou výbor společenství vlastníků pošle několika firmám, aby podaly nabídku na opravu popsanou v kontextu. '
        . 'Zdvořile, věcně a stručně: co je potřeba opravit, a požádej o cenu bez DPH s rozpisem prací a materiálu, termín provedení, délku záruky a platnost nabídky; nabídni prohlídku na místě po domluvě. '
        . 'Vycházej jen z kontextu a z poznámek níže (je-li v poli rozepsaný text, dopracuj ho); nic nevymýšlej – žádné rozměry, ceny, termíny ani jména. Chybějící údaj, který firma potřebuje, označ [doplnit: …]. '
        . 'Oslovení napiš obecné („Dobrý den,“), na konec podpis výboru s názvem společenství a místo pro kontakt [doplnit: kontakt]. Vrať jen text e-mailu.'],
    'monthly' => ['Uhladit pomocí AI', 'Text níže je strukturovaný přehled toho, co se v domě za měsíc udělalo, sestavený z evidence webu. Přepiš ho na krátkou, přívětivou aktualitu výboru pro obyvatele: úvodní věta, pak výčet hotových věcí (řádky začínající „- “), na konci poděkování. Zachovej všechna fakta, názvy, počty a data; nic nepřidávej a nic nevynechávej.'],
    // Překlad jednoho oznámení (12/2026: služby z kreditu jsou ve všech edicích, i bez jazykových verzí webu). Model vrátí jen
    // překlad; ai_run ho připojí pod nezměněný český text s nadpisem jazyka (AI_TR_HEADS).
    'tr_uk' => ['Přidat překlad do ukrajinštiny', 'Přelož text níže do ukrajinštiny. U tohoto úkolu piš ukrajinsky, ne česky. Překládej věrně, nic nepřidávej ani nevynechávej. Data, časy, částky, čísla bytů, jména, adresy, e-maily, telefony a odkazy ponech přesně. Zachovej odstavce a formátování (**tučně**, odrážky „- “). Vrať jen překlad, bez českého originálu a bez nadpisu.'],
    'tr_en' => ['Přidat překlad do angličtiny', 'Přelož text níže do angličtiny. U tohoto úkolu piš anglicky, ne česky. Překládej věrně, nic nepřidávej ani nevynechávej. Data, časy, částky, čísla bytů, jména, adresy, e-maily, telefony a odkazy ponech přesně. Zachovej odstavce a formátování (**tučně**, odrážky „- “). Vrať jen překlad, bez českého originálu a bez nadpisu.'],
    'tr_vi' => ['Přidat překlad do vietnamštiny', 'Přelož text níže do vietnamštiny. U tohoto úkolu piš vietnamsky, ne česky. Překládej věrně, nic nepřidávej ani nevynechávej. Data, časy, částky, čísla bytů, jména, adresy, e-maily, telefony a odkazy ponech přesně. Zachovej odstavce a formátování (**tučně**, odrážky „- “). Vrať jen překlad, bez českého originálu a bez nadpisu.'],
    'reply' => ['Navrhnout odpověď', 'Napiš krátkou odpověď výboru obyvateli na jeho hlášení uvedené v kontextu. Poznámky níže říkají, co mu má výbor sdělit; když jsou prázdné, potvrď přijetí a napiš, že se výbor ozve.'],
];

/** Nadpis nad připojeným překladem oznámení (úkoly tr_*). */
const AI_TR_HEADS = ['tr_uk' => 'Українською', 'tr_en' => 'In English', 'tr_vi' => 'Tiếng Việt'];
/** Úkoly překladu jednoho oznámení – v každé edici; kde web má automatické jazykové verze (aif_tr_on), nejsou potřeba. */
function ai_translate_tasks(): array
{
    return function_exists('aif_tr_on') && aif_tr_on() ? [] : array_keys(AI_TR_HEADS);
}
/** Český text a pod ním překlad s nadpisem jazyka; starší překlad do téhož jazyka (od jeho nadpisu dál) se nahradí. */
function ai_append_translation(string $original, string $task, string $translation): string
{
    $head = '**' . AI_TR_HEADS[$task] . ':**';
    $pos = mb_strpos($original, $head);
    $base = rtrim($pos === false ? $original : mb_substr($original, 0, $pos));
    return $base . "\n\n" . $head . "\n" . trim($translation);
}

const AI_SYSTEM = <<<'TXT'
Pomáháš výboru společenství vlastníků jednotek (SVJ) psát texty na web domu a do e-mailů vlastníkům. Čtou je sousedé různého věku, často na telefonu, a potřebují rychle pochopit, co se děje, kdy, kde a co mají udělat.

Piš česky, věcně a zdvořile, s vykáním (Vy, Vám), bez úřednických frází a bez reklamního nadšení. Nejdůležitější informaci dej na začátek.

Drž se jen toho, co je v zadání. Nevymýšlej data, časy, částky, jména ani důvody – výbor za text ručí. Když zjevně chybí údaj, bez kterého text nedává smysl (například datum nebo čas), napiš na jeho místo [doplnit: co chybí].

Výstup se vloží rovnou do formuláře, proto vrať jen samotný text: bez úvodu, bez vysvětlení, bez nadpisu a bez podpisu. Formátování je jednoduché: odstavce oddělené prázdným řádkem, výčet řádky začínající „- “, zvýraznění **tučně** jen u toho nejdůležitějšího (typicky datum a čas).
TXT;

/**
 * Modely, ze kterých si vybírá výbor domu (Nastavení → Umělá inteligence): id => [název, krátký kód pro ceny v konzoli,
 * výchozí cena vstupu a výstupu v Kč za milion tokenů (ceník Anthropic 11/2026 při kurzu 23 Kč/$), srovnání pro výbor].
 * Kredit domu se strhává podle ceny zvoleného modelu × přirážka; ceny lze upravit v konzoli.
 */
const AI_MODELS = [
    'claude-haiku-5-5' => ['Úsporný', 'haiku', 2.3, 11.5, ['use' => 'Krátké oznámení, uhlazení a zkrácení textu, SMS', 'czech' => 'dobrá, u dlouhých textů občas méně přesná', 'speed' => 'nejrychlejší']],
    'claude-sonnet-5-5' => ['Vyvážený', 'sonnet', 46.0, 230.0, ['use' => 'Všechny běžné úkoly výboru včetně zápisů a odpovědí obyvatelům', 'czech' => 'velmi dobrá', 'speed' => 'rychlý']],
    'claude-opus-5-5' => ['Nejpřesnější', 'opus', 92.0, 460.0, ['use' => 'Dlouhé zápisy ze shromáždění, rozbor stanov, náročné dopisy', 'czech' => 'nejlepší', 'speed' => 'pomalejší']],
];
/** Ceny modelu v Kč za milion tokenů [vstup, výstup] z konzole (Opus: původní klíče ai_price_in/out); neznámý model = ceny Opusu. */
function ai_model_prices(string $model): array
{
    $short = AI_MODELS[$model][1] ?? 'opus';
    $def = AI_MODELS['claude-opus-5-5'];
    foreach (AI_MODELS as $id => $m) {
        if ($m[1] === $short) {
            $def = $m;
        }
    }
    $suffix = $short === 'opus' ? '' : '_' . $short;
    $get = function (string $key, float $fallback): float {
        $v = function_exists('pset') ? pset($key) : '';
        return $v === '' ? $fallback : max(0.0, (float) str_replace(',', '.', $v));
    };
    return [$get('ai_price_in' . $suffix, $def[2]), $get('ai_price_out' . $suffix, $def[3])];
}
/** Model zvolený výborem tohoto domu (jen z nabídky AI_MODELS), nebo ''. */
function ai_tenant_model(): string
{
    if (!function_exists('setting') || !defined('TENANT') || TENANT === '') {
        return '';
    }
    try {
        $m = setting('ai_model');
    } catch (Throwable) {
        return '';
    }
    return isset(AI_MODELS[$m]) ? $m : '';
}
/**
 * Orientační cena jednoho běžného použití v Kč pro dům (cca 2 000 tokenů vstupu a 1 000 výstupu, včetně přirážky).
 * Jen pro srovnání modelů na obrazovce – skutečná cena závisí na délce textu.
 */
function ai_model_use_czk(string $model, int $in = 2000, int $out = 1000): float
{
    [$pin, $pout] = ai_model_prices($model);
    $markup = function_exists('pset') ? max(1.0, (float) str_replace(',', '.', pset('ai_markup') ?: '3')) : 3.0;
    return max(ai_min_charge_h() / 100, ($in * $pin + $out * $pout) / 1000000 * $markup);
}
/** „Úsporný asi 0,05 Kč, Vyvážený asi 0,97 Kč, Nejpřesnější asi 1,93 Kč“ – orientační ceny běžného použití pro texty a ceník. */
function ai_price_examples(): string
{
    $out = [];
    foreach (AI_MODELS as $id => $m) {
        $out[] = $m[0] . ' asi ' . number_format(ai_model_use_czk($id), 2, ',', "\u{a0}") . "\u{a0}Kč";
    }
    $min = ai_min_charge_h();
    return implode(', ', $out) . ($min > 0 ? '; nejméně ' . number_format($min / 100, 2, ',', "\u{a0}") . "\u{a0}Kč za jedno použití" : '');
}
function ai_settings(): array
{
    $c = (array) (app_config()['ai'] ?? []);
    $model = (string) ($c['model'] ?? 'claude-sonnet-5-5');
    $limit = (int) ($c['monthly_limit'] ?? 30);
    $plus = false;
    // Na platformě určuje limit hlavní správce: základní počet použití je v ceně, vyšší má web s doplňkem AI Plus.
    if (platform_enabled() && defined('TENANT') && TENANT !== '') {
        $plus = ai_plus_active(tenant_row(TENANT));
        // Od 12/2026 není AI v ceně žádné edice (rozhodnutí provozovatele): každé použití se platí z kreditu služeb podle
        // modelu, který si dům zvolil. Doběhnou jen použití, která si dům zaplatil dřív (plan_ai_kept, doplněk AI Plus).
        $limit = function_exists('plan_ai_kept') ? plan_ai_kept() : 0;
        if ($plus) {
            $limit = max($limit, pset_int('lim_premium_ai', 0, 100000));   // dříve zaplacený doplněk AI Plus platí do konce období
        }
    }
    // Model zvolený v konzoli platí pro všechny weby i pro zkoušku spojení v konzoli.
    if (platform_enabled() && pset('ai_model') !== '') {
        $model = pset('ai_model');
    }
    // Výbor domu si model vybral sám (Nastavení → Umělá inteligence): platí pro jeho web a podle něj se účtuje.
    if (platform_enabled() && ($own = ai_tenant_model()) !== '') {
        $model = $own;
    }
    // AI, kterou platí provozovatel, má vlastní model bez ohledu na volbu domu (ai_with_model).
    $model = $GLOBALS['AI_MODEL_FORCE'] ?? $model;
    // Klíč bez mezer a zalomení řádků kolem (častá chyba při vkládání do config.php).
    // workspace_id je potřeba jen u osobního klíče (sk-ant-usr…), který není vázaný na jeden workspace.
    return ['key' => trim((string) ($c['api_key'] ?? '')), 'model' => $model, 'base_url' => (string) ($c['base_url'] ?? ''), 'limit' => $limit, 'plus' => $plus,
        'credits' => ai_credits_mode(),
        'workspace' => trim((string) ($c['workspace_id'] ?? ''))];
}
/**
 * Automatický náhradní model při odmítnutí (server-side fallback) jen u modelů, které ho podporují (Opus, Sonnet 5.5, Fable,
 * Mythos). Haiku 5.5 a starší modely ho nemají – parametry se jim neposílají. Rozbaluje se jako první argument create().
 */
function ai_fallback_args(string $model): array
{
    return preg_match('/^claude-(opus-5|sonnet-5-5|fable-5|mythos-5)/', $model) ? ['fallbacks' => 'default', 'betas' => ['server-side-fallback-2026-07-01']] : [];
}
/** Volby požadavku pro knihovnu Anthropic: hlavička workspace u klíčů, které ho samy neurčují. */
function ai_request_options(array $cfg): ?array
{
    return $cfg['workspace'] !== '' ? ['extraHeaders' => ['anthropic-workspace-id' => $cfg['workspace']]] : null;
}
/** Knihovna je nainstalovaná (složka vendor vedle index.php). */
function ai_sdk_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        $ready = class_exists(\Anthropic\Client::class);
    }
    return $ready;
}
/** Pomocník je k dispozici: klíč v nastavení serveru, knihovna na místě a správce webu ho nemá vypnutý. */
/** Na serveru je pomocník nastaven (klíč a knihovna), bez ohledu na to, zda ho konkrétní web má zapnutý. */
/** Ukázkový web: AI je vidět a „odpovídá“, ale nic se neposílá ke zpracování – žádné tokeny (12/2026). */
function ai_demo(): bool
{
    return !empty($GLOBALS['DEMO']);
}
function ai_configured(): bool
{
    return ai_demo() || (ai_settings()['key'] !== '' && ai_sdk_ready());
}
/** Proč AI na tomto webu nefunguje – věta pro výbor (nastavení, hlášky); '' = funguje. */
function ai_off_reason(): string
{
    return match (true) {
        ai_available() => '',
        !ai_demo() && ai_paused() => 'AI teď dočasně vypnul provozovatel služby pro všechny weby.',
        !ai_configured() => 'AI na tomto webu není nastavená' . (function_exists('plan_managed') && plan_managed() ? ' – zapíná ji provozovatel služby.' : ' – na serveru chybí klíč k AI.'),
        default => 'AI je na tomto webu vypnutá. Zapnete ji v Nastavení webu v části Umělá inteligence.',
    };
}
function ai_available(): bool
{
    // Weby jiných oborů měly do 1/2027 ai_enabled napevno vypnuté, volba vedení je proto pod vlastním klíčem.
    $on = setting_on(function_exists('obor_live') && obor_live() ? 'obor_ai' : 'ai_enabled', true);
    return ai_demo() ? $on : !ai_paused() && ai_settings()['key'] !== '' && $on && ai_sdk_ready();
}
/** Ukázková odpověď pomocníka sestavená bez AI z textu, který uživatel zadal. */
function ai_demo_text(string $task, string $input): string
{
    $note = '(Ukázka – ve vlastním webu text napíše AI podle Vašich poznámek.)';
    $t = trim(preg_replace('/[ \t]+/u', ' ', $input));
    $sentences = preg_split('/(?<=[.!?])\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $cap = fn(string $x) => $x === '' ? '' : mb_strtoupper(mb_substr($x, 0, 1)) . mb_substr($x, 1);
    return match ($task) {
        'polish' => $cap($t) . (preg_match('/[.!?]$/u', $t) ? '' : '.'),
        'shorten' => implode(' ', array_slice($sentences, 0, max(1, (int) ceil(count($sentences) / 2)))),
        'sms' => mb_substr($t, 0, 150),
        'supplier', 'monthly' => $t . "\n\n" . $note,
        'inquiry' => "Dobrý den,\n\nprosíme o nabídku na opravu v našem domě." . ($t !== '' ? ' ' . $cap($t) : '') . " Uveďte prosím cenu bez DPH, termín provedení a délku záruky.\n\nDěkujeme.\nVýbor společenství\n\n" . $note,
        'tr_uk', 'tr_en', 'tr_vi' => '(Ukázka – ve vlastním webu sem AI napíše překlad textu výše.)',
        'program', 'resolution' => implode("\n", array_map(fn($l) => ($task === 'program' ? '- ' : 'Shromáždění vlastníků schvaluje ') . trim($l, " -•\t"), array_filter(preg_split('/\R|;/u', $t)))) . "\n\n" . $note,
        default => "Vážení sousedé,\n\n" . ($t !== '' ? $cap($t) : 'zde bude text oznámení.') . "\n\nDěkujeme za pochopení.\nVýbor společenství\n\n" . $note,
    };
}
function ai_used(): int
{
    return (int) setting('ai_used_' . date('Y-m'), '0');
}
/** Zapíše skutečně spotřebované tokeny (účtuje je Anthropic) k webu a měsíci – kvůli hlídání nákladů. */
function ai_track_tokens($message): void
{
    $GLOBALS['AI_LAST_COST'] = ai_message_cost_czk($message);
    try {
        $GLOBALS['AI_LAST_TOKENS'] = [(int) $message->usage->inputTokens + (int) ($message->usage->cacheCreationInputTokens ?? 0) + (int) ($message->usage->cacheReadInputTokens ?? 0), (int) $message->usage->outputTokens];
    } catch (Throwable $e) {
        unset($GLOBALS['AI_LAST_TOKENS']);
    }
    try {
        $u = $message->usage;
        $in = (int) $u->inputTokens + (int) ($u->cacheCreationInputTokens ?? 0) + (int) ($u->cacheReadInputTokens ?? 0);
        $out = (int) $u->outputTokens;
        $mczk = (int) round(($GLOBALS['AI_LAST_COST'] ?? 0.0) * 1000);   // skutečný náklad v tisícinách Kč podle zvoleného modelu
        foreach (['ai_tin_' => $in, 'ai_tout_' => $out, 'ai_mczk_' => $mczk] as $k => $n) {
            q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = value + ?", [$k . date('Y-m'), (string) $n, $n]);
        }
    } catch (Throwable $e) {
        error_log('SVJ web, AI tokeny: ' . $e->getMessage());
    }
}
/** Odhad nákladu v Kč za dané tokeny podle cen v konzoli (Kč za milion vstupních / výstupních tokenů). */
function ai_cost_czk(int $in, int $out, ?string $model = null): float
{
    if (!function_exists('pset')) {
        return 0.0;
    }
    $model ??= ai_settings()['model'];
    [$pin, $pout] = ai_model_prices($model);
    return ($in * $pin + $out * $pout) / 1000000 * ai_long_prompt_factor($model, $in);
}
/**
 * Skutečná cena jednoho volání v Kč podle cen tokenů zvoleného modelu (konzole; od 12/2026 si model volí výbor domu):
 * vstup, zápis do cache 1,25× vstupu, čtení z cache 0,1× vstupu, výstup; u dlouhého zadání násobek podle AI_LONG_PROMPT.
 */
function ai_message_cost_czk($message): float
{
    try {
        $u = $message->usage;
        $model = ai_settings()['model'];
        [$pin, $pout] = ai_model_prices($model);
        $prompt = (int) $u->inputTokens + (int) ($u->cacheCreationInputTokens ?? 0) + (int) ($u->cacheReadInputTokens ?? 0);
        return ((int) $u->inputTokens * $pin + (int) ($u->cacheCreationInputTokens ?? 0) * $pin * 1.25 + (int) ($u->cacheReadInputTokens ?? 0) * $pin * 0.1
            + (int) $u->outputTokens * $pout) / 1000000 * ai_long_prompt_factor($model, $prompt);
    } catch (Throwable $e) {
        return 0.0;
    }
}
/** Kolik haléřů kreditu stojí volání: skutečná cena × přirážka z konzole (výchozí 3), nahoru na haléře, aspoň 1 haléř. */
function ai_charge_h(float $costCzk): int
{
    $markup = function_exists('pset') ? max(1.0, (float) str_replace(',', '.', pset('ai_markup') ?: '3')) : 3.0;
    return max(1, ai_min_charge_h(), (int) ceil(round($costCzk * $markup * 100, 6)));
}
/**
 * Nejnižší cena jednoho použití AI v haléřích (konzole: ai_min_charge v Kč, výchozí 0,20 Kč; 0 = bez minima).
 * U nejlevnějšího modelu vychází trojnásobek skutečné ceny na pár haléřů – minimum pokrývá režii služby.
 */
function ai_min_charge_h(): int
{
    $v = function_exists('pset') ? pset('ai_min_charge') : '';
    return max(0, (int) round((float) str_replace(',', '.', $v === '' ? '0.2' : $v) * 100));
}
/** Od kolika tokenů zadání je model dražší a kolikrát (ceník výrobce): Haiku 5.5 nad 100 000 tokenů 5× vstup i výstup. */
const AI_LONG_PROMPT = ['haiku' => [100000, 5.0]];
/** Násobek ceny podle délky zadání (vstup včetně cache) pro daný model; běžně 1. */
function ai_long_prompt_factor(string $model, int $promptTokens): float
{
    $r = AI_LONG_PROMPT[AI_MODELS[$model][1] ?? ''] ?? null;
    return $r && $promptTokens > $r[0] ? $r[1] : 1.0;
}
/** Platí se AI na tomto webu kredity? (jen na platformě; samostatná instalace má jen měsíční limit z config.php). */
function ai_credits_mode(): bool
{
    return function_exists('platform_enabled') && platform_enabled() && defined('TENANT') && TENANT !== '';
}
/** Cena tokenů z konzole (Kč za milion, může mít desetinná místa). */
function ai_token_price(string $key): float
{
    return max(0.0, (float) str_replace(',', '.', pset($key)));
}
/** Částka v Kč pro přehled nákladů: malé částky s haléři. */
function ai_czk(float $x): string
{
    return number_format($x, $x < 100 ? 2 : 0, ',', "\u{a0}") . "\u{a0}Kč";
}
/** Zbývající kredit pro AI v celých kreditech (1 kredit = 1 Kč) – od 2027 kredit služeb domu (app/ext/credit_lib.php). */
function ai_credits(): int
{
    return ai_credits_mode() && function_exists('credit_balance_h') ? intdiv(max(0, credit_balance_h(TENANT)), 100) : 0;
}
/** Smí web teď použít AI? Nejdřív použití v ceně edice, pak dokoupené kredity. Vrací null, nebo text chyby. */
function ai_quota_error(): ?string
{
    if (ai_demo()) {
        return null;
    }
    if (!empty($GLOBALS['AI_OPERATOR_PAYS'])) {
        return ai_op_error();
    }
    $s = ai_settings();
    $limit = $s['limit'];
    if (!$s['credits']) {
        return $limit === 0 || ai_used() < $limit ? null : 'Měsíční limit AI (' . $limit . ' použití) je vyčerpán. Obnoví se prvního dne příštího měsíce.';
    }
    if (ai_used() < $limit || ai_credits() > 0) {
        return null;
    }
    if (function_exists('obor_live') && obor_live()) {
        return shop_text('AI se platí z kreditu služeb a ten je teď prázdný. Dobijte ho v části Kredit služeb (1 kredit = 1 Kč).');
    }
    return shop_text($limit === 0
        ? 'Měsíční limit AI: v edici ' . (function_exists('plan_edition') && defined('EDITIONS') ? EDITIONS[plan_edition()] : 'Zdarma') . ' není AI v ceně, platí se z kreditu služeb. Dobijte ho v části Kredit služeb (1 kredit = 1 Kč).'
        : 'Měsíční limit AI (' . $limit . ' použití v ceně edice) je vyčerpán. Další použití se platí z kreditu služeb – dobijte ho v části Kredit služeb, nebo počkejte na 1. den příštího měsíce.');
}
/** Použití AI v ceně ještě zbývají, nebo jsou kredity (pro skrytí AI funkcí obyvatelům, když by stejně nefungovaly). */
function ai_has_budget(): bool
{
    return ai_quota_error() === null;
}
/** První nabídka AI bez kreditu na stránce je celá, další u téže stránky už jen krátké. */
function ai_upsell_first(): bool
{
    $first = empty($GLOBALS['AI_UPSELL_SHOWN']);
    $GLOBALS['AI_UPSELL_SHOWN'] = true;
    return $first;
}
/** Jak je na tom kredit, na který AI čeká: dům, který nikdy nedobil, ho nemá „vyčerpaný“ (12/2026). */
function ai_credit_empty_text(): string
{
    return function_exists('credit_lots') && defined('TENANT') && !pq('SELECT 1 FROM credit_ledger WHERE tenant = ? LIMIT 1', [TENANT])->fetchColumn() ? 'který zatím nemáte' : 'který je teď vyčerpaný';
}
/**
 * Nabídka AI u funkce, na kterou teď není kredit (zásada 12/2026: kde AI umí pomoci, web to řekne i domu bez kreditu).
 * $what = jedna věta, co AI na tomto místě udělá. S kreditem, na ukázce a tam, kde výbor AI vypnul, vrací '' –
 * tlačítko funkce pak mluví samo. Vrací hotové HTML.
 */
function ai_budget_note(string $what): string
{
    if (ai_demo() || !ai_available() || !ai_credits_mode() || ai_has_budget()) {
        return '';
    }
    if (is_accountant()) {
        return '<p class="ai-box ai-upsell"><span class="ai-label">AI</span> ' . e($what) . ' Teď na ni není kredit, dobíjí ho výbor.</p>';
    }
    if (!credit_shown()) {   // aplikace pro iPhone: bez ceny a bez výzvy k dobití
        return '<p class="ai-box ai-upsell"><span class="ai-label">AI</span> ' . e($what) . ' Teď ji použít nejde, kredit služeb je vyčerpaný.</p>';
    }
    return '<p class="ai-box ai-upsell"><span class="ai-label">AI</span> ' . e($what) . ' AI se platí z kreditu služeb, ' . ai_credit_empty_text() . '. Jedno použití stojí podle zvoleného modelu haléře až koruny' . bez_dph() . ' ('
        . e(ai_price_examples()) . '). <a href="' . e(url('/admin/kredit')) . '#dobit">Dobít kredit služeb</a></p>';
}
/** Odkaz na dokoupení AI kreditů pro správce (jen na platformě, kde se kredity prodávají). */
function ai_buy_link(): array
{
    return function_exists('platform_enabled') && platform_enabled() && function_exists('is_admin') && is_admin() && credit_shown()
        ? ['buy' => url('/admin/kredit') . '#dobit'] : [];
}
/**
 * Započte jedno použití AI: v rámci použití v ceně edice, po jejich vyčerpání odečte kredity podle skutečné ceny volání × přirážka.
 * $message = odpověď služby (kvůli spotřebovaným tokenům); bez ní se vezme poslední volání (ai_track_tokens).
 * $what = na co se AI použila (do záznamu spotřeby, Předplatné → Spotřeba AI).
 */
function ai_count_use($message = null, string $what = ''): void
{
    if (!empty($GLOBALS['AI_OPERATOR_PAYS'])) {
        ai_log_use($message, $what, 0, 'free');
        $message !== null && ai_op_track($message);
        return;
    }
    $s = ai_settings();
    if ($s['credits'] && ai_used() >= $s['limit']) {
        $cost = $message !== null ? ai_message_cost_czk($message) : (float) ($GLOBALS['AI_LAST_COST'] ?? 0.0);
        // Z kreditu služeb přesně podle ceny zvoleného modelu (v haléřích), nejvýš kolik zbývá (souběh dvou dotazů) –
        // zůstatek nikdy nejde do minusu.
        $h = min(ai_charge_h($cost), function_exists('credit_balance_h') ? max(0, credit_balance_h(TENANT)) : 0);
        if ($h > 0 && function_exists('credit_charge')) {
            credit_charge(TENANT, $h, 'ai', $what !== '' ? $what : 'Použití AI', '', 1, (string) (user()['name'] ?? 'web'));
        }
        q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = value + ?", ['ai_credh_' . date('Y-m'), (string) $h, $h]);
        if (!in_array(user()['role'] ?? '', ['admin', 'ucetni'], true)) {   // útrata obyvatel – pro měsíční limit, který nastavuje výbor
            q("INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = value + ?", ['ai_resh_' . date('Y-m'), (string) $h, $h]);
        }
        setting('__reset');
        ai_log_use($message, $what, $h, 'credits_h');
        return;
    }
    q("INSERT INTO settings (`key`, value) VALUES (?, '1') ON CONFLICT(`key`) DO UPDATE SET value = value + 1", ['ai_used_' . date('Y-m')]);
    setting('__reset');
    ai_log_use($message, $what, 0, $s['credits'] ? 'included' : 'free');
}

// ---------- Záznam spotřeby AI (kdo, kdy, na co, kolik kreditů) ----------

$GLOBALS['EXT_BACKUP'][] = ['ready' => 'ai_log_ready', 'tables' => ['ai_log']];
/** Jak bylo použití hrazeno. */
const AI_LOG_PAID = ['included' => 'v ceně edice', 'credits' => 'z kreditů', 'credits_h' => 'z kreditu', 'free' => 'zdarma'];
/** Kolik Kč z kreditu stálo AI tento měsíc (dřívější celé kredity + od 12/2026 haléře). */
function ai_month_spent_czk(?string $ym = null): float
{
    $ym ??= date('Y-m');
    return (int) setting('ai_cred_' . $ym, '0') + (int) setting('ai_credh_' . $ym, '0') / 100;
}

function ai_log_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = pdo_key($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = db_has_table($pdo, 'ai_log');
    if ($exists) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    // cost_h = skutečná cena v haléřích (podle cen tokenů v konzoli); credits = odečtené kredity (0 = v ceně / zdarma).
    $pdo->exec("CREATE TABLE ai_log ($id, at {$s(19)}, user_id $int, what {$s(200)}, tokens_in $int, tokens_out $int, cost_h $int, credits $int, paid {$s(10)})"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX ai_log_at ON ai_log (at)');
}
/** Zapíše jedno použití AI do záznamu spotřeby. Chyba zápisu nikdy nezastaví práci s AI. */
function ai_log_use($message, string $what, int $credits, string $paid): void
{
    try {
        ai_log_ready();
        $in = $out = 0;
        $cost = 0.0;
        if ($message !== null && isset($message->usage)) {
            $u = $message->usage;
            $in = (int) $u->inputTokens + (int) ($u->cacheCreationInputTokens ?? 0) + (int) ($u->cacheReadInputTokens ?? 0);
            $out = (int) $u->outputTokens;
            $cost = ai_message_cost_czk($message);
        } elseif (isset($GLOBALS['AI_LAST_TOKENS'])) {
            [$in, $out] = $GLOBALS['AI_LAST_TOKENS'];
            $cost = (float) ($GLOBALS['AI_LAST_COST'] ?? 0.0);
        }
        q('INSERT INTO ai_log (at, user_id, what, tokens_in, tokens_out, cost_h, credits, paid) VALUES (?,?,?,?,?,?,?,?)',
            [date('Y-m-d H:i:s'), (int) (user()['id'] ?? 0), mb_substr($what !== '' ? $what : 'Použití AI', 0, 200), $in, $out, (int) round($cost * 100), $credits, $paid]);
    } catch (Throwable $e) {
        error_log('SVJ web, záznam spotřeby AI: ' . $e->getMessage());
    }
}
/** Záznam spotřeby za měsíc 'Y-m' (nejnovější první) se jménem toho, kdo AI použil. */
function ai_log_month(string $ym): array
{
    ai_log_ready();
    return all('SELECT l.*, u.name AS user_name FROM ai_log l LEFT JOIN users u ON u.id = l.user_id WHERE l.at >= ? AND l.at < ? ORDER BY l.id DESC LIMIT 2000',
        [$ym . '-01', date('Y-m-01', strtotime($ym . '-01 +1 month'))]);
}
/** Zavolá Claude a vrátí ['text' => …] nebo ['error' => …]. Chybu vždy vrací jako srozumitelnou větu pro správce. */
function ai_run(string $task, string $input, string $context = ''): array
{
    $cfg = ai_settings();
    $kind = function_exists('obor_live') && obor_live() ? obor() : '';   // jiný obor než SVJ má vlastní zadání (app/ext/oborai_lib.php)
    $own = $kind !== '' && isset(AI_TASKS[$task]) ? obor_ai_task($kind, $task) : null;
    if (!isset(AI_TASKS[$task]) || ($kind !== '' && $own === null)) {
        return ['error' => 'Neznámý úkol.'];
    }
    if (!ai_available()) {
        return ['error' => 'AI pomocník není na tomto webu zapnutý.'];
    }
    // Od 2027 je AI ve všech edicích; platí se z kreditu služeb (ai_quota_error).
    $input = trim($input);
    if ($input === '' && !in_array($task, ['reply', 'invite', 'rationale', 'fb', 'inquiry'], true)) {
        return ['error' => 'Nejdřív napište text nebo aspoň pár poznámek.'];
    }
    if (mb_strlen($input) + mb_strlen($context) > ($task === 'minutes' ? 120000 : 20000)) {
        return ['error' => 'Text je na pomocníka příliš dlouhý (nejvýše ' . ($task === 'minutes' ? '120 000' : '20 000') . ' znaků). Zkraťte ho, nebo ho zpracujte po částech.'];
    }
    if ($quota = ai_quota_error()) {
        return ['error' => $quota] + ai_buy_link();
    }
    // Uhlazení a zkrácení pracují jen s textem v poli – údaje z formuláře (datum, místo…) by do něj model jinak doplnil.
    if (in_array($task, ['polish', 'shorten'], true) || isset(AI_TR_HEADS[$task])) {
        $context = '';
    }
    // Překlad: do modelu jde jen český text bez dřívějších překladů; výsledek se připojí pod originál.
    $trOriginal = $input;
    if (isset(AI_TR_HEADS[$task])) {
        $cut = $input;
        foreach (AI_TR_HEADS as $h) {
            $p = mb_strpos($cut, '**' . $h . ':**');
            $cut = $p === false ? $cut : mb_substr($cut, 0, $p);
        }
        $input = trim($cut);
    }
    // Kontext domu (app/ext/aictx_lib.php): statický blok do systémové zprávy (prompt caching), doplněk zadání podle úkolu.
    $house = $kind === '' && function_exists('aictx_for_task') ? aictx_for_task($task) : ['house' => '', 'extra' => ''];
    $instruction = ($own ?? AI_TASKS[$task][1]) . ($house['house'] === '' ? "\n\n" . ($kind === '' ? 'Společenství: ' : 'Název: ') . site('full') : '') . ($house['extra'] !== '' ? "\n\n" . $house['extra'] : '');
    $result = ai_text_call($instruction, $task, $input, $context, $house['house']);
    if (isset($result['message'])) {
        ai_count_use($result['message'], AI_TASKS[$task][0] . (!empty($GLOBALS['AI_RESIDENT']) ? ' (obyvatel)' : ''));
        ai_track_tokens($result['message']);
        unset($result['message']);
    }
    if (isset($result['text']) && isset(AI_TR_HEADS[$task])) {
        $result['text'] = ai_append_translation($trOriginal, $task, $result['text']);
    }
    // Upozornění (např. „věc potřebuje kvalifikovanou většinu“) se do pole nevkládá, ukáže se zvlášť.
    if (isset($result['text']) && $house['extra'] !== '' && function_exists('aictx_split_note')) {
        [$text, $note] = aictx_split_note($result['text']);
        if ($text !== '') {
            $result['text'] = $text;
            if ($note !== '') {
                $result['note'] = $note;
            }
        }
    }
    return $result;
}
/**
 * Systémová zpráva jako bloky textu; poslední blok nese značku pro prompt caching. Statické části musí jít první
 * (pravidla služby, pak údaje domu), aby se prefix mezi požadavky neměnil. Pod minimální délkou se cache prostě nepoužije.
 */
function ai_system_blocks(string ...$parts): array
{
    $parts = array_values(array_filter($parts, fn($p) => trim($p) !== ''));
    $blocks = array_map(fn($p) => ['type' => 'text', 'text' => $p], $parts);
    if ($blocks) {
        $blocks[count($blocks) - 1]['cacheControl'] = ['type' => 'ephemeral'];
    }
    return $blocks;
}
/** Volání modelu bez kontroly limitů: vrací ['text' => …, 'truncated' => bool, 'message' => odpověď] nebo ['error' => …]. */
function ai_text_call(string $instruction, string $task, string $input, string $context = '', string $house = ''): array
{
    if (ai_demo()) {
        return ['text' => ai_demo_text($task, $input), 'truncated' => false];   // bez 'message' – nic se nepočítá ani neúčtuje
    }
    if (ai_paused()) {
        return ['error' => 'AI je teď vypnutá provozovatelem služby.'];
    }
    $cfg = ai_settings();
    $system = function_exists('obor_live') && obor_live() ? obor_ai_system(obor()) : AI_SYSTEM;
    $prompt = $instruction . ($context !== '' ? "\n\n<kontext>\n$context\n</kontext>" : '') . "\n\n<text>\n$input\n</text>";
    try {
        $client = new \Anthropic\Client(apiKey: $cfg['key'], baseUrl: $cfg['base_url'] !== '' ? $cfg['base_url'] : null);
        // Když model žádost z bezpečnostních důvodů odmítne, zkusí ji služba sama na náhradním modelu.
        // Krátké úpravy textu nepotřebují dlouhé přemýšlení: nízké úsilí = odpověď za pár sekund (hosting požadavek
        // po určité době utne). Zápis ze schůze je delší a náročnější, proto střední.
        $message = $client->beta->messages->create(...ai_fallback_args($cfg['model']), maxTokens: 16000, messages: [['role' => 'user', 'content' => $prompt]], model: $cfg['model'], system: $house !== '' ? ai_system_blocks($system, $house) : $system,
            outputConfig: ['effort' => $task === 'minutes' ? 'medium' : 'low'], requestOptions: ai_request_options($cfg));
    } catch (\Anthropic\Core\Exceptions\AuthenticationException | \Anthropic\Core\Exceptions\PermissionDeniedException $e) {
        error_log('SVJ web, AI: ' . $e->getMessage());
        return ['error' => 'Služba odmítla přihlašovací klíč. Zkontrolujte api_key v souboru storage/config.php.'];
    } catch (\Anthropic\Core\Exceptions\RateLimitException | \Anthropic\Core\Exceptions\OverloadedException $e) {
        return ['error' => 'Služba je teď přetížená. Zkuste to prosím za chvíli znovu.'];
    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        error_log('SVJ web, AI: ' . $e->getMessage());
        return ['error' => 'Služba vrátila chybu a text nevznikl. Podrobnosti jsou v protokolu serveru.'];
    } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
        error_log('SVJ web, AI: ' . $e->getMessage());
        return ['error' => 'Ke službě se nepodařilo připojit. Zkuste to prosím za chvíli znovu.'];
    } catch (Throwable $e) {
        error_log('SVJ web, AI: ' . $e->getMessage());
        return ['error' => 'AI pomocník teď není dostupný.'];
    }
    if ($message->stopReason === 'refusal') {
        return ['error' => 'Tento text pomocník zpracovat odmítl. Zkuste ho přeformulovat, nebo ho napište ručně.'];
    }
    $text = '';
    foreach ($message->content as $block) {
        if ($block->type === 'text') {
            $text .= $block->text;
        }
    }
    $text = trim($text);
    if ($text === '') {
        return ['error' => 'Pomocník nevrátil žádný text. Zkuste to znovu.'];
    }
    return ['text' => $text, 'truncated' => $message->stopReason === 'max_tokens', 'message' => $message];
}
/** Úkoly AI pomocníka, které smí použít i obyvatel (úprava vlastního textu). */
/**
 * Kolik Kč měsíčně smí AI pro obyvatele (asistent, úprava textu) stáhnout z kreditu domu – nastavuje výbor (výchozí 50 Kč,
 * 0 = obyvatelé AI z kreditu nečerpají). Po vyčerpání asistent odpovídá bez AI z dokumentů domu.
 */
const AI_RESIDENT_CAP_DEFAULT = 50;
function ai_resident_cap_kc(): int
{
    $v = setting('ai_resident_cap', (string) AI_RESIDENT_CAP_DEFAULT);
    return ctype_digit($v) ? min(100000, (int) $v) : AI_RESIDENT_CAP_DEFAULT;
}
/** Kolik haléřů z kreditu letos v tomto měsíci stála AI obyvatel. */
function ai_resident_spent_h(?string $ym = null): int
{
    return (int) setting('ai_resh_' . ($ym ?? date('Y-m')), '0');
}
/** Je pro obyvatele měsíční limit AI z kreditu vyčerpaný (nebo nulový)? Správců se netýká. */
function ai_resident_cap_reached(?array $u = null): bool
{
    $u ??= user();
    if (!ai_credits_mode() || in_array($u['role'] ?? '', ['admin', 'ucetni'], true)) {
        return false;
    }
    return ai_resident_spent_h() >= ai_resident_cap_kc() * 100;
}
const AI_RESIDENT_TASKS = ['polish', 'shorten', 'listing', 'fb'];
const AI_RESIDENT_DAILY = 20;
/** AI pomocník pro přihlášeného obyvatele: jen úprava vlastního textu, nejvýš 20× denně; počítá se do limitu webu. */
function ai_resident_available(): bool
{
    return ai_available() && setting_on('ai_residents', true) && ai_has_budget() && !ai_resident_cap_reached();
}
function ai_run_resident(array $user, string $task, string $input, string $context = ''): array
{
    if (!ai_resident_available()) {
        return ['error' => 'AI pomocník tu není zapnutý.'];
    }
    if (!in_array($task, AI_RESIDENT_TASKS, true)) {
        return ['error' => 'Tento úkol pomocníka je jen pro správce.'];
    }
    if (ai_resident_cap_reached($user)) {
        return ['error' => 'Pomocník pro obyvatele je tento měsíc vyčerpaný (limit nastavuje výbor). Text můžete odeslat i bez úprav.'];
    }
    $key = 'ai_res_' . (int) $user['id'] . '_' . date('Y-m-d');
    if ((int) setting($key, '0') >= AI_RESIDENT_DAILY) {
        return ['error' => 'Dnes jste pomocníka použili už ' . AI_RESIDENT_DAILY . '×. Zkuste to prosím zítra.'];
    }
    // Údaje z formuláře (kontext) jen u inzerátu; uhlazení a zkrácení pracují jen s vlastním textem (ai_run kontext zahodí).
    $GLOBALS['AI_RESIDENT'] = true;
    $r = ai_run($task, $input, in_array($task, ['listing', 'fb'], true) ? mb_substr($context, 0, 4000) : '');
    unset($GLOBALS['AI_RESIDENT']);
    if (isset($r['text'])) {
        q("INSERT INTO settings (`key`, value) VALUES (?, '1') ON CONFLICT(`key`) DO UPDATE SET value = value + 1", [$key]);
        setting('__reset');
    }
    return $r;
}
function ai_partner_available(): bool
{
    return ai_op_error() === null && ai_settings()['key'] !== '' && ai_sdk_ready();
}
/** Denní limit AI pomocníka v partnerském portálu (na firmu). */
const AI_PARTNER_DAILY = 50;
/** AI pomocník v partnerském portálu: texty firmy pro více domů (šablony, hromadná oznámení). Náklady nese platforma. */
function ai_run_partner(array $partner, string $task, string $input, string $context = ''): array
{
    if (!in_array($task, ['draft', 'polish', 'shorten'], true)) {
        return ['error' => 'Neznámý úkol.'];
    }
    if (!ai_partner_available()) {
        return ['error' => ai_op_error() ?? 'AI pomocník není zapnutý.'];
    }
    $input = trim($input);
    if ($input === '') {
        return ['error' => 'Nejdřív napište text nebo aspoň pár poznámek.'];
    }
    if (mb_strlen($input) + mb_strlen($context) > 20000) {
        return ['error' => 'Text je na pomocníka příliš dlouhý (nejvýše 20 000 znaků).'];
    }
    $key = 'pai_' . (int) $partner['id'] . '_' . date('Y-m-d');
    if ((int) pset($key) >= AI_PARTNER_DAILY) {
        return ['error' => 'Dnešní limit AI pomocníka (' . AI_PARTNER_DAILY . ' použití) je vyčerpán. Zkuste to prosím zítra.'];
    }
    $instruction = str_replace('oznámení výboru pro obyvatele domu', 'oznámení správcovské firmy pro obyvatele spravovaných domů', AI_TASKS[$task][1]) . "\n\nSprávcovská firma: " . $partner['name'];
    $r = ai_text_call($instruction, $task, $input, $task === 'draft' ? $context : '');
    if (isset($r['message'])) {
        pset_save($key, (string) ((int) pset($key) + 1));
        ai_op_track($r['message']);
        unset($r['message']);
    }
    return $r;
}

/**
 * Text z nahraného přepisu schůze (.txt, .md, .vtt, .srt, .docx) – třeba z Teams, Google Meet
 * nebo z diktafonu v telefonu. U titulkových formátů zahodí časové značky a čísla.
 * Vrací ['text' => …] nebo ['error' => …].
 */
function transcript_text(string $path, string $name): array
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['txt', 'md', 'vtt', 'srt', 'docx'], true)) {
        return ['error' => 'Nahrajte přepis jako .txt, .vtt, .srt nebo .docx. Zvukovou nahrávku zatím zpracovat neumíme – nechte ji nejdřív přepsat (Teams, Google Meet, diktafon v telefonu).'];
    }
    if (filesize($path) > 5 * 1024 * 1024) {
        return ['error' => 'Soubor je příliš velký (nejvýše 5 MB).'];
    }
    if ($ext === 'docx') {
        if (!class_exists('ZipArchive')) {
            return ['error' => 'Tento server neumí číst soubory Wordu. Uložte přepis jako prostý text (.txt).'];
        }
        $zip = new ZipArchive();
        $xml = $zip->open($path) === true ? $zip->getFromName('word/document.xml') : false;
        if ($xml === false || strlen($xml) > 20 * 1024 * 1024) {
            return ['error' => 'Soubor se nepodařilo přečíst. Uložte přepis jako prostý text (.txt).'];
        }
        $xml = preg_replace(['~<w:tab\b[^>]*/>~', '~<w:br\b[^>]*/>~', '~</w:p>~'], ["\t", "\n", "\n"], $xml);
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    } else {
        $text = (string) file_get_contents($path);
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        } elseif (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = bank_utf8($text);   // Windows-1250 (mbstring ho neumí, převede iconv)
        }
        if ($ext === 'vtt' || $ext === 'srt') {
            $lines = [];
            foreach (preg_split('~\R~', $text) as $line) {
                $line = trim($line);
                if ($line === '' || str_contains($line, '-->') || preg_match('~^(WEBVTT|NOTE\b|STYLE$|REGION$|Kind:|Language:|\d+$|[0-9a-f-]{20,}(/\d+-\d+)?$)~i', $line)) {
                    continue;
                }
                // <v Jana Nováková>text</v> → Jana Nováková: text
                $line = preg_replace('~<v\s+([^>]+)>~', '$1: ', $line);
                $line = trim(html_entity_decode(strip_tags($line), ENT_QUOTES, 'UTF-8'));
                if ($line !== '' && $line !== end($lines)) {
                    $lines[] = $line;
                }
            }
            $text = implode("\n", $lines);
        }
    }
    $text = trim(preg_replace(['~[^\S\n]+~u', '~\n{3,}~'], [' ', "\n\n"], str_replace("\r", '', $text)));
    if ($text === '') {
        return ['error' => 'V souboru jsme nenašli žádný text.'];
    }
    if (mb_strlen($text) > 110000) {
        return ['text' => mb_substr($text, 0, 110000), 'note' => 'Přepis je velmi dlouhý, načetli jsme prvních 110 000 znaků. Zbytek zpracujte zvlášť.'];
    }
    return ['text' => $text];
}

