<?php
declare(strict_types=1);

// Průvodce pro nového správce: co je potřeba udělat, než web ukáže sousedům. U každého kroku semafor –
// hotovo (pozná se samo podle obsahu webu, nebo to správce odškrtne), čeká, nebo přeskočeno.

const ONBOARDING_GROUPS = ['zaklad' => 'Základ webu', 'prevod' => 'Převod ze starého webu', 'dum' => 'Dům a lidé', 'obsah' => 'Obsah', 'start' => 'Před spuštěním'];
/** Kroky, které přinese převod starého webu (u nich průvodce odkáže na převod, dokud o něm správce nerozhodne). */
const ONBOARDING_FROM_MIGRATION = ['jednotky', 'ucty', 'kontakty', 'dokumenty', 'aktualita', 'termin'];

/**
 * Kroky průvodce: klíč => [skupina, název, proč, odkaz, text odkazu, splněno podle obsahu webu, důležité].
 */
function onboarding_steps(): array
{
    $n = fn(string $sql, array $p = []) => (int) val($sql, $p);
    $me = function_exists('user') ? (user() ?: []) : [];
    // Převod přes API/MCP (záznamy s ext_id) krok „Obsah ze starého webu“ splní sám.
    $apiImported = false;
    if (function_exists('api_ready')) {
        api_ready();
        $apiImported = $n('SELECT COUNT(*) FROM api_refs') > 0;
    }
    $steps = [
        'udaje' => ['zaklad', 'Údaje společenství', 'Celý název, adresa a IČO se zobrazují v patičce, v kontaktech a na fakturách za web.',
            '/admin/nastaveni', 'Otevřít nastavení', setting('address') !== '' && setting('ico') !== '', true],
        'vzhled' => ['zaklad', 'Barva webu a logo', 'Vyberte barvu webu, případně nahrajte logo domu. Sousedé web poznají na první pohled.',
            '/admin/nastaveni?cast=vzhled', 'Upravit vzhled', setting('logo') !== '', false],
        'overeni' => ['zaklad', 'Dvoufázové ověření správce', 'Účet správce vidí osobní údaje všech obyvatel. Druhý krok při přihlášení ho ochrání, i kdyby uniklo heslo.',
            '/muj-ucet#overeni', 'Zapnout ověření', (int) ($me['totp_enabled'] ?? 0) === 1, true],
        'prevod' => ['prevod', 'Obsah ze starého webu', 'Máte starší web nebo export z portálu správce? Převeďte ho sami s pomocí AI asistenta – zdarma, za pár minut. Pokud žádný starý web nemáte, krok přeskočte.',
            '/admin/prevod', 'Převést starý web', function_exists('migration_row') && defined('TENANT') && TENANT !== '' && (migration_row(TENANT) !== null || tenant_migrated(TENANT) !== '' || $apiImported), true],
        'jednotky' => ['dum', 'Seznam jednotek', 'Jednotky s vlastníky a podíly založíte naráz z výpisu z katastru nemovitostí. Bez nich nejde přiřadit účty k bytům, hlasovat podle podílů ani evidovat odečty.',
            '/admin/jednotky/import', 'Import z katastru', $n('SELECT COUNT(*) FROM units') > 0, true],
        'ucty' => ['dum', 'Účty obyvatel', 'Vlastníky a nájemníky přidáte hromadně z tabulky, nebo zapnete odkaz, přes který se k jednotce přihlásí sami a Vy jen schválíte. Každému pak přijde e-mail s odkazem na nastavení hesla.',
            '/admin/uzivatele/zadosti', 'Přidat obyvatele', $n('SELECT COUNT(*) FROM users WHERE active = 1') > 1, true],
        'vybor' => ['dum', 'Kdo je ve výboru', 'U účtů členů výboru a kontrolní komise vyplňte funkci. Sousedé pak ví, na koho se obrátit.',
            '/admin/uzivatele', 'Otevřít uživatele', $n("SELECT COUNT(*) FROM users WHERE position <> ''") > 0, false],
        'kontakty' => ['dum', 'Kontakty a havarijní čísla', 'Výbor, správce domu, havarijní služba, výtahy. Nejčastější důvod, proč lidé web otevřou.',
            '/admin/kontakty', 'Přidat kontakty', $n('SELECT COUNT(*) FROM contacts') > 0, true],
        'dokumenty' => ['obsah', 'Základní dokumenty', 'Stanovy, domovní řád a poslední zápis ze shromáždění. Každý má na stránce své místo, stačí vybrat soubor.',
            '/admin/dokumenty/zakladni', 'Nahrát dokumenty', $n('SELECT COUNT(*) FROM documents') > 0, true],
        'aktualita' => ['obsah', 'První vlastní aktualita', 'Napište sousedům, k čemu web slouží a co na něm najdou. Uvítací text z registrace můžete přepsat.',
            '/admin/aktuality/nova', 'Napsat aktualitu', $n("SELECT COUNT(*) FROM posts WHERE title <> 'Vítejte na novém webu'") > 0, false],
        'termin' => ['obsah', 'Nejbližší termín', 'Shromáždění, odečty, revize nebo úklid. Termíny se ukazují na úvodní stránce a jdou přidat do kalendáře.',
            '/admin/terminy/novy', 'Přidat termín', $n('SELECT COUNT(*) FROM events') > 0, false],
        'udaje-ochrana' => ['start', 'Ochrana osobních údajů', 'Přečtěte si text stránky „Ochrana osobních údajů“ a doplňte, kdo je ve Vašem společenství kontaktní osobou.',
            '/admin/nastaveni', 'Zkontrolovat text', false, true],
        'zastup' => ['start', 'Zástup správce', 'Druhý účet správce se hodí při dovolené nebo nemoci. Web nesmí stát na jednom člověku.',
            '/admin/uzivatele', 'Přidat správce', $n("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1") > 1, false],
        'oznameni' => ['start', 'Dát vědět sousedům', 'Až je web připravený, pošlete všem e-mail s adresou webu a vyvěste ji na nástěnku ve vchodu. Teprve potom začne obyvatelům chodit týdenní přehled.',
            '/admin/zpravy/nova', 'Napsat e-mail', $n('SELECT COUNT(*) FROM mailings') > 0 || setting('launched_at') !== '', true],
    ];
    if (start_from() === 'nula') {
        unset($steps['prevod']);   // na začátku odpověděli, že starý web nemají
    }
    // Edice Zdarma: vzhled se nenastavuje a druhého správce edice nedovolí – takové kroky se nenabízejí.
    if (function_exists('plan_managed') && plan_managed() && !plan_has('sablony')) {
        unset($steps['vzhled']);
    }
    if (function_exists('plan_limit') && plan_limit('admins') === 1) {
        unset($steps['zastup']);
    }
    // Převod starého webu přes AI asistenta a MCP (11/2026): postup přímo v průvodci, převod za Vás zdarma jako záloha.
    $how = ['prevod' => ['steps' => [
        'Na stránce Převod ze starého webu (ve všech edicích) vytvořte jedním tlačítkem klíč pro asistenta.',
        'Zkopírujte vzorové zadání (přes MCP, nebo přes API, když máte MCP zakázané) a dejte ho AI asistentovi spolu s adresou starého webu nebo exportem. Obyvatelům se při převodu nic neposílá.',
        'Projděte si výsledek a klíč zrušte.',
    ], 'help' => 'api-a-mcp', 'alt' => shop_shown() ? ['/admin/predplatne#prevod', 'Netroufáte si? Se zaplacenou edicí Standard nebo Premium převod uděláme za Vás, bez příplatku.', 'Požádat o převod'] : null]];
    $out = [];
    foreach ($steps as $key => [$group, $title, $why, $href, $label, $auto, $important]) {
        $manual = setting('onb_' . $key);
        $state = $auto || $manual === 'done' ? 'done' : ($manual === 'skip' ? 'skip' : 'wait');
        $out[$key] = ['key' => $key, 'group' => $group, 'title' => $title, 'why' => $why, 'href' => $href, 'label' => $label,
            'auto' => (bool) $auto, 'important' => $important, 'state' => $state, 'how' => $how[$key] ?? null];
    }
    // Dokud správce o převodu nerozhodl, kroky s obsahem odkazují na něj – nemusí je zadávat ručně.
    if (isset($out['prevod']) && $out['prevod']['state'] === 'wait') {
        foreach (ONBOARDING_FROM_MIGRATION as $k) {
            if (isset($out[$k]) && $out[$k]['state'] === 'wait') {
                $out[$k]['via_prevod'] = true;
            }
        }
    }
    return $out;
}
/** Souhrn pro přehled administrace a menu. */
function onboarding_summary(): array
{
    $steps = onboarding_steps();
    $done = count(array_filter($steps, fn($s) => $s['state'] !== 'wait'));
    $waiting = array_values(array_filter($steps, fn($s) => $s['state'] === 'wait'));
    usort($waiting, fn($a, $b) => (int) $b['important'] <=> (int) $a['important']);
    return ['steps' => $steps, 'total' => count($steps), 'done' => $done, 'waiting' => $waiting,
        'important' => count(array_filter($waiting, fn($s) => $s['important'])), 'hidden' => setting('onb_hidden') === '1'];
}
function onboarding_save(string $key, string $value): void
{
    q('DELETE FROM settings WHERE `key` = ?', ['onb_' . $key]);
    if ($value !== '') {
        q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['onb_' . $key, $value]);
    }
    setting('__reset');
}

