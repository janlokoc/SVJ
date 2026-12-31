<?php
declare(strict_types=1);

/*
 * Obory mimo SVJ (12/2026): honební společenstva, zahrádkářské osady a spolky. Společný základ je web domu; obor k němu přidává
 * názvy (OBORY_WORDS), pravidla hlasování, stránku na webu služby a ukázkový web.
 *
 * Skutečný web oboru vzniká v registraci (od 1/2027): druh navrhne ARES a zakladatel ho potvrdí, uloží se do tenants.obor. U ukázky
 * (tenants.demo = OBOR_DEMO) je obor ve sloupci seed. Weby SVJ nic z tohoto souboru neovlivní (obor() vrací '').
 * Správa skutečného webu: app/ext/oborweb_lib.php a app/ext/routes_oborweb.php.
 *
 * Předpisy ověřené 27. 12. 2026: zákon č. 449/2001 Sb., o myslivosti (§ 18 až 23), zákon č. 89/2012 Sb., občanský zákoník
 * (§ 158, 158a, 236, 248 až 254), zákon č. 221/2021 Sb., zahrádkářský zákon (§ 3 až 6).
 */

/** Hodnota tenants.demo u ukázek oborů (1 = ukázka SVJ, 2 = domy ukázky partnerského portálu). */
const OBOR_DEMO = 3;

/** klíč => stránka na webu služby, ukázka, názvy a právní formy z rejstříku (ČSÚ). */
const OBORY = [
    'honebni' => ['path' => '/honebni-spolecenstva', 'nav' => 'Honební společenstva', 'forms' => ['761'], 'one' => 'honební společenstvo', 'for' => 'honební společenstva',
        'demo' => 'ukazka-honebni', 'name' => 'Honební společenstvo Ukázková Lhota', 'title' => 'Ukázková Lhota', 'tagline' => 'Honební společenstvo · ukázkový web', 'look' => 'les',
        'meeting' => 'Valná hromada', 'board' => 'honební výbor', 'head' => 'honební starosta'],
    'zahradky' => ['path' => '/zahradkarske-osady', 'nav' => 'Zahrádkářské osady', 'forms' => [], 'one' => 'zahrádkářský spolek', 'for' => 'zahrádkářské osady',
        'demo' => 'ukazka-zahradky', 'name' => 'Zahrádkáři Ukázková Lhota', 'title' => 'Osada Ukázková Lhota', 'tagline' => 'Zahrádkářská osada · ukázkový web', 'look' => 'oliva',
        'meeting' => 'Členská schůze', 'board' => 'výbor', 'head' => 'předseda'],
    'spolek' => ['path' => '/spolky', 'nav' => 'Spolky', 'forms' => ['706', '736'], 'one' => 'spolek', 'for' => 'spolky',
        'demo' => 'ukazka-spolek', 'name' => 'Spolek Ukázková Lhota', 'title' => 'Spolek Ukázková Lhota', 'tagline' => 'Spolek · ukázkový web', 'look' => 'nebe',
        'meeting' => 'Členská schůze', 'board' => 'výbor', 'head' => 'předseda'],
];

/** Obor webu, na kterém právě jsme: klíč z OBORY, nebo '' (SVJ, web služby). */
function obor(): string
{
    static $cache = [];
    $t = defined('TENANT') ? TENANT : '';
    return $t === '' ? '' : $cache[$t] ??= obor_of_tenant(tenant_row($t));
}
function obor_of_tenant(?array $t): string
{
    $kind = $t ? (string) match ((int) ($t['demo'] ?? 0)) { OBOR_DEMO => $t['seed'] ?? '', 0 => $t['obor'] ?? '', default => '' } : '';
    return isset(OBORY[$kind]) ? $kind : '';
}
/** Skutečný web jiného oboru než SVJ (ne ukázka). */
function obor_live(): bool
{
    return obor() !== '' && empty(tenant_row(TENANT)['demo']);
}
/**
 * Obor podle rejstříku: [klíč, jisté?]. Honební společenstvo a spolek mají vlastní právní formu. Zahrádkářské spolky mají stejnou
 * formu jako ostatní spolky, poznají se jen podle názvu – proto „jisté“ není. SVJ a neznámé formy vrací ''.
 */
