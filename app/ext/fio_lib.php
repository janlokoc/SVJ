<?php
declare(strict_types=1);

/*
 * Fio banka – plná podpora (12/2026). Dokumentace API: https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf (verze 16. 10. 2025).
 *
 * · Víc účtů (provozní, fond oprav…): každý token Fio platí jen k jednomu účtu (dokumentace, kap. 2).
 * · Denně stáhne pohyby za posledních 90 dní (starší data vyžadují odemčení v bankovnictví – kap. 3): příchozí se párují
 *   s jednotkami (bank_store: VS, zapamatovaný plátce), odchozí s fakturami ve Výdajích (stejná částka a VS nebo účet dodavatele).
 * · Zůstatek účtu (info.closingBalance); u účtu „Fond oprav“ se přepíše do Plánu oprav (modf_fund_balance).
 * · Platební příkazy: schválené faktury pošle do Fio (POST /import/, Fio XML, kap. 6). Banka z nich udělá dávku, kterou
 *   oprávněná osoba musí podepsat v internetovém bankovnictví – „bez dodatečné autorizace nebudou příkazy zpracovány“.
 *   Token musí mít oprávnění „Sledování účtu a zadávání platebních a inkasních příkazů“. Bez něj jde stáhnout soubor XML.
 * · Platnost tokenu je nejvýš 180 dní (kap. 2): výbor ji zadá a web 14 dní předem upozorní; neplatný token (HTTP 500) hlásí.
 * · Mezi dvěma dotazy na stejný token musí být 30 s (HTTP 409).
 *
 * Tokeny jsou v bank_tokens – mimo export dat domu (tajné). Dřívější jediný token (setting fio_token) se převede na účet.
 */

$GLOBALS['EXT_ADMIN_NAV']['/admin/banka'] = ['Bankovní účty', 'Dům a lidé', fn() => !function_exists('plan_has') || plan_has('platby')];
// Export dat domu: účty (bez tokenů) a odeslané platební příkazy. bank_tokens je v EXPORT_SKIP (app/extra_lib.php).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'fio_ready', 'tables' => ['bank_accounts', 'bank_orders']];
$GLOBALS['EXT_DASHBOARD'][] = 'fio_dashboard_html';

const FIO_KINDS = ['provozni' => 'Provozní účet', 'fond' => 'Fond oprav', 'jiny' => 'Jiný účet'];
const FIO_TOKEN_DAYS = 180;      // nejdelší platnost tokenu (dokumentace Fio, kap. 2)
const FIO_WARN_DAYS = 14;        // upozornění před koncem platnosti tokenu
const FIO_HISTORY_DAYS = 89;     // bez odemčení v bankovnictví jen posledních 90 dní
const FIO_HISTORY_DENIED = 'Banka starší pohyby nevydala, protože přístup ke kompletní historii není odemčený. V internetovém bankovnictví Fio otevřete Nastavení → API, u tokenu klikněte na ikonu zámku, pokyn autorizujte a do 10 minut klikněte znovu.';
const FIO_PAYMENT_STANDARD = '431001';

function fio_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    $money = $mysql ? 'DECIMAL(14,2) NOT NULL DEFAULT 0' : 'REAL NOT NULL DEFAULT 0';
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    // number = číslo účtu bez kódu banky (z odpovědi banky, accountId), bank_code; balance_at = den zůstatku;
    // can_pay = token smí zadávat příkazy; token_until = platnost tokenu; last_ok = den posledního úspěšného stažení;
    // warned = poslední odeslané upozornění („exp:2027-05-01“, „err:2026-12-02“).
    $pdo->exec("CREATE TABLE IF NOT EXISTS bank_accounts ($id, name {$s(100)}, kind {$s(10)}, number {$s(20)}, bank_code {$s(4)}, iban {$s(34)}, currency {$s(3)},"
        . " balance $money, balance_at {$s(10)}, can_pay $int, token_until {$s(10)}, active $int, last_at {$s(19)}, last_ok {$s(10)}, last_result {$s(255)},"
        . " warned {$s(30)}, created_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS bank_tokens (account_id $int, token {$s(100)}, PRIMARY KEY (account_id))$end");
    // provider: '' = Fio API (token), 'vypis' = účet u jiné banky, pohyby z nahraného výpisu (app/ext/bankstmt_lib.php, 12/2026).
    $cols = $mysql ? array_column($pdo->query('SHOW COLUMNS FROM bank_accounts')->fetchAll(), 'Field') : array_column($pdo->query('PRAGMA table_info(bank_accounts)')->fetchAll(), 'name');
    if (!in_array('provider', $cols, true)) {
        $pdo->exec("ALTER TABLE bank_accounts ADD COLUMN provider {$s(10)}");
    }
    // Platební příkazy poslané do banky (nebo stažené jako soubor): status sent | error | file.
    $pdo->exec("CREATE TABLE IF NOT EXISTS bank_orders ($id, invoice_id $int, account_id $int, amount $money, account_to {$s(40)}, vs {$s(10)}, pay_date {$s(10)},"
        . " status {$s(10)}, batch_id {$s(20)}, message {$s(255)}, sent_at {$s(19)}, sent_by {$s(191)})$end");
}