// ---------- Spuštění webu (app/start_lib.php) ----------

$route('GET', '/admin/start', function () {
    require_admin();
    unset($_SESSION['start_step']);
    $st = start_summary();
    // Návrat z kroku (lišta „Hotovo, pokračovat“): otevřít fázi, ze které správce přichází – ne skočit na první nedokončenou.
    $focus = $st['steps'][(string) ($_GET['z'] ?? '')]['phase'] ?? '';
    render('admin/start', ['title' => 'Spuštění webu', 'st' => $st, 'focus' => $focus]);
});
$route('POST', '/admin/start/odkud', function () {
    require_admin();
    if (isset(START_FROM[post('from')]) || post('from') === '') {
        start_setting('start_from', post('from'));
    }
    redirect('/admin/start');
});
// Krok vede na jinou obrazovku: zapamatuje se, aby tam byla lišta „Spuštění webu – hotovo, pokračovat“.
$route('GET', '/admin/start/jdi/([a-z-]+)', function (string $key) {
    require_admin();
    $steps = start_steps();
    if (!isset($steps[$key])) {
        redirect('/admin/start');
    }
    $_SESSION['start_step'] = $key;
    redirect($key === 'lide' && ($_GET['k'] ?? '') === 'import' ? '/admin/uzivatele/import' : $steps[$key]['href']);
});
$route('POST', '/admin/start/preskocit/([a-z-]+)', function (string $key) {
    require_admin();
    $steps = start_steps();
    if (isset($steps[$key]) && !$steps[$key]['required']) {
        start_setting('start_skip_' . $key, post('undo') === '1' ? '' : '1');
    }
    redirect('/admin/start#krok-' . $key);
});
$route('POST', '/admin/start/prevod-hotovo', function () {
    require_admin();
    start_setting('start_prevod_done', '1');
    redirect('/admin/start?z=prevod#krok-prevod');
});
$route('POST', '/admin/start/plakat-hotovo', function () {
    require_admin();
    start_setting('start_plakat_done', date('Y-m-d H:i:s'));
    redirect('/admin/start#krok-plakat');
});
$route('POST', '/admin/start/spustit', function () {
    require_admin();
    start_setting('launched_at', date('Y-m-d H:i:s'));
    audit('Spuštění webu', 'bez e-mailu (plakát / QR kód)');
    flash('Web je spuštěný. Vyvěste plakát s QR kódem do vchodu – sousedé se zaregistrují sami a Vy jen schválíte žádosti.');
    redirect('/admin/start');
});
// Tísňová čísla a pohotovost plynu platí pro každý dům; vlastní služby (výtah, voda) správce přidá potom.
$route('POST', '/admin/start/tisnova-cisla', function () {
    require_admin();
    if (!val("SELECT COUNT(*) FROM contacts WHERE grp = 'havarie'")) {
        contacts_add_emergency(db());
        audit('Kontakty: tísňová čísla', implode(', ', array_column(PREP_EMERGENCY, 1)));
        flash('Tísňová čísla jsou v Kontaktech. Přidejte k nim svého správce, výtahy a havarijní službu.');
    }
    redirect('/admin/start?z=kontakty#krok-kontakty');
});
$route('POST', '/admin/start/uvitani', function () {
    require_admin();
    start_setting('start_welcome_ok', '1');
    redirect('/admin/start#krok-aktualita');
});
$route('GET', '/admin/start/nahled', function () {
    require_admin();
    start_setting('start_preview', date('Y-m-d H:i:s'));
    $_SESSION['start_step'] = 'nahled';
    redirect('/');
});

