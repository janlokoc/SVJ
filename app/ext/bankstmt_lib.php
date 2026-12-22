<?php
declare(strict_types=1);

/*
 * Účty u jiných bank než Fio (12/2026): pohyby i zůstatek z nahraného výpisu – CAMT.053 (ISO 20022 XML), MT940 (SWIFT),
 * GPC/ABO a CSV. Výpisy v těchto formátech nabízí internetové bankovnictví českých bank (podle jejich dokumentace;
 * načtení ověřeno jen proti specifikacím formátů a vzorovým souborům v testech, ne proti exportu každé banky).
 * Přímé napojení API dalších bank: BANK_API_PLANNED (zatím jen příprava, bez smlouvy s bankou nejde zapnout).
 * Účet je řádek v bank_accounts s provider = 'vypis' (bez tokenu); denní stahování Fio ho přeskočí.
 */

/** Banky, jejichž přímé API je v plánu: kód banky => [název, co je k tomu potřeba]. Stav sleduje úkol „banky-api“ v konzoli. */
const BANK_API_PLANNED = [
    '0800' => ['Česká spořitelna', 'API pro firemní klienty přes vývojářský portál banky'],
    '0100' => ['Komerční banka', 'API pro firemní klienty'],
    '0300' => ['ČSOB', 'API pro firemní klienty'],
    '5500' => ['Raiffeisenbank', 'Premium API pro firemní klienty'],
    '0600' => ['MONETA Money Bank', 'API pro firemní klienty'],
];
const BANK_STMT_MAX_BYTES = 5 * 1024 * 1024;

/** Založí účet „z výpisu“: [id, chyby]. */
function bank_stmt_account_save(array $in): array
{
    fio_ready();
    $kind = (string) ($in['kind'] ?? 'provozni');
    $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 100);
    if (!isset(FIO_KINDS[$kind])) {
        return [0, ['Vyberte, k čemu účet slouží.']];
    }
    q("INSERT INTO bank_accounts (name, kind, active, provider, created_at) VALUES (?,?,1,'vypis',?)", [$name !== '' ? $name : FIO_KINDS[$kind], $kind, date('Y-m-d H:i:s')]);
    return [(int) db()->lastInsertId(), []];
}

/** IBAN CZ → [číslo účtu s předčíslím, kód banky]; jiný tvar → ['', '']. */
function bank_iban_cz(string $iban): array
{
    $i = strtoupper(preg_replace('/\s+/', '', $iban));
    if (!preg_match('/^CZ\d{2}(\d{4})(\d{6})(\d{10})$/', $i, $m)) {
        return ['', ''];
    }
    $prefix = ltrim($m[2], '0');
    return [($prefix !== '' ? $prefix . '-' : '') . ltrim($m[3], '0'), $m[1]];
}
/** Variabilní symbol z textu (VS:123, /VS/123, VS 123) nebo z reference jen s číslicemi. */
function bank_stmt_vs(string ...$texts): string
{
    foreach ($texts as $t) {
        if (preg_match('~(?:^|[^A-Za-z])VS[:/\s]?\s*0*(\d{1,10})~i', ' ' . $t, $m)) {
            return $m[1];
        }
    }
    foreach ($texts as $t) {
        if (preg_match('/^\s*0*(\d{1,10})\s*$/', $t, $m)) {
            return $m[1];
        }
    }
    return '';
}

/**
 * Rozebere výpis: ['format', 'info' => [number, bank_code, iban, currency, balance (null = neznámý), date], 'txs' => [...]],
 * nebo text chyby. Pohyby včetně odchozích ('out' => true, záporná částka).
 */
function bank_stmt_parse(string $data): array|string
{
    $data = (string) preg_replace('/^\xEF\xBB\xBF/', '', $data);
    if (trim($data) === '') {
        return 'Soubor je prázdný.';
    }
    if (preg_match('/^\s*</', $data)) {
        return str_contains($data, 'BkToCstmrStmt') ? bank_stmt_camt($data) : 'Soubor je XML, ale ne výpis CAMT.053 (chybí BkToCstmrStmt).';
    }
    if (preg_match('/^:20:/m', $data) && preg_match('/^:61:/m', $data)) {
        return bank_stmt_mt940($data);
    }
    if (preg_match('/^07[45]/m', $data)) {
        return bank_stmt_gpc($data);
    }
    $txs = bank_parse_csv($data, true);
    return $txs ? ['format' => 'CSV', 'info' => ['number' => '', 'bank_code' => '', 'iban' => '', 'currency' => 'CZK', 'balance' => null, 'date' => ''], 'txs' => $txs]
        : 'Formát výpisu jsme nepoznali. Nahrajte CAMT.053 (XML), MT940, GPC/ABO nebo CSV se sloupci Datum, Částka a VS.';
}

