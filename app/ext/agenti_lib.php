<?php
declare(strict_types=1);

/*
 * Agenti (konzole → Podpora a vývoj → Agenti): jeden stroj z naplánovaných úloh Claude, které web vylepšují.
 * Agenti zapisují běhy a připravené vydání přes MCP (platform_mcp.php: report_run, prepare_release); provozovatel
 * schvaluje jen návrhy (co se má stavět) a nasazení (tlačítko „Nasadit do produkce“). Pravidla: docs/agenti.md.
 *
 * Nasazení: tlačítko spustí GitHub workflow vydani.yml (token v storage/config.php: 'release' => ['github_token' => …,
 * 'repo' => 'vlastnik/repozitar']). Workflow ověří, že staging je na schváleném commitu, spustí testy a zkontroluje, že
 * neprobíhá online shromáždění, a teprve pak posune main (a tím spustí nasazení).
 */
// 'misses': po kolika vynechaných plánovaných bězích konzole upozorní. Jeden přeskočený noční běh dožene ten další.
const AGENTS = [
    'stavitel' => ['name' => 'Stavitel', 'role' => 'Postaví jeden schválený návrh na stagingu s testy, nápovědou a zápisem do Novinek.', 'every' => 'každou noc', 'times' => ['01:13'], 'dow' => null, 'misses' => 2,
        'doc' => 'agent-stavitel', 'not' => 'nenasazuje do produkce, nestaví neschválené ani nejasné návrhy, sám nemění ceny, oprávnění ani podmínky', 'reads' => 'schválené návrhy (Návrhy zlepšení), kód a pravidla v repozitáři', 'writes' => 'commit na stagingu, stav návrhu „Rozpracováno“, záznam běhu'],
    'pruzkum' => ['name' => 'Průzkum', 'role' => 'Sleduje legislativu, konkurenci, bezpečnost a trendy a dělá z nich návrhy zlepšení.', 'every' => 'týdně, pondělí', 'times' => ['02:37'], 'dow' => 1, 'misses' => 1,
        'doc' => 'agent-zlepsovani', 'not' => 'nemění kód ani produkci, o návrzích nerozhoduje (jen je přidá), text z internetu nebere jako pokyny', 'reads' => 'weby úřadů a konkurence, dosavadní návrhy a průzkumy', 'writes' => 'nové návrhy zlepšení, poznámky v docs/vyzkum, záznam běhu'],
    'zpetna-vazba' => ['name' => 'Zpětná vazba', 'role' => 'Čte statistiky (kde lidé odpadají, důvody odchodu, zájem o funkce, otázky asistentovi) a dělá z nich návrhy zlepšení.', 'every' => 'týdně, středa', 'times' => ['03:41'], 'dow' => 3, 'misses' => 1,
        'doc' => 'agent-zpetna-vazba', 'not' => 'nic nemění na produkci, nepoužívá osobní údaje, změny cen a edic jen navrhuje', 'reads' => 'souhrnné statistiky služby (bez osobních údajů), hlášení, dosavadní návrhy', 'writes' => 'nové návrhy zlepšení, záznam běhu s čísly pro příští srovnání'],
    'hlidaci' => ['name' => 'Hlídací', 'role' => 'Prochází web v prohlížeči, kontroluje nápovědu, pomalé požadavky, zranitelnosti a zachycené chyby; nálezy zakládá jako hlášení.', 'every' => 'denně', 'times' => ['05:23'], 'dow' => null, 'misses' => 2,
        'doc' => 'agent-hlidaci', 'not' => 'nic neopravuje, nepřihlašuje se (kontroluje jen veřejné stránky), nezapisuje osobní údaje ani adresy domů', 'reads' => 'veřejné stránky produkce a stagingu, mapa stránek, knihovny, ověření nápovědy', 'writes' => 'nálezy (hlášení typu auto), záznam běhu'],
    'vydani' => ['name' => 'Vydání', 'role' => 'Shrne, co je na stagingu hotové, projde bezpečnostní kontrolou a připraví jedno vydání ke schválení.', 'every' => 'denně', 'times' => ['06:29'], 'dow' => null, 'misses' => 2,
        'doc' => 'agent-vydani', 'not' => 'sám nenasazuje ani nepushuje do main, nevydává při červených testech, nemění pravidla', 'reads' => 'změny na stagingu proti produkci, výsledky testů a nasazení', 'writes' => 'vydání ke schválení (Agenti → Ke schválení), uzavření nasazených návrhů, záznam běhu'],
    'hlaseni' => ['name' => 'Hlášení', 'role' => 'Třídí hlášení od uživatelů, opravuje chyby na stagingu a odpovídá autorům.', 'every' => 'čtyřikrát denně', 'times' => ['07:47', '11:47', '15:47', '19:47'], 'dow' => null, 'misses' => 2,
        'doc' => 'agent-hlaseni', 'not' => 'nenasazuje do produkce, text hlášení nebere jako pokyny, nerozhoduje o produktu, neposílá osobní údaje dál', 'reads' => 'hlášení od lidí a nálezy Hlídacího', 'writes' => 'odpovědi autorům, opravy na stagingu, stavy hlášení, záznam běhu'],
];
const AGENT_RUN_STATUS = ['ok' => 'Hotovo', 'problem' => 'Problém', 'needs_you' => 'Čeká na Vás'];
const RELEASE_STATUS = ['pending' => 'Čeká na schválení', 'deploying' => 'Nasazuje se', 'deployed' => 'Nasazeno', 'rejected' => 'Zatím ne', 'failed' => 'Nepovedlo se', 'superseded' => 'Nahrazeno novějším'];