function obor_from_register(string $form, string $name): array
{
    if ($form === ARES_SVJ_FORM) {
        return ['', true];
    }
    if (preg_match('/zahrádk/iu', $name) && ($form === '' || in_array($form, [...OBORY['spolek']['forms'], '751'], true))) {
        return ['zahradky', false];
    }
    foreach (OBORY as $key => $o) {
        if (in_array($form, $o['forms'], true)) {
            return [$key, true];
        }
    }
    return ['', false];
}
/** Které druhy může zakladatel zvolit, když rejstřík ukázal $kind: spolek a zahrádkáři mají stejnou právní formu, proto se dají zaměnit. */
function obor_choices(string $kind): array
{
    return in_array($kind, ['zahradky', 'spolek'], true) ? ['zahradky', 'spolek'] : (isset(OBORY[$kind]) ? [$kind] : []);
}
/** Právní formy, mezi kterými registrace hledá podle názvu; '' = všechny mimo SVJ. */
function obor_forms(string $kind = ''): array
{
    return $kind === 'honebni' ? OBORY['honebni']['forms'] : ($kind === '' ? [...OBORY['honebni']['forms'], ...OBORY['spolek']['forms']] : OBORY['spolek']['forms']);
}

// ---------- Hlasy a usnášeníschopnost ----------

/** Honební společenstvo: jeden hlas za každý i započatý hektar honebního pozemku (§ 22 odst. 3 zákona o myslivosti). */
function hunting_votes(float $hectares): int
{
    return $hectares <= 0 ? 0 : (int) ceil(round($hectares, 4));
}
/** Hlasy z podílu „47/312“ – v ukázkách oborů je čitatel počet hlasů člena. */
function obor_votes(string $share): int
{
    return (int) explode('/', $share)[0];
}
/**
 * Může se schůze usnášet? Honební společenstvo: alespoň polovina všech hlasů, po hodině čekání jakýkoli počet (§ 22 odst. 4).
 * Spolek: většina členů (§ 252 odst. 1 občanského zákoníku); stanovy mohou určit jinak.
 */
function obor_quorate(string $kind, int $total, int $present, bool $afterHour = false): bool
{
    if ($present <= 0) {
        return false;
    }
    return $kind === 'honebni' ? $afterHour || 2 * $present >= $total : 2 * $present > $total;
}
/** Kolik hlasů chybí, aby se schůze mohla usnášet. */
function obor_quorum_votes(string $kind, int $total): int
{
    return $kind === 'honebni' ? (int) ceil($total / 2) : intdiv($total, 2) + 1;
}
/**
 * Kolik hlasů PRO je potřeba z přítomných: většina, nebo tři čtvrtiny ($qualified) – ty honební společenstvo potřebuje pro finance
 * a čistý výtěžek, využití honitby včetně nájemní smlouvy a změnu stanov (§ 22 odst. 5 ve spojení s § 21).
 */
function obor_votes_needed(int $present, bool $qualified = false): int
{
    return $qualified ? (int) ceil($present * 3 / 4) : intdiv($present, 2) + 1;
}
/**
 * Rozhodnutí honebního společenstva mimo valnou hromadu: kdo se ve lhůtě nevyjádří, souhlasí (§ 22 odst. 7). Po konci lhůty připočte
 * nevyjádřené hlasy k PRO a u bodu uvede, kolik jich bylo ('silent'). $res je výsledek poll_results(); jinde ho vrátí beze změny.
 */
