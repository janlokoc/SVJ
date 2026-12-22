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
/**
 * Sloupce CSV výpisu podle názvů v záhlaví (už malými písmeny, bez uvozovek): index sloupce, nebo null.
 * Povinné jsou date, amount a vs; ostatní se použijí, když ve výpisu jsou.
 */
function bank_csv_cols(array $h): array
{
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
    return ['date' => $find(['datum', 'datum zaúčtování', 'datum provedení', 'date']), 'amount' => $find(['objem', 'částka', 'castka', 'amount']),
        'vs' => $find(['vs', 'variabilní symbol', 'variabilni symbol']), 'id' => $find(['id pohybu', 'id transakce', 'id']),
        'account' => $find(['protiúčet', 'číslo protiúčtu', 'protiucet']), 'bank' => $find(['kód banky', 'kod banky']),
        'name' => $find(['název protiúčtu', 'nazev protiuctu', 'protistrana', 'název']), 'message' => $find(['zpráva pro příjemce', 'zpráva', 'poznámka'])];
}
/** CSV výpis s českými záhlavími (Fio a další banky): najde řádek se záhlavím a sloupce podle názvů. $all = i odchozí platby. */
function bank_parse_csv(string $data, bool $all = false): array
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
                $found = bank_csv_cols($h);
                if ($found['date'] !== null && $found['amount'] !== null && $found['vs'] !== null) {
                    $col = $found;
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
        if ($date === '' || $amount == 0.0 || (!$all && $amount < 0)) {
            continue;   // bez $all jen příchozí platby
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
        $out[] = ($all ? ['out' => $amount < 0] : []) + ['id' => $id, 'date' => $date, 'amount' => $amount, 'vs' => bank_vs($get($col['vs'])), 'account' => $acc . ($acc !== '' && $get($col['bank']) !== '' ? '/' . $get($col['bank']) : ''),
            'name' => $get($col['name']), 'message' => $get($col['message'])];
    }
    return $out;
}
/** Největší výpis camt.053, který ještě čteme (celý dokument se drží v paměti). */
const BANK_CAMT_MAX_BYTES = 5 * 1024 * 1024;
/** Soubor vypadá jako XML nebo HTML (začíná značkou) – rozpoznání podle obsahu, ne podle přípony. */
function bank_is_xml(string $data): bool
{
    return (bool) preg_match('/^(?:\xEF\xBB\xBF)?\s*</', $data);
}
/** Variabilní symbol z výpisu camt.053: značka VS v referenci nebo textu („VS:123“, „/VS123“, „/VS/0000123“), jinak reference jen z číslic. */
function bank_camt_vs(array $refs, array $texts): string
{
    foreach ([...$refs, ...$texts] as $t) {
        if (preg_match('~(?<![A-Za-z])VS\s*[:/]?\s*(\d{1,10})(?!\d)~i', $t, $m)) {
            return bank_vs($m[1]);
        }
    }
    foreach ($refs as $t) {
        if (preg_match('/^\s*(\d{1,10})\s*$/', $t, $m)) {
            return bank_vs($m[1]);
        }
    }
    return '';
}
/** Protiúčet z camt.053 ve tvaru „předčíslí-číslo/banka“: z českého IBAN, jinak číslo (Othr/Id) s kódem banky plátce, jinak cizí IBAN. */
function bank_camt_account(string $iban, string $other, string $bankCode): string
{
    $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));
    if (preg_match('/^CZ\d{2}(\d{4})(\d{6})(\d{10})$/', $iban, $m)) {
        $prefix = ltrim($m[2], '0');
        return ($prefix !== '' ? $prefix . '-' : '') . ltrim($m[3], '0') . '/' . $m[1];
    }
    $other = (string) preg_replace('/\s+/', '', $other);
    if ($other !== '') {
        return $other . (!str_contains($other, '/') && preg_match('/^\d{4}$/', $bankCode) ? '/' . $bankCode : '');
    }
    return $iban;
}
/**
 * Přečte výpis camt.053 (ISO 20022, Document/BkToCstmrStmt/Stmt/Ntry; verze schématu nerozhoduje, prvky se hledají podle
 * místního názvu). Vrací ['txs' => příchozí platby ve tvaru jako bank_parse_gpc(), 'entries' => zaúčtovaných položek celkem,
 * 'foreign' => příchozích v jiné měně než Kč (ty se nenačítají)], nebo větu, proč soubor číst nejde.
 * Bezpečnost: soubor s DOCTYPE nebo deklarací entit odmítneme dřív, než se dostane k parseru; libxml běží bez přístupu
 * k síti (LIBXML_NONET) a bez nahrazování entit (bez LIBXML_NOENT), s vlastními limity hloubky a velikosti (bez LIBXML_PARSEHUGE).
 */