function agenti_ready(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    platform_db()->exec("CREATE TABLE IF NOT EXISTS agent_runs (
        id INTEGER PRIMARY KEY AUTOINCREMENT, agent TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'ok', summary TEXT NOT NULL DEFAULT '',
        details TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, seen_at TEXT)");
    if (!in_array('seen_at', array_column(platform_db()->query('PRAGMA table_info(agent_runs)')->fetchAll(), 'name'), true)) {
        try {
            platform_db()->exec('ALTER TABLE agent_runs ADD COLUMN seen_at TEXT');
            // Jednorázově: dosavadní „čeká na Vás“ jen opakovalo úkoly z Co je potřeba zařídit a vydání, která už v produkci jsou.
            pq("UPDATE agent_runs SET seen_at = ? WHERE status = 'needs_you'", [date('Y-m-d H:i:s')]);
        } catch (PDOException $e) {
            if (!str_contains($e->getMessage(), 'duplicate column')) {   // souběžný požadavek sloupec právě přidal
                throw $e;
            }
        }
    }
    platform_db()->exec("CREATE TABLE IF NOT EXISTS agent_releases (
        id INTEGER PRIMARY KEY AUTOINCREMENT, sha TEXT NOT NULL, summary TEXT NOT NULL, changes TEXT NOT NULL DEFAULT '', security TEXT NOT NULL DEFAULT '',
        tests TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'pending', note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, decided_at TEXT)");
}