// ---------- Účty a tokeny ----------

/** Dřívější jediný token (Nastavení → fio_token) převede na účet „Účet společenství“ a z nastavení ho smaže. */
function fio_migrate_legacy(): void
{
    fio_ready();
    $token = setting('fio_token');
    if ($token === '') {
        return;
    }
    if (!val('SELECT COUNT(*) FROM bank_accounts')) {
        q("INSERT INTO bank_accounts (name, kind, active, created_at) VALUES ('Účet společenství', 'provozni', 1, ?)", [date('Y-m-d H:i:s')]);
        q('INSERT INTO bank_tokens (account_id, token) VALUES (?,?)', [(int) db()->lastInsertId(), $token]);
    }
    q("DELETE FROM settings WHERE `key` IN ('fio_token', 'bank_last')");
    setting('__reset');
}
/** Účty (bez tokenů), aktivní první. */
function fio_accounts(bool $activeOnly = false): array
{
    fio_migrate_legacy();
    $rows = all('SELECT a.*, CASE WHEN t.token IS NULL OR t.token = \'\' THEN 0 ELSE 1 END AS has_token FROM bank_accounts a LEFT JOIN bank_tokens t ON t.account_id = a.id'
        . ($activeOnly ? ' WHERE a.active = 1' : '') . ' ORDER BY a.active DESC, a.id');
    return $rows;
}
function fio_account(int $id): ?array
{
    fio_ready();
    return one('SELECT * FROM bank_accounts WHERE id = ?', [$id]);
}
function fio_token(int $accountId): string
{
    fio_ready();
    return (string) val('SELECT token FROM bank_tokens WHERE account_id = ?', [$accountId]);
}
function fio_token_valid(string $token): bool
{
    return (bool) preg_match('/^[A-Za-z0-9]{20,100}$/', $token);
}
/**
 * Uloží účet z formuláře: [id, chyby]. Prázdný token u existujícího účtu = ponechat dosavadní.
 * $in: name, kind, token, can_pay, token_until.
 */
function fio_account_save(array $in, int $id = 0, ?string $today = null): array
{
    fio_ready();
    $today ??= date('Y-m-d');
    $err = [];
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 100);
    $kind = (string) ($in['kind'] ?? 'provozni');
    $token = preg_replace('/\s+/', '', (string) ($in['token'] ?? ''));
    $until = trim((string) ($in['token_until'] ?? ''));
    if ($name === '') {
        $name = FIO_KINDS[$kind] ?? 'Účet společenství';
    }
    if (!isset(FIO_KINDS[$kind])) {
        $err[] = 'Vyberte, k čemu účet slouží.';
    }
    if ($token === '' && !$id) {
        $err[] = 'Vložte token z internetového bankovnictví Fio (Nastavení → API).';
    } elseif ($token !== '' && !fio_token_valid($token)) {
        $err[] = 'Token nemá správný tvar – zkopírujte ho celý z internetového bankovnictví Fio.';
    }
    if ($until !== '' && !valid_date($until)) {
        $err[] = 'Platnost tokenu zadejte jako datum.';
    } elseif ($until !== '' && $until > date('Y-m-d', strtotime($today) + (FIO_TOKEN_DAYS + 1) * 86400)) {
        $err[] = 'Token Fio platí nejvýš 180 dní – zkontrolujte datum platnosti v internetovém bankovnictví.';
    }
    if ($err) {
        return [$id, $err];
    }
    $canPay = !empty($in['can_pay']) ? 1 : 0;
    if ($id) {
        q('UPDATE bank_accounts SET name = ?, kind = ?, can_pay = ?, token_until = ?, active = 1' . ($token !== '' ? ", warned = '', last_result = ''" : '') . ' WHERE id = ?', [$name, $kind, $canPay, $until, $id]);
    } else {
        q('INSERT INTO bank_accounts (name, kind, can_pay, token_until, active, created_at) VALUES (?,?,?,?,1,?)', [$name, $kind, $canPay, $until, date('Y-m-d H:i:s')]);
        $id = (int) db()->lastInsertId();
    }
    if ($token !== '') {
        q('DELETE FROM bank_tokens WHERE account_id = ?', [$id]);
        q('INSERT INTO bank_tokens (account_id, token) VALUES (?,?)', [$id, $token]);
    }
    return [$id, []];
}
/** Odpojí účet: smaže token, účet zůstane v přehledu (pohyby a příkazy se neztratí) jako neaktivní. */
function fio_account_disconnect(int $id): void
{
    fio_ready();
    q('DELETE FROM bank_tokens WHERE account_id = ?', [$id]);
    q("UPDATE bank_accounts SET active = 0, last_result = 'odpojeno' WHERE id = ?", [$id]);
}

