<?php
declare(strict_types=1);

/*
 * Párování plateb s bankou (modul Platby na jednotku).
 *
 * Stav účtu jednotky nahrává výbor z účetnictví ke dni (unit_accounts.as_of). Příchozí platby z výpisu banky se
 * k němu přičítají, jen pokud přišly PO tomto dni – nic se tak nezapočítá dvakrát a nový import z účetnictví
 * starší platby přirozeně „pohltí“. Platby se párují s jednotkami podle variabilního symbolu.
 *
 * Zdroje: soubor výpisu (GPC/ABO – standard českých bank, nebo CSV s českými záhlavími, např. z Fio)
 * a automaticky denně Fio API (token jen pro čtení, zdarma; zadává výbor).
 */

// Export dat domu: načtené platby z bankovních výpisů.
// bank_payers = zapamatovaní plátci (protiúčet → jednotka) z ručního přiřazení plateb bez VS.
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'bank_ready', 'tables' => ['bank_tx', 'bank_payers']];
function bank_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $exists = $mysql ? (bool) $pdo->query("SHOW TABLES LIKE 'bank_tx'")->fetch() : (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'bank_tx'")->fetch();
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
    // 12/2026 (Fio): účet, ze kterého pohyb je (bank_accounts.id, 0 = nahraný výpis), KS a SS, faktura spárovaná s odchozí platbou.
    $extra = ['account_id' => $int, 'ks' => $s(10), 'ss' => $s(10), 'invoice_id' => $int];
    // Zapamatovaní plátci: platba bez VS (nebo s cizím VS) z tohoto protiúčtu patří k jednotce.
    $pdo->exec("CREATE TABLE IF NOT EXISTS bank_payers (counter_account {$s(60)}, unit_id $int, created_at {$s(19)}, PRIMARY KEY (counter_account))"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    if ($exists) {
        $cols = $mysql ? array_column($pdo->query('SHOW COLUMNS FROM bank_tx')->fetchAll(PDO::FETCH_ASSOC), 'Field')
            : array_column($pdo->query('PRAGMA table_info(bank_tx)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach ($extra as $c => $def) {
            if (!in_array($c, $cols, true)) {
                $pdo->exec("ALTER TABLE bank_tx ADD COLUMN $c $def");
            }
        }
        return;
    }
    $pdo->exec('CREATE TABLE bank_tx (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT') . ", tx_id {$s(80)}, tx_date {$s(10)}, amount " . ($mysql ? 'DECIMAL(12,2)' : 'REAL')
        . " NOT NULL DEFAULT 0, vs {$s(20)}, counter_account {$s(60)}, counter_name {$s(140)}, message {$s(255)}, unit_id " . ($mysql ? 'INT' : 'INTEGER') . " NOT NULL DEFAULT 0, source {$s(20)}, created_at {$s(19)}, "
        . implode(', ', array_map(fn($c, $d) => "$c $d", array_keys($extra), $extra)) . ')'
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE UNIQUE INDEX bank_tx_id ON bank_tx (tx_id)');
    $pdo->exec('CREATE INDEX bank_tx_unit ON bank_tx (unit_id, tx_date)');
}
function bank_utf8(string $s): string
{
    if (mb_check_encoding($s, 'UTF-8')) {
        return $s;
    }
    // Výpisy z bank bývají ve Windows-1250; mbstring ho neumí všude, iconv ano (jinak blízké ISO-8859-2).
    $out = function_exists('iconv') ? @iconv('CP1250', 'UTF-8//IGNORE', $s) : false;
    return $out !== false ? $out : (string) mb_convert_encoding($s, 'UTF-8', 'ISO-8859-2');
}
function bank_vs(string $vs): string
{
    return ltrim(preg_replace('/\D/', '', $vs), '0');
}
/**
 * Výpis ve formátu GPC (ABO): řádky 075 jsou pohyby. Bere jen příchozí platby (kód účtování 2) a storna
 * příchozích plateb (5, záporně). Pevné pozice podle specifikace formátu.
 */
function bank_parse_gpc(string $data): array
{
    $out = [];
    foreach (preg_split('/\R/', bank_utf8($data)) as $line) {
        if (!str_starts_with($line, '075') || mb_strlen($line) < 97) {
            continue;
        }
        $f = fn(int $from, int $len) => trim(mb_substr($line, $from - 1, $len));
        $code = $f(61, 1);
        if (!in_array($code, ['2', '5'], true)) {
            continue;
        }
        $d = $f(92, 6);   // DDMMRR
        $date = preg_match('/^(\d\d)(\d\d)(\d\d)$/', $d, $m) ? '20' . $m[3] . '-' . $m[2] . '-' . $m[1] : '';
        $amount = (int) $f(49, 12) / 100 * ($code === '5' ? -1 : 1);
        $account = ltrim($f(20, 16), '0');
        $out[] = ['id' => 'gpc:' . $f(4, 16) . ':' . $f(36, 13) . ':' . $date . ':' . $f(49, 12), 'date' => $date, 'amount' => $amount, 'vs' => bank_vs($f(62, 10)),
            'account' => $account !== '' ? $account . '/' . $f(74, 4) : '', 'name' => $f(98, 20), 'message' => ''];
    }
    return $out;
}
/** CSV výpis s českými záhlavími (Fio a další banky): najde řádek se záhlavím a sloupce podle názvů. */
function bank_parse_csv(string $data): array
{
    $lines = preg_split('/\R/', bank_utf8(preg_replace('/^\xEF\xBB\xBF/', '', $data)));
    $norm = fn(string $s) => mb_strtolower(trim(trim($s), '"'));
    $col = null;
    $sep = ';';
    $out = [];
    $seen = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        if ($col === null) {
            foreach ([';', ',', "\t"] as $try) {
                $h = array_map($norm, str_getcsv($line, $try));
                // Názvy v pořadí přednosti: nejdřív přesná shoda, pak začátek názvu sloupce.
                $find = function (array $names) use ($h): ?int {
                    foreach ($names as $n) {
                        $i = array_search($n, $h, true);
                        if ($i !== false) {
                            return $i;
                        }
                    }
                    foreach ($names as $n) {
                        foreach ($h as $i => $name) {
                            if (str_starts_with($name, $n)) {
                                return $i;
                            }
                        }
                    }
                    return null;
                };
                $date = $find(['datum', 'datum zaúčtování', 'datum provedení', 'date']);
                $amount = $find(['objem', 'částka', 'castka', 'amount']);
                $vs = $find(['vs', 'variabilní symbol', 'variabilni symbol']);
                if ($date !== null && $amount !== null && $vs !== null) {
                    $col = ['date' => $date, 'amount' => $amount, 'vs' => $vs, 'id' => $find(['id pohybu', 'id transakce', 'id']),
                        'account' => $find(['protiúčet', 'číslo protiúčtu', 'protiucet']), 'bank' => $find(['kód banky', 'kod banky']),
                        'name' => $find(['název protiúčtu', 'nazev protiuctu', 'protistrana', 'název']), 'message' => $find(['zpráva pro příjemce', 'zpráva', 'poznámka'])];
                    $sep = $try;
                    break;
                }
            }
            continue;
        }
        $c = str_getcsv($line, $sep);
        $get = fn(?int $i) => $i === null ? '' : trim((string) ($c[$i] ?? ''));
        $amount = (float) str_replace([' ', "\u{a0}", ','], ['', '', '.'], $get($col['amount']));
        $rawDate = $get($col['date']);
        $date = preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $rawDate, $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : (preg_match('/^\d{4}-\d{2}-\d{2}/', $rawDate) ? substr($rawDate, 0, 10) : '');
        if ($date === '' || $amount <= 0) {
            continue;   // jen příchozí platby
        }
        $id = $get($col['id']);
        if ($id === '') {
            // Bez ID pohybu: otisk řádku; stejné řádky ve výpisu se rozliší pořadím.
            $key = md5($line);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $id = 'csv:' . $key . ':' . $seen[$key];
        } else {
            $id = 'csv:' . $id;
        }
        $acc = $get($col['account']);
        $out[] = ['id' => $id, 'date' => $date, 'amount' => $amount, 'vs' => bank_vs($get($col['vs'])), 'account' => $acc . ($acc !== '' && $get($col['bank']) !== '' ? '/' . $get($col['bank']) : ''),
            'name' => $get($col['name']), 'message' => $get($col['message'])];
    }
    return $out;
}
function bank_parse(string $data): array
{
    return preg_match('/^07[45]/m', $data) ? bank_parse_gpc($data) : bank_parse_csv($data);
}
/** Příchozí platby z Fio API za posledních 90 dní (jeden token) – pro starší volání; účty spravuje app/ext/fio_lib.php. */
function bank_fio_fetch(string $token): array|string
{
    if (!preg_match('/^[A-Za-z0-9]{20,100}$/', $token)) {
        return 'Token Fio API nemá správný tvar.';
    }
    [$status, $body] = fio_http(fio_base() . '/periods/' . $token . '/' . date('Y-m-d', time() - 89 * 86400) . '/' . date('Y-m-d') . '/transactions.json');
    $r = fio_http_error($status) ?? fio_parse($body);
    return is_string($r) ? $r : array_values(array_filter($r['txs'], fn($t) => !$t['out']));
}
/** Částka v Kč pro zobrazení (celé koruny bez desetin). */
function account_money(float $v): string
{
    return number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2, ',', "\u{a0}") . "\u{a0}Kč";
}
/** Číslo účtu v jednotném tvaru „předčíslí-číslo/banka“ (bez úvodních nul, bez předčíslí 0); nerozpoznané → ''. */
function bank_account_norm(string $account): string
{
    $a = preg_replace('/\s+/', '', $account);
    if (!preg_match('~^(?:(\d{1,6})-)?(\d{1,10})/(\d{4})$~', $a, $m)) {
        return '';
    }
    $prefix = ltrim($m[1], '0');
    return ($prefix !== '' ? $prefix . '-' : '') . ltrim($m[2], '0') . '/' . $m[3];
}
/**
 * Uloží nové pohyby (už známé přeskočí) a příchozí spáruje s jednotkami: podle VS, jinak podle zapamatovaného plátce
 * (protiúčtu). Odchozí platby ('out' => true, z Fio API) se k jednotkám nepárují – zkusí se spárovat s fakturou ve Výdajích.
 * Vrací [nových, spárovaných příchozích, nespárovaných příchozích].
 */