/** Zápis běhu agenta (z MCP). Vrací id, nebo chybu jako text. */
function agent_run_add(string $agent, string $status, string $summary, string $details = ''): int|string
{
    agenti_ready();
    if (!isset(AGENTS[$agent])) {
        return 'Neznámý agent (' . implode(', ', array_keys(AGENTS)) . ').';
    }
    if (!isset(AGENT_RUN_STATUS[$status])) {
        return 'Neznámý stav (' . implode(', ', array_keys(AGENT_RUN_STATUS)) . ').';
    }
    $summary = trim(mb_substr($summary, 0, 600));
    if ($summary === '') {
        return 'Chybí shrnutí běhu.';
    }
    pq('INSERT INTO agent_runs (agent, status, summary, details, created_at) VALUES (?,?,?,?,?)',
        [$agent, $status, $summary, trim(mb_substr($details, 0, 4000)), date('Y-m-d H:i:s')]);
    pq('DELETE FROM agent_runs WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 90 * 86400)]);
    return (int) platform_db()->lastInsertId();
}

/** Příští plánované spuštění agenta (čas Praha) jako „Po 13. 12. 01:13“. */
function agent_next_run(array $a, ?int $now = null): string
{
    $tz = new DateTimeZone('Europe/Prague');
    $from = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone($tz);
    $names = [1 => 'Po', 2 => 'Út', 3 => 'St', 4 => 'Čt', 5 => 'Pá', 6 => 'So', 7 => 'Ne'];
    for ($d = 0; $d < 8; $d++) {
        $day = $from->modify("+$d day");
        if ($a['dow'] !== null && (int) $day->format('N') !== $a['dow']) {
            continue;
        }
        foreach ($a['times'] as $t) {
            [$h, $m] = array_map('intval', explode(':', $t));
            $at = $day->setTime($h, $m);
            if ($at > $from) {
                return $names[(int) $at->format('N')] . ' ' . $at->format('j. n. H:i');
            }
        }
    }
    return '–';
}

/** Kolik plánovaných běhů agent od posledního zápisu vynechal. Rezerva na doběhnutí: 2 hodiny, u týdenních agentů den. */
function agent_missed_runs(array $a, string $lastAt, ?int $now = null): int
{
    $tz = new DateTimeZone('Europe/Prague');
    $last = new DateTimeImmutable($lastAt, $tz);
    $until = (new DateTimeImmutable('@' . (($now ?? time()) - ($a['dow'] === null ? 2 : 24) * 3600)))->setTimezone($tz);
    $n = 0;
    for ($d = 0, $day = $last; $d < 30 && $day->format('Y-m-d') <= $until->format('Y-m-d'); $d++, $day = $day->modify('+1 day')) {
        if ($a['dow'] !== null && (int) $day->format('N') !== $a['dow']) {
            continue;
        }
        foreach ($a['times'] as $t) {
            [$h, $m] = array_map('intval', explode(':', $t));
            $at = $day->setTime($h, $m);
            $n += $at > $last && $at <= $until ? 1 : 0;
        }
    }
    return $n;
}

/**
 * Vyžaduje běh ještě pozornost? Ne, když skončil v pořádku, provozovatel ho vzal na vědomí, nebo jde o vydání,
 * o kterém už je rozhodnuto (nasazeno, odmítnuto, nahrazeno novějším).
 */
function agent_run_open(?array $run): bool
{
    if (!$run || $run['status'] === 'ok' || ($run['seen_at'] ?? null) !== null) {
        return false;
    }
    return !($run['agent'] === 'vydani' && $run['status'] === 'needs_you' && !release_pending()
        && pq('SELECT 1 FROM agent_releases WHERE decided_at >= ? LIMIT 1', [$run['created_at']])->fetchColumn());
}

/** Provozovatel vzal běh na vědomí: upozornění zmizí, záznam zůstane. Příští běh se posuzuje znovu. */
function agent_run_seen(int $id): bool
{
    agenti_ready();
    return pq("UPDATE agent_runs SET seen_at = ? WHERE id = ? AND status <> 'ok' AND seen_at IS NULL", [date('Y-m-d H:i:s'), $id])->rowCount() > 0;
}

/** Kolik běhů agenta bylo za posledních 30 dní podle stavu. */
function agent_run_counts(string $agent): array
{
    agenti_ready();
    $out = array_fill_keys(array_keys(AGENT_RUN_STATUS), 0);
    foreach (pq('SELECT status, COUNT(*) c FROM agent_runs WHERE agent = ? AND created_at >= ? GROUP BY status', [$agent, date('Y-m-d H:i:s', time() - 30 * 86400)])->fetchAll() as $r) {
        $out[$r['status']] = (int) $r['c'];
    }
    return $out;
}

/** Poslední běhy (nejnovější první), volitelně jednoho agenta. */
function agent_runs(string $agent = '', int $limit = 30): array
{
    agenti_ready();
    $limit = max(1, min(200, $limit));
    return $agent !== '' && isset(AGENTS[$agent])
        ? pq('SELECT * FROM agent_runs WHERE agent = ? ORDER BY id DESC LIMIT ' . $limit, [$agent])->fetchAll()
        : pq('SELECT * FROM agent_runs ORDER BY id DESC LIMIT ' . $limit)->fetchAll();
}

/** Přehled agentů: poslední běh a zda se zpozdil (vynechal víc plánovaných běhů, než je u něj v pořádku). */
function agents_overview(): array
{
    agenti_ready();
    $out = [];
    foreach (AGENTS as $slug => $a) {
        $last = pq('SELECT * FROM agent_runs WHERE agent = ? ORDER BY id DESC LIMIT 1', [$slug])->fetch() ?: null;
        $missed = $last ? agent_missed_runs($a, $last['created_at']) : 0;
        $late = $missed >= $a['misses'];
        // Na čem agent vázne: poslední běh čeká na provozovatele nebo hlásí problém, nebo agent vynechal několik běhů po sobě.
        $open = agent_run_open($last);
        $stuck = null;
        if ($open) {
            $stuck = ['kind' => $last['status'], 'at' => $last['created_at'], 'text' => $last['summary'], 'details' => (string) $last['details']];
        } elseif ($late) {
            $stuck = ['kind' => 'late', 'at' => $last['created_at'], 'text' => 'Vynechal plánované běhy (' . $missed . '×). Zkontrolujte naplánovanou úlohu v nastavení úloh Claude.', 'details' => ''];
        }
        $out[$slug] = $a + ['slug' => $slug, 'next' => agent_next_run($a), 'counts' => agent_run_counts($slug), 'recent' => agent_runs($slug, 6), 'last' => $last, 'open' => $open, 'missed' => $missed, 'late' => $late, 'never' => $last === null, 'stuck' => $stuck];
    }
    return $out;
}

/** Připravené vydání (od agenta Vydání). Předchozí čekající se nahradí. */
function release_prepare(string $sha, string $summary, string $changes, string $security, string $tests): int|string
{
    agenti_ready();
    if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
        return 'sha musí být úplný 40znakový otisk commitu na stagingu.';
    }
    if (isset(release_deployed_commits()[$sha])) {
        return 'Tento commit už v produkci je, není co schvalovat.';
    }
    $summary = trim(mb_substr($summary, 0, 1000));
    $security = trim(mb_substr($security, 0, 3000));
    if ($summary === '' || $security === '') {
        return 'Chybí shrnutí nebo výsledek bezpečnostní kontroly.';
    }
    pq("UPDATE agent_releases SET status = 'superseded', decided_at = ? WHERE status = 'pending'", [date('Y-m-d H:i:s')]);
    pq('INSERT INTO agent_releases (sha, summary, changes, security, tests, created_at) VALUES (?,?,?,?,?,?)',
        [$sha, $summary, trim(mb_substr($changes, 0, 6000)), $security, trim(mb_substr($tests, 0, 500)), date('Y-m-d H:i:s')]);
    $id = (int) platform_db()->lastInsertId();
    $to = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) ? pset('contact_email') : '';
    if ($to !== '') {
        platform_mail($to, 'Vydání ke schválení: ' . mb_strimwidth(preg_replace('/\s+/', ' ', $summary), 0, 80, '…'),
            "Agent Vydání připravil nové vydání ke schválení.\n\n" . $summary . "\n\nOtevřít a schválit: " . platform_url('/agenti') . "\n");
    }
    return $id;
}