// ---------- Spojení s bankou ----------

/** Adresa API (v config.php jde přepsat: bank.fio_url). */
function fio_base(): string
{
    return rtrim((string) (app_config()['bank']['fio_url'] ?? 'https://fioapi.fio.cz/v1/rest'), '/');
}
/**
 * HTTP požadavek na Fio: [status, tělo]; status 0 = banka neodpověděla. $multipart = pole polí formuláře; soubor jako
 * ['filename' => …, 'content' => …]. Testy podstrčí odpověď přes $GLOBALS['FIO_HTTP'] = fn(string $url, ?array $multipart): [int, string].
 */
function fio_http(string $url, ?array $multipart = null): array
{
    if (isset($GLOBALS['FIO_HTTP']) && is_callable($GLOBALS['FIO_HTTP'])) {
        return ($GLOBALS['FIO_HTTP'])($url, $multipart);
    }
    $opts = ['timeout' => 30, 'ignore_errors' => true, 'header' => "Accept: application/json, application/xml\r\n"];
    if ($multipart !== null) {
        $boundary = '----svj' . bin2hex(random_bytes(8));
        $body = '';
        foreach ($multipart as $name => $value) {
            $body .= "--$boundary\r\n";
            if (is_array($value)) {
                $body .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $value['filename'] . "\"\r\nContent-Type: application/xml\r\n\r\n" . $value['content'] . "\r\n";
            } else {
                $body .= 'Content-Disposition: form-data; name="' . $name . "\"\r\n\r\n" . $value . "\r\n";
            }
        }
        $body .= "--$boundary--\r\n";
        $opts += ['method' => 'POST', 'content' => $body];
        $opts['header'] .= "Content-Type: multipart/form-data; boundary=$boundary\r\n";
    }
    $res = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $status = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m) ? (int) $m[1] : 0;
    return [$res === false ? 0 : $status, $res === false ? '' : (string) $res];
}
/** Chybový stav odpovědi jako text pro výbor, nebo null, když je odpověď v pořádku. */
function fio_http_error(int $status): ?string
{
    return match (true) {
        $status === 0 => 'Banka teď neodpovídá. Zkusíme to znovu zítra.',
        $status === 409 => 'Fio dovoluje jeden dotaz na token za 30 sekund. Zkuste to za chvíli.',
        $status === 500 => 'Banka token nepřijala – nejspíš vypršela jeho platnost nebo byl zrušen. Vytvořte v internetovém bankovnictví Fio nový token a vložte ho sem.',
        $status === 413 => 'Banka vrací příliš mnoho pohybů najednou. Zkuste to znovu zítra.',
        $status >= 400 => 'Banka dotaz odmítla (chyba ' . $status . ').',
        default => null,
    };
}
/** Datum pohybu z JSON Fio: text „2026-11-02+0100“ nebo čas v milisekundách (vzor v dokumentaci). */
function fio_date(mixed $v): string
{
    if (is_int($v) || is_float($v) || (is_string($v) && ctype_digit($v) && strlen($v) > 10)) {
        $d = (new DateTimeImmutable('@' . intdiv((int) $v, 1000)))->setTimezone(new DateTimeZone('Europe/Prague'));
        return $d->format('Y-m-d');
    }
    return preg_match('/^(\d{4}-\d{2}-\d{2})/', (string) $v, $m) ? $m[1] : '';
}
/**
 * Rozebere výpis pohybů JSON z Fio: ['info' => [number, bank_code, iban, currency, balance, date], 'txs' => [pohyby pro bank_store]]
 * nebo chybu jako text. Odchozí pohyby mají 'out' => true a zápornou částku.
 */