function obor_poll_silence(array $res, array $poll, string $kind, ?string $today = null): array
{
    if ($kind !== 'honebni' || (int) ($poll['event_id'] ?? 0) > 0 || (string) $poll['closes_at'] >= ($today ?? date('Y-m-d'))) {
        return $res;
    }
    $weight = [];
    foreach ($res['units'] as $un) {
        $weight[$un['id']] = $res['byShare'] ? share_value((string) $un['share']) : 1.0;
    }
    $total = array_sum($weight);
    foreach ($res['items'] as &$it) {
        $silent = array_diff_key($weight, $res['votes'][$it['id']] ?? []);
        $it['silent'] = count($silent);
        $it['sum']['yes'] += array_sum($silent);
        $it['count']['yes'] += count($silent);
        $it['percent'] = array_map(fn($x) => $total > 0 ? $x / $total * 100 : 0.0, $it['sum']);
        $it['passed'] = $it['percent']['yes'] > $res['threshold'];
    }
    unset($it);
    return $res;
}

// ---------- Ukázkový web oboru ----------

function obor_demo_tenant(string $kind): ?array
{
    $t = isset(OBORY[$kind]) ? tenant_row(OBORY[$kind]['demo']) : null;
    return $t && obor_of_tenant($t) === $kind && $t['active'] ? $t : null;
}
/** Založí ukázky oborů, které chybí. Adresu, kterou už má jiný web, nechá být. */
function obor_demos_create(): void
{
    foreach (OBORY as $kind => $o) {
        if (tenant_row($o['demo'])) {
            continue;
        }
        tenant_create(['slug' => $o['demo'], 'name' => $o['name'], 'title' => $o['title'], 'tagline' => $o['tagline'], 'full' => $o['name'], 'address' => 'Ukázková Lhota 1',
            'entrances' => '', 'look' => $o['look'], 'seed' => $kind, 'demo' => OBOR_DEMO, 'note' => 'ukázka oboru, jen pro čtení']);
    }
}
/** Ukázky se zakládají samy při prvním zobrazení stránky oboru; když se to nepovede, stránka se zobrazí bez odkazu na ukázku. */
function obor_demos_ensure(): void
{
    if (pset('demo_auto') !== '1') {
        return;
    }
    try {
        demo_update_content();
        obor_demos_create();
    } catch (Throwable $e) {
        error_log('SVJ web, ukázky oborů: ' . $e->getMessage());
    }
}

/** Stránky, které ukázka oboru má (začátek adresy); ostatní části webu domu jsou psané pro SVJ, a proto se v ní neukazují. */
const OBOR_PAGES = ['/aktuality', '/dokumenty', '/kontakty', '/terminy', '/hlasovani', '/ankety', '/diskuze', '/clenstvi', '/vstup', '/demo-prihlaseni', '/odhlaseni', '/soubor',
    '/hledat', '/vzhled', '/manifest.webmanifest', '/sw.js', '/apple-touch-icon.png', '/icon', '/logo', '/robots.txt', '/sitemap.xml', '/hlaseni', '/prihlaseni', '/dokument'];
/** Jen v ukázce. */
const OBOR_PAGES_EXTRA = ['zahradky' => ['/odecty', '/platby'], 'spolek' => ['/platby', '/rezervace']];

/** K tomu na skutečném webu: účet, přihlášení a pozvánky, správa obsahu. Platby, odečty a rezervace domu sem nepatří (mají edice a texty pro SVJ). */
const OBOR_PAGES_LIVE = ['/muj-ucet', '/zapomenute-heslo', '/obnova-hesla', '/overit-email', '/pozvanka', '/vitejte', '/podpora-vstup', '/sso', '/push', '/kalendar', '/ochrana-udaju', '/nahlasit',
    '/e', '/telefon', '/odblokovat', '/navsteva', '/favicon.ico', '/admin/clenove', '/admin/schuze', '/admin/rozhodovani', '/admin/parcely', '/admin/prispevky', '/admin/aktuality',
    '/admin/dokumenty', '/admin/kontakty', '/admin/nastaveni', '/admin/data-domu', '/admin/predplatne/zrusit-web',
    '/admin/ai', '/admin/uredni-posta', '/admin/kredit', '/admin/predplatne/doklad'];

