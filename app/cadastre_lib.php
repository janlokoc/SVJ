<?php
declare(strict_types=1);

/*
 * Založení jednotek domu (12/2026, aby šlo s klíčem ke katastru dokončit i na telefonu – Safari na iPhonu neumí označit celou stránku, takže výpis
 * z katastru se tam zkopírovat nedá). Tři cesty: načtení z bezplatného API ČÚZK jedním klepnutím, zadání počtu bytů
 * a vložený text z Nahlížení do katastru (parse_cadastre).
 *
 * API ČÚZK: https://api-kn.cuzk.gov.cz/swagger/index.html (hlavička ApiKey, klíč provozovatele v storage/config.php
 * 'katastr_api' => ['key' => '…']). Vrací jednotky, podíly a druh, NIKDY jména vlastníků. Kód adresního místa domu dá ARES podle IČO.
 * NEOVĚŘENO PROTI SKUTEČNÉ SLUŽBĚ: napsáno podle zveřejněného popisu (OpenAPI v1.0), bez klíče ji zkusit nejde. Bez klíče se nenabízí.
 */

const CADASTRE_API_URL = 'https://api-kn.cuzk.gov.cz/api/v1';
const CADASTRE_API_MAX_UNITS = 400;
const UNITS_QUICK_MAX = 200;   // nejvýš tolik bytů v jednom vchodě

function cadastre_api_ready(): bool
{
    return trim((string) ((app_config()['katastr_api'] ?? [])['key'] ?? '')) !== '';
}
/**
 * Dotazy na API ČÚZK, několik najednou. Vrací [cesta => [stav HTTP, data|null]]; po 429 (limit) nebo vypršení času další neposílá.
 */