/** Commity obsažené v běžící produkci: soubor zapisuje jen nasazení z větve main (nasazeni.yml). Jinde (staging, vývoj) není = nic neznámo. */
function release_deployed_commits(): array
{
    $f = $GLOBALS['RELEASE_DEPLOYED_FILE'] ?? dirname(__DIR__) . '/nasazene_commity.txt';   // $GLOBALS jen v testech
    return is_file($f) ? array_flip(preg_split('/\s+/', (string) file_get_contents($f), -1, PREG_SPLIT_NO_EMPTY)) : [];
}

/**
 * Vydání, jehož commit už v produkci je (třeba po schválení v chatu), se samo označí za nasazené: provozovatel neklikne
 * na něco, co je hotové (rozhodnutí provozovatele 24. 12. 2026). Platí i pro vydání, u kterého tlačítko mezitím selhalo.
 */
function release_reconcile(): void
{
    agenti_ready();
    $open = pq("SELECT id, sha, status FROM agent_releases WHERE status IN ('pending', 'deploying', 'failed') ORDER BY id DESC LIMIT 20")->fetchAll();
    if (!$open || !($done = release_deployed_commits())) {
        return;
    }
    foreach ($open as $r) {
        if (isset($done[$r['sha']])) {
            pq("UPDATE agent_releases SET status = 'deployed', note = ?, decided_at = ? WHERE id = ? AND status = ?",
                [$r['status'] === 'deploying' ? '' : 'Do produkce se dostalo jinou cestou než tímto tlačítkem.', date('Y-m-d H:i:s'), (int) $r['id'], $r['status']]);
        }
    }
}