/** Části povolených stránek, které jsou jen pro domy: zvát další lidi ke svému záznamu smí na webu spolku jen vedení. */
const OBOR_PAGES_OFF = ['/muj-ucet/pozvat', '/muj-ucet/adresa', '/muj-ucet/pozvanka', '/muj-ucet/tydenni-prehled', '/muj-ucet/zvonek', '/admin/dokumenty/zakladni', '/admin/dokumenty/hromadne', '/admin/kontakty/vybor', '/admin/kontakty/overeno'];

function obor_page_ok(string $kind, string $path): bool
{
    foreach (OBOR_PAGES_OFF as $p) {
        if ($path === $p || str_starts_with($path, $p . '/')) {
            return false;
        }
    }
    if ($path === '/' || isset(obor_admin_nav($kind)[$path])) {
        return true;
    }
    foreach ([...OBOR_PAGES, ...(obor_live() ? OBOR_PAGES_LIVE : OBOR_PAGES_EXTRA[$kind] ?? [])] as $p) {
        if ($path === $p || str_starts_with($path, $p . '/') || ($p === '/icon' && str_starts_with($path, '/icon'))) {
            return true;
        }
    }
    return false;
}
/** Menu administrace ukázky oboru: adresa => [název, oblast, ikona]. */
function obor_admin_nav(string $kind): array
{
    if (!isset(OBORY[$kind])) {
        return [];
    }
    $live = obor_live();
    $nav = ['/admin' => 'Přehled', '/admin/clenove' => $kind === 'honebni' ? 'Seznam členů a hlasy' : 'Seznam členů'];
    if ($kind === 'zahradky') {
        $nav['/admin/parcely'] = 'Parcely a odečty';
    }
    if ($kind === 'spolek') {
        $nav['/admin/prispevky'] = 'Členské příspěvky';
    }
    $nav['/admin/schuze'] = OBORY[$kind]['meeting'];
    $nav['/admin/rozhodovani'] = 'Rozhodnutí mimo schůzi';
    if ($kind === 'honebni') {
        $nav['/admin/rozhodovani'] = 'Mimo valnou hromadu';
    }
    if ($live) {   // skutečný web: k tomu obsah a nastavení
        $nav['/admin/schuze'] = OBORY[$kind]['meeting'] . ' a akce';
        $nav += ['/admin/aktuality' => 'Aktuality', '/admin/dokumenty' => 'Dokumenty', '/admin/kontakty' => 'Kontakty', '/admin/uredni-posta' => 'Dopisy a smlouvy', '/admin/nastaveni' => 'Nastavení webu'];
        if (credit_shown() && (obor_ai_on() || credit_balance_h(TENANT) > 0)) {
            $nav['/admin/kredit'] = 'Kredit služeb';
        }
    }
    return $nav;
}
/** Oblasti administrace pro rozvržení (stejný tvar jako ADMIN_AREAS). */
function obor_admin_areas(string $kind): array
{
    $nav = obor_admin_nav($kind);
    $money = array_values(array_intersect(['/admin/parcely', '/admin/prispevky'], array_keys($nav)));
    return ['prehled' => ['Přehled', 'home', ['/admin']], 'lide' => ['Členové', 'user', ['/admin/clenove']]]
        + ($money ? ['finance' => [$kind === 'zahradky' ? 'Parcely' : 'Příspěvky', 'wallet', $money]] : [])
        + ['rozhodovani' => ['Rozhodování', 'vote', ['/admin/schuze', '/admin/rozhodovani']]]
        + (isset($nav['/admin/nastaveni']) ? ['komunikace' => ['Obsah webu', 'megaphone', ['/admin/aktuality', '/admin/dokumenty', '/admin/kontakty', '/admin/uredni-posta']], 'nastaveni' => ['Nastavení', 'building', array_values(array_intersect(['/admin/nastaveni', '/admin/kredit'], array_keys($nav)))]] : []);
}

