<?php
declare(strict_types=1);

/*
 * Údaje o společenství z ARES (Administrativní registr ekonomických subjektů, ares.gov.cz).
 * Veřejné rozhraní bez klíče: podle IČO vrátí název, sídlo a datum vzniku, podle názvu hledá mezi SVJ.
 * Posílá se jen to, co zakládající sám napíše (IČO nebo část názvu) – žádné osobní údaje.
 */

const ARES_SVJ_FORM = '145';   // právní forma „Společenství vlastníků jednotek“

function ares_base(): string
{
    return rtrim((string) (app_config()['ares']['base_url'] ?? 'https://ares.gov.cz/ekonomicke-subjekty-v-be/rest'), '/');
}

/** IČO: 8 číslic s kontrolní číslicí (modulo 11). Kratší doplní nulami zleva. */
function ares_ico(string $raw): ?string
{
    $ico = preg_replace('/\s+/', '', $raw);
    if (!preg_match('/^\d{1,8}$/', $ico)) {
        return null;
    }
    $ico = str_pad($ico, 8, '0', STR_PAD_LEFT);
    $sum = 0;
    for ($i = 0; $i < 7; $i++) {
        $sum += (int) $ico[$i] * (8 - $i);
    }
    $check = (11 - $sum % 11) % 10;
    return (int) $ico[7] === $check ? $ico : null;
}

/** Jeden požadavek na ARES; vrací dekódovaný JSON, nebo null (nedostupné, chyba, nenalezeno). */
function ares_request(string $path, ?array $body = null): ?array
{
    if (isset($GLOBALS['ARES_FAKE']) && is_callable($GLOBALS['ARES_FAKE'])) {
        return ($GLOBALS['ARES_FAKE'])($path, $body);   // jen unit testy: bez sítě
    }
    $url = ares_base() . $path;
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'web-spolecenstvi/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $body !== null ? 'POST' : 'GET', 'header' => implode("\r\n", $headers), 'timeout' => 8, 'ignore_errors' => true,
            'content' => $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : '']]);
        $raw = @file_get_contents($url, false, $ctx);
        $code = preg_match('~^HTTP/\S+ (\d{3})~', $http_response_header[0] ?? '', $m) ? (int) $m[1] : 0;
    }
    if ($raw === false || $code !== 200) {
        // Nad 1 000 nálezů ARES odmítne odpovědět (400). To není výpadek: hledající má dotaz upřesnit.
        return $code === 404 ? [] : ($code === 400 && str_contains((string) $raw, 'PRILIS_MNOHO') ? ['moc' => true] : null);
    }
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : null;
}

/** Krátký název bez „Společenství vlastníků jednotek (domu|pro dům|v domě)“ – „Zahradní 12, Brno“. */
function ares_short_name(string $name): string
{
    $short = preg_replace('/^(Společenství\s+vlastníků(\s+jednotek)?|SVJ)\s*(,\s*)?((pro\s+)?(dům|domu|domy|budovu|budovy|objekt)\s+|v\s+(domě|domech|budově)\s+|(č\.\s*p\.|čp\.)\s*)?/iu', '', trim($name));
    $short = trim((string) $short, " ,.-–");
    return $short !== '' ? $short : trim($name);
}

/** Subjekt z ARES převedený na údaje pro web. */
function ares_subject(array $s): array
{
    $name = trim((string) ($s['obchodniJmeno'] ?? ''));
    $sidlo = $s['sidlo'] ?? [];
    $short = ares_short_name($name);
    $form = (string) ($s['pravniForma'] ?? '');
    $kind = function_exists('obor_from_register') ? obor_from_register($form, $name)[0] : '';   // honební společenstvo, zahrádkáři, spolek (app/ext/obory_lib.php)
    return [
        'ico' => (string) ($s['ico'] ?? ''),
        'dic' => (string) ($s['dic'] ?? ''),
        'name' => $name,
        'short' => $kind === '' ? $short : $name,
        'site_name' => $kind === '' ? 'SVJ ' . $short : $name,
        'obor' => $kind,
        'address' => trim((string) ($sidlo['textovaAdresa'] ?? '')),
        'founded' => (string) ($s['datumVzniku'] ?? ''),
        'svj' => (string) ($s['pravniForma'] ?? '') === ARES_SVJ_FORM,
        'closed' => !empty($s['datumZaniku']),
        'form' => (string) ($s['pravniForma'] ?? ''),
    ];
}