function bank_camt_read(string $data): array|string
{
    $data = ltrim((string) preg_replace('/^\xEF\xBB\xBF/', '', $data));   // mezery před deklarací <?xml by parser odmítl
    if (preg_match('/^\s*(?:<!DOCTYPE\s+html|<html[\s>])/i', $data)) {
        return 'Soubor je uložená webová stránka (HTML), ne výpis z účtu.';
    }
    if (strlen($data) > BANK_CAMT_MAX_BYTES) {
        return 'Výpis XML je příliš velký – nejvýše 5 MB. Stáhněte ho za kratší období.';
    }
    if (preg_match('/<!(?:DOCTYPE|ENTITY)/i', $data)) {
        return 'Soubor XML obsahuje deklaraci DOCTYPE, kterou výpis z banky mít nemá – z bezpečnostních důvodů ho nenačteme.';
    }
    if (!class_exists('DOMDocument')) {
        return 'Výpis XML teď načíst nejde (na serveru chybí čtení XML).';
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($data, LIBXML_NONET);
    $err = libxml_get_last_error();
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok || !$doc->documentElement) {
        return 'Soubor není platné XML' . ($err && $err->line ? ' (chyba na řádku ' . $err->line . ')' : '') . ' – nejspíš je neúplný, nebo byl po stažení z banky upravený.';
    }
    if ($doc->doctype !== null) {
        return 'Soubor XML obsahuje deklaraci DOCTYPE, kterou výpis z banky mít nemá – z bezpečnostních důvodů ho nenačteme.';
    }
    $x = new DOMXPath($doc);
    $L = fn(string $p) => implode('/', array_map(fn($s) => "*[local-name()='$s']", explode('/', $p)));
    $list = fn(string $p, DOMNode $ctx) => iterator_to_array($x->query($L($p), $ctx) ?: [], false);
    $one = function (DOMNode $ctx, string ...$paths) use ($list): string {
        foreach ($paths as $p) {
            foreach ($list($p, $ctx) as $n) {
                if (($v = trim((string) $n->textContent)) !== '') {
                    return $v;
                }
            }
        }
        return '';
    };
    $all = fn(DOMNode $ctx, string $p) => array_values(array_filter(array_map(fn($n) => trim((string) $n->textContent), $list($p, $ctx)), fn($v) => $v !== ''));
    $root = $doc->documentElement;
    $body = $root->localName === 'Document' ? ($x->query('*', $root)->item(0)) : $root;
    $kind = $body ? (string) $body->localName : (string) $root->localName;
    if ($kind !== 'BkToCstmrStmt') {
        return match ($kind) {
            'BkToCstmrAcctRpt' => 'Soubor je průběžný přehled pohybů camt.052, ne výpis. V bankovnictví zvolte výpis z účtu ve formátu camt.053.',
            'BkToCstmrDbtCdtNtfctn' => 'Soubor je oznámení o jednotlivé platbě camt.054, ne výpis. V bankovnictví zvolte výpis z účtu ve formátu camt.053.',
            default => 'Soubor je XML, ale není to výpis z účtu camt.053: začíná prvkem <' . mb_strimwidth($kind, 0, 40, '…') . '>, čekáme Document s BkToCstmrStmt.',
        };
    }
    $stmts = $list('Stmt', $body);
    if (!$stmts) {
        return 'Ve výpisu camt.053 není žádný výpis (prvek Stmt) – soubor je nejspíš neúplný.';
    }
    $txs = [];
    $seen = [];
    $entries = $foreign = 0;
    foreach ($stmts as $stmt) {
        $own = strtoupper($one($stmt, 'Acct/Id/IBAN', 'Acct/Id/Othr/Id'));
        foreach ($list('Ntry', $stmt) as $e) {
            $status = $one($e, 'Sts');   // do verze 001.02–.06 přímo kód, od .08 Sts/Cd
            if ($status !== '' && $status !== 'BOOK') {
                continue;   // jen zaúčtované položky, ne čekající (PDNG) a informativní (INFO)
            }
            $entries++;
            $date = $one($e, 'BookgDt/Dt', 'BookgDt/DtTm', 'ValDt/Dt', 'ValDt/DtTm');
            $date = preg_match('/^\d{4}-\d{2}-\d{2}/', $date) ? substr($date, 0, 10) : '';
            $reversal = in_array(strtolower($one($e, 'RvslInd')), ['true', '1'], true);
            $entryRef = $one($e, 'AcctSvcrRef');
            $ntryRef = $one($e, 'NtryRef');
            // Hromadná položka (víc TxDtls, každá se svou částkou) = víc plateb; jinak jedna platba s částkou položky.
            $details = $list('NtryDtls/TxDtls', $e);
            $amtPaths = ['Amt', 'AmtDtls/TxAmt/Amt'];
            $split = count($details) > 1 && !array_filter($details, fn($d) => $one($d, ...$amtPaths) === '');
            foreach ($split ? $details : [$details[0] ?? $e] as $k => $tx) {
                $amtNode = null;
                foreach ($split ? $amtPaths : [] as $p) {
                    $amtNode ??= $list($p, $tx)[0] ?? null;
                }
                $amtNode ??= $list('Amt', $e)[0] ?? null;
                $amount = $amtNode ? round((float) trim((string) $amtNode->textContent), 2) : 0.0;
                $currency = $amtNode instanceof DOMElement ? strtoupper($amtNode->getAttribute('Ccy')) : '';
                $credit = (($split ? $one($tx, 'CdtDbtInd') : '') ?: $one($e, 'CdtDbtInd')) === 'CRDT';
                // Příchozí platba kladně; storno příchozí platby (DBIT s RvslInd) záporně – stejně jako kód 5 ve výpisu GPC.
                if ($credit === $reversal || $date === '' || $amount <= 0) {
                    continue;
                }
                if ($currency !== '' && $currency !== 'CZK') {
                    $foreign++;
                    continue;
                }
                $amount = $reversal ? -$amount : $amount;
                $account = bank_camt_account($one($tx, 'RltdPties/DbtrAcct/Id/IBAN'), $one($tx, 'RltdPties/DbtrAcct/Id/Othr/Id'),
                    $one($tx, 'RltdAgts/DbtrAgt/FinInstnId/ClrSysMmbId/MmbId', 'RltdAgts/DbtrAgt/FinInstnId/Othr/Id'));
                $ustrd = $all($tx, 'RmtInf/Ustrd');
                $message = implode(' ', $ustrd) ?: $one($tx, 'AddtlTxInf') ?: $one($e, 'AddtlNtryInf');
                $vs = bank_camt_vs([...$all($tx, 'RmtInf/Strd/CdtrRefInf/Ref'), $one($tx, 'Refs/EndToEndId')], [...$ustrd, $one($tx, 'AddtlTxInf'), $one($e, 'AddtlNtryInf')]);
                // Identifikátor proti dvojímu nahrání: reference banky (AcctSvcrRef) je jedinečná sama; NtryRef bývá jen pořadí
                // ve výpisu, proto s datem a částkou; bez referencí otisk z účtu, data, částky, VS a protiúčtu (+ pořadí shodných).
                $cents = (string) (int) round($amount * 100);
                $txRef = $split ? $one($tx, 'Refs/AcctSvcrRef') : '';
                $ref = $txRef !== '' && $txRef !== $entryRef ? $txRef : ($entryRef !== '' ? $entryRef . ($split ? ':' . ($k + 1) : '') : '');
                if ($ref === '' && !$split) {
                    $ref = $one($tx, 'Refs/AcctSvcrRef');
                }
                if ($ref === '' && $ntryRef !== '') {
                    $ref = $ntryRef . ':' . $date . ':' . $cents . ($split ? ':' . ($k + 1) : '');
                }
                if ($ref === '') {
                    $key = md5(implode('|', [$own, $date, $cents, $vs, $account]));
                    $seen[$key] = ($seen[$key] ?? 0) + 1;
                    $ref = $key . ':' . $seen[$key];
                }
                $txs[] = ['id' => 'camt:' . (strlen($ref) > 75 ? md5($ref) : $ref), 'date' => $date, 'amount' => $amount, 'vs' => $vs, 'account' => $account,
                    'name' => $one($tx, 'RltdPties/Dbtr/Nm', 'RltdPties/Dbtr/Pty/Nm'), 'message' => mb_substr($message, 0, 255)];
            }
        }
    }
    return ['txs' => $txs, 'entries' => $entries, 'foreign' => $foreign];
}
/**
 * Výpis ve formátu XML camt.053: jen příchozí zaúčtované platby v Kč (a storna příchozích, záporně), ve stejném tvaru jako
 * bank_parse_gpc(). Soubor, který číst nejde (neplatné XML, DOCTYPE, jiná zpráva než camt.053), vrátí [] – důvod řekne
 * bank_statement_problem().
 */