/** CAMT.053 (ISO 20022): pohyby Ntry, konečný zůstatek CLBD. XML bez DTD a externích entit. */
function bank_stmt_camt(string $xml): array|string
{
    if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
        return 'Výpis obsahuje DTD – z bezpečnostních důvodů ho nenačteme.';
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) {
        return 'Soubor CAMT.053 se nepodařilo přečíst (poškozené XML).';
    }
    $x = new DOMXPath($doc);
    $one = function (string $path, ?DOMNode $ctx = null) use ($x): string {
        $n = $x->query($path, $ctx);
        return $n && $n->length ? trim((string) $n->item(0)->textContent) : '';
    };
    $L = fn(string $p) => implode('/', array_map(fn($s) => $s === '' || $s === '.' || str_starts_with($s, '..') ? $s : "*[local-name()='$s']", explode('/', $p)));
    $stmt = $x->query('//' . $L('Stmt'))->item(0);
    if (!$stmt) {
        return 'Ve výpisu CAMT.053 není žádný výpis (Stmt).';
    }
    $iban = $one($L('Acct/Id/IBAN'), $stmt);
    [$num, $bank] = bank_iban_cz($iban);
    if ($num === '') {
        $num = $one($L('Acct/Id/Othr/Id'), $stmt);
    }
    $info = ['number' => $num, 'bank_code' => $bank, 'iban' => $iban, 'currency' => $one($L('Acct/Ccy'), $stmt) ?: 'CZK', 'balance' => null, 'date' => ''];
    foreach ($x->query($L('Bal'), $stmt) as $bal) {
        if ($one($L('Tp/CdOrPrtry/Cd'), $bal) === 'CLBD') {
            $amt = (float) $one($L('Amt'), $bal);
            $info['balance'] = round($one($L('CdtDbtInd'), $bal) === 'DBIT' ? -$amt : $amt, 2);
            $info['date'] = substr($one($L('Dt/Dt'), $bal) ?: $one($L('Dt/DtTm'), $bal), 0, 10);
        }
    }
    $txs = [];
    $i = 0;
    foreach ($x->query($L('Ntry'), $stmt) as $e) {
        $i++;
        $credit = $one($L('CdtDbtInd'), $e) === 'CRDT';
        $amount = round((float) $one($L('Amt'), $e), 2) * ($credit ? 1 : -1);
        $date = substr($one($L('BookgDt/Dt'), $e) ?: $one($L('BookgDt/DtTm'), $e) ?: $one($L('ValDt/Dt'), $e), 0, 10);
        $tx = $x->query($L('NtryDtls/TxDtls'), $e)->item(0) ?? $e;
        $party = $credit ? 'Dbtr' : 'Cdtr';
        $pIban = $one($L("RltdPties/{$party}Acct/Id/IBAN"), $tx);
        [$pNum, $pBank] = bank_iban_cz($pIban);
        $account = $pNum !== '' ? $pNum . '/' . $pBank : ($one($L("RltdPties/{$party}Acct/Id/Othr/Id"), $tx) ?: $pIban);
        $ref = $one($L('AcctSvcrRef'), $e) ?: $one($L('Refs/AcctSvcrRef'), $tx);
        $ntry = $ref === '' ? $one($L('NtryRef'), $e) : '';   // jen pořadí ve výpisu: v dalším výpisu je znovu „1“
        $msg = $one($L('RmtInf/Ustrd'), $tx) ?: $one($L('AddtlNtryInf'), $e);
        $vs = bank_stmt_vs($one($L('RmtInf/Strd/CdtrRefInf/Ref'), $tx), $one($L('Refs/EndToEndId'), $tx), $msg);
        if ($date === '' || $amount == 0.0) {
            continue;
        }
        $txs[] = ['id' => 'camt:' . ($ref !== '' ? $ref : ($ntry !== '' ? $ntry . ':' . $date . ':' . $amount : md5($info['iban'] . $date . $amount . $i))), 'date' => $date, 'amount' => $amount, 'out' => $amount < 0, 'vs' => bank_vs($vs),
            'account' => $account, 'name' => $one($L("RltdPties/{$party}/Nm"), $tx) ?: $one($L("RltdPties/{$party}/Pty/Nm"), $tx), 'message' => mb_substr($msg, 0, 255),
            'ks' => '', 'ss' => ''];
    }
    return ['format' => 'CAMT.053', 'info' => $info, 'txs' => $txs];
}