function bank_store(array $txs, string $source, int $accountId = 0): array
{
    bank_ready();
    $byVs = [];
    foreach (all("SELECT unit_id, vs FROM unit_accounts WHERE vs <> ''") as $a) {
        $byVs[bank_vs((string) $a['vs'])] = (int) $a['unit_id'];
    }
    $payers = array_map('intval', array_column(all('SELECT counter_account, unit_id FROM bank_payers WHERE unit_id > 0'), 'unit_id', 'counter_account'));
    $new = $matched = $unmatched = 0;
    foreach ($txs as $t) {
        if ($t['date'] === '' || one('SELECT 1 AS x FROM bank_tx WHERE tx_id = ?', [mb_substr($t['id'], 0, 80)])) {
            continue;
        }
        $out = !empty($t['out']);
        $unit = 0;
        if (!$out) {
            $unit = $t['vs'] !== '' ? ($byVs[$t['vs']] ?? 0) : 0;
            $norm = bank_account_norm((string) $t['account']);
            if (!$unit && $norm !== '') {
                $unit = $payers[$norm] ?? 0;
            }
        }
        q('INSERT INTO bank_tx (tx_id, tx_date, amount, vs, counter_account, counter_name, message, unit_id, source, created_at, account_id, ks, ss) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [mb_substr($t['id'], 0, 80), $t['date'], round((float) $t['amount'], 2), mb_substr($t['vs'], 0, 20), mb_substr($t['account'], 0, 60), mb_substr($t['name'], 0, 140), mb_substr($t['message'], 0, 255), $unit, $source, date('Y-m-d H:i:s'),
                $accountId, mb_substr((string) ($t['ks'] ?? ''), 0, 10), mb_substr((string) ($t['ss'] ?? ''), 0, 10)]);
        $new++;
        if ($out) {
            if (function_exists('fio_match_invoice')) {
                fio_match_invoice((int) db()->lastInsertId());
            }
            continue;
        }
        $unit ? $matched++ : $unmatched++;
    }
    return [$new, $matched, $unmatched];
}
/**
 * Ruční přiřazení příchozí platby k jednotce. $remember: zapamatovat protiúčet, aby se další platby z něj spárovaly samy
 * (a hned se spárují i dosud nespárované platby z téhož účtu). Vrací počet dalších takto spárovaných plateb.
 */