function fio_parse(string $json): array|string
{
    $j = json_decode($json, true);
    $st = $j['accountStatement'] ?? null;
    if (!is_array($st) || !is_array($st['info'] ?? null)) {
        return 'Odpověď banky nemá očekávaný tvar.';
    }
    $i = $st['info'];
    $info = ['number' => (string) ($i['accountId'] ?? ''), 'bank_code' => (string) ($i['bankId'] ?? ''), 'iban' => (string) ($i['iban'] ?? $i['IBAN'] ?? ''),
        'currency' => (string) ($i['currency'] ?? ''), 'balance' => isset($i['closingBalance']) ? (float) $i['closingBalance'] : null, 'date' => fio_date($i['dateEnd'] ?? '')];
    $v = fn(array $t, int $n) => is_array($t['column' . $n] ?? null) ? ($t['column' . $n]['value'] ?? null) : null;
    $txs = [];
    foreach ((array) ($st['transactionList']['transaction'] ?? []) as $t) {
        if (!is_array($t)) {
            continue;
        }
        $amount = (float) $v($t, 1);
        if (abs($amount) < 0.005 || $v($t, 22) === null) {
            continue;
        }
        $acc = trim((string) ($v($t, 2) ?? ''));
        $bank = trim((string) ($v($t, 3) ?? ''));
        $msg = trim((string) ($v($t, 16) ?? ''));
        $txs[] = ['id' => 'fio:' . (string) $v($t, 22), 'date' => fio_date($v($t, 0)), 'amount' => $amount, 'out' => $amount < 0,
            'vs' => bank_vs((string) ($v($t, 5) ?? '')), 'ks' => trim((string) ($v($t, 4) ?? '')), 'ss' => trim((string) ($v($t, 6) ?? '')),
            'account' => $acc . ($acc !== '' && $bank !== '' ? '/' . $bank : ''), 'name' => trim((string) ($v($t, 10) ?? '')),
            'message' => $msg !== '' ? $msg : trim((string) ($v($t, 7) ?? $v($t, 25) ?? ''))];
    }
    return ['info' => $info, 'txs' => $txs];
}
/**
 * Stáhne pohyby účtu (od posledního úspěšného stažení s rezervou, nejvýš 90 dní zpět). Vrací rozebraný výpis, nebo chybu.
 * $from = starší historie od zvoleného dne (tlačítko „Stáhnout starší historii“); Fio ji vydá jen krátce po povolení
 * v internetovém bankovnictví.
 */