$route('GET', '/admin/pruvodce', function () {
    require_admin();
    if (!start_launched()) {
        redirect('/admin/start');
    }
    render('admin/onboarding', ['title' => 'Průvodce nastavením', 'o' => onboarding_summary()]);
});

$route('POST', '/admin/pruvodce/skryt', function () {
    require_admin();
    onboarding_save('hidden', isset($_POST['show']) ? '' : '1');
    flash(isset($_POST['show']) ? 'Průvodce se znovu ukazuje na stránce Co je potřeba.' : 'Průvodce je ze stránky Co je potřeba skrytý. Otevřete ho dál odkazem dole na té stránce.', 'info');
    redirect(isset($_POST['show']) ? '/admin/pruvodce' : '/admin/autopilot');
});

$route('POST', '/admin/pruvodce/([a-z-]+)', function (string $key) {
    require_admin();
    $steps = onboarding_steps();
    $to = post('state');
    if (isset($steps[$key]) && in_array($to, ['done', 'skip', 'wait'], true)) {
        onboarding_save($key, $to === 'wait' ? '' : $to);
        audit('Průvodce nastavením', $steps[$key]['title'] . ': ' . ['done' => 'označeno jako hotové', 'skip' => 'přeskočeno', 'wait' => 'vráceno mezi čekající'][$to]);
    }
    redirect('/admin/pruvodce#krok-' . $key);
});