const ARES_TOO_MANY = ['ok' => false, 'reason' => 'moc', 'error' => 'Takových názvů je v rejstříku moc. Připište obec, nebo zadejte IČO.'];

/** Podle IČO. Vrací ['ok' => true, 'subject' => …] nebo ['ok' => false, 'error' => text pro člověka]. */
function ares_by_ico(string $raw, bool $firm = false): array
{
    $ico = ares_ico($raw);
    if ($ico === null) {
        return ['ok' => false, 'reason' => 'neplatne', 'error' => 'IČO má 8 číslic a tohle není platné IČO. Zkontrolujte ho, nebo hledejte podle názvu.'];
    }
    $data = ares_request('/ekonomicke-subjekty/' . $ico);
    if ($data === null) {
        return ['ok' => false, 'reason' => 'neodpovida', 'error' => 'ARES teď neodpovídá. Zkuste to za chvíli, nebo údaje vyplňte ručně.'];
    }
    if (!$data || empty($data['ico'])) {
        return ['ok' => false, 'reason' => 'nenalezeno', 'error' => 'V ARES není žádný subjekt s IČO ' . $ico . '.'];
    }
    $subject = ares_subject($data);
    return ['ok' => true, 'subject' => $subject, 'warning' => $subject['closed'] ? 'Podle ARES tento subjekt zanikl.' : (!$firm && !$subject['svj'] ? ($subject['obor'] !== '' ? 'Podle ARES to není SVJ, ale ' . OBORY[$subject['obor']]['one'] . '.' : 'Podle ARES to není společenství vlastníků jednotek – zkontrolujte IČO.') : '')];
}

/**
 * Rozdělí zadání „Husova 1022, Louny“ na ulici, číslo domu a obec; bez čísla domu vrací null.
 * Číslo na začátku („28. října 12“, „17. listopadu“) patří k názvu ulice.
 */
function ares_split_address(string $q): ?array
{
    $q = trim((string) preg_replace('/[\s,;]+/u', ' ', preg_replace('/\b(č\.\s*p\.|čp\.|č\.\s*o\.)\s*/iu', '', $q)));
    if (!preg_match('~^(.*?\p{L}{2,}\.?)\s+(\d{1,5}\p{L}?(?:\s?[/-]\s?\d{1,5}\p{L}?)?)(?:\s+(.+))?$~u', $q, $m)) {
        return null;
    }
    return ['street' => $m[1], 'number' => (string) preg_replace('/\s+/', '', $m[2]), 'town' => trim($m[3] ?? '')];
}

/**
 * Podle názvu nebo adresy, jen mezi SVJ ($firm = mezi všemi firmami podle názvu, např. správcovskými). Vrací až $limit nalezených.
 * Název SVJ často číslo domu ani obec nenese, sídlo ano – hledá se proto v obojím a výsledky se spojí (12/2026: na vzorku
 * 32 SVJ našlo hledání jen v názvu s číslem domu 19 z nich). 'loose' = přesné číslo se nenašlo, nabízí se SVJ v téže ulici.
 * Honební společenstva a spolky hledá ares_search_obor().
 */