function fio_fetch(array $acc, ?string $today = null, ?string $from = null): array|string
{
    $today ??= date('Y-m-d');
    $token = fio_token((int) $acc['id']);
    if (!fio_token_valid($token)) {
        return 'Token Fio API chybí nebo nemá správný tvar.';
    }
    $history = $from !== null;
    if (!$history) {
        $from = date('Y-m-d', strtotime($today) - FIO_HISTORY_DAYS * 86400);
        if (valid_date((string) $acc['last_ok'])) {
            $from = max($from, date('Y-m-d', strtotime((string) $acc['last_ok']) - 7 * 86400));
        }
    }
    [$status, $body] = fio_http(fio_base() . '/periods/' . $token . '/' . $from . '/' . $today . '/transactions.json');
    if ($history && $status === 422) {   // dokumentace Fio API (verze 16. 10. 2025), kap. 8: data starší 90 dní bez odemčení
        return FIO_HISTORY_DENIED;
    }
    return fio_http_error($status) ?? fio_parse($body);
}
/** Stáhne a uloží pohyby jednoho účtu; zapíše výsledek k účtu. Vrací text výsledku a zda se povedlo: [ok, text]. */
function fio_sync(int $accountId, ?string $today = null, ?string $from = null): array
{
    $today ??= date('Y-m-d');
    $acc = fio_account($accountId);
    if (!$acc || !(int) $acc['active']) {
        return [false, 'Účet není připojený.'];
    }
    $r = fio_fetch($acc, $today, $from);
    $now = date('Y-m-d H:i:s');
    if (is_string($r)) {
        q('UPDATE bank_accounts SET last_at = ?, last_result = ? WHERE id = ?', [$now, mb_substr($r, 0, 255), $accountId]);
        return [false, $r];
    }
    $paidBefore = (int) val("SELECT COUNT(*) FROM bank_tx WHERE invoice_id > 0");
    [$new, $matched, $unmatched] = bank_store($r['txs'], 'fio', $accountId);
    $invoices = (int) val("SELECT COUNT(*) FROM bank_tx WHERE invoice_id > 0") - $paidBefore;
    $info = $r['info'];
    $set = ['last_at' => $now, 'last_ok' => $today];
    foreach (['number', 'bank_code', 'iban', 'currency'] as $k) {
        if ($info[$k] !== '') {
            $set[$k] = mb_substr($info[$k], 0, $k === 'iban' ? 34 : 20);
        }
    }
    if ($info['balance'] !== null) {
        $set['balance'] = round($info['balance'], 2);
        $set['balance_at'] = $info['date'] !== '' ? $info['date'] : $today;
    }
    $text = "nových pohybů $new: příchozí spárováno $matched" . ($unmatched ? ", nespárováno $unmatched" : '') . ($invoices ? ", zaplacených faktur $invoices" : '');
    $set['last_result'] = 'ok: ' . $text;
    if (str_starts_with((string) $acc['warned'], 'err:')) {
        $set['warned'] = '';
    }
    q('UPDATE bank_accounts SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), $accountId]);
    // Fond oprav: skutečný zůstatek do výhledu fondu (Plán oprav).
    if ($acc['kind'] === 'fond' && $info['balance'] !== null) {
        foreach (['modf_fund_balance' => (string) round($info['balance'], 2), 'modf_fund_balance_date' => $set['balance_at']] as $k => $val) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$k, $val]);
        }
        setting('__reset');
    }
    return [true, $text];
}
/** Denní úloha: všechny připojené účty + hlídání platnosti tokenů (e-mail správcům). */
function fio_daily(?string $today = null): void
{
    $today ??= date('Y-m-d');
    foreach (fio_accounts(true) as $acc) {
        if (!(int) $acc['has_token']) {
            continue;
        }
        try {
            [$ok, $text] = fio_sync((int) $acc['id'], $today);
        } catch (Throwable $e) {
            error_log('SVJ web, Fio: ' . $e->getMessage());
            [$ok, $text] = [false, 'Stažení se nepovedlo (chyba webu).'];
        }
        $acc = fio_account((int) $acc['id']);
        if (!$ok) {
            // Chybu hlásíme jednou (do dalšího úspěšného stažení); upozornění na konec platnosti tokenu by teď jen mátlo.
            if (!str_starts_with((string) $acc['warned'], 'err:')) {
                q('UPDATE bank_accounts SET warned = ? WHERE id = ?', ['err:' . $today, $acc['id']]);
                fio_mail_admins('Banka: nepodařilo se stáhnout platby (' . $acc['name'] . ')', 'Web nemohl stáhnout pohyby z účtu ' . $acc['name'] . ' ve Fio bance: ' . $text
                    . "\n\nDokud se to nespraví, platby se nepárují s jednotkami ani fakturami.");
            }
            continue;
        }
        $until = (string) $acc['token_until'];
        if (valid_date($until) && $until <= date('Y-m-d', strtotime($today) + FIO_WARN_DAYS * 86400) && $acc['warned'] !== 'exp:' . $until) {
            q('UPDATE bank_accounts SET warned = ? WHERE id = ?', ['exp:' . $until, $acc['id']]);
            fio_mail_admins('Banka: končí platnost tokenu Fio (' . $acc['name'] . ')', 'Token Fio API k účtu ' . $acc['name'] . ' platí do ' . cz_date($until) . '. '
                . 'Prodlužte ho v internetovém bankovnictví Fio (Nastavení → API) – při zapnutém automatickém prodlužování stačí se do bankovnictví přihlásit – '
                . 'a nové datum platnosti zapište na webu. Jinak se platby přestanou stahovat.');
        }
    }
}
function fio_mail_admins(string $subject, string $body): void
{
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        if (filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            send_mail($a['email'], $subject . ' – ' . site('name'), "Dobrý den,\n\n" . $body . "\n\n" . absolute_url('/admin/banka'));
        }
    }
}