/** MT940: :25: účet, :61: pohyb (RRMMDD[MMDD] C/D/RC/RD částka), :86: podrobnosti, :62F: konečný zůstatek. */
function bank_stmt_mt940(string $data): array|string
{
    $data = bank_utf8($data);
    $info = ['number' => '', 'bank_code' => '', 'iban' => '', 'currency' => 'CZK', 'balance' => null, 'date' => ''];
    // Pole MT940 můžou pokračovat na dalších řádcích: spojíme do [tag, hodnota].
    $fields = [];
    foreach (preg_split('/\R/', $data) as $line) {
        if (preg_match('/^:(\d{2}[A-Z]?):(.*)$/', $line, $m)) {
            $fields[] = [$m[1], $m[2]];
        } elseif ($fields && trim($line) !== '' && trim($line) !== '-' && !str_starts_with($line, '{')) {
            $fields[count($fields) - 1][1] .= "\n" . $line;
        }
    }
    $date = fn(string $yymmdd) => preg_match('/^(\d\d)(\d\d)(\d\d)$/', $yymmdd, $m) ? '20' . $m[1] . '-' . $m[2] . '-' . $m[3] : '';
    $amt = fn(string $s) => (float) str_replace(',', '.', $s);
    $txs = [];
    $n = 0;
    foreach ($fields as $k => [$tag, $val]) {
        if ($tag === '25') {
            $acc = trim(strtok($val, "\n"));
            [$num, $bank] = bank_iban_cz($acc);
            if ($num !== '') {
                $info['iban'] = strtoupper(str_replace(' ', '', $acc));
            } elseif (preg_match('~^([\d-]+)/(\d{4})~', $acc, $m)) {
                [$num, $bank] = [ltrim($m[1], '0'), $m[2]];
            }
            [$info['number'], $info['bank_code']] = [$num, $bank];
        } elseif ($tag === '62F' && preg_match('/^([CD])(\d{6})([A-Z]{3})([\d,]+)/', $val, $m)) {
            $info['balance'] = round(($m[1] === 'D' ? -1 : 1) * $amt($m[4]), 2);
            $info['date'] = $date($m[2]);
            $info['currency'] = $m[3];
        } elseif ($tag === '61' && preg_match('/^(\d{6})(\d{4})?(RC|RD|C|D)([A-Z])?([\d,]+)N?[A-Z0-9]{0,3}([^\n]*)/', $val, $m)) {
            $n++;
            $credit = in_array($m[3], ['C', 'RD'], true);
            $amount = round($amt($m[5]), 2) * ($credit ? 1 : -1);
            $details = ($fields[$k + 1][0] ?? '') === '86' ? str_replace("\n", ' ', $fields[$k + 1][1]) : '';
            $ref = trim(explode('//', $m[6])[1] ?? '') ?: trim(explode('//', $m[6])[0]);
            $acc = preg_match('~(?:\?3[01]|/ACC/|/IBAN/)\s*([A-Z0-9/ -]{6,40})~', $details, $am) ? trim($am[1]) : '';
            [$pNum, $pBank] = bank_iban_cz($acc);
            $txs[] = ['id' => 'mt940:' . ($ref !== '' ? $ref . ':' : '') . $m[1] . ':' . $m[5] . ':' . $n, 'date' => $date($m[1]), 'amount' => $amount, 'out' => $amount < 0,
                'vs' => bank_vs(bank_stmt_vs($details)), 'account' => $pNum !== '' ? $pNum . '/' . $pBank : $acc,
                'name' => preg_match('/\?3[23]([^?]+)/', $details, $nm) ? trim($nm[1]) : '', 'message' => mb_substr(trim(preg_replace('/\?\d\d/', ' ', $details)), 0, 255), 'ks' => '', 'ss' => ''];
        }
    }
    return $txs || $info['balance'] !== null ? ['format' => 'MT940', 'info' => $info, 'txs' => $txs] : 'Ve výpisu MT940 nejsou žádné pohyby (:61:).';
}