function bank_assign(int $txId, int $unitId, bool $remember = true): int
{
    bank_ready();
    $t = one('SELECT * FROM bank_tx WHERE id = ?', [$txId]);
    if (!$t) {
        return 0;
    }
    q('UPDATE bank_tx SET unit_id = ? WHERE id = ?', [$unitId, $txId]);
    $norm = bank_account_norm((string) $t['counter_account']);
    if ($norm === '' || (float) $t['amount'] <= 0) {
        return 0;
    }
    if ($unitId === 0) {
        q('DELETE FROM bank_payers WHERE counter_account = ? AND unit_id = ?', [$norm, (int) $t['unit_id']]);
        return 0;
    }
    if (!$remember) {
        return 0;
    }
    q('DELETE FROM bank_payers WHERE counter_account = ?', [$norm]);
    q('INSERT INTO bank_payers (counter_account, unit_id, created_at) VALUES (?,?,?)', [$norm, $unitId, date('Y-m-d H:i:s')]);
    $more = 0;
    foreach (all('SELECT id, counter_account FROM bank_tx WHERE unit_id = 0 AND amount > 0 AND id <> ?', [$txId]) as $o) {
        if (bank_account_norm((string) $o['counter_account']) === $norm) {
            q('UPDATE bank_tx SET unit_id = ? WHERE id = ?', [$unitId, $o['id']]);
            $more++;
        }
    }
    return $more;
}
/** Kolik přišlo na každou jednotku z banky po dni stavu z účetnictví: [unit_id => částka]. */
function bank_paid_since(): array
{
    bank_ready();
    $out = [];
    foreach (all('SELECT a.unit_id, SUM(t.amount) AS paid FROM unit_accounts a JOIN bank_tx t ON t.unit_id = a.unit_id AND t.tx_date > a.as_of GROUP BY a.unit_id') as $r) {
        $out[(int) $r['unit_id']] = (float) $r['paid'];
    }
    return $out;
}
/** Denně: stáhne pohyby z bank (Fio API – app/ext/fio_lib.php, PSD2) a případně pošle automatické upomínky. */
function bank_daily(): void
{
    if (function_exists('psd2_daily')) {
        try {
            psd2_daily();   // účty u dalších bank přes PSD2 agregátor (app/ext/psd2_lib.php)
        } catch (Throwable $e) {
            error_log('SVJ web, banka PSD2: ' . $e->getMessage());
        }
    }
    if (function_exists('plan_has') && !plan_has('platby')) {
        return;
    }
    if (function_exists('fio_daily')) {
        fio_daily();
    }
    if (setting('remind_auto') === '1') {
        bank_remind(true);
    }
}