// ---------- Faktury: párování odchozích plateb a platební příkazy ----------

/** Faktury modulu Výdaje (tabulka existuje)? */
function fio_vydaje_on(): bool
{
    return function_exists('vyd_ready') && (!function_exists('plan_has') || plan_has('vydaje'));
}
/**
 * Odchozí platbu spáruje s nezaplacenou fakturou: stejná částka a (VS faktury, nebo účet dodavatele). Jen když sedí právě
 * jedna faktura – faktura se označí jako zaplacená dnem platby. Vrací id faktury, nebo 0.
 */
function fio_match_invoice(int $txId): int
{
    if (!function_exists('vyd_ready')) {
        return 0;
    }
    vyd_ready();
    $t = one('SELECT * FROM bank_tx WHERE id = ?', [$txId]);
    if (!$t || (float) $t['amount'] >= 0 || (int) $t['invoice_id']) {
        return 0;
    }
    $amount = -(float) $t['amount'];
    $acc = bank_account_norm((string) $t['counter_account']);
    $hits = [];
    foreach (all("SELECT * FROM vyd_invoices WHERE status <> 'paid' AND approval <> 'pending' AND ABS(amount - ?) < 0.005", [$amount]) as $v) {
        $vsOk = $v['pay_vs'] !== '' && bank_vs((string) $v['pay_vs']) === (string) $t['vs'];
        $accOk = $acc !== '' && bank_account_norm((string) $v['pay_account']) === $acc;
        if ($vsOk || $accOk) {
            $hits[] = $v;
        }
    }
    if (count($hits) !== 1) {
        return 0;
    }
    $v = $hits[0];
    q("UPDATE vyd_invoices SET status = 'paid', paid_on = ?, bank_tx_id = ?, updated_at = ? WHERE id = ?", [$t['tx_date'], $txId, date('Y-m-d H:i:s'), $v['id']]);
    q('UPDATE bank_tx SET invoice_id = ? WHERE id = ?', [$v['id'], $txId]);
    return (int) $v['id'];
}
/** Proč fakturu nejde poslat do banky (text), nebo null. */
function fio_payable(array $v): ?string
{
    if ($v['status'] === 'paid') {
        return 'Faktura je zaplacená.';
    }
    if ($v['approval'] === 'pending') {
        return 'Faktura čeká na schválení výborem.';
    }
    if ((float) $v['amount'] <= 0) {
        return 'Dobropis se neplatí.';
    }
    if (!cz_iban((string) $v['pay_account']) || !str_contains((string) $v['pay_account'], '/')) {
        return 'U faktury chybí číslo účtu dodavatele (tvar 123456789/0800).';
    }
    return null;
}
/** Fio XML s tuzemskými příkazy (dokumentace kap. 6, „XML příkaz platba v rámci ČR“). */
function fio_order_xml(array $acc, array $invoices, ?string $today = null): string
{
    $today ??= date('Y-m-d');
    $x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $out = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<Import xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\" xsi:noNamespaceSchemaLocation=\"http://www.fio.cz/schema/importIB.xsd\">\n<Orders>\n";
    foreach ($invoices as $v) {
        [$to, $bank] = explode('/', bank_account_norm((string) $v['pay_account']));
        $date = $v['due_on'] !== '' && $v['due_on'] > $today ? $v['due_on'] : $today;
        $msg = mb_substr(trim('Faktura ' . $v['number']), 0, 140);
        $out .= "<DomesticTransaction>\n<accountFrom>" . $x((string) $acc['number']) . "</accountFrom>\n<currency>" . $x((string) ($acc['currency'] ?: 'CZK')) . "</currency>\n"
            . '<amount>' . number_format((float) $v['amount'], 2, '.', '') . "</amount>\n<accountTo>" . $x($to) . "</accountTo>\n<bankCode>" . $x($bank) . "</bankCode>\n"
            . ($v['pay_vs'] !== '' ? '<vs>' . $x((string) $v['pay_vs']) . "</vs>\n" : '') . '<date>' . $date . "</date>\n<messageForRecipient>" . $x($msg) . "</messageForRecipient>\n"
            . '<comment>' . $x(mb_substr(vyd_supplier_label($v) . ($v['number'] !== '' ? ' ' . $v['number'] : ''), 0, 255)) . "</comment>\n<paymentType>" . FIO_PAYMENT_STANDARD . "</paymentType>\n</DomesticTransaction>\n";
    }
    return $out . "</Orders>\n</Import>\n";
}
/** Odpověď banky na import: ['ok' => bool, 'batch' => číslo dávky, 'message' => text]. */
function fio_import_result(string $xml): array
{
    $code = preg_match('~<errorCode>\s*(\d+)\s*</errorCode>~', $xml, $m) ? (int) $m[1] : -1;
    $status = preg_match('~<status>\s*(\w+)\s*</status>~', $xml, $m) ? strtolower($m[1]) : '';
    $batch = preg_match('~<idInstruction>\s*(\d+)\s*</idInstruction>~', $xml, $m) ? $m[1] : '';
    preg_match_all('~<(?:message|detail)\b[^>]*>([^<]+)</(?:message|detail)>~u', $xml, $mm);
    $msgs = array_values(array_unique(array_filter(array_map('trim', $mm[1]))));
    $ok = in_array($status, ['ok', 'warning'], true) && in_array($code, [0, 2], true);
    if ($code === -1 && $status === '') {
        return ['ok' => false, 'batch' => '', 'message' => 'Banka vrátila neznámou odpověď.'];
    }
    $known = [1 => 'banka v příkazech našla chyby', 11 => 'syntaktická chyba souboru', 12 => 'v souboru nejsou žádné příkazy', 13 => 'soubor je delší než 2 MB', 14 => 'soubor neobsahuje příkazy'];
    $text = $ok ? ($code === 2 ? 'přijato s varováním' : 'přijato') : ($known[$code] ?? ($status === 'fatal' ? 'chyba na straně banky' : 'banka příkazy odmítla'));
    return ['ok' => $ok, 'batch' => $batch, 'message' => $text . ($msgs ? ': ' . implode('; ', array_slice($msgs, 0, 3)) : '')];
}
/**
 * Pošle faktury do Fio k podpisu: [ok, text]. Faktury, které poslat nejde, přeskočí (vrátí důvod v textu).
 * Po přijetí se zapíše bank_orders a u faktury pay_order = sent; zaplacená se označí až podle odchozí platby z výpisu.
 */