// ---------- Vyzkoušejte: novinky a funkce, které dům ještě nepoužívá ----------

/**
 * Tipy na přehledu administrace (až po průvodci nastavením): klíč => [název, k čemu je, odkaz, používá se?, funkce edice nebo '', přidáno (novinka 60 dní)].
 * Novou funkci, o které mají správci vědět, stačí přidat sem s datem – ukáže se jako novinka těm, kdo ji ještě nepoužili.
 */
function feature_tips(): array
{
    $n = function (string $sql): int {
        try {
            return (int) val($sql);
        } catch (Throwable $e) {
            return 0;
        }
    };
    $tips = [
        'zavady' => ['Závady s řešitelem a termínem', 'Hlášení přiřaďte řešiteli, dejte mu termín a pište si s obyvatelem přímo u hlášení. Po termínu web sám připomene.', '/admin/zavady',
            function () use ($n) { ticket_ready(); return $n("SELECT COUNT(*) FROM tickets WHERE assignee_id <> 0 OR due_date <> ''") > 0; }, '', '2026-11-26'],
        'banka' => ['Párování plateb s bankou', 'Nahrajte výpis z banky (nebo zapojte Fio) a zálohy jednotek se odškrtnou samy.', '/admin/banka#nahrat-vypis',
            function () use ($n) { bank_ready(); return $n('SELECT COUNT(*) FROM bank_tx') > 0; }, 'platby', '2026-11-25'],
        'hlasovani' => ['Hlasování přes web', 'Usnesení mimo shromáždění bez obíhání bytů – web sečte hlasy podle podílů a ohlídá většinu.', '/admin/hlasovani/nove',
            fn() => $n('SELECT COUNT(*) FROM polls') > 0, '', ''],
        'shromazdeni' => ['Prezence na shromáždění', 'Na tabletu odklikáte přítomné, web průběžně počítá usnášeníschopnost a výsledky hlasování připraví do zápisu.', '/admin/shromazdeni',
            fn() => $n('SELECT COUNT(*) FROM event_presence') > 0, '', ''],
        'platby' => ['Zálohy a platby na jednotku', 'Vlastník vidí svůj předpis, stav plateb a QR kód pro platbu; dlužníkům web připomene.', '/admin/platby',
            fn() => $n('SELECT COUNT(*) FROM unit_accounts') > 0, 'platby', ''],
        'push' => ['Upozornění do telefonu', 'Důležité zprávy (havárie, odstávka vody) dorazí na displej telefonu jako z aplikace.', '/muj-ucet',
            fn() => $n('SELECT COUNT(*) FROM push_subs') + $n('SELECT COUNT(*) FROM apns_devices') > 0, 'push', ''],
        'ankety' => ['Ankety', 'Rychlý dotaz na sousedy – termín brigády, barva chodby. Bez právní váhy, výsledek hned.', '/admin/ankety/nova',
            fn() => $n('SELECT COUNT(*) FROM surveys') > 0, 'ankety', ''],
        'revize' => ['Hlídání revizí', 'Výtah, hasicí přístroje, plyn, hromosvod – web připomene termín měsíc předem.', '/admin/revize',
            fn() => $n('SELECT COUNT(*) FROM maintenance') > 0, 'revize', ''],
    ];
    $hidden = array_filter(explode(',', setting('tips_hidden')));
    $out = [];
    foreach ($tips as $key => [$title, $why, $href, $used, $feature, $added]) {
        if (in_array($key, $hidden, true) || ($feature !== '' && function_exists('plan_has') && !plan_has($feature)) || !feature_on(['shromazdeni' => 'hlasovani', 'banka' => 'platby'][$key] ?? $key)) {
            continue;
        }
        if ($used()) {
            continue;
        }
        $new = $added !== '' && $added >= date('Y-m-d', time() - 60 * 86400);
        $out[$key] = ['key' => $key, 'title' => $title, 'why' => $why, 'href' => $href, 'new' => $new];
    }
    // Funkce v betě (jen Premium): nabídnout jako první, dokud je dům nepoužil.
    $betaUsed = ['insolvence' => fn() => setting('isir_last') !== '' || setting('isir_ico') !== '',
        'ai-faktury' => fn() => (int) val("SELECT COUNT(*) FROM audit_log WHERE action = 'AI vytěžení faktury'") > 0,
        'ai-denik' => fn() => (int) val("SELECT COUNT(*) FROM audit_log WHERE action = 'Účetní deník: návrh AI'") > 0];
    foreach (BETA_FEATURES as $bk => [$bn, $bhref]) {
        if (beta_is($bk) && beta_visible($bk) && !in_array('beta-' . $bk, $hidden, true) && !(($betaUsed[$bk] ?? fn() => false)())) {
            $out = ['beta-' . $bk => ['key' => 'beta-' . $bk, 'title' => $bn, 'why' => 'Nová funkce v betě – v edici Premium ji máte dřív než ostatní. Vyzkoušejte ji a napište nám, co jí chybí.', 'href' => $bhref, 'new' => true, 'beta' => true]] + $out;
        }
    }
    uasort($out, fn($a, $b) => [(int) !empty($b['beta']), (int) $b['new']] <=> [(int) !empty($a['beta']), (int) $a['new']]);
    return $out;
}

$route('POST', '/admin/tipy', function () {
    require_admin();
    $hidden = array_filter(explode(',', setting('tips_hidden')));
    $key = post('key');
    if ($key === '*') {
        $hidden = array_merge($hidden, array_keys(feature_tips()));
    } elseif (preg_match('/^[a-z-]+$/', $key)) {
        $hidden[] = $key;
    }
    q("INSERT INTO settings (`key`, value) VALUES ('tips_hidden', ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value", [implode(',', array_unique($hidden))]);
    redirect('/admin');
});
