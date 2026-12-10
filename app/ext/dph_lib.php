<?php
declare(strict_types=1);

/*
 * Kontrola dodavatele v registru plátců DPH (12/2026): veřejná služba Finanční správy (ADIS, SOAP „rozhraniCRPDPH“,
 * operace getStatusNespolehlivyPlatce) – zdarma, bez registrace, až 100 DIČ v dotazu, noční odstávka 0:00–0:10.
 * U faktury s DIČ dodavatele web zjistí: je nespolehlivý plátce? Je účet na faktuře mezi účty, které dodavatel zveřejnil?
 * Nezveřejněný účet je i častý znak podvržené faktury (změněné číslo účtu). Ručení za DPH (§ 109 zákona o DPH) se týká
 * jen SVJ, které je plátcem DPH. Výsledek se ukládá k faktuře (dph_state, dph_text, dph_at); dotazy se na den ukládají
 * do dph_cache.
 */

const DPH_URL = 'https://adisrws.mfcr.cz/adistc/axis2/services/rozhraniCRPDPH.rozhraniCRPDPHSOAP';
const DPH_NS = 'http://adis.mfcr.cz/rozhraniCRPDPH/';
const DPH_STATES = ['ok' => 'v pořádku', 'warn' => 'pozor', 'bad' => 'nespolehlivý plátce', 'unknown' => 'nepodařilo se ověřit'];

function dph_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    if (isset($done[spl_object_id($pdo)])) {
        return;
    }
    $done[spl_object_id($pdo)] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $pdo->exec("CREATE TABLE IF NOT EXISTS dph_cache (dic {$s(12)}, status {$s(10)}, since {$s(10)}, accounts " . ($mysql ? 'TEXT' : "TEXT NOT NULL DEFAULT ''")
        . ", checked_at {$s(19)}, PRIMARY KEY (dic))" . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'dph_ready', 'tables' => ['dph_cache']];

/** POST na službu: [status, tělo]; testy podstrčí $GLOBALS['DPH_HTTP'] = fn(string $xml): [int, string]. */
function dph_http(string $xml): array
{
    if (isset($GLOBALS['DPH_HTTP']) && is_callable($GLOBALS['DPH_HTTP'])) {
        return ($GLOBALS['DPH_HTTP'])($xml);
    }
    if (!function_exists('curl_init')) {
        return [0, ''];
    }
    $ch = curl_init((string) (app_config()['dph']['url'] ?? DPH_URL));   // jiná adresa jen pro ověřovací běh nápovědy (zkušební služba)
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $xml, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Content-Type: text/xml; charset=utf-8', 'SOAPAction: "' . DPH_NS . 'getStatusNespolehlivyPlatce"']]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$body === false ? 0 : $status, (string) $body];
}

/**
 * Stav plátců (bez „CZ“, nejvýš 100 DIČ): [dic => ['status' => NE|ANO|NENALEZEN, 'since' => datum nespolehlivosti, 'accounts' => ['19-123/0800', …]]],
 * nebo text chyby. Z cache, pokud je dnešní.
 */