function fio_send_orders(int $accountId, array $invoiceIds, array $by, ?string $today = null): array
{
    $acc = fio_account($accountId);
    if (!$acc || !(int) $acc['active']) {
        return [false, 'Účet není připojený.'];
    }
    if (!(int) $acc['can_pay']) {
        return [false, 'Token k účtu ' . $acc['name'] . ' je jen pro sledování účtu. Pro posílání příkazů vytvořte token s oprávněním k zadávání příkazů, nebo si stáhněte soubor příkazů.'];
    }
    if ($acc['number'] === '') {
        return [false, 'Číslo účtu zatím neznáme – nejdřív stáhněte pohyby („Stáhnout teď“).'];
    }
    [$ok, $skipped] = fio_pick_invoices($invoiceIds);
    if (!$ok) {
        return [false, 'Žádnou z vybraných faktur nejde poslat' . ($skipped ? ': ' . implode(' ', $skipped) : '.')];
    }
    $xml = fio_order_xml($acc, $ok, $today);
    [$status, $body] = fio_http(fio_base() . '/import/', ['type' => 'xml', 'token' => fio_token($accountId), 'lng' => 'cs', 'file' => ['filename' => 'prikazy.xml', 'content' => $xml]]);
    $err = fio_http_error($status);
    $r = $err !== null ? ['ok' => false, 'batch' => '', 'message' => $err] : fio_import_result($body);
    foreach ($ok as $v) {
        fio_order_log($v, $accountId, $r['ok'] ? 'sent' : 'error', $r['batch'], $r['message'], $by, $today);
    }
    if (!$r['ok']) {
        return [false, 'Příkazy se do banky neposlaly – ' . $r['message']];
    }
    return [true, 'Do Fio odešlo příkazů: ' . count($ok) . ' (' . $r['message'] . '). Podepište je v internetovém bankovnictví nebo aplikaci Fio (Příkazy k podpisu) – bez podpisu se neprovedou.'
        . ($skipped ? ' Přeskočeno: ' . implode(' ', $skipped) : '')];
}
/** Vybrané faktury rozdělí na ty, které jde zaplatit, a důvody u ostatních: [faktury, důvody]. */
function fio_pick_invoices(array $ids): array
{
    vyd_ready();
    $ok = $skipped = [];
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $v = vyd_get($id);
        if (!$v) {
            continue;
        }
        $why = fio_payable($v);
        $why === null ? $ok[] = $v : $skipped[] = vyd_supplier_label($v) . ($v['number'] !== '' ? ' ' . $v['number'] : '') . ' – ' . $why;
    }
    return [$ok, $skipped];
}
function fio_order_log(array $v, int $accountId, string $status, string $batch, string $message, array $by, ?string $today = null): void
{
    $today ??= date('Y-m-d');
    q('INSERT INTO bank_orders (invoice_id, account_id, amount, account_to, vs, pay_date, status, batch_id, message, sent_at, sent_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$v['id'], $accountId, (float) $v['amount'], bank_account_norm((string) $v['pay_account']), (string) $v['pay_vs'], $v['due_on'] !== '' && $v['due_on'] > $today ? $v['due_on'] : $today,
            $status, $batch, mb_substr($message, 0, 255), date('Y-m-d H:i:s'), mb_substr((string) ($by['name'] ?? ''), 0, 191)]);
    if ($status !== 'error') {
        q('UPDATE vyd_invoices SET pay_order = ? WHERE id = ?', [$status . ':' . date('Y-m-d H:i'), $v['id']]);
    }
}
/** Poslední příkaz k faktuře (pro zobrazení u faktury). */
function fio_invoice_order(int $invoiceId): ?array
{
    fio_ready();
    return one('SELECT o.*, a.name AS account_name FROM bank_orders o LEFT JOIN bank_accounts a ON a.id = o.account_id WHERE o.invoice_id = ? ORDER BY o.id DESC LIMIT 1', [$invoiceId]);
}
/** Účty, ze kterých jde platit (token s oprávněním k příkazům). */
function fio_pay_accounts(): array
{
    return array_values(array_filter(fio_accounts(true), fn($a) => (int) $a['can_pay'] && (int) $a['has_token'] && $a['number'] !== ''));
}

