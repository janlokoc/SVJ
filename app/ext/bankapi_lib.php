<?php
declare(strict_types=1);

/*
 * Přímé napojení dalších bank (Česká spořitelna, Komerční banka, ČSOB, Raiffeisenbank, MONETA) – PŘÍPRAVA.
 *
 * Dokud provozovatel nemá s bankou smlouvu a nevloží přístupy do storage/config.php (klíč 'bank_api', viz
 * bankapi_config()), nic z tohoto souboru se nezapne ani nevolá: účty u těchto bank fungují přes nahraný výpis
 * (app/ext/bankstmt_lib.php). Po vložení přístupů se u účtu „z výpisu“ se stejným kódem banky ukáže tlačítko
 * „Propojit s bankou“: výbor v bance udělí souhlas (OAuth 2 – kód → token), web pak jednou denně stáhne pohyby
 * a spáruje je stejně jako u Fio a výpisů. Adresa návratu z banky je zatím adresa webu domu (…/admin/banka/api-navrat);
 * když banka dovolí zapsat jen jednu adresu, je před spuštěním potřeba společný návrat na doméně služby.
 *
 * Formát odpovědi: české banky pro čtení účtu (AISP) vycházejí ze Standardu ČBA pro Bankovní API (JSON podle
 * ISO 20022: transactions[] s amount, creditDebitIndicator, bookingDate, entryDetails…). NEOVĚŘENO proti
 * skutečné bance: převod bankapi_cba_txs() je tolerantní k obvyklým odchylkám, ale před spuštěním u každé banky
 * se musí vyzkoušet na jejím sandboxu (úkol „banky-api“ v konzoli). Žádné platby se odsud neposílají.
 */

const BANKAPI_DAYS = 89;

$GLOBALS['EXT_DAILY'][] = 'bankapi_daily';

function bankapi_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    aif_create($pdo, 'bankapi_tokens', ['account_id' => 'i', 'data' => 't', 'updated_at' => 's'], 'account_id');
}

/**
 * Přístupy k API banky z config.php: ['bank_api' => ['0800' => ['auth_url' => …, 'token_url' => …, 'api_base' => …,
 * 'client_id' => …, 'client_secret' => …, 'api_key' => '' (volitelně), 'scope' => 'AISP']]]. Vrací null, když banka
 * není nastavená nebo některá adresa není https.
 */
function bankapi_config(string $bankCode): ?array
{
    if (!isset(BANK_API_PLANNED[$bankCode])) {
        return null;
    }
    $c = (array) (($GLOBALS['BANKAPI_CONFIG'] ?? (app_config()['bank_api'] ?? []))[$bankCode] ?? []);   // BANKAPI_CONFIG jen unit testy
    foreach (['auth_url', 'token_url', 'api_base', 'client_id', 'client_secret'] as $k) {
        if (trim((string) ($c[$k] ?? '')) === '') {
            return null;
        }
    }
    foreach (['auth_url', 'token_url', 'api_base'] as $k) {
        if (!str_starts_with((string) $c[$k], 'https://')) {
            return null;
        }
    }
    return $c + ['api_key' => '', 'scope' => 'AISP'];
}
/** Banky, které má provozovatel nastavené: [kód => název]. */
function bankapi_enabled(): array
{
    $out = [];
    foreach (BANK_API_PLANNED as $code => [$name]) {
        if (bankapi_config((string) $code)) {
            $out[(string) $code] = $name;
        }
    }
    return $out;
}

/** HTTP požadavek na banku: [status, tělo]. V testech $GLOBALS['BANKAPI_HTTP']. */
function bankapi_http(string $method, string $url, array $headers, ?string $body = null): array
{
    if (isset($GLOBALS['BANKAPI_HTTP']) && is_callable($GLOBALS['BANKAPI_HTTP'])) {
        return ($GLOBALS['BANKAPI_HTTP'])($method, $url, $headers, $body);
    }
    if (!function_exists('curl_init') || !str_starts_with($url, 'https://')) {
        return [0, ''];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => $headers, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$raw === false ? 0 : $code, (string) $raw];
}

// ---------- Souhlas výboru (OAuth 2, authorization code) ----------