/** GPC/ABO: hlavička 074 (účet, nový zůstatek, datum), pohyby 075 včetně odchozích (kód 1 = odchozí, 2 = příchozí, 4/5 = storna). */
function bank_stmt_gpc(string $data): array|string
{
    $info = ['number' => '', 'bank_code' => '', 'iban' => '', 'currency' => 'CZK', 'balance' => null, 'date' => ''];
    $txs = [];
    foreach (preg_split('/\R/', bank_utf8($data)) as $line) {
        $f = fn(int $from, int $len) => trim(mb_substr($line, $from - 1, $len));
        $d = fn(string $s) => preg_match('/^(\d\d)(\d\d)(\d\d)$/', $s, $m) ? '20' . $m[3] . '-' . $m[2] . '-' . $m[1] : '';
        if (str_starts_with($line, '074') && mb_strlen($line) >= 114) {
            $info['number'] = ltrim($f(4, 16), '0');
            $info['balance'] = round((int) $f(61, 14) / 100 * ($f(75, 1) === '-' ? -1.0 : 1.0), 2);
            $info['date'] = $d($f(109, 6));
        } elseif (str_starts_with($line, '075') && mb_strlen($line) >= 97) {
            $code = $f(61, 1);
            if (!in_array($code, ['1', '2', '4', '5'], true)) {
                continue;
            }
            $sign = in_array($code, ['2', '4'], true) ? 1 : -1;
            $date = $d($f(92, 6));
            $amount = round((int) $f(49, 12) / 100 * $sign, 2) + 0.0;
            $acc = ltrim($f(20, 16), '0');
            $txs[] = ['id' => 'gpc:' . $f(4, 16) . ':' . $f(36, 13) . ':' . $date . ':' . $f(49, 12), 'date' => $date, 'amount' => $amount, 'out' => $amount < 0,
                'vs' => bank_vs($f(62, 10)), 'account' => $acc !== '' ? $acc . '/' . $f(74, 4) : '', 'name' => $f(98, 20), 'message' => '', 'ks' => '', 'ss' => ''];
        }
    }
    return $txs || $info['balance'] !== null ? ['format' => 'GPC', 'info' => $info, 'txs' => $txs] : 'Výpis GPC neobsahuje žádný úplný řádek pohybu (075).';
}

/** Nahraje výpis k účtu „z výpisu“: uloží pohyby a zůstatek (jen novější, než už web zná). Vrací [ok, text]. */
function bank_stmt_import(int $accountId, string $data): array
{
    $acc = fio_account($accountId);
    if (!$acc || ($acc['provider'] ?? '') !== 'vypis' || !(int) $acc['active']) {
        return [false, 'Účet není účet z výpisu.'];
    }
    $r = bank_stmt_parse($data);
    if (is_string($r)) {
        return [false, $r];
    }
    $info = $r['info'];
    if ($info['number'] !== '' && $acc['number'] !== '' && bank_account_norm($info['number'] . '/' . $info['bank_code']) !== bank_account_norm($acc['number'] . '/' . $acc['bank_code'])
        && ltrim($info['number'], '0') !== ltrim($acc['number'], '0')) {
        return [false, 'Výpis je k účtu ' . $info['number'] . ($info['bank_code'] !== '' ? '/' . $info['bank_code'] : '') . ', ne k účtu ' . $acc['number'] . '/' . $acc['bank_code'] . '. Nahrajte ho k správnému účtu.'];
    }
    [$new, $matched, $unmatched] = bank_store($r['txs'], 'vypis', $accountId);
    $set = ['last_at' => date('Y-m-d H:i:s'), 'last_ok' => date('Y-m-d')];
    foreach (['number', 'bank_code', 'iban', 'currency'] as $k) {
        if ($info[$k] !== '' && ($acc[$k] ?? '') === '') {
            $set[$k] = mb_substr($info[$k], 0, $k === 'iban' ? 34 : 20);
        }
    }
    if ($info['balance'] !== null && $info['date'] !== '' && $info['date'] >= (string) $acc['balance_at']) {
        $set['balance'] = $info['balance'];
        $set['balance_at'] = $info['date'];
    }
    $text = 'výpis ' . $r['format'] . ': pohybů v souboru ' . count($r['txs']) . ", nových $new, příchozích spárováno $matched" . ($unmatched ? ", nespárováno $unmatched" : '')
        . (isset($set['balance']) ? ', zůstatek ' . account_money((float) $set['balance']) . ' k ' . cz_date($set['balance_at']) : '');
    $set['last_result'] = 'ok: ' . $text;
    q('UPDATE bank_accounts SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), $accountId]);
    if ($acc['kind'] === 'fond' && isset($set['balance'])) {
        foreach (['modf_fund_balance' => (string) $set['balance'], 'modf_fund_balance_date' => $set['balance_at']] as $k => $v) {
            q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', [$k, $v]);
        }
        setting('__reset');
    }
    return [true, $text];
}