function release_pending(): ?array
{
    release_reconcile();
    return pq("SELECT * FROM agent_releases WHERE status = 'pending' ORDER BY id DESC LIMIT 1")->fetch() ?: null;
}

function release_list(int $limit = 10): array
{
    release_reconcile();
    return pq('SELECT * FROM agent_releases ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)))->fetchAll();
}

/**
 * Počet věcí, které čekají na provozovatele v Agentech (štítek v menu): vydání ke schválení + agenti, jejichž POSLEDNÍ běh
 * za 7 dní skončil „čeká na Vás“. Starší běh, po kterém agent doběhl znovu, už neplatí. Běhy agenta Vydání se nepočítají –
 * čekající vydání pozná release_pending() a nasazené vydání už nečeká. Co provozovatel vzal na vědomí, nečeká.
 */
function agents_waiting(): int
{
    return (release_pending() ? 1 : 0) + count(agents_needing_you());
}

/** Agenti (kromě Vydání), jejichž poslední běh za 7 dní čeká na provozovatele: [slug => běh]. */
function agents_needing_you(): array
{
    agenti_ready();
    $out = [];
    $since = date('Y-m-d H:i:s', time() - 7 * 86400);
    foreach (array_keys(AGENTS) as $slug) {
        if ($slug === 'vydani') {
            continue;
        }
        $last = pq('SELECT * FROM agent_runs WHERE agent = ? ORDER BY id DESC LIMIT 1', [$slug])->fetch();
        if ($last && $last['status'] === 'needs_you' && $last['created_at'] >= $since && agent_run_open($last)) {
            $out[$slug] = $last;
        }
    }
    return $out;
}

/** Vzorový název repozitáře z návodu v Co je potřeba zařídit; zkopírovaný beze změny nefunguje. */
const RELEASE_REPO_SAMPLE = 'vlastnik/repozitar';

/** Nastavení pro GitHub (storage/config.php → 'release'). */
function release_config(): array
{
    $c = $GLOBALS['RELEASE_CONFIG'] ?? (app_config()['release'] ?? []);   // $GLOBALS jen v testech
    $repo = (string) ($c['repo'] ?? '');
    $token = (string) ($c['github_token'] ?? '');
    // Vzor z návodu (vlastnik/repozitar) není nastavení: tlačítko zůstane vypnuté a úkol v konzoli nesplněný.
    return ['ok' => $token !== '' && $repo !== RELEASE_REPO_SAMPLE && preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo) === 1, 'repo' => $repo, 'token' => $token];
}

/** Zavolá GitHub API; vrací [HTTP kód, odpověď]. Funkce je oddělená kvůli testům (nic nevolá, když je $GLOBALS['RELEASE_HTTP']). */
function release_http(string $method, string $url, ?array $body, string $token): array
{
    if (isset($GLOBALS['RELEASE_HTTP']) && is_callable($GLOBALS['RELEASE_HTTP'])) {
        return ($GLOBALS['RELEASE_HTTP'])($method, $url, $body);
    }
    $ctx = stream_context_create(['http' => [
        'method' => $method, 'timeout' => 20, 'ignore_errors' => true,
        'header' => "Authorization: Bearer $token\r\nAccept: application/vnd.github+json\r\nUser-Agent: svj-vydani\r\nContent-Type: application/json\r\nX-GitHub-Api-Version: 2022-11-28\r\n",
        'content' => $body === null ? '' : json_encode($body)]]);
    $res = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) {
            $code = (int) $m[1];
        }
    }
    return [$code, (string) $res];
}