/** Členové ukázky: jméno, počet hlasů, výměra v hektarech (honební společenstvo) a účet, pokud ho mají. */
function obor_members(): array
{
    return array_map(fn($u) => ['id' => (int) $u['id'], 'number' => (string) $u['number'], 'name' => (string) $u['owner_note'], 'address' => (string) $u['owner_contact'],
        'votes' => obor_votes((string) $u['share']), 'area' => (float) ($u['area'] ?? 0), 'note' => (string) $u['note']], all_units());
}
/** Nejbližší schůze s potvrzením účasti a její hlasy: ['event', 'rows' => [člen + status, proxy], 'total', 'present', 'by']. */
function obor_meeting(int $id = 0): ?array
{
    $ev = $id ? one('SELECT * FROM events WHERE id = ? AND rsvp = 1', [$id]) : one('SELECT * FROM events WHERE rsvp = 1 AND event_date >= ? ORDER BY event_date LIMIT 1', [date('Y-m-d')]);
    if (!$ev) {
        return null;
    }
    $rsvp = array_column(all('SELECT unit_id, status, proxy_name FROM event_rsvp WHERE event_id = ?', [$ev['id']]), null, 'unit_id');
    $rows = [];
    $by = ['yes' => 0, 'proxy' => 0, 'no' => 0, 'none' => 0];
    foreach (obor_members() as $m) {
        $status = (string) ($rsvp[$m['id']]['status'] ?? 'none');
        $by[$status] = ($by[$status] ?? 0) + $m['votes'];
        $rows[] = $m + ['status' => $status, 'proxy' => (string) ($rsvp[$m['id']]['proxy_name'] ?? '')];
    }
    return ['event' => $ev, 'rows' => $rows, 'total' => array_sum(array_column($rows, 'votes')), 'present' => $by['yes'] + $by['proxy'], 'by' => $by];
}
/** Lhůty schůze podle zákona: [datum, co, předpis]. */
function obor_meeting_deadlines(string $kind, string $date): array
{
    $d = fn(string $shift) => date('Y-m-d', strtotime($date . ' ' . $shift));
    if ($kind === 'honebni') {
        return [
            [$d('-15 days'), 'Návrh smlouvy o nájmu honitby a návrh hospodaření a použití výtěžku jsou k nahlédnutí u honebního starosty', '§ 22 odst. 2 zákona o myslivosti'],
            [$date, 'Valná hromada. Všichni členové předem dostali místo, datum, hodinu a pořad jednání', '§ 22 odst. 2 zákona o myslivosti'],
            [$d('+15 days'), 'Končí lhůta k soudu pro člena, který se o rozhodnutí dozvěděl v den konání', '§ 22 odst. 8 zákona o myslivosti'],
        ];
    }
    return [
        [$d('-30 days'), 'Pozvánka s místem, časem a pořadem je u členů (stanovy mohou určit jinou lhůtu)', '§ 249 odst. 1 občanského zákoníku'],
        [$date, 'Členská schůze', '§ 248 odst. 1 občanského zákoníku'],
        [$d('+30 days'), 'Zápis ze schůze je hotový', '§ 254 odst. 1 občanského zákoníku'],
    ];
}

/** Sazby v ukázce zahrádkářské osady (Kč): voda za m³, elektřina za kWh, pachtovné za m² a rok. */
const OBOR_GARDEN_RATES = ['sv' => 68.0, 'el' => 6.5, 'm2' => 4.0];
/** Spotřeba parcely mezi dvěma posledními odečty: [druh => spotřeba]. */
function obor_garden_use(array $readings): array
{
    $by = [];
    foreach ($readings as $r) {
        $by[$r['kind']][(string) $r['read_date']] = (float) $r['amount'];
    }
    $out = [];
    foreach ($by as $kind => $list) {
        ksort($list);
        $last = array_slice(array_values($list), -2);
        $out[$kind] = count($last) === 2 ? round(max(0, $last[1] - $last[0]), 3) : 0.0;
    }
    return $out;
}
/** Roční platba za parcelu: pachtovné podle výměry, voda a elektřina podle spotřeby. */
function obor_garden_bill(float $area, array $use, array $rates = OBOR_GARDEN_RATES): array
{
    $b = ['lease' => round($area * $rates['m2']), 'sv' => round(($use['sv'] ?? 0) * $rates['sv']), 'el' => round(($use['el'] ?? 0) * $rates['el'])];
    return $b + ['total' => array_sum($b)];
}