function dph_status(array $dics): array|string
{
    dph_ready();
    $dics = array_values(array_unique(array_filter(array_map(fn($d) => preg_replace('/^CZ/i', '', trim((string) $d)), $dics), fn($d) => preg_match('/^\d{8,10}$/', $d))));
    $out = [];
    $ask = [];
    foreach ($dics as $d) {
        $c = one('SELECT * FROM dph_cache WHERE dic = ?', [$d]);
        if ($c && substr((string) $c['checked_at'], 0, 10) === date('Y-m-d')) {
            $out[$d] = ['status' => $c['status'], 'since' => $c['since'], 'accounts' => json_decode((string) $c['accounts'], true) ?: []];
        } else {
            $ask[] = $d;
        }
    }
    if (!$ask) {
        return $out;
    }
    $xml = '<?xml version="1.0" encoding="UTF-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:roz="' . DPH_NS . '"><soapenv:Body><roz:StatusNespolehlivyPlatceRequest>'
        . implode('', array_map(fn($d) => '<roz:dic>' . $d . '</roz:dic>', array_slice($ask, 0, 100))) . '</roz:StatusNespolehlivyPlatceRequest></soapenv:Body></soapenv:Envelope>';
    [$code, $body] = dph_http($xml);
    if ($code !== 200 || $body === '' || preg_match('/<!DOCTYPE|<!ENTITY/i', $body)) {
        return 'Registr plátců DPH teď neodpovídá' . ($code ? ' (chyba ' . $code . ')' : '') . '. Zkusíme to znovu zítra.';
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($body, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) {
        return 'Registr plátců DPH vrátil nečitelnou odpověď.';
    }
    $x = new DOMXPath($doc);
    $x->registerNamespace('r', DPH_NS);
    $st = $x->query('//r:status')->item(0);
    $statusCode = $st instanceof DOMElement ? (int) $st->getAttribute('statusCode') : 3;
    if (!in_array($statusCode, [0, 1], true)) {
        return 'Registr plátců DPH je teď nedostupný' . ($st instanceof DOMElement ? ' (' . $st->getAttribute('statusText') . ')' : '') . '. Zkusíme to znovu později.';
    }
    foreach ($x->query('//r:statusPlatceDPH') as $p) {
        /** @var DOMElement $p */
        $accounts = [];
        foreach ($x->query('.//r:standardniUcet', $p) as $u) {
            /** @var DOMElement $u */
            $pre = ltrim($u->getAttribute('predcisli'), '0');
            $accounts[] = ($pre !== '' ? $pre . '-' : '') . ltrim($u->getAttribute('cislo'), '0') . '/' . $u->getAttribute('kodBanky');
        }
        foreach ($x->query('.//r:nestandardniUcet', $p) as $u) {
            $accounts[] = strtoupper(str_replace(' ', '', $u->getAttribute('cislo')));
        }
        $d = $p->getAttribute('dic');
        $row = ['status' => $p->getAttribute('nespolehlivyPlatce'), 'since' => $p->getAttribute('datumZverejneniNespolehlivosti'), 'accounts' => $accounts];
        $out[$d] = $row;
        q('DELETE FROM dph_cache WHERE dic = ?', [$d]);
        q('INSERT INTO dph_cache (dic, status, since, accounts, checked_at) VALUES (?,?,?,?,?)', [$d, $row['status'], $row['since'], json_encode($accounts), date('Y-m-d H:i:s')]);
    }
    return $out;
}

/** Posouzení faktury podle stavu plátce: [state (ok|warn|bad|unknown), text]. */
function dph_verdict(array $inv, array|string|null $info): array
{
    if ($info === null || is_string($info)) {
        return ['unknown', is_string($info) ? $info : 'DIČ jsme v registru plátců DPH neověřili.'];
    }
    if ($info['status'] === 'NENALEZEN') {
        return ['warn', 'DIČ ' . $inv['supplier_dic'] . ' není v registru plátců DPH – zkontrolujte ho na faktuře. Neplátce nemůže účtovat DPH.'];
    }
    if ($info['status'] === 'ANO') {
        return ['bad', 'Dodavatel je nespolehlivý plátce DPH' . ($info['since'] !== '' ? ' (zveřejněno ' . cz_date($info['since']) . ')' : '') . '. Platbu probrat ve výboru; SVJ, které je plátcem DPH, by za jeho daň ručilo.'];
    }
    $acc = (string) ($inv['pay_account'] ?? '');
    if ($acc !== '') {
        $norm = fn(string $a) => function_exists('bank_account_norm') ? bank_account_norm($a) : $a;
        $published = array_map($norm, $info['accounts']);
        if (!in_array($norm($acc), $published, true)) {
            return ['warn', 'Účet ' . $acc . ' není mezi účty, které dodavatel zveřejnil u finančního úřadu' . ($published ? ' (zveřejněné: ' . implode(', ', array_slice($info['accounts'], 0, 3)) . ')' : '')
                . '. Ověřte ho u dodavatele telefonicky – podvržená faktura se změněným účtem je častý podvod.'];
        }
        return ['ok', 'Spolehlivý plátce DPH, účet na faktuře je zveřejněný.'];
    }
    return ['ok', 'Spolehlivý plátce DPH. Vyplňte účet dodavatele a web ověří i ten.'];
}

/** Ověří fakturu a uloží výsledek; vrací [state, text]. Bez DIČ nic nedělá (['', '']). */
function dph_check_invoice(int $id): array
{
    vyd_ready();
    $inv = vyd_get($id);
    if (!$inv || (string) $inv['supplier_dic'] === '') {
        if ($inv && (string) $inv['dph_state'] !== '') {
            q("UPDATE vyd_invoices SET dph_state = '', dph_text = '', dph_at = '' WHERE id = ?", [$id]);
        }
        return ['', ''];
    }
    $dic = preg_replace('/^CZ/', '', (string) $inv['supplier_dic']);
    $r = dph_status([$dic]);
    [$state, $text] = dph_verdict($inv, is_string($r) ? $r : ($r[$dic] ?? ['status' => 'NENALEZEN', 'since' => '', 'accounts' => []]));
    q('UPDATE vyd_invoices SET dph_state = ?, dph_text = ?, dph_at = ? WHERE id = ?', [$state, mb_substr($text, 0, 255), date('Y-m-d H:i:s'), $id]);
    return [$state, $text];
}

/** Denně: nezaplacené faktury s DIČ znovu (plátce se může stát nespolehlivým), jedním dotazem na službu. */
function dph_daily(): void
{
    if (function_exists('plan_has') && !plan_has('vydaje')) {
        return;
    }
    vyd_ready();
    $rows = all("SELECT id, supplier_dic FROM vyd_invoices WHERE status <> 'paid' AND supplier_dic <> '' AND (dph_at = '' OR dph_at < ?)", [date('Y-m-d')]);
    if (!$rows) {
        return;
    }
    $r = dph_status(array_column($rows, 'supplier_dic'));   // jeden dotaz pro všechny, další volání jdou z cache
    if (is_string($r)) {
        return;
    }
    foreach ($rows as $row) {
        dph_check_invoice((int) $row['id']);
    }
}
$GLOBALS['EXT_DAILY'][] = 'dph_daily';