function cadastre_api_get(array $paths, int $seconds = 25): array
{
    if (isset($GLOBALS['CADASTRE_FAKE']) && is_callable($GLOBALS['CADASTRE_FAKE'])) {
        return array_combine($paths, array_map($GLOBALS['CADASTRE_FAKE'], $paths));   // jen unit testy: bez sítě
    }
    $cfg = (array) (app_config()['katastr_api'] ?? []);
    $base = rtrim((string) ($cfg['url'] ?? CADASTRE_API_URL), '/');
    $end = microtime(true) + $seconds;
    $out = [];
    foreach (array_chunk($paths, 8) as $chunk) {
        if (microtime(true) >= $end) {
            break;
        }
        $mh = curl_multi_init();
        $hs = [];
        foreach ($chunk as $p) {
            $hs[$p] = curl_init($base . $p);
            curl_setopt_array($hs[$p], [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => 'web-spolecenstvi/1.0',
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'ApiKey: ' . trim((string) $cfg['key'])], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
            curl_multi_add_handle($mh, $hs[$p]);
        }
        do {
            curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running);
        $limited = false;
        foreach ($hs as $p => $h) {
            $code = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
            $data = $code === 200 ? json_decode((string) curl_multi_getcontent($h), true, 64, JSON_BIGINT_AS_STRING) : null;
            $out[$p] = [$code, is_array($data) ? $data : null];
            $limited = $limited || $code === 429;
            curl_multi_remove_handle($mh, $h);
            curl_close($h);
        }
        curl_multi_close($mh);
        if ($limited) {
            break;
        }
    }
    return $out;
}
/**
 * Jednotky domu podle IČO společenství. Vrací ['ok' => true, 'parsed' => stejný tvar jako parse_cadastre()], nebo ['ok' => false, 'error' => text].
 * Buď všechno, nebo nic: neúplný dům by se tvářil jako hotový.
 */
function cadastre_api_house(string $icoRaw): array
{
    $fail = fn(string $e) => ['ok' => false, 'error' => $e];
    $later = 'Katastr teď neodpovídá. Zkuste to za chvíli, nebo zadejte počet bytů a podíly doplňte později.';
    $byHand = ' Zadejte počet bytů, podíly doplníte později.';
    $ico = ares_ico($icoRaw);
    if ($ico === null) {
        return $fail('V nastavení chybí platné IČO společenství. Podle něj web dům v katastru najde.');
    }
    $subject = ares_request('/ekonomicke-subjekty/' . $ico);
    if ($subject === null) {
        return $fail($later);
    }
    $place = (int) ($subject['sidlo']['kodAdresnihoMista'] ?? 0);
    if ($place < 1) {
        return $fail('Podle sídla společenství se dům v katastru najít nepodařilo.' . $byHand);
    }
    $path = '/Stavby/AdresniMisto/' . $place;
    [$code, $res] = cadastre_api_get([$path])[$path] ?? [0, null];
    if ($code !== 200) {
        return $fail($code === 404 ? 'Na adrese sídla společenství katastr žádnou stavbu nemá.' . $byHand : $later);
    }
    $house = (array) ($res['data'] ?? []);
    $cps = array_values((array) ($house['cislaDomovni'] ?? []));
    $list = (array) ($house['jednotky'] ?? []);
    if (!$list) {
        return $fail('Dům na adrese sídla společenství nemá v katastru žádné jednotky. Společenství možná sídlí jinde.' . $byHand);
    }
    if (count($cps) !== 1 || count($list) > CADASTRE_API_MAX_UNITS) {
        // API u jednotky neříká, ke kterému z čísel popisných patří; hádat vchod nebudeme.
        return $fail(count($cps) > 1 ? 'Dům má víc čísel popisných a katastr touto cestou neřekne, ve kterém vchodě jednotka je.' . $byHand : 'Dům se z katastru načíst nepodařilo.' . $byHand);
    }
    $paths = [];
    foreach ($list as $u) {
        if (!preg_match('/^[1-9]\d{0,27}$/', $id = (string) ($u['id'] ?? ''))) {
            return $fail($later);
        }
        $paths['/Jednotky/' . $id] = true;
    }
    $rows = cadastre_api_get(array_keys($paths));
    $letters = array_values(array_filter(entrances()));
    $units = [];
    $total = 0.0;
    foreach (array_keys($paths) as $p) {
        $d = ($rows[$p][0] ?? 0) === 200 ? (array) ($rows[$p][1]['data'] ?? []) : [];
        $number = (int) ($d['cisloJednotky'] ?? 0);
        [$num, $den] = [(int) ($d['podilNaSpolecnychCastechDomu']['citatel'] ?? 0), (int) ($d['podilNaSpolecnychCastechDomu']['jmenovatel'] ?? 0)];
        if ($number < 1 || $num < 1 || $den < 1) {
            return $fail($later);
        }
        $use = mb_strtolower((string) ($d['zpusobVyuziti']['nazev'] ?? ''));
        $units[(int) $cps[0] . '/' . $number] = ['cp' => (int) $cps[0], 'number' => (string) $number, 'num' => $num, 'den' => $den, 'share' => $num . '/' . $den, 'entrance' => $letters[0] ?? '',
            'owners' => [], 'owner_note' => '', 'owner_contact' => '', 'kind' => $use === 'byt' ? 'byt' : (str_starts_with($use, 'garáž') ? 'garaz' : 'nebyt'), 'kind_est' => false];
        $total += $num / $den;
    }
    uasort($units, fn($a, $b) => (int) $a['number'] <=> (int) $b['number']);
    $part = trim((string) ($house['castObce']['nazev'] ?? ''));
    return ['ok' => true, 'parsed' => ['units' => $units, 'warnings' => [], 'total' => $total, 'by_cp' => [], 'owners' => false,
        'meta' => ['stavba' => 'č. p. ' . (int) $cps[0] . ($part !== '' ? ', ' . mb_substr($part, 0, 100) : '')]]];
}

/**
 * Založí byty podle počtu: $counts = [vchod => [od, do]]. Existující jednotky přeskočí.
 * Vrací počet nových, nebo text chyby.
 */
function units_quick_create(array $counts): int|string
{
    $counts = array_filter($counts, fn($r) => trim((string) $r[0]) !== '' || trim((string) $r[1]) !== '');
    if (!$counts) {
        return 'Zadejte, kolik je v domě bytů.';
    }
    foreach ($counts as $en => $r) {
        [$from, $to] = array_map(fn($x) => ctype_digit(trim((string) $x)) ? (int) $x : 0, $r);
        if ($from < 1 || $to < $from || $to > 99999 || $to - $from >= UNITS_QUICK_MAX) {
            return ($en !== '' && count($counts) > 1 ? 'Vchod ' . $en . ': ' : '') . 'Čísla bytů zadejte od nejnižšího po nejvyšší, nejvýš ' . UNITS_QUICK_MAX . ' v jednom vchodě.';
        }
        $counts[$en] = [$from, $to];
    }
    $new = 0;
    foreach ($counts as $en => [$from, $to]) {
        for ($n = $from; $n <= $to; $n++) {
            if (!val('SELECT 1 FROM units WHERE entrance = ? AND number = ?', [(string) $en, (string) $n])) {
                q("INSERT INTO units (entrance, number, kind) VALUES (?,?,'byt')", [(string) $en, (string) $n]);
                $new++;
            }
        }
    }
    return $new;
}

/**
 * Uloží jednotky z katastru. $removeOthers = smazat jednotky mimo výpis, ke kterým nikdo není přiřazen.
 * Bez vlastníků (API je nevrací) se u existujících jednotek mění jen podíl a druh. Vrací ['new', 'updated', 'removed'].
 */
function cadastre_units_save(array $parsed, bool $removeOthers = false): array
{
    $owners = $parsed['owners'] ?? true;
    $new = $updated = $removed = 0;
    if ($parsed['by_cp']) {
        // Vchody se označí čísly popisnými a jednotky se jmenují jako v katastru (bez společné předpony).
        foreach (['site_entrances' => implode(',', $parsed['by_cp']), 'site_unit_prefix' => ''] as $k => $v) {
            q('DELETE FROM settings WHERE `key` = ?', [$k]);
            q('INSERT INTO settings (`key`, value) VALUES (?,?)', [$k, $v]);
        }
        // Byty založené jen podle počtu (bez podílu a vlastníka) dostanou označení z katastru i s účty, které k nim mezitím patří –
        // jinak by vedle nich vznikly druhé. Jen když je číslo v domě i v evidenci jediné, tedy není co splést.
        $byNumber = array_count_values(array_column($parsed['units'], 'number'));
        foreach ($parsed['units'] as $u) {
            $same = all('SELECT id, entrance, share, owner_note FROM units WHERE number = ?', [$u['number']]);
            if ($byNumber[$u['number']] === 1 && count($same) === 1 && $same[0]['entrance'] !== $u['entrance'] && trim((string) $same[0]['share']) === '' && trim((string) $same[0]['owner_note']) === '') {
                q('UPDATE units SET entrance = ? WHERE id = ?', [$u['entrance'], $same[0]['id']]);
            }
        }
    }
    if ($removeOthers) {
        // Úklid po dřívějším chybném importu: jednotky, které ve výpisu nejsou a nikdo k nim není přiřazen.
        $keep = array_map(fn($u) => $u['entrance'] . '/' . $u['number'], $parsed['units']);
        foreach (all('SELECT u.id, u.entrance, u.number FROM units u WHERE NOT EXISTS (SELECT 1 FROM user_units uu WHERE uu.unit_id = u.id)') as $old) {
            if (!in_array($old['entrance'] . '/' . $old['number'], $keep, true)) {
                q('DELETE FROM units WHERE id = ?', [$old['id']]);
                $removed++;
            }
        }
    }
    foreach ($parsed['units'] as $u) {
        $id = val('SELECT id FROM units WHERE entrance = ? AND number = ?', [$u['entrance'], $u['number']]);
        if ($id) {
            q('UPDATE units SET share = ? WHERE id = ?', [$u['share'], $id]);
            if ($owners) {
                q('UPDATE units SET owner_note = ?, owner_contact = ? WHERE id = ?', [$u['owner_note'], $u['owner_contact'], $id]);
            }
            q('UPDATE units SET kind = ? WHERE id = ? AND kind_manual = 0', [$u['kind'], $id]);   // druh zadaný výborem ručně se nepřepíše
            $updated++;
        } else {
            q('INSERT INTO units (entrance, number, share, owner_note, owner_contact, kind) VALUES (?,?,?,?,?,?)', [$u['entrance'], $u['number'], $u['share'], $u['owner_note'], $u['owner_contact'], $u['kind']]);
            $new++;
        }
    }
    if ($owners) {
        cadastre_todo_save($parsed['warnings']);   // nový import nahradí upozornění z předchozího
        cadastre_snapshot_save($parsed);
    }
    setting('__reset');
    return ['new' => $new, 'updated' => $updated, 'removed' => $removed];
}