/**
 * Dobrovolný příspěvek na provoz (rozhodnutí provozovatele 31. 12. 2026): weby oborů mimo SVJ jsou zdarma a příspěvek v jakékoli výši
 * je vítaný. Nic neodemyká ani nepodmiňuje. Údaje se ukážou, až provozovatel v konzoli potvrdí číslo účtu (úkol 'prispevek');
 * v aplikaci nikdy (pravidla obchodů). Vrací ['account', 'recipient', 'qr'], nebo null.
 */
function obor_gift(): ?array
{
    $iban = cz_iban(pset('account'));
    if ($iban === null || pset('todo_done_prispevek') !== '1' || app_shell() !== '' || app_android()) {
        return null;
    }
    return ['account' => str_starts_with(strtoupper(trim(pset('account'))), 'CZ') ? trim(chunk_split($iban, 4, ' ')) : trim(pset('account')), 'recipient' => pset('recipient'),
        'qr' => qr_svg(spayd($iban, null, '', 'Prispevek na provoz webu', pset('recipient')), 'QR platba bez částky')];
}

/** Pohledy ukázky (výběr role): klíč => [název, popis, tlačítko]. */
function obor_roles(string $kind): array
{
    $o = OBORY[$kind];
    $member = ['honebni' => 'Vlastní honební pozemky: vidí svou výměru a hlasy, potvrdí účast na valné hromadě a hlasuje mimo ni.',
        'zahradky' => 'Vidí svou parcelu, zapíše stav vodoměru, zjistí, kolik má zaplatit, a potvrdí účast na schůzi.',
        'spolek' => 'Vidí členský příspěvek, termíny a dokumenty a potvrdí účast na schůzi.'][$kind];
    $board = ['honebni' => 'Seznam členů s hlasy podle hektarů, usnášeníschopnost valné hromady a rozhodnutí mimo ni.',
        'zahradky' => 'Seznam členů, parcely s odečty a platbami a příprava členské schůze.',
        'spolek' => 'Seznam členů, přehled příspěvků a příprava členské schůze.'][$kind];
    return ['host' => ['Návštěvník bez účtu', 'Co uvidí kdokoli: aktuality, veřejné dokumenty, kontakty a nejbližší termín.', 'Prohlédnout jako návštěvník'],
        'resident' => ['Člen', $member, 'Vstoupit jako člen'],
        'admin' => [mb_strtoupper(mb_substr($o['head'], 0, 1)) . mb_substr($o['head'], 1) . ' a ' . $o['board'], $board, 'Vstoupit jako ' . $o['head']]];
}

// ---------- Názvy podle oboru ----------

/**
 * Texty webu domu => texty oboru. Nahrazují se celá slova a spojení, delší dřív; velké první písmeno se zachová.
 * Úplnost hlídá OboryTest: na žádné stránce ukázky oboru nesmí zůstat slovo z bytového domu.
 */