// ---------- Přehled pro výbor ----------

/** Upozornění na přehledu správce: chyba stahování, končící token, nespárované platby. */
function fio_dashboard_html(): string
{
    if (function_exists('plan_has') && !plan_has('platby')) {
        return '';
    }
    $out = '';
    $today = date('Y-m-d');
    foreach (fio_accounts(true) as $a) {
        if (!(int) $a['has_token']) {
            continue;
        }
        if ($a['last_result'] !== '' && !str_starts_with((string) $a['last_result'], 'ok')) {
            $out .= '<div class="flash flash-error">Banka – ' . e($a['name']) . ': ' . e($a['last_result']) . ' <a href="' . url('/admin/banka') . '">Bankovní účty</a></div>';
        } elseif (valid_date((string) $a['token_until']) && $a['token_until'] <= date('Y-m-d', strtotime($today) + FIO_WARN_DAYS * 86400)) {
            $out .= '<div class="flash flash-info">Token Fio k účtu ' . e($a['name']) . ' platí do ' . cz_date($a['token_until']) . ' – prodlužte ho v bankovnictví a zapište nové datum. <a href="' . url('/admin/banka') . '">Bankovní účty</a></div>';
        }
    }
    bank_ready();
    $n = (int) val("SELECT COUNT(*) FROM bank_tx WHERE amount > 0 AND unit_id = 0 AND tx_date >= ?", [date('Y-m-d', strtotime($today) - 60 * 86400)]);
    if ($n && fio_accounts(true)) {
        $out .= '<div class="flash flash-info">Nespárované příchozí platby z banky: ' . $n . '. <a href="' . url('/admin/platby#banka') . '">Přiřadit k jednotkám</a></div>';
    }
    return $out;
}

/** Den, od kterého lze chtít starší historii: platné datum mezi 1. 1. 2000 a včerejškem; jinak null. */
function fio_history_from(string $from, ?string $today = null): ?string
{
    $today ??= date('Y-m-d');
    return valid_date($from) && $from >= '2000-01-01' && $from < $today ? $from : null;
}