function ares_search(string $query, int $limit = 8, bool $firm = false): array
{
    $query = trim(preg_replace('/\s+/u', ' ', $query));
    // obecná slova by našla tisíce SVJ – hledá se podle toho, co je za nimi
    $needle = $firm ? $query : trim(ares_short_name($query));
    if (mb_strlen($needle) < 3) {
        return ['ok' => false, 'reason' => 'kratky', 'error' => 'Napište IČO, nebo aspoň tři písmena z názvu' . ($firm ? '.' : ' či ulice.')];
    }
    $base = ['start' => 0, 'pocet' => $limit] + ($firm ? [] : ['pravniForma' => [ARES_SVJ_FORM]]);
    $found = [];   // IČO => subjekt, v pořadí nálezu
    $total = 0;
    $down = $many = false;
    // Jeden dotaz na ARES; nalezené přidá k předchozím. Neodpoví-li ARES, další dotazy se neposílají (jen by se čekalo).
    $ask = function (array $filter) use ($base, &$found, &$total, &$down, &$many): void {
        if ($down) {
            return;
        }
        $data = ares_request('/ekonomicke-subjekty/vyhledat', $filter + $base);
        if ($data === null) {
            $down = true;
            return;
        }
        $many = $many || isset($data['moc']);
        foreach ($data['ekonomickeSubjekty'] ?? [] as $row) {
            $s = ares_subject($row);
            if (!$s['closed']) {
                $found[$s['ico']] ??= $s;
            }
        }
        $total = max($total, (int) ($data['pocetCelkem'] ?? 0));
    };
    $seat = fn(string $text) => ['sidlo' => ['textovaAdresa' => $text]];
    $loose = false;
    $addr = $firm ? null : ares_split_address($needle);
    if ($addr !== null) {
        $ask($seat(trim($addr['street'] . ' ' . $addr['number'] . ' ' . $addr['town'])));
        if ($addr['town'] !== '') {
            $ask(['obchodniJmeno' => $addr['street'] . ' ' . $addr['number']] + $seat($addr['town']));
        }
        if (!$found || $addr['town'] === '') {
            $ask(['obchodniJmeno' => $needle]);
        }
        if (!$found && $addr['town'] !== '') {   // překlep v čísle nebo jiné číslo v rejstříku: aspoň táž ulice
            $ask(['obchodniJmeno' => $addr['street']] + $seat($addr['town']));
            $ask($seat($addr['street'] . ' ' . $addr['town']));
            $loose = (bool) $found;
        }
    } elseif (!$firm && preg_match('/^(.{3,}?)[\s,]+(\p{L}[\p{L}-]+)$/u', $needle, $split)) {
        // „Zahradní Brno“: ulice v názvu a obec v sídle, k tomu SVJ, která mají ulici i obec jen v sídle.
        $ask(['obchodniJmeno' => $split[1]] + $seat($split[2]));
        if (count($found) < $limit) {
            $ask($seat($split[1] . ' ' . $split[2]));
        }
        if (!$found) {
            $ask(['obchodniJmeno' => $needle]);
        }
    } else {
        $ask(['obchodniJmeno' => $needle]);
    }
    if (!$found && $down) {
        return ['ok' => false, 'reason' => 'neodpovida', 'error' => 'ARES teď neodpovídá. Zkuste to za chvíli, nebo údaje vyplňte ručně.'];
    }
    if (!$found && $many) {
        return ARES_TOO_MANY;
    }
    if (!$found) {
        return ['ok' => false, 'reason' => 'nenalezeno', 'error' => $firm ? 'V ARES jsme nenašli žádnou firmu s „' . $needle . '“ v názvu. Zkuste IČO nebo jinou část názvu.'
            : 'V rejstříku jsme nenašli žádné SVJ podle „' . $needle . '“. Zkuste IČO, nebo jen ulici a obec.'];
    }
    $list = array_slice(array_values($found), 0, $limit);
    return ['ok' => true, 'results' => $list, 'total' => max($total, count($found))] + ($loose ? ['loose' => true] : []);
}

/**
 * Honební společenstva, zahrádkáře a spolky podle názvu; $kind omezí druh ('' = všechny). „Honební společenstvo Lhota“ hledá v názvu,
 * a když nic nenajde, bere poslední slovo jako obec v sídle.
 */