function bank_parse_camt(string $data): array
{
    $r = bank_camt_read($data);
    return is_array($r) ? $r['txs'] : [];
}
/** Příchozí platby z nahraného výpisu; formát se pozná podle obsahu souboru (XML camt.053, GPC/ABO, jinak CSV). */
function bank_parse(string $data): array
{
    if (bank_is_xml($data)) {
        return bank_parse_camt($data);
    }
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
/** Denně: stáhne pohyby z bank (Fio API – app/ext/fio_lib.php) a případně pošle automatické upomínky. */
function bank_daily(): void
{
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

// ---------- Platby na jednotku: stránka, nahrání stavu z účetnictví a srozumitelné chyby importů (12/2026) ----------

/** Tvar řádku pro „Nahrát z účetnictví“ – stejný text je ve formuláři, v chybách i ve vzorovém souboru. */
const ACCOUNTS_IMPORT_FORMAT = 'jednotka ; měsíční záloha ; stav účtu ; variabilní symbol ; poznámka';
/** Vzorové soubory ke stažení (složka assets, smyšlené údaje). */
const ACCOUNTS_SAMPLE = 'vzory/platby-na-jednotku-vzor.csv';
const BANK_SAMPLE = 'vzory/vypis-z-banky-vzor.csv';

/** Údaje pro stránku Platby na jednotku (/admin/platby). */
function accounts_admin_data(): array
{
    bank_ready();
    return ['bank' => bank_paid_since(),
        'bankTx' => all('SELECT * FROM bank_tx WHERE amount > 0 ORDER BY unit_id > 0, tx_date DESC, id DESC LIMIT 60'), 'fioAccounts' => function_exists('fio_accounts') ? fio_accounts() : [], 'remind' => bank_remind_settings(),
        'rows' => all('SELECT un.*, a.prescribed, a.balance, a.vs, a.as_of, a.reminded_at, (SELECT COUNT(*) FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE uu.unit_id = un.id AND u.active = 1) AS accounts
            FROM units un LEFT JOIN unit_accounts a ON a.unit_id = un.id ORDER BY un.entrance, un.number + 0, un.number'), 'iban' => cz_iban(setting('account'))];
}

/**
 * Nahraný soubor před čtením: '' = v pořádku, jinak věta, co je špatně (nevybraný, příliš velký, přerušené nahrání, prázdný).
 * $maxBytes je největší povolená velikost včetně; $limit je táž hranice slovy („5 MB“).
 */
function import_upload_problem(?array $f, int $maxBytes, string $limit): string
{
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!$f || $err === UPLOAD_ERR_NO_FILE) {
        return 'Nevybrali jste žádný soubor.';
    }
    $name = '„' . mb_strimwidth(basename((string) ($f['name'] ?? '')), 0, 60, '…') . '“';
    if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($err === UPLOAD_ERR_OK && (int) ($f['size'] ?? 0) > $maxBytes)) {
        return "Soubor $name je příliš velký – nejvýše $limit.";
    }
    if ($err !== UPLOAD_ERR_OK) {
        return "Soubor $name se nepodařilo nahrát celý (přerušené spojení). Zkuste to prosím znovu.";
    }
    if ((int) ($f['size'] ?? 0) === 0) {
        return "Soubor $name je prázdný (0 bajtů) – nejspíš se nepovedl export. Uložte ho z programu znovu.";
    }
    return '';
}
/** Soubor, který zjevně není textový výpis ani XML (podle prvních bajtů): název druhu souboru, nebo ''. */
function import_file_kind(string $data): string
{
    return match (true) {
        str_starts_with($data, '%PDF') => 'PDF',
        str_starts_with($data, "PK\x03\x04") => 'sešit Excelu (XLSX) nebo archiv ZIP',
        str_starts_with($data, "\xD0\xCF\x11\xE0") => 'starý sešit Excelu (XLS) nebo dokument Wordu',
        str_starts_with($data, "\xFF\xFE") || str_starts_with($data, "\xFE\xFF") => 'text v kódování UTF-16',
        str_contains(substr($data, 0, 2000), "\0") => 'binární soubor',
        default => '',
    };
}

/**
 * Nahraje stav účtů jednotek z vložených řádků (jednotka ; záloha ; stav ; VS ; poznámka). Řádky se ukládají jeden po
 * druhém: dobré se uloží, špatné se přeskočí – nic se nevrací zpět. Vrací ['read' => řádků s údaji, 'rows' => uložených
 * řádků, 'units' => počet přepsaných jednotek, 'skipped' => přeskočených, 'unknown' => [označení neznámých jednotek],
 * 'problems' => [věty k přeskočeným řádkům], 'notes' => [věty k uloženým řádkům, kde jsme něco domysleli], 'as_of' => den].
 */
function accounts_import_text(string $text, string $asOf): array
{
    $byName = [];
    foreach (all_units() as $un) {
        $byName[mb_strtolower(unit_name($un))] = (int) $un['id'];
        $byName[mb_strtolower($un['entrance'] . '/' . $un['number'])] = (int) $un['id'];
    }
    $num = fn(string $v) => (float) str_replace([' ', "\u{a0}", 'Kč', ','], ['', '', '', '.'], $v);
    $res = ['read' => 0, 'rows' => 0, 'units' => 0, 'skipped' => 0, 'unknown' => [], 'problems' => [], 'notes' => []];
    $asOf = valid_date($asOf) ? $asOf : date('Y-m-d');
    $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', bank_utf8($text));
    $first = true;
    $seen = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $i => $line) {
        if (trim($line, " \t\u{a0};") === '') {
            continue;   // prázdný řádek
        }
        $n = $i + 1;
        $cells = array_map('trim', preg_split('/[;\t]/', $line));
        $isFirst = $first;
        $first = false;
        $noNumber = count($cells) >= 3 && !preg_match('/\d/', $cells[1] . $cells[2]);
        if ($isFirst && $noNumber) {
            continue;   // záhlaví zkopírované s tabulkou
        }
        $res['read']++;
        if (count($cells) < 3 || $cells[0] === '' || $noNumber) {
            $res['skipped']++;
            $res['problems'][] = "Řádek $n: " . match (true) {
                count($cells) < 3 && substr_count($line, ',') >= 2 => 'sloupce jsou oddělené čárkou – oddělte je středníkem nebo tabulátorem',
                count($cells) < 3 => 'má sloupců ' . count($cells) . ' („' . mb_strimwidth(trim($line), 0, 40, '…') . '“), čekáme aspoň tři: jednotku, měsíční zálohu a stav účtu',
                $cells[0] === '' => 'v prvním sloupci chybí označení jednotky',
                default => 'záloha „' . $cells[1] . '“ ani stav účtu „' . $cells[2] . '“ není číslo',
            };
            continue;
        }
        $unitId = $byName[mb_strtolower(str_replace(' ', '', $cells[0]))] ?? null;
        if (!$unitId) {
            $res['skipped']++;
            $res['unknown'][] = $cells[0];
            $res['problems'][] = "Řádek $n: jednotka „" . mb_strimwidth($cells[0], 0, 40, '…') . '“ na webu neexistuje';
            continue;
        }
        // Nečíselná záloha nebo stav: řádek se přeskočí – dřív se uložilo 0 Kč a přepsalo dosavadní předpis jednotky.
        $badCell = null;
        foreach ([1 => 'měsíční záloha', 2 => 'stav účtu'] as $c => $label) {
            if ($cells[$c] !== '' && !preg_match('/\d/', $cells[$c])) {
                $badCell ??= "$label „" . mb_strimwidth($cells[$c], 0, 30, '…') . '“ není číslo – řádek jsme přeskočili, dosavadní údaje jednotky zůstaly';
            }
        }
        if ($badCell !== null) {
            $res['skipped']++;
            $res['problems'][] = "Řádek $n: $badCell";
            continue;
        }
        if (isset($seen[$unitId])) {
            $res['notes'][] = "Řádek $n: jednotka „" . $cells[0] . '“ je v seznamu podruhé (poprvé na řádku ' . $seen[$unitId] . ') – platí tento pozdější řádek';
        }
        $seen[$unitId] = $n;
        // Datum poslední upomínky se nahráním nesmí ztratit – jinak by automatická upomínka odešla znovu hned další den.
        $reminded = (string) (val('SELECT reminded_at FROM unit_accounts WHERE unit_id = ?', [$unitId]) ?: '');
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$unitId]);
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note, reminded_at) VALUES (?,?,?,?,?,?,?)', [$unitId, $num($cells[1]), $num($cells[2]), mb_substr(preg_replace('/\D/', '', $cells[3] ?? ''), 0, 10),
            $asOf, mb_substr($cells[4] ?? '', 0, 250), $reminded]);
        $res['rows']++;
    }
    $res['units'] = count($seen);
    return $res + ['as_of' => $asOf];
}
/** Zpráva po „Nahrát z účetnictví“: [text, druh hlášky ok|info|error]. $example je označení jednotky, jak ho web zná. */
function accounts_import_message(array $r, string $example = '48A/1'): array
{
    $list = function (array $items, int $max = 5): string {
        return $items ? ' ' . implode('. ', array_slice($items, 0, $max)) . (count($items) > $max ? ' … a další (' . (count($items) - $max) . ')' : '') . '.' : '';
    };
    $format = ' Každý řádek má mít tvar ' . ACCOUNTS_IMPORT_FORMAT . ' – sloupce oddělené středníkem nebo tabulátorem (tak je vloží kopírování z Excelu), záporný stav je nedoplatek. Jednotku pište stejně jako na webu, např. ' . $example . '.';
    if ($r['read'] === 0) {
        return ['Nic se nenahrálo: ve vloženém textu není žádný řádek s údaji.' . $format, 'error'];
    }
    $counts = 'přečteno řádků ' . $r['read'] . ', aktualizováno jednotek ' . $r['units'] . ', přeskočeno řádků ' . $r['skipped'];
    if ($r['rows'] === 0) {
        return ["Nic se nenahrálo ($counts)." . $list($r['problems']) . $format, 'error'];
    }
    $where = ' Stav jednotek ke dni ' . cz_date($r['as_of']) . ' je v tabulce Jednotky na této stránce; vlastníci ho vidí v části Platby a zálohy.';
    if ($r['skipped']) {
        return ["Nahráno jen zčásti: $counts." . $list($r['problems']) . $list($r['notes'], 3) . $where . ' Přeskočené řádky opravte a vložte znovu – stačí jen ty.' . $format, 'info'];
    }
    return ["Nahráno: $counts." . $list($r['notes'], 3) . $where, $r['notes'] ? 'info' : 'ok'];
}