// ---------- Upomínky dlužníkům ----------

/** Nastavení automatických upomínek: zapnuto, od jaké dlužné částky (Kč) a po kolika dnech znovu. */
function bank_remind_settings(): array
{
    return ['auto' => setting('remind_auto') === '1', 'min' => setting_int('remind_min', 100, 1, 1000000), 'every' => setting_int('remind_every', 30, 7, 365)];
}
/** Jednotky s nedoplatkem (stav z účetnictví + platby z banky po dni stavu): [řádek jednotky + 'debt' => Kč]. */
function bank_debtors(): array
{
    $bank = bank_paid_since();
    $out = [];
    foreach (all('SELECT un.*, a.balance, a.vs, a.as_of, a.reminded_at FROM unit_accounts a JOIN units un ON un.id = a.unit_id WHERE a.balance < 0') as $r) {
        $eff = (float) $r['balance'] + ($bank[(int) $r['id']] ?? 0);
        if ($eff < -0.004) {
            $r['debt'] = round(-$eff, 2);
            $out[] = $r;
        }
    }
    return $out;
}
/**
 * Pošle upomínky vlastníkům jednotek s nedoplatkem. Ručně (z Platby na jednotku) všem dlužníkům; automaticky ($auto) jen
 * dlužníkům od nastavené částky, kterým upomínka v posledních N dnech neodešla. Vrací [odesláno, neodesláno, jednotek].
 */
function bank_remind(bool $auto = false, ?string $now = null): array
{
    $now ??= date('Y-m-d H:i:s');
    $cfg = bank_remind_settings();
    $sent = $failed = $units = 0;
    $GLOBALS['MAIL_BULK'] = true;   // upomínky jsou hromadné: nad limit hostingu čekají ve frontě
    foreach (bank_debtors() as $r) {
        if ($auto && ($r['debt'] < $cfg['min'] || ((string) $r['reminded_at'] !== '' && substr((string) $r['reminded_at'], 0, 10) > date('Y-m-d', strtotime($now) - $cfg['every'] * 86400)))) {
            continue;
        }
        // Úvod a závěr si výbor může upravit (app/ext/textyemailu_lib.php); částka, účet a odkaz jsou povinné.
        $core = 'u jednotky ' . unit_name($r) . ' evidujeme' . ($r['as_of'] ? ' k ' . cz_date($r['as_of']) : '') . ' nedoplatek ' . account_money($r['debt']) . ".\n"
            . 'Prosíme o úhradu na účet společenství ' . setting('account') . ($r['vs'] !== '' ? ', variabilní symbol ' . $r['vs'] : '') . ".\nPlatební údaje včetně QR kódu najdete po přihlášení: " . absolute_url('/platby');
        $owners = all("SELECT u.email, u.name FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.active = 1 AND u.kind = 'owner'", [$r['id']]);
        if (!$owners) {
            continue;
        }
        foreach ($owners as $owner) {
            $text = mail_tpl_text('upominka', ['jmeno' => $owner['name'], 'jednotka' => unit_name($r), 'castka' => account_money($r['debt'])], $core);
            send_mail($owner['email'], 'Nedoplatek – ' . unit_name($r) . ' – ' . site('name'), $text) ? $sent++ : $failed++;
        }
        $units++;
        q('UPDATE unit_accounts SET reminded_at = ? WHERE unit_id = ?', [$now, $r['id']]);
    }
    $GLOBALS['MAIL_BULK'] = false;
    if ($units) {
        audit($auto ? 'Platby na jednotku: automatické upomínky' : 'Platby na jednotku: upomínky', "jednotek $units, odesláno $sent" . ($failed ? ", neodesláno $failed" : ''));
    }
    return [$sent, $failed, $units];
}