function ares_search_obor(string $query, string $kind = '', int $limit = 12): array
{
    $query = trim((string) preg_replace('/\s+/u', ' ', $query));
    if (mb_strlen($query) < 3) {
        return ['ok' => false, 'reason' => 'kratky', 'error' => 'Napište IČO, nebo aspoň tři písmena z názvu.'];
    }
    $asks = [['obchodniJmeno' => $query]];
    if (preg_match('/^(.{3,}?)[\s,]+(\p{L}[\p{L}-]+)$/u', $query, $m)) {
        $asks[] = ['obchodniJmeno' => $m[1], 'sidlo' => ['textovaAdresa' => $m[2]]];
    }
    // „Zahrádkáři Lhota“ se v rejstříku jmenují „Český zahrádkářský svaz, základní organizace Lhota“; ARES hledá celá slova.
    if (preg_match('/^zahrádkáři\s+(\p{L}.+)$/iu', $query, $m)) {
        $asks[] = ['obchodniJmeno' => 'zahrádkářský ' . $m[1]];
        $asks[] = ['obchodniJmeno' => 'zahrádkářský', 'sidlo' => ['textovaAdresa' => $m[1]]];
    }
    $found = [];
    $total = 0;
    $many = false;
    foreach ($asks as $ask) {
        $data = ares_request('/ekonomicke-subjekty/vyhledat', $ask + ['start' => 0, 'pocet' => $limit, 'pravniForma' => obor_forms($kind)]);
        if ($data === null) {
            return ['ok' => false, 'reason' => 'neodpovida', 'error' => 'ARES teď neodpovídá. Zkuste to za chvíli, nebo údaje vyplňte ručně.'];
        }
        $many = $many || isset($data['moc']);
        foreach ($data['ekonomickeSubjekty'] ?? [] as $row) {
            $s = ares_subject($row);
            if (!$s['closed'] && $s['obor'] !== '') {
                $found[$s['ico']] ??= $s;
            }
        }
        if ($found) {
            $total = (int) ($data['pocetCelkem'] ?? 0);
            break;
        }
    }
    return $found ? ['ok' => true, 'results' => array_slice(array_values($found), 0, $limit), 'total' => max($total, count($found)), 'spolky' => true]
        : ($many ? ARES_TOO_MANY : ['ok' => false, 'reason' => 'nenalezeno', 'error' => 'V rejstříku jsme podle „' . $query . '“ nic nenašli. Zkuste IČO, nebo jen část názvu.']);
}
/** Hledání v registraci: nejdřív SVJ; když žádné není, honební společenstva a spolky. Ze stránky jiného oboru ($kind) rovnou v něm. */
function ares_lookup_signup(string $q, string $kind = ''): array
{
    if (preg_match('/^\d{6,8}$/', (string) preg_replace('/\s+/', '', $q))) {
        return ares_lookup($q);
    }
    if (isset(OBORY[$kind])) {
        return ares_search_obor($q, $kind);
    }
    $res = ares_lookup($q);
    if (empty($res['ok']) && ($res['reason'] ?? '') === 'nenalezeno') {
        $other = ares_search_obor($q);
        return !empty($other['ok']) ? $other : $res;
    }
    return $res;
}

/** Dotaz z formuláře: IČO, nebo text k hledání. Výsledek jako JSON pro skript ve formuláři. */
/** Hledání podle IČO, nebo podle názvu či ulice; neúspěch nese 'reason' (kratky|neplatne|nenalezeno|neodpovida). */
function ares_lookup(string $q, bool $firm = false): array
{
    $digits = preg_replace('/\s+/', '', $q);
    return preg_match('/^\d{6,8}$/', $digits) ? ares_by_ico($digits, $firm) : ares_search($q, $firm ? 8 : 12, $firm);
}
function ares_lookup_json(string $q, bool $firm = false, ?array $res = null): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($res ?? ares_lookup($q, $firm), JSON_UNESCAPED_UNICODE);
}

/** Funkce z rejstříku → funkce na webu (POSITIONS). Neznámé (jednatel, pověřený vlastník…) zůstanou bez funkce. */
function ares_position(string $function): string
{
    $f = mb_strtolower($function);
    return match (true) {
        str_contains($f, 'kontrol') && str_contains($f, 'předsed') => 'predseda_kk',
        str_contains($f, 'kontrol') => 'clen_kk',
        str_contains($f, 'místopředsed') => 'mistopredseda',
        str_contains($f, 'předsed') && str_contains($f, 'společenství') => 'predseda_svj',
        str_contains($f, 'předsed') => 'predseda',
        str_contains($f, 'člen') => 'clen_vyboru',
        default => '',
    };
}
/** Jméno z rejstříku (VELKÝMI PÍSMENY) do běžného tvaru, s tituly. */
function ares_person_name(array $p): string
{
    $case = fn(string $s) => mb_convert_case(mb_strtolower(trim($s)), MB_CASE_TITLE);
    return trim(implode(' ', array_filter([trim((string) ($p['titulPredJmenem'] ?? '')), $case((string) ($p['jmeno'] ?? '')), $case((string) ($p['prijmeni'] ?? ''))]))
        . (trim((string) ($p['titulZaJmenem'] ?? '')) !== '' ? ', ' . trim((string) $p['titulZaJmenem']) : ''));
}
/**
 * Současní členové statutárního a dalších orgánů (výbor, předseda, kontrolní komise) z veřejného rejstříku přes ARES.
 * Bere se jen jméno a funkce – datum narození ani adresu bydliště, které rejstřík také uvádí, web nepřebírá.
 */