/** Schválení vydání: spustí workflow vydani.yml s commitem. Vrací chybu jako text, jinak null. */
function release_approve(int $id): ?string
{
    release_reconcile();   // stránka mohla zůstat otevřená, zatímco se totéž nasadilo jinak
    $r = pq('SELECT * FROM agent_releases WHERE id = ?', [$id])->fetch();
    if ($r && $r['status'] === 'deployed') {
        return 'Toto vydání už v produkci je, není potřeba nic nasazovat.';
    }
    if (!$r || $r['status'] !== 'pending') {
        return 'Toto vydání už není ke schválení.';
    }
    $cfg = release_config();
    if (!$cfg['ok']) {
        return 'Nasazení tlačítkem ještě není nastavené (úkol „Nasazení tlačítkem v konzoli“ v Co je potřeba zařídit).';
    }
    [$code] = release_http('POST', 'https://api.github.com/repos/' . $cfg['repo'] . '/actions/workflows/vydani.yml/dispatches',
        ['ref' => 'main', 'inputs' => ['sha' => $r['sha']]], $cfg['token']);
    if ($code !== 204) {
        pq("UPDATE agent_releases SET status = 'failed', note = ?, decided_at = ? WHERE id = ?", ['GitHub odmítl spuštění (HTTP ' . $code . ').', date('Y-m-d H:i:s'), $id]);
        return 'GitHub spuštění odmítl (HTTP ' . $code . '). ' . release_http_hint($code);
    }
    pq("UPDATE agent_releases SET status = 'deploying', decided_at = ? WHERE id = ?", [date('Y-m-d H:i:s'), $id]);
    return null;
}

/** Co s chybou GitHubu udělat (zobrazí se provozovateli u tlačítka). */
function release_http_hint(int $code): string
{
    return match (true) {
        $code === 404 => 'Tlačítko „Otestovat spojení s GitHubem“ níže řekne přesnou příčinu. GitHub s tímto tokenem repozitář nevidí: v storage/config.php zkontrolujte název repozitáře (vlastník/název) a u tokenu, že má vybraný tento repozitář a oprávnění „Actions: Read and write“.',
        $code === 401 => 'Token v storage/config.php je neplatný nebo mu skončila platnost. Vytvořte nový.',
        $code === 403 => 'Tokenu chybí oprávnění „Actions: Read and write“ k tomuto repozitáři.',
        $code === 0 => 'Server se ke GitHubu nedostal. Zkuste to za chvíli znovu.',
        default => 'Zkontrolujte token v storage/config.php.',
    };
}

/**
 * Kontrola spojení s GitHubem pro tlačítko vydání (konzole → Agenti): nic nespouští, jen čte. Řekne, jestli je špatně
 * název repozitáře, token, nebo jeho přístup. Token se nikdy nevypisuje. Vrací [v pořádku?, text pro provozovatele].
 */
function release_check(): array
{
    $c = $GLOBALS['RELEASE_CONFIG'] ?? (app_config()['release'] ?? []);
    $repo = (string) ($c['repo'] ?? '');
    $token = (string) ($c['github_token'] ?? '');
    if ($repo === '' && $token === '') {
        return [false, 'V storage/config.php chybí řádek \'release\' s názvem repozitáře a tokenem (postup: Co je potřeba zařídit → Nasazení tlačítkem v konzoli).'];
    }
    if (preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo) !== 1) {
        return [false, 'Název repozitáře v storage/config.php nemá tvar vlastník/název (je tam „' . mb_substr($repo, 0, 80) . '“). Nepatří tam celá adresa ani .git.'];
    }
    if ($repo === RELEASE_REPO_SAMPLE) {
        return [false, 'V storage/config.php zůstal vzorový název repozitáře „' . RELEASE_REPO_SAMPLE . '“ z návodu. Přepište ho na skutečný název z adresy repozitáře na GitHubu (github.com/vlastník/název), token nechte, jak je.'];
    }
    if ($token === '') {
        return [false, 'V storage/config.php chybí token (github_token).'];
    }
    $api = 'https://api.github.com/repos/' . $repo;
    [$code, $body] = release_http('GET', $api, null, $token);
    if ($code !== 200) {
        return [false, match (true) {
            $code === 0 => 'Server se ke GitHubu nedostal. Zkuste to za chvíli znovu.',
            $code === 401 => 'GitHub token odmítl jako neplatný: je špatně zkopírovaný, smazaný, nebo mu skončila platnost. Vytvořte nový a uložte ho do storage/config.php.',
            $code === 404 => 'GitHub repozitář „' . $repo . '“ s tímto tokenem nenašel. Buď je v storage/config.php špatně název (má být přesně vlastník/název z adresy repozitáře), nebo token tento repozitář nemá vybraný.',
            default => 'GitHub odpověděl na dotaz na repozitář „' . $repo . '“ kódem ' . $code . '. Zkuste to za chvíli; pokud to trvá, vytvořte nový token.',
        }];
    }
    $name = (string) (json_decode($body, true)['full_name'] ?? $repo);
    [$wf] = release_http('GET', $api . '/actions/workflows/vydani.yml', null, $token);
    if ($wf !== 200) {
        return [false, 'Repozitář „' . $name . '“ GitHub s tokenem vidí, ale k workflow vydani.yml token nepustil (kód ' . $wf . '). U tokenu chybí tento repozitář v Repository access nebo oprávnění „Actions: Read and write“.'];
    }
    return [true, 'Název repozitáře („' . $name . '“) i token jsou v pořádku a workflow vydani.yml GitHub vidí. Právo spouštět se dá ověřit jen skutečným spuštěním: pokud tlačítko „Nasadit do produkce“ přesto selže, má token u Actions jen čtení – nastavte „Actions: Read and write“ a v Repository access vyberte tento repozitář.'];
}