/**
 * Proč se z výpisu nenačetla žádná příchozí platba – volá se, když bank_parse() nic nevrátí. Vrací větu, co je v souboru
 * špatně (druh souboru, chybějící sloupce záhlaví, jen odchozí platby, nečitelná data).
 */
function bank_statement_problem(string $data): string
{
    if (($kind = import_file_kind($data)) !== '') {
        return "Soubor je $kind, ne textový výpis.";
    }
    if (trim($data) === '') {
        return 'Soubor je prázdný.';
    }
    if (bank_is_xml($data)) {
        $r = bank_camt_read($data);
        if (is_string($r)) {
            return $r;
        }
        return match (true) {
            $r['txs'] !== [] => '',
            $r['entries'] === 0 => 'Výpis camt.053 neobsahuje žádnou zaúčtovanou položku – za zvolené období nebyl na účtu žádný pohyb.',
            $r['foreign'] > 0 => "Ve výpisu camt.053 je položek {$r['entries']}, ale žádná příchozí platba v korunách – příchozích plateb v jiné měně je {$r['foreign']} a ty web nenačítá.",
            default => "Ve výpisu camt.053 je položek {$r['entries']}, ale žádná příchozí platba – jsou to jen odchozí platby.",
        };
    }
    if (preg_match('/^07[45]/m', $data)) {
        $items = $in = 0;
        foreach (preg_split('/\R/', bank_utf8($data)) as $line) {
            if (str_starts_with($line, '075') && mb_strlen($line) >= 97) {
                $items++;
                $in += in_array(mb_substr($line, 60, 1), ['2', '5'], true) ? 1 : 0;
            }
        }
        return $items === 0 ? 'Výpis GPC neobsahuje žádný úplný řádek pohybu (řádky začínající 075) – soubor je nejspíš oříznutý, nebo za období nebyl žádný pohyb.'
            : "Ve výpisu GPC je pohybů $items, ale žádná příchozí platba – jsou to jen odchozí platby.";
    }
    $lines = array_values(array_filter(preg_split('/\R/', bank_utf8((string) preg_replace('/^\xEF\xBB\xBF/', '', $data))), fn($l) => trim($l) !== ''));
    $norm = fn(string $s) => mb_strtolower(trim(trim($s), '"'));
    $names = ['date' => 'Datum', 'amount' => 'Částka (nebo Objem)', 'vs' => 'VS'];
    $best = null;   // [počet nalezených povinných sloupců, pořadí řádku, chybějící, oddělovač, sloupce]
    foreach (array_slice($lines, 0, 40) as $i => $line) {
        foreach ([';', ',', "\t"] as $try) {
            $col = bank_csv_cols(array_map($norm, str_getcsv($line, $try)));
            $missing = array_values(array_filter(array_keys($names), fn($k) => $col[$k] === null));
            if ($best === null || 3 - count($missing) > $best[0]) {
                $best = [3 - count($missing), $i + 1, $missing, $try, $col];
            }
        }
        if ($best[0] === 3) {
            break;
        }
    }
    if ($best[0] === 0) {
        return 'V souboru jsme nenašli řádek se záhlavím sloupců. Soubor začíná „' . mb_strimwidth(trim($lines[0]), 0, 60, '…') . '“.';
    }
    if ($best[0] < 3) {
        return 'V záhlaví (' . $best[1] . '. neprázdný řádek) chybí sloupec ' . implode(' a ', array_map(fn($k) => $names[$k], $best[2])) . '. Našli jsme: „' . mb_strimwidth(trim($lines[$best[1] - 1]), 0, 80, '…') . '“.';
    }
    $rows = $badDate = $notIn = 0;
    foreach (array_slice($lines, $best[1]) as $line) {
        $c = str_getcsv($line, $best[3]);
        $rows++;
        $raw = trim((string) ($c[$best[4]['date']] ?? ''));
        if (!preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $raw) && !preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            $badDate++;
        } elseif ((float) str_replace([' ', "\u{a0}", ','], ['', '', '.'], trim((string) ($c[$best[4]['amount']] ?? ''))) <= 0) {
            $notIn++;
        }
    }
    if ($rows === 0) {
        return 'Soubor má jen záhlaví, žádné řádky s platbami.';
    }
    return "Záhlaví je v pořádku, ale mezi řádky ($rows) není žádná příchozí platba" . ($notIn ? ": odchozích nebo nulových je $notIn" : '')
        . ($badDate ? ($notIn ? ', ' : ': ') . "s nečitelným datem $badDate (čekáme 5.11.2026 nebo 2026-11-05)" : '') . '.';
}
/** Zpráva po načtení výpisu: kolik plateb v souboru bylo, kolik je nových, spárovaných a kde je najít. */
function bank_upload_message(int $inFile, int $new, int $matched, int $unmatched): string
{
    return "Výpis načten: příchozích plateb v souboru $inFile, z toho nových plateb $new, spárováno s jednotkou $matched"
        . ($unmatched ? ", nespárováno $unmatched – přiřaďte je níže v části Příchozí platby z banky" : '') . '.'
        . ($inFile > $new ? ' Už dříve načtené platby se přeskočily (' . ($inFile - $new) . ').' : '')
        . ($matched ? ' Spárované platby jsou započtené ve stavu jednotek v tabulce Jednotky.' : '');
}
/** Co má výpis obsahovat – připojuje se ke každé chybě nahrání výpisu. */
function bank_statement_expected(): string
{
    return ' Nahrajte výpis ve formátu XML camt.053 nebo GPC/ABO (v bankovnictví bývají jako export pro účetnictví), nebo CSV: řádek záhlaví se sloupci Datum, Částka (nebo Objem) a VS, oddělovač středník, čárka nebo tabulátor, kódování UTF-8 nebo Windows-1250. Z výpisu se berou jen příchozí platby.';
}
/** Text pro „Zkopírovat vše“ na stránce Platby a zálohy: účet, částka a variabilní symbol najednou (jako v QR kódu). */
function pay_copy_all_text(string $account, float $amount, string $vs): string
{
    return implode("\n", array_filter(['Číslo účtu: ' . $account, 'Částka: ' . number_format($amount, 2, ',', '') . ' Kč', $vs !== '' ? 'Variabilní symbol: ' . $vs : '']));
}