const OBORY_WORDS = [
    '*' => [
        'Pro obyvatele domu a členy výboru' => 'Pro členy a výbor',
        'Pro obyvatele domu' => 'Pro členy',
        'Přístup Vám založí výbor SVJ' => 'Přístup Vám založí vedení',
        'Správcem údajů je společenství, kterému web patří' => 'Správcem údajů je ten, komu web patří',
        'E-mail a přiřazení k jednotce opraví výbor' => 'E-mail a zápis v seznamu členů opraví vedení',
        'Smaže se Váš účet, kontaktní údaje, zprávy se sousedy, rezervace a přiřazení k jednotce' => 'Smaže se Váš účet a kontaktní údaje na webu. V seznamu členů zůstanete',
        'příspěvky v diskuzi a nahlášené závady bez Vašeho jména, hlasy a potvrzení účasti Vaší jednotky (jsou součástí zápisů ze shromáždění, které společenství musí uchovávat), údaje o vlastníkovi jednotky z katastru nemovitostí a provozní záznamy' => 'záznam v seznamu členů, hlasy a potvrzení účasti (patří k zápisům ze schůzí) a provozní záznamy',
        'jen přihlášeným obyvatelům domu' => 'jen přihlášeným členům',
        'jen pro obyvatele domu' => 'jen pro členy',
        'Rychlé zjištění názoru obyvatel' => 'Rychlé zjištění názoru členů',
        'ostatní uvidí barvu domu' => 'ostatní uvidí barvu webu',
        'ne výbor ani správa domu' => 'ne Vaše vedení',
        'stanovy, odečet vody, výtah…' => 'stanovy, pozvánka, zápis…',
        'informace o dění v domě' => 'další zprávy pro členy',
        'pozvánky na shromáždění' => 'pozvánky na schůze',
        'Zápisy ze shromáždění' => 'Zápisy ze schůzí',
        'Shromáždění, odečty, revize a další akce v domě' => 'Schůze a další akce',
        'kalendář domu' => 'kalendář webu',
        'Adresu nesdílejte mimo dům' => 'Adresu nesdílejte dál',
        'Hlasování vlastníků mimo zasedání a výsledky hlasování ze shromáždění' => 'Hlasování členů mimo schůzi a jeho výsledky',
        'hlasuje se na shromáždění' => 'hlasuje se na schůzi',
        'formuláře společenství' => 'formuláře',
        'Správu domu zajišťuje výbor SVJ' => 'Na koho se obrátit',
        'Výbor SVJ' => 'Výbor',
        'Společné prostory domu' => 'Půjčovna a společné prostory',
        'Rezervace společných prostor a věcí v domě' => 'Rezervace společných prostor a věcí',
        'Barva domu' => 'Barva webu',
        'Závadu v domě (topení, výtah, světlo, úklid) sem prosím nepište' => 'Věci k činnosti spolku sem prosím nepište',
        'Dům' => 'Informace',
        'všech hlasů v domě' => 'všech hlasů',
        'Havárie' => 'Důležitá čísla',
        'Pravidla pro objednání servisu' => 'Všechny kontakty',
        'Nedoplatek na zálohách' => 'Nezaplaceno',
        'Závady a havárie' => 'Důležitá čísla',
        'Můj byt' => 'Pro mě',
        'Obyvatel' => 'Člen',
        'vlastník' => 'člen',
        'Hlasuje vlastník za svou jednotku' => 'Hlasuje člen',
        'Za jednotku se hlasuje jednou; hlas platí za všechny její spoluvlastníky' => 'Každý člen hlasuje jednou',
        'Odeslat hlas za jednotku' => 'Odeslat hlas:',
        'Váš hlas – jednotka' => 'Váš hlas:',
        'Zatím hlasovalo jednotek' => 'Zatím hlasovalo členů',
        'Hlasovalo jednotek' => 'Hlasovalo členů',
        'Hlasy po jednotkách (výbor)' => 'Hlasy po členech (výbor)',
        'jednotek' => 'členů',
        'Předpis záloh a stav plateb u Vašich jednotek podle účetnictví společenství' => 'Kolik máte zaplatit a co už je zaplaceno',
        'platby, které na účet společenství přijdou později, se připočítávají podle výpisu z banky' => 'pozdější platby se připočítávají podle výpisu z banky',
        'Účet společenství' => 'Účet spolku',
        'Platby a zálohy' => 'Platby',
        'Měsíční záloha' => 'Na tento rok',
        'Jednotka' => 'Člen',
        'Úřední pošta' => 'Dopisy a smlouvy',
        'Zprávy z datové schránky a dopisy od úřadů pro celý výbor' => 'Dopisy od úřadů, zprávy z datové schránky a smlouvy pro celé vedení',
        'Zpráva z datové schránky, PDF nebo fotka dopisu' => 'Dopis, smlouva nebo zpráva z datové schránky (PDF, fotka, Word)',
    ],
    'honebni' => ['výbor' => 'honební výbor', 'honební výbor' => 'honební výbor', 'Zápisy ze shromáždění' => 'Zápisy z valných hromad', 'pozvánky na shromáždění' => 'pozvánky na valnou hromadu'],
    'zahradky' => [
        'Jednotka' => 'Parcela',
        'Spotřeba Vaší jednotky po měsících a hlášení stavu měřidel, která se odečítají ručně' => 'Spotřeba Vaší parcely a hlášení stavu měřidel',
        'Nahlaste výboru stav vodoměru nebo jiného měřidla ve své jednotce' => 'Nahlaste výboru stav vodoměru a elektroměru na své parcele',
        'Odečty mé jednotky' => 'Odečty mé parcely',
        'Vaší jednotce' => 'Vaší parcele',
    ],
    'spolek' => [],
];