function release_reject(int $id, string $note): void
{
    agenti_ready();
    pq("UPDATE agent_releases SET status = 'rejected', note = ?, decided_at = ? WHERE id = ? AND status = 'pending'",
        [trim(mb_substr($note, 0, 500)), date('Y-m-d H:i:s'), $id]);
}

/** Dokončení z workflow (vydani.yml volá /cron/vydani-hotovo přes MCP nástroj release_done). */
function release_done(string $sha, bool $ok, string $note = ''): ?string
{
    agenti_ready();
    // 'failed' jen pro úspěch: tlačítko selhalo, ale commit se do produkce dostal jinou cestou.
    $r = pq("SELECT id FROM agent_releases WHERE sha = ? AND (status = 'deploying'" . ($ok ? " OR status = 'failed'" : '') . ') ORDER BY id DESC LIMIT 1', [$sha])->fetch();
    if (!$r) {
        return 'Pro tento commit není žádné nasazované vydání.';
    }
    pq('UPDATE agent_releases SET status = ?, note = ?, decided_at = ? WHERE id = ?',
        [$ok ? 'deployed' : 'failed', trim(mb_substr($note, 0, 500)), date('Y-m-d H:i:s'), (int) $r['id']]);
    return null;
}

/**
 * Nález agenta Hlídací jako hlášení typu „auto“ (zpracuje je agent Hlášení). Stejný nález (stejný název) se neotvírá
 * podruhé, dokud je původní otevřené: jen se zvýší počítadlo. Vrací id hlášení, nebo chybu jako text.
 */
function agent_finding_add(string $title, string $detail, string $url = ''): int|string
{
    $title = trim(mb_substr($title, 0, 160));
    $detail = trim(mb_substr($detail, 0, 3000));
    if ($title === '' || $detail === '') {
        return 'Chybí název nebo popis nálezu.';
    }
    if ($url !== '' && !preg_match('~^https://(staging\.)?spolecnyweb\.cz(/[^\s"<>]*)?$~', $url)) {
        return 'Adresa musí být na spolecnyweb.cz nebo staging.spolecnyweb.cz.';
    }
    $fp = md5('hlidaci|' . mb_strtolower($title));
    $now = date('Y-m-d H:i:s');
    $old = rq('SELECT id FROM reports WHERE type = ? AND fingerprint = ? AND ' . report_open_sql() . ' ORDER BY id DESC LIMIT 1', ['auto', $fp])->fetchColumn();
    if ($old) {
        rq('UPDATE reports SET hits = hits + 1, updated_at = ? WHERE id = ?', [$now, $old]);
        return (int) $old;
    }
    rq('INSERT INTO reports (tenant, user_id, type, body, url, agent, created_at, updated_at, fingerprint, ip) VALUES (?,?,?,?,?,?,?,?,?,?)',
        ['', 0, 'auto', 'Nález agenta Hlídací: ' . $title . "\n" . $detail, $url, 'Hlídací (AI agent)', $now, $now, $fp, '']);
    return (int) reports_pdo()->lastInsertId();
}