function ares_officers(string $raw): array
{
    $ico = ares_ico($raw);
    if ($ico === null) {
        return ['ok' => false, 'error' => 'V nastavení webu není platné IČO společenství. Doplňte ho v Nastavení webu, záložka Dům.'];
    }
    $data = ares_request('/ekonomicke-subjekty-vr/' . $ico);
    if ($data === null) {
        return ['ok' => false, 'error' => 'Veřejný rejstřík (ARES) teď neodpovídá. Zkuste to prosím později.'];
    }
    $rec = null;
    foreach ($data['zaznamy'] ?? [] as $z) {
        if ($rec === null || !empty($z['primarniZaznam'])) {
            $rec = $z;
        }
    }
    if (!$rec) {
        return ['ok' => false, 'error' => 'Společenství s IČO ' . $ico . ' ve veřejném rejstříku nenalezeno.'];
    }
    $today = date('Y-m-d');
    $current = fn(array $x) => empty($x['datumVymazu']) || $x['datumVymazu'] > $today;
    $members = $how = [];
    foreach ($rec as $key => $bodies) {
        if (!is_array($bodies) || !preg_match('/Organy$/', (string) $key)) {
            continue;
        }
        foreach ($bodies as $body) {
            if (!is_array($body) || !$current($body)) {
                continue;
            }
            foreach ($body['zpusobJednani'] ?? [] as $zj) {
                if ($current($zj) && ($zj['hodnota'] ?? '') !== '') {
                    $how[] = (string) $zj['hodnota'];
                }
            }
            foreach ($body['clenoveOrganu'] ?? [] as $c) {
                $end = (string) ($c['clenstvi']['funkce']['zanikFunkce'] ?? ($c['clenstvi']['clenstvi']['zanikClenstvi'] ?? ''));
                if (!$current($c) || ($end !== '' && $end < $today) || empty($c['fyzickaOsoba'])) {
                    continue;
                }
                $function = trim((string) ($c['clenstvi']['funkce']['nazev'] ?? '')) ?: trim((string) ($c['nazevAngazma'] ?? ''));
                $members[] = ['name' => ares_person_name($c['fyzickaOsoba']), 'function' => $function, 'position' => ares_position($function . ' ' . ($body['nazevOrganu'] ?? '')),
                    'body' => (string) ($body['nazevOrganu'] ?? ''), 'since' => (string) ($c['clenstvi']['funkce']['vznikFunkce'] ?? ($c['datumZapisu'] ?? ''))];
            }
        }
    }
    if (!$members) {
        return ['ok' => false, 'error' => 'Ve veřejném rejstříku u tohoto společenství nejsou zapsaní žádní současní členové orgánů.'];
    }
    return ['ok' => true, 'ico' => $ico, 'name' => (string) ($rec['obchodniJmeno'][0]['hodnota'] ?? ($rec['obchodniJmeno'] ?? '')), 'members' => $members, 'how' => array_values(array_unique($how))];
}
/** Jméno pro porovnání účtu s členem z rejstříku: bez titulů, diakritiky a velikosti písmen. */
function ares_name_key(string $name): string
{
    $name = str_replace(',', ' ', $name);   // „Jan Novák, Ph.D.“
    return trim(preg_replace('/\s+/', ' ', search_norm(preg_replace('/\b(ing|mgr|bc|judr|mudr|phdr|rndr|doc|prof|ph\.?\s?d|csc|dis|mba|ll\.?\s?m)\b\.?/iu', '', $name))));
}