/**
 * Přeloží texty a vybrané atributy hotové stránky do názvů oboru. Na skutečném webu ($live) se nesmí měnit, co napsali lidé: obsah
 * polí zůstává a jednotlivá slova („Dům“, „vlastník“) se nahradí jen tam, kde jsou celým popiskem; uvnitř vět jen ustálená spojení.
 */
function obor_html(string $html, string $kind, bool $live = false): string
{
    $words = array_merge(OBORY_WORDS['*'], OBORY_WORDS[$kind] ?? []);
    if (!$words) {
        return $html;
    }
    static $cache = [];
    $ck = $kind . ($live ? '+' : '');
    $kept = [];
    if ($live) {
        $html = (string) preg_replace_callback('~(<textarea\b[^>]*>)(.*?)(</textarea>)~su', function ($m) use (&$kept) {
            $kept[] = $m[2];
            return $m[1] . "\x02" . (count($kept) - 1) . "\x02" . $m[3];
        }, $html);
    }
    if (!isset($cache[$ck])) {
        $map = [];
        foreach ($words as $from => $to) {
            $map[$from] = $to;
            $map[mb_strtoupper(mb_substr($from, 0, 1)) . mb_substr($from, 1)] ??= mb_strtoupper(mb_substr($to, 0, 1)) . mb_substr($to, 1);
        }
        uksort($map, fn($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        $alt = fn(array $keys) => implode('|', array_map(fn($w) => str_replace(' ', '\s+', preg_quote((string) $w, '~')), $keys));
        $phrases = array_filter(array_keys($map), fn($w) => !$live || str_contains((string) $w, ' '));
        $cache[$ck] = [$map, '~(?<![\p{L}\p{N}])(?:' . $alt($phrases) . ')(?![\p{L}\p{N}])' . ($live ? '|(?<=^|^\s)(?:' . $alt(array_diff(array_keys($map), $phrases)) . ')(?=\s*[:\d]*\s*$)' : '') . '~u'];
    }
    [$map, $re] = $cache[$ck];
    $swap = fn(string $s): string => (string) preg_replace_callback($re, fn($m) => $map[preg_replace('/\s+/u', ' ', $m[0])] ?? $m[0], $s);
    $html = (string) preg_replace_callback('~(\s(?:placeholder|aria-label|title|alt|content|data-label|data-confirm)=")([^"]*)(")~u', fn($m) => $m[1] . $swap($m[2]) . $m[3], $html);
    $html = (string) preg_replace_callback('~(>)([^<>]+)(<)~u', fn($m) => $m[1] . $swap($m[2]) . $m[3], $html);
    return $kept ? (string) preg_replace_callback('~\x02(\d+)\x02~', fn($m) => $kept[(int) $m[1]] ?? '', $html) : $html;
}