/** Adresa, kam banka vrátí výbor po udělení souhlasu. */
function bankapi_redirect_uri(): string
{
    return absolute_url('/admin/banka/api-navrat');
}
/** Adresa souhlasu v bance pro účet; stav (state) se uloží do relace a ověří při návratu. */
function bankapi_authorize_url(int $accountId): ?string
{
    $acc = fio_account($accountId);
    if (!$acc || ($acc['provider'] ?? '') !== 'vypis' || !($c = bankapi_config((string) $acc['bank_code']))) {
        return null;
    }
    $state = bin2hex(random_bytes(16));
    $_SESSION['bankapi_state'] = ['state' => $state, 'account' => $accountId, 'at' => time()];
    return $c['auth_url'] . (str_contains($c['auth_url'], '?') ? '&' : '?') . http_build_query(['response_type' => 'code', 'client_id' => $c['client_id'],
        'redirect_uri' => bankapi_redirect_uri(), 'scope' => $c['scope'], 'state' => $state]);
}
/** Návrat z banky: ověří state (jednorázově, 15 minut), vymění kód za token. Vrací [id účtu, chyba|null]. */
function bankapi_callback(string $code, string $state): array
{
    $s = $_SESSION['bankapi_state'] ?? null;
    unset($_SESSION['bankapi_state']);
    if (!is_array($s) || $state === '' || !hash_equals((string) $s['state'], $state) || time() - (int) $s['at'] > 900) {
        return [0, 'Souhlas z banky se nepodařilo spárovat s tímto webem (vypršel nebo byl otevřen v jiném prohlížeči). Zkuste propojení znovu.'];
    }
    $id = (int) $s['account'];
    $acc = fio_account($id);
    $c = $acc ? bankapi_config((string) $acc['bank_code']) : null;
    if (!$c || $code === '') {
        return [$id, 'Banka souhlas neudělila nebo napojení této banky není zapnuté.'];
    }
    $t = bankapi_token_request($c, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => bankapi_redirect_uri()]);
    if (is_string($t)) {
        return [$id, $t];
    }
    bankapi_token_save($id, $t);
    return [$id, null];
}
/** Token z banky: pole s access_token, refresh_token, expires (unix), nebo text chyby. */
function bankapi_token_request(array $c, array $form): array|string
{
    [$status, $body] = bankapi_http('POST', $c['token_url'], ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        http_build_query($form + ['client_id' => $c['client_id'], 'client_secret' => $c['client_secret']]));
    $j = json_decode($body, true);
    if ($status !== 200 || !is_array($j) || empty($j['access_token'])) {
        return 'Banka nevydala přístup k účtu' . ($status ? ' (chyba ' . $status . ')' : '') . '. Zkuste propojení znovu, případně napište provozovateli.';
    }
    return ['access_token' => (string) $j['access_token'], 'refresh_token' => (string) ($j['refresh_token'] ?? ''), 'expires' => time() + max(60, (int) ($j['expires_in'] ?? 3600)) - 30];
}
function bankapi_token_save(int $accountId, array $t): void
{
    bankapi_ready();
    q('DELETE FROM bankapi_tokens WHERE account_id = ?', [$accountId]);
    q('INSERT INTO bankapi_tokens (account_id, data, updated_at) VALUES (?,?,?)', [$accountId, json_encode($t), date('Y-m-d H:i:s')]);
}
function bankapi_token(int $accountId): ?array
{
    bankapi_ready();
    $t = json_decode((string) val('SELECT data FROM bankapi_tokens WHERE account_id = ?', [$accountId]), true);
    return is_array($t) && !empty($t['access_token']) ? $t : null;
}
function bankapi_disconnect(int $accountId): void
{
    bankapi_ready();
    q('DELETE FROM bankapi_tokens WHERE account_id = ?', [$accountId]);
}
/** Platný přístupový token (obnoví ho refresh tokenem), nebo text chyby. */
function bankapi_access(int $accountId, array $c): string|array
{
    $t = bankapi_token($accountId);
    if (!$t) {
        return ['Účet není propojený s bankou.'];
    }
    if ((int) $t['expires'] > time()) {
        return (string) $t['access_token'];
    }
    if ((string) $t['refresh_token'] === '') {
        return ['Souhlas v bance vypršel – propojte účet znovu.'];
    }
    $n = bankapi_token_request($c, ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token']]);
    if (is_string($n)) {
        return ['Souhlas v bance vypršel nebo byl odvolán – propojte účet znovu.'];
    }
    if ($n['refresh_token'] === '') {
        $n['refresh_token'] = $t['refresh_token'];
    }
    bankapi_token_save($accountId, $n);
    return $n['access_token'];
}

// ---------- Pohyby podle Standardu ČBA ----------

/** Hodnota z vnořeného pole podle cesty „a.b.c“ (číselné indexy jako „0“), nebo null. */
function bankapi_get(mixed $a, string $path): mixed
{
    foreach (explode('.', $path) as $k) {
        if (!is_array($a) || !array_key_exists($k, $a)) {
            return null;
        }
        $a = $a[$k];
    }
    return $a;
}
/** Účet protistrany jako „číslo/kód“ (z IBAN nebo z čísla účtu). */
function bankapi_account(mixed $acc): string
{
    $iban = (string) (bankapi_get($acc, 'identification.iban') ?? bankapi_get($acc, 'iban') ?? '');
    if ($iban !== '') {
        [$n, $b] = bank_iban_cz($iban);
        return $n !== '' ? $n . '/' . $b : strtoupper(preg_replace('/\s+/', '', $iban));
    }
    return (string) (bankapi_get($acc, 'identification.other.identification') ?? '');
}
/** Pohyby z odpovědi ČBA (transactions[]) ve tvaru pro bank_store(). Jen zaúčtované (status BOOK nebo bez stavu). */
function bankapi_cba_txs(array $json): array
{
    $out = [];
    foreach ((array) ($json['transactions'] ?? []) as $i => $t) {
        if (!is_array($t) || (isset($t['status']) && strtoupper((string) $t['status']) !== 'BOOK')) {
            continue;
        }
        $value = bankapi_get($t, 'amount.value') ?? ($t['amount'] ?? null);
        if (!is_numeric($value)) {
            continue;
        }
        $out_ = strtoupper((string) ($t['creditDebitIndicator'] ?? '')) === 'DBIT';
        $amount = round(abs((float) $value), 2) * ($out_ ? -1 : 1);
        $date = substr((string) (bankapi_get($t, 'bookingDate.date') ?? (is_string($t['bookingDate'] ?? null) ? $t['bookingDate'] : '') ?: (bankapi_get($t, 'valueDate.date') ?? '')), 0, 10);
        if (!valid_date($date)) {
            continue;
        }
        $d = bankapi_get($t, 'entryDetails.transactionDetails') ?? bankapi_get($t, 'entryDetails.0.transactionDetails') ?? [];
        $party = $out_ ? 'creditor' : 'debtor';
        $refs = (array) (bankapi_get($d, 'remittanceInformation.structured.creditorReferenceInformation.reference') ?? []);
        $msg = (string) (is_array($u = bankapi_get($d, 'remittanceInformation.unstructured')) ? implode(' ', $u) : ($u ?? ''));
        $e2e = (string) (bankapi_get($d, 'references.endToEndIdentification') ?? '');
        $vs = bank_stmt_vs(implode(' ', array_map('strval', $refs)), $e2e, $msg);
        $ref = (string) ($t['entryReference'] ?? $t['transactionId'] ?? '');
        $out[] = ['id' => 'api:' . ($ref !== '' ? $ref : md5($date . $amount . $msg . $i)), 'date' => $date, 'amount' => $amount, 'out' => $out_, 'vs' => bank_vs($vs),
            'account' => bankapi_account(bankapi_get($d, "relatedParties.{$party}Account")), 'name' => mb_substr((string) (bankapi_get($d, "relatedParties.$party.name") ?? ''), 0, 191),
            'message' => mb_substr(trim($msg), 0, 255), 'ks' => '', 'ss' => ''];
    }
    return $out;
}

/** Stáhne pohyby za posledních BANKAPI_DAYS dní (+ zůstatek) a spáruje je. Vrací [ok, text]. */
function bankapi_sync(int $accountId, ?string $today = null): array
{
    $acc = fio_account($accountId);
    $c = $acc ? bankapi_config((string) $acc['bank_code']) : null;
    if (!$acc || !$c || ($acc['provider'] ?? '') !== 'vypis') {
        return [false, 'Napojení této banky není zapnuté.'];
    }
    $token = bankapi_access($accountId, $c);
    if (is_array($token)) {
        q('UPDATE bank_accounts SET last_at = ?, last_result = ? WHERE id = ?', [date('Y-m-d H:i:s'), 'chyba: ' . $token[0], $accountId]);
        return [false, $token[0]];
    }
    $today ??= date('Y-m-d');
    $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
    if ($c['api_key'] !== '') {
        $headers[] = 'API-Key: ' . $c['api_key'];
    }
    $base = rtrim((string) $c['api_base'], '/');
    $iban = (string) ($acc['iban'] ?? '');
    $apiId = (string) (bankapi_get(bankapi_token($accountId), 'account_id') ?? '');
    if ($apiId === '') {
        // Najít účet u banky podle IBAN (nebo čísla) mezi účty, ke kterým výbor udělil souhlas.
        [$st, $body] = bankapi_http('GET', $base . '/accounts', $headers);
        foreach ((array) (json_decode($body, true)['accounts'] ?? []) as $a) {
            $ai = strtoupper(preg_replace('/\s+/', '', (string) (bankapi_get($a, 'identification.iban') ?? $a['iban'] ?? '')));
            [$n, $b] = bank_iban_cz($ai);
            if ($st === 200 && (($iban !== '' && $ai === strtoupper($iban)) || ($n !== '' && ltrim($n, '0') === ltrim((string) $acc['number'], '0') && $b === (string) $acc['bank_code']))) {
                $apiId = (string) ($a['id'] ?? '');
                break;
            }
        }
        if ($apiId === '') {
            return [false, 'Banka mezi účty se souhlasem nenašla účet ' . $acc['number'] . '/' . $acc['bank_code'] . '. Zkontrolujte, ke kterému účtu jste souhlas udělili.'];
        }
        bankapi_token_save($accountId, bankapi_token($accountId) + ['account_id' => $apiId]);
    }
    $from = date('Y-m-d', strtotime($today . ' -' . BANKAPI_DAYS . ' days'));
    [$st, $body] = bankapi_http('GET', $base . '/accounts/' . rawurlencode($apiId) . '/transactions?' . http_build_query(['fromDate' => $from, 'toDate' => $today]), $headers);
    $json = json_decode($body, true);
    if ($st !== 200 || !is_array($json)) {
        $err = 'Banka pohyby nevydala' . ($st ? ' (chyba ' . $st . ')' : '') . '.';
        q('UPDATE bank_accounts SET last_at = ?, last_result = ? WHERE id = ?', [date('Y-m-d H:i:s'), 'chyba: ' . $err, $accountId]);
        return [false, $err];
    }
    [$new, $matched, $unmatched] = bank_store(bankapi_cba_txs($json), 'api', $accountId);
    $set = ['last_at' => date('Y-m-d H:i:s'), 'last_ok' => $today];
    [$sb, $bb] = bankapi_http('GET', $base . '/accounts/' . rawurlencode($apiId) . '/balance', $headers);
    foreach ((array) (json_decode($bb, true)['balances'] ?? []) as $b) {
        $v = bankapi_get($b, 'amount.value');
        if ($sb === 200 && is_numeric($v) && in_array(strtoupper((string) (bankapi_get($b, 'type.codeOrProprietary.code') ?? $b['type'] ?? 'CLBD')), ['CLBD', 'CLAV', 'ITBD'], true)) {
            $set['balance'] = round((float) $v * (strtoupper((string) ($b['creditDebitIndicator'] ?? 'CRDT')) === 'DBIT' ? -1 : 1), 2);
            $set['balance_at'] = $today;
            break;
        }
    }
    $text = 'z banky: nových pohybů ' . $new . ', příchozích spárováno ' . $matched . ($unmatched ? ', nespárováno ' . $unmatched : '');
    $set['last_result'] = 'ok: ' . $text;
    q('UPDATE bank_accounts SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), $accountId]);
    return [true, $text];
}

/** Denně: propojené účty (jen u bank, které provozovatel zapnul). */
function bankapi_daily(): void
{
    if (!bankapi_enabled() || !function_exists('fio_ready')) {
        return;
    }
    bankapi_ready();
    foreach (all('SELECT account_id FROM bankapi_tokens') as $r) {
        bankapi_sync((int) $r['account_id']);
    }
}
