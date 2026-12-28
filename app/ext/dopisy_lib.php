<?php
declare(strict_types=1);

/*
 * Papírové dopisy vlastníkům (funkce 'dopisy', výchozí stav vypnuto) přes DopisOnline České pošty: pošta dopis vytiskne,
 * vloží do obálky a doručí. Dům je posílá u pozvánky na shromáždění a u vyúčtování vlastníkům bez e-mailu.
 *
 * - Postup: výběr adresátů → kontrola adres a cena (návrh v relaci) → potvrzení. Potvrzené dopisy jsou v tabulce letters
 *   se stavem queued a zaplacené; dopisy_run() je odešle, co nestihne, dokončí tlačítko „Dokončit odeslání“ nebo denní úloha.
 * - Placení: z kreditu služeb (druh 'dopis', cena podle typu a počtu listů). Odmítnutý nebo zrušený dopis se do kreditu vrací.
 * - Nejistý výsledek (výpadek spojení, chyba 500): dopis zůstane 'unsure' a pošle se znovu se STEJNÝM názvem souboru a duplicita=1.
 *   Pošta zdvojenou zásilku nepřijme a vrátí údaje té první (kód -35), takže dopis neodejde dvakrát.
 * - Zkušební prostředí a ukázkový dům nic neposílají: dopis se jen zapíše do storage/dopisy-log.jsonl.
 *
 * API: „Popis API DopisOnline“ (online.postservis.cz, znění 15. 12. 2026). Odeslání, zdvojení, chybné PSČ, chybné heslo a podací
 * lístek ověřeno 28. 12. 2026 proti zkušebnímu prostředí pošty na smyšlených údajích; ostrý účet ověřený není.
 * Přístup jen v storage/config.php: 'dopisonline' => ['user' => '…', 'password' => '…'] (zkouška navíc 'url' => 'https://online.test.postservis.cz').
 */

/** Typ dopisu => [název, vysvětlení, typvyplatneho, sluzby] (kódy číselníku pošty, hospodárné dodání). */
const DOPIS_TYPES = [
    'obyc' => ['Obyčejný', 'Bez dokladu o podání i doručení.', '100195', '1k'],
    'dop' => ['Doporučený', 'S podacím číslem. Doložíte, kdy jste dopis odeslali.', '100169', '51+1k'],
    'dod' => ['Doporučený s dodejkou', 'Podepsaná dodejka se vrátí poštou na adresu společenství. Doložíte i převzetí.', '100171', '51+1k+3'],
];
/** Výchozí ceny pro domy v haléřích bez DPH (první list; každý další list zvlášť). Mění se v konzoli → Ceník a edice. */
const DOPIS_PRICES = ['dopis_price_obyc_h' => 3900, 'dopis_price_dop_h' => 9500, 'dopis_price_dod_h' => 13500, 'dopis_price_list_h' => 300];
/** Nejvíc listů v dopise: víc se nevejde do běžné obálky ani do 50 g. Tiskne se oboustranně. */
const DOPIS_MAX_SHEETS = 5;
const DOPIS_STATUS = ['queued' => 'čeká na odeslání', 'sending' => 'odesílá se', 'unsure' => 'ověřujeme u pošty', 'sent' => 'předáno poště', 'failed' => 'neodesláno', 'cancelled' => 'zrušeno'];
/** Záznamy se jmény a adresami se po této době mažou (promlčecí lhůta 3 roky a rezerva). */
const DOPIS_KEEP_MONTHS = 48;

$GLOBALS['EXT_ADMIN_NAV']['/admin/dopisy'] = ['Dopisy poštou', 'Komunikace', fn() => beta_visible('dopisy')];
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'dopisy_ready', 'tables' => ['letters']];
$GLOBALS['EXT_DAILY'][] = 'dopisy_daily';

function dopisy_ready(?PDO $pdo = null): void
{
    static $done = [];
    $pdo ??= db();
    $key = spl_object_id($pdo);
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if ($mysql ? $pdo->query("SHOW TABLES LIKE 'letters'")->fetch() : $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'letters'")->fetch()) {
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec('CREATE TABLE letters (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT')
        . ", kind {$s(20)}, ref_id $int NOT NULL DEFAULT 0, unit_id $int NOT NULL DEFAULT 0, subject {$s(200)}, name {$s(50)}, street {$s(45)}, zip {$s(5)}, city {$s(50)},"
        . " type {$s(8)}, sheets $int NOT NULL DEFAULT 1, price_h $int NOT NULL DEFAULT 0, files {$s(1000)}, status {$s(12)}, provider {$s(12)}, send_key {$s(40)}, credit_ref {$s(40)},"
        . " order_code {$s(40)}, tracking {$s(30)}, posted_on {$s(10)}, error {$s(255)}, claimed_at {$s(19)}, created_at {$s(19)}, created_by $int NOT NULL DEFAULT 0)"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX letters_ref ON letters (kind, ref_id)');
}

// ---------- Služba pošty ----------

/** $test: náhradní přístup v unit testech (config.php se v procesu čte jen jednou); [] = bez účtu, false = zpět na config.php. */
function dopis_config(array|false|null $test = null): array
{
    static $set = false;
    if ($test !== null) {
        $set = $test;
    }
    $c = $set !== false ? $set : (array) (app_config()['dopisonline'] ?? []);
    return ['user' => trim((string) ($c['user'] ?? '')), 'password' => (string) ($c['password'] ?? ''), 'url' => rtrim((string) ($c['url'] ?? ''), '/') ?: 'https://online.postservis.cz'];
}
function dopis_configured(): bool
{
    $c = dopis_config();
    return $c['user'] !== '' && $c['password'] !== '';
}
/** 'log' = jen záznam, nic se neposílá (zkušební prostředí a ukázkový dům vždy), 'posta' = DopisOnline. */
function dopis_provider(?bool $staging = null): string
{
    $demo = function_exists('demo_tenant') && defined('TENANT') && platform_enabled() ? demo_tenant() : null;
    return ($staging ?? is_staging()) || ($demo && $demo['slug'] === TENANT) ? 'log' : 'posta';
}
/** Jde dopisy odesílat? Na ostrém webu jen s účtem u pošty, jinak by se kredit strhl za nic. */
function dopis_service_ready(): bool
{
    return is_staging() || dopis_configured();
}
/** HTTP klient; v testech se nahradí. fn(string $method, string $url, array $headers, ?string $body, int $timeout): ['status', 'body'] */
function dopis_transport(?callable $set = null, bool $reset = false): callable
{
    static $t = null;
    if ($reset) {
        $t = null;
    }
    if ($set !== null) {
        $t = $set;
    }
    return $t ??= 'modc_http';
}
/** Odesílatel z nastavení domu: ['name', 'street', 'zip', 'city']. */
function dopis_sender(): array
{
    [$street, $zip, $city] = acct_split_address((string) setting('address'));
    return ['name' => mb_substr((string) site('full'), 0, 50), 'street' => $street, 'zip' => $zip, 'city' => $city];
}
/** Požadavek pro poštu. $pdfs = obsah souborů PDF v pořadí tisku. */
function dopis_xml(array $l, array $sender, array $pdfs): string
{
    $clean = fn(string $s) => trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub($s)));
    $x = new XMLWriter();
    $x->openMemory();
    $x->startDocument('1.0', 'UTF-8');
    $x->startElement('dataroot');
    // Pořadí prvků podle vzoru pošty. typods/typadr = 1: adresy se tisknou na obálku z těchto údajů, ne výřezem z dopisu.
    foreach (['typvyplatneho' => DOPIS_TYPES[$l['type']][2], 'typtisku' => '1', 'obalkac4' => '0', 'tiskpoukazky' => '0', 'typods' => '1', 'typadr' => '1', 'odsid' => '', 'odsobrazek' => '',
        'odsfirma' => $sender['name'], 'odsosoba' => '', 'odsulice' => $sender['street'], 'odscp' => '', 'odsco' => '', 'odsobec' => $sender['city'], 'odspsc' => $sender['zip'],
        'adrosloveni' => '', 'adrfirma' => '', 'adrosoba' => $l['name'], 'adrulice' => $l['street'], 'adrcp' => '', 'adrco' => '', 'adrobec' => $l['city'], 'adr_cast_obce' => '', 'adrpsc' => $l['zip'],
        'carovy_kod_adresata' => '', 'adriso' => '', 'sluzby' => DOPIS_TYPES[$l['type']][3], 'typ_vyhodnoceni' => '0'] as $k => $v) {
        $x->writeElement($k, $clean((string) $v));
    }
    $x->startElement('soubory');
    foreach (array_values($pdfs) as $i => $pdf) {
        $x->startElement('soubor');
        $x->writeAttribute('mimeType', 'application/pdf');
        $x->writeAttribute('name', 'dopis' . ($i + 1) . '.pdf');
        $x->writeElement('dataSoubor', base64_encode($pdf));
        $x->endElement();
    }
    $x->endElement();
    $x->endElement();
    return $x->outputMemory();
}
/**
 * Odpověď pošty => ['state' => sent|failed|unsure|later, 'order', 'tracking', 'date', 'error'].
 * later = pošta teď nepřijímá (přihlášení, příliš mnoho spojení): dopis zůstane ve frontě a běh se zastaví.
 */
function dopis_parse_response(int $status, string $body): array
{
    $out = ['state' => 'unsure', 'order' => '', 'tracking' => '', 'date' => '', 'error' => 'Pošta neodpověděla. Dopis ověříme a případně pošleme znovu, dvakrát neodejde.'];
    $xml = $body !== '' ? @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) : false;
    if ($status === 429 || $status === 403) {
        return ['state' => 'later', 'error' => $status === 403 ? 'Pošta odmítla přihlášení služby.' : 'Pošta má teď příliš mnoho požadavků.'] + $out;
    }
    if (!$xml || $status === 0 || $status >= 500) {
        return $out;
    }
    $codes = [];
    $texts = [];
    foreach ($xml->xpath('//chyby//chyba') ?: [] as $c) {
        $codes[] = (int) $c['kod'];
        $texts[] = trim((string) $c->popis);
    }
    $order = trim((string) $xml->kod_objednavky);
    if ($order !== '' && ((string) $xml->chyby['stav'] === '0' || in_array(-35, $codes, true))) {
        $d = trim((string) $xml->datum_podani);
        return ['state' => 'sent', 'order' => mb_substr($order, 0, 40), 'tracking' => mb_substr(trim((string) $xml->podaci_cislo), 0, 30), 'date' => valid_date($d) ? $d : date('Y-m-d'), 'error' => ''];
    }
    if (array_intersect($codes, [-8, -19])) {
        return ['state' => 'later', 'error' => in_array(-8, $codes, true) ? 'Pošta odmítla přihlášení služby.' : 'Pošta má teď příliš mnoho požadavků.'] + $out;
    }
    if ($codes) {
        return ['state' => 'failed', 'error' => mb_substr('Pošta dopis odmítla: ' . implode('; ', array_filter($texts)), 0, 250)] + $out;
    }
    return $out;
}
/** Předá jeden dopis poště (nebo jen zapíše do záznamu). Vrací výsledek jako dopis_parse_response(). */
function dopis_transmit(array $l): array
{
    $pdfs = [];
    foreach (json_decode((string) $l['files'], true) ?: [] as $f) {
        $pdf = @file_get_contents(UPLOAD_DIR . '/' . basename((string) $f));
        if ($pdf === false) {
            return ['state' => 'failed', 'order' => '', 'tracking' => '', 'date' => '', 'error' => 'Soubor dopisu na webu chybí.'];
        }
        $pdfs[] = $pdf;
    }
    if ($l['provider'] === 'log') {
        @file_put_contents(STORAGE_DIR . '/dopisy-log.jsonl', json_encode(['at' => date('Y-m-d H:i:s'), 'letter' => (int) $l['id'], 'type' => $l['type'], 'sheets' => (int) $l['sheets']]) . "\n", FILE_APPEND | LOCK_EX);
        return ['state' => 'sent', 'order' => 'zkouska-' . $l['id'], 'tracking' => '', 'date' => date('Y-m-d'), 'error' => ''];
    }
    $c = dopis_config();
    $b = '----svj' . bin2hex(random_bytes(12));
    $body = '';
    foreach (['user' => $c['user'], 'password' => $c['password'], 'duplicita' => '1', 'http_status' => '1'] as $k => $v) {
        $body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    }
    $body .= "--$b\r\nContent-Disposition: form-data; name=\"soubor\"; filename=\"dopis-{$l['send_key']}.xml\"\r\nContent-Type: text/xml\r\n\r\n" . dopis_xml($l, dopis_sender(), $pdfs) . "\r\n--$b--\r\n";
    $r = (dopis_transport())('POST', $c['url'] . '/dopisonline/donApi.php', ["Content-Type: multipart/form-data; boundary=$b", 'Content-Length: ' . strlen($body)], $body, 60);
    return dopis_parse_response((int) $r['status'], (string) $r['body']);
}
/** Podací lístek doporučeného dopisu (PDF), nebo null. */
function dopis_receipt(array $l): ?string
{
    if ($l['provider'] !== 'posta' || $l['tracking'] === '' || !dopis_configured()) {
        return null;
    }
    $c = dopis_config();
    $r = (dopis_transport())('POST', $c['url'] . '/dopisonline/podlist.php', ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['user' => $c['user'], 'password' => $c['password'], 'podcislo' => $l['tracking'], 'typvystupu' => 'D']), 30);
    return $r['status'] === 200 && str_starts_with((string) $r['body'], '%PDF') ? $r['body'] : null;
}

// ---------- Cena ----------

function dopis_price_setting(string $key): int
{
    $v = function_exists('platform_enabled') && platform_enabled() ? (string) pset($key) : '';
    return ctype_digit($v) ? min(1000000, (int) $v) : DOPIS_PRICES[$key];
}
/** Cena dopisu v haléřích bez DPH. */
function dopis_price_h(string $type, int $sheets = 1): int
{
    return dopis_price_setting('dopis_price_' . $type . '_h') + max(0, $sheets - 1) * dopis_price_setting('dopis_price_list_h');
}

// ---------- Adresy ----------

/** „602 00 Brno“ => ['60200', 'Brno']; nerozpoznané PSČ => ['', celý text]. */
function dopis_split_city(string $s): array
{
    $s = trim((string) preg_replace('/\s+/u', ' ', $s));
    return preg_match('/^(\d{3}) ?(\d{2}),? +(\S.*)$/u', $s, $m) ? [$m[1] . $m[2], trim($m[3])] : ['', $s];
}
/**
 * Adresy vlastníků jednotky z evidence (units.owner_contact, každý vlastník na svém řádku: „Jméno: Ulice 1, 602 00 Brno“).
 * Stejná adresa se spojí do jednoho dopisu. Vždy vrátí aspoň jeden řádek, i neúplný: výbor ho doplní.
 * @return list<array{name: string, street: string, zip: string, city: string}>
 */
function dopis_unit_addresses(array $u): array
{
    $owner = trim((string) ($u['owner_note'] ?? ''));
    $rows = [];
    foreach (preg_split('/\R/u', trim((string) ($u['owner_contact'] ?? ''))) ?: [] as $line) {
        $line = trim($line);
        $name = '';
        if (preg_match('/^([^:\d]{2,120}):\s*(.+)$/u', $line, $m)) {
            [$name, $line] = [trim($m[1]), trim($m[2])];
        }
        [$street, $zip, $city] = acct_split_address($line);
        if ($zip === '') {
            continue;   // telefon, e-mail nebo neúplná adresa
        }
        if ($name === '' && preg_match('/^([^\d,]+(?:,[^\d,]+)*),\s*([^,]*\d[^,]*)$/u', $street, $m)) {
            [$name, $street] = [trim($m[1]), trim($m[2])];   // „Jan Vzorový, Zkušební 5, 602 00 Brno“
        }
        $k = mb_strtolower("$street|$zip|$city");
        if (isset($rows[$k])) {
            $rows[$k]['name'] = implode(', ', array_filter([$rows[$k]['name'], $name]));
        } else {
            $rows[$k] = ['name' => $name, 'street' => $street, 'zip' => $zip, 'city' => $city];
        }
    }
    $rows = array_values($rows) ?: [['name' => '', 'street' => '', 'zip' => '', 'city' => '']];
    if (count($rows) === 1 && $rows[0]['name'] === '') {
        $rows[0]['name'] = $owner;
    }
    return $rows;
}
/** Chyba v adrese pro obálku, nebo ''. */
function dopis_address_error(array $a): string
{
    return match (true) {
        trim($a['name']) === '' => 'chybí jméno',
        mb_strlen($a['name']) > 50 => 'jméno je delší než 50 znaků, zkraťte ho',
        trim($a['street']) === '' => 'chybí ulice a číslo',
        !preg_match('/\d/', $a['street']) => 'chybí číslo domu',
        mb_strlen($a['street']) > 45 => 'ulice je delší než 45 znaků, zkraťte ji',
        !preg_match('/^\d{5}$/', $a['zip']) || trim($a['city']) === '' => 'PSČ a obec zadejte jako „602 00 Brno“',
        mb_strlen($a['city']) > 50 => 'obec je delší než 50 znaků, zkraťte ji',
        default => '',
    };
}

// ---------- Obsah dopisu ----------

/** Počet stran PDF, nebo 0, když je soubor zamčený nebo ho nejde přečíst. */
function dopis_pdf_pages(string $pdf): int
{
    if (!str_starts_with($pdf, '%PDF') || preg_match('~/Encrypt\s+\d+\s+\d+\s+R~', $pdf)) {
        return 0;
    }
    $count = fn(string $s) => preg_match_all('~/Type\s*/Page(?![A-Za-z])~', $s);
    // Novější PDF mají popis stran ve zkomprimovaných proudech objektů.
    $plain = (string) preg_replace('~stream\r?\n.*?endstream~s', '', $pdf);
    $n = $count($plain);
    if (preg_match_all('~/Type\s*/ObjStm(?:(?!endobj).)*?stream\r?\n(.*?)\r?\n?endstream~s', $pdf, $m)) {
        foreach ($m[1] as $data) {
            $n += $count((string) (@gzuncompress($data, 20000000) ?: ''));
        }
    }
    return $n;
}
/** Text pozvánky pro papír: bez odkazů a tlačítek, které na papíře nefungují. */
function dopis_invite_body(array $ev): string
{
    $id = (int) $ev['id'];
    $out = "Dobrý den,\n\nvýbor společenství Vás zve na shromáždění.\n\nKdy: " . weekday_name((int) date('w', strtotime((string) $ev['event_date']))) . ' ' . cz_date((string) $ev['event_date'], true)
        . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '') . "\nKde: " . ($ev['place'] !== '' ? $ev['place'] : '[doplnit místo]') . ($ev['note'] !== '' ? "\n" . $ev['note'] : '');
    $h = function_exists('hybrid_remote') ? hybrid_remote($id) : null;
    if ($h) {
        $out .= "\n\n" . ($h['form'] === 'online' ? 'Shromáždění proběhne online.' : 'Shromáždění proběhne na místě i online.') . ' Pro účast online potřebujete přístup na web společenství. Řekněte si o něj výboru.';
    }
    $points = assembly_points($id);
    $out .= "\n\nProgram:\n" . ($points ? assembly_points_text($points) : '[doplnit program]');
    $out .= "\n\n" . (svolani_docs($id) ? 'Podklady k programu Vám na požádání předá výbor. Po přihlášení jsou i na webu ' . preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/')) . '.' : 'S dotazy k programu se obraťte na výbor.');
    return $out . "\n\nPokud nemůžete přijít, můžete se nechat zastoupit na základě písemné plné moci.";
}
/** Dopis společenství jako PDF. */
function dopis_letter_pdf(string $title, string $body, ?string $date = null): PdfDoc
{
    $s = dopis_sender();
    $pdf = new PdfDoc($title, $s['name']);
    [$L, $R] = [62.0, PdfDoc::W - 62.0];
    $pdf->text($L, 70, (string) site('full'), 11, true);
    $pdf->text($L, 85, trim($s['street'] . ($s['zip'] !== '' ? ', ' . substr($s['zip'], 0, 3) . ' ' . substr($s['zip'], 3) . ' ' . $s['city'] : '')) . (setting('ico') !== '' ? ' · IČO ' . setting('ico') : ''), 9);
    $pdf->line($L, 96, $R, 96);
    $pdf->text($R, 120, cz_date($date ?? date('Y-m-d')), 10, false, 'r');
    $y = 152.0;
    foreach (PdfDoc::wrap($title, $R - $L, 14, true) as $l) {
        $pdf->text($L, $y, $l, 14, true);
        $y += 19;
    }
    $y += 10;
    foreach (preg_split('/\R/u', trim(str_replace('**', '', $body))) as $par) {
        if (trim($par) === '') {
            $y += 8;
            continue;
        }
        $li = preg_match('/^\s*[-•*]\s+(.*)$/u', $par, $m) === 1;
        foreach (PdfDoc::wrap($li ? $m[1] : $par, $R - $L - ($li ? 14 : 0), 10.5) as $i => $l) {
            if ($y > PdfDoc::H - 70) {
                $pdf->addPage();
                $y = 70.0;
            }
            if ($li && $i === 0) {
                $pdf->text($L, $y, '•', 10.5);
            }
            $pdf->text($L + ($li ? 14 : 0), $y, $l, 10.5);
            $y += 15.5;
        }
    }
    if ($y > PdfDoc::H - 100) {
        $pdf->addPage();
        $y = 60.0;
    }
    $pdf->text($L, $y + 26, 'Výbor, ' . site('full'), 10.5, true);
    return $pdf;
}

// ---------- Komu a co ----------

/**
 * Podklad pro výběr: co se posílá a komu. $kind = 'pozvanka' (termín) | 'vyuctovani' (vyúčtování). null = neexistuje.
 * rows: [['key' => 'jednotka-pořadí', 'unit' => [...], 'noemail' => bool, 'sent' => poslední dopis|null, 'files' => [...], 'sheets', 'problem' => text] + adresa]
 */
function dopisy_source(string $kind, int $refId, bool $all = false): ?array
{
    dopisy_ready();
    $files = [];
    if ($kind === 'pozvanka') {
        $ev = one('SELECT * FROM events WHERE id = ?', [$refId]);
        if (!$ev || !assembly_is($ev)) {
            return null;
        }
        $src = ['subject' => mb_substr('Pozvánka: ' . $ev['title'], 0, 200), 'back' => '/admin/shromazdeni/' . $refId . '#svolani', 'body' => dopis_invite_body($ev), 'type' => 'obyc', 'event' => $ev,
            'closed' => (string) $ev['event_date'] <= date('Y-m-d') ? 'Shromáždění už proběhlo nebo je dnes. Pozvánku dopisem už poslat nejde.' : ''];
        $units = all_units();
        $missing = array_flip(array_map('intval', array_column(assembly_invite_reach($ev)['missing'], 'id')));
    } elseif ($kind === 'vyuctovani') {
        $s = modf_settlement($refId);
        if (!$s) {
            return null;
        }
        foreach (modf_items($refId) as $it) {
            if ((int) $it['unit_id'] > 0 && $it['filename'] !== '') {
                $files[(int) $it['unit_id']][] = (string) $it['filename'];
            }
        }
        $src = ['subject' => mb_substr((string) $s['title'], 0, 200), 'back' => '/admin/vyuctovani/' . $refId, 'body' => null, 'type' => 'dop', 'event' => null,
            'closed' => $s['published_at'] === '' ? 'Vyúčtování nejdřív zveřejněte. Potom ho pošlete dopisem vlastníkům bez e-mailu.' : ''];
        $units = array_values(array_filter(all_units(), fn($u) => isset($files[(int) $u['id']])));
        $missing = array_flip(array_map('intval', array_column(rcpt_units_without_email('owners', ''), 'id')));
    } else {
        return null;
    }
    $sent = dopisy_by_unit($kind, $refId);
    $rows = [];
    foreach ($units as $u) {
        $uid = (int) $u['id'];
        if (!$all && !isset($missing[$uid])) {
            continue;
        }
        $sheets = 1;
        $problem = '';
        if ($kind === 'vyuctovani') {
            $sheets = 0;
            foreach ($files[$uid] as $f) {
                $n = dopis_pdf_pages((string) @file_get_contents(UPLOAD_DIR . '/' . basename($f)));
                $problem = $n === 0 ? 'soubor PDF nejde přečíst nebo je zamčený, vytiskněte ho' : $problem;
                $sheets += (int) ceil($n / 2);
            }
            $problem = $problem === '' && $sheets > DOPIS_MAX_SHEETS ? 'má ' . $sheets . ' listů, dopisem jde poslat nejvýš ' . DOPIS_MAX_SHEETS : $problem;
        }
        foreach (dopis_unit_addresses($u) as $i => $a) {
            $rows[$uid . '-' . $i] = ['key' => $uid . '-' . $i, 'unit' => $u, 'noemail' => isset($missing[$uid]), 'sent' => $sent[$uid] ?? null, 'files' => $files[$uid] ?? [], 'sheets' => $sheets, 'problem' => $problem] + $a;
        }
    }
    return $src + ['kind' => $kind, 'ref' => $refId, 'rows' => $rows, 'units' => count($units), 'missing' => count($missing)];
}
/** Poslední platný dopis každé jednotky k dané věci: [unit_id => dopis]. */
function dopisy_by_unit(string $kind, int $refId): array
{
    dopisy_ready();
    $out = [];
    foreach (all("SELECT * FROM letters WHERE kind = ? AND ref_id = ? AND status NOT IN ('failed','cancelled') ORDER BY id", [$kind, $refId]) as $l) {
        $out[(int) $l['unit_id']] = $l;
    }
    return $out;
}
/**
 * Návrh z formuláře: vybraní adresáti s opravenou adresou, typ, text a cena. Nic neukládá.
 * Vrací [chyby, návrh]. Jednotky a soubory se berou z $src, z formuláře jen adresa.
 */
function dopisy_draft(array $src, array $in): array
{
    $errors = [];
    $type = is_string($in['type'] ?? null) && isset(DOPIS_TYPES[$in['type']]) ? $in['type'] : $src['type'];
    if ($src['closed'] !== '') {
        $errors[] = $src['closed'];
    }
    if (empty($in['konec'])) {
        $errors[] = 'Formulář nedorazil celý, protože je v něm příliš mnoho jednotek. Vraťte se ke zobrazení jen vlastníků bez e-mailu.';
    }
    $s = dopis_sender();
    if (dopis_address_error($s) !== '') {
        $errors[] = 'V Nastavení doplňte adresu společenství ve tvaru „Zahradní 12, 602 00 Brno“. Vytiskne se na obálku jako odesílatel.';
    }
    $body = $src['body'] === null ? null : trim(str_replace("\r\n", "\n", mb_substr(is_string($in['body'] ?? null) ? $in['body'] : '', 0, 12000)));
    $bodySheets = 0;
    if ($body !== null) {
        if ($body === '' || str_contains($body, '[doplnit')) {
            $errors[] = $body === '' ? 'Text dopisu je prázdný.' : 'V textu dopisu zůstalo místo označené [doplnit …]. Doplňte ho.';
        }
        $bodySheets = (int) ceil(dopis_letter_pdf($src['subject'], $body)->pageCount() / 2);
        if ($bodySheets > DOPIS_MAX_SHEETS) {
            $errors[] = 'Dopis má ' . $bodySheets . ' listů, poslat jde nejvýš ' . DOPIS_MAX_SHEETS . '. Zkraťte text.';
        }
    }
    $letters = [];
    foreach ((array) ($in['r'] ?? []) as $key => $r) {
        $row = $src['rows'][$key] ?? null;
        if (!$row || !is_array($r) || empty($r['on'])) {
            continue;
        }
        $f = fn(string $k) => trim((string) preg_replace('/\s+/u', ' ', is_string($r[$k] ?? null) ? mb_scrub($r[$k]) : ''));
        [$zip, $city] = dopis_split_city($f('city'));
        $a = ['name' => $f('name'), 'street' => $f('street'), 'zip' => $zip, 'city' => $city];
        $err = $row['problem'] !== '' ? $row['problem'] : dopis_address_error($a);
        if ($err !== '') {
            $errors[] = unit_name($row['unit']) . ': ' . $err . '.';
        }
        $sheets = $body === null ? $row['sheets'] : $bodySheets;
        $letters[] = $a + ['unit_id' => (int) $row['unit']['id'], 'unit' => unit_name($row['unit']), 'files' => $row['files'], 'sheets' => $sheets, 'price_h' => dopis_price_h($type, $sheets)];
    }
    if (!$letters) {
        $errors[] = 'Vyberte aspoň jednoho adresáta.';
    }
    return [$errors, ['kind' => $src['kind'], 'ref' => $src['ref'], 'subject' => $src['subject'], 'type' => $type, 'body' => $body, 'letters' => $letters, 'total_h' => array_sum(array_column($letters, 'price_h'))]];
}

// ---------- Odeslání ----------

/** Zaplatí a zařadí dopisy z návrhu (všechny, nebo žádný). Vrací text chyby, nebo null. */
function dopisy_queue(array $d, int $userId): ?string
{
    dopisy_ready();
    if (!dopis_service_ready()) {
        return 'Služba pro odesílání dopisů zatím není nastavená.';
    }
    $managed = function_exists('credit_managed') && credit_managed();
    $refs = array_map(fn() => 'dopis:' . bin2hex(random_bytes(8)), $d['letters']);
    if ($managed && !credit_tx(function () use ($d, $refs): bool {
        foreach ($d['letters'] as $i => $l) {
            if (!credit_charge(TENANT, (int) $l['price_h'], 'dopis', 'dopis ' . $l['unit'] . ' · ' . $d['subject'], $refs[$i], 1)) {
                return false;
            }
        }
        return true;
    })) {
        return 'Kredit služeb na tyto dopisy nestačí. Nic se neodeslalo.';
    }
    $file = null;
    try {
        if ($d['body'] !== null) {
            $file = bin2hex(random_bytes(16)) . '.pdf';
            if (file_put_contents(UPLOAD_DIR . '/' . $file, dopis_letter_pdf($d['subject'], $d['body'])->output()) === false) {
                throw new RuntimeException('Dopis se nepodařilo uložit.');
            }
        }
        db()->beginTransaction();
        foreach ($d['letters'] as $i => $l) {
            q('INSERT INTO letters (kind, ref_id, unit_id, subject, name, street, zip, city, type, sheets, price_h, files, status, provider, send_key, credit_ref, created_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$d['kind'], $d['ref'], $l['unit_id'], $d['subject'], $l['name'], $l['street'], $l['zip'], $l['city'], $d['type'], $l['sheets'], $l['price_h'],
                    json_encode($file !== null ? [$file] : array_values($l['files'])), 'queued', dopis_provider(), bin2hex(random_bytes(16)), $managed ? $refs[$i] : '', date('Y-m-d H:i:s'), $userId]);
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        if ($file !== null) {
            @unlink(UPLOAD_DIR . '/' . $file);
        }
        foreach ($managed ? $refs : [] as $ref) {
            credit_reverse(TENANT, $ref, 'vráceno, dopis se nezařadil');
        }
        error_log('SVJ web, dopisy: ' . $e->getMessage());
        return 'Dopisy se nepodařilo připravit. Kredit jsme vrátili, zkuste to prosím znovu.';
    }
    return null;
}
/** Odešle čekající a nejisté dopisy, dokud stačí čas. Vrací ['sent', 'failed', 'left', 'error']. */
function dopisy_run(float $seconds = 20.0): array
{
    dopisy_ready();
    $out = ['sent' => 0, 'failed' => 0, 'left' => 0, 'error' => ''];
    $end = microtime(true) + $seconds;
    $silent = 0;
    // Přerušený běh (dopis zůstal „odesílá se“): výsledek neznáme, ověří se stejným názvem souboru.
    q("UPDATE letters SET status = 'unsure' WHERE status = 'sending' AND claimed_at < ?", [date('Y-m-d H:i:s', time() - 300)]);
    foreach (all("SELECT * FROM letters WHERE status IN ('queued','unsure') ORDER BY id") as $l) {
        if (microtime(true) > $end) {
            break;
        }
        // Zabrat dopis: dva souběžné běhy nesmí poslat tentýž.
        if (q("UPDATE letters SET status = 'sending', claimed_at = ? WHERE id = ? AND status = ?", [date('Y-m-d H:i:s'), $l['id'], $l['status']])->rowCount() !== 1) {
            continue;
        }
        try {
            $r = dopis_transmit($l);
        } catch (Throwable $e) {
            error_log('SVJ web, dopis ' . $l['id'] . ': ' . $e->getMessage());
            $r = dopis_parse_response(0, '');
        }
        $status = $r['state'] === 'later' ? $l['status'] : $r['state'];
        q('UPDATE letters SET status = ?, order_code = ?, tracking = ?, posted_on = ?, error = ? WHERE id = ?', [$status, $r['order'], $r['tracking'], $r['date'], $r['error'], $l['id']]);
        if ($r['state'] === 'sent') {
            $out['sent']++;
        } elseif ($r['state'] === 'failed') {
            $out['failed']++;
            $out['error'] = $r['error'];
            dopis_refund($l, 'vráceno, dopis neodešel');
        } else {
            $out['error'] = $r['error'];
            if ($r['state'] === 'later' || ++$silent >= 2) {
                break;   // pošta neodpovídá nebo nepřijímá: další pokusy by dopadly stejně
            }
        }
    }
    $out['left'] = dopisy_waiting();
    return $out;
}
function dopisy_waiting(): int
{
    dopisy_ready();
    return (int) val("SELECT COUNT(*) FROM letters WHERE status IN ('queued','sending','unsure')");
}
function dopis_refund(array $l, string $note): void
{
    if ($l['credit_ref'] !== '' && function_exists('credit_managed') && credit_managed()) {
        credit_reverse(TENANT, (string) $l['credit_ref'], $note . ': ' . $l['subject']);
    }
}
/** Zruší dopis, který ještě nešel poště, a vrátí kredit. */
function dopis_cancel(int $id): bool
{
    dopisy_ready();
    $l = one('SELECT * FROM letters WHERE id = ?', [$id]);
    if (!$l || q("UPDATE letters SET status = 'cancelled' WHERE id = ? AND status = 'queued'", [$id])->rowCount() !== 1) {
        return false;
    }
    dopis_refund($l, 'vráceno, dopis zrušen');
    return true;
}
/** Denní úloha domu: dokončí odesílání a smaže staré záznamy i s texty dopisů. */
function dopisy_daily(): void
{
    if (!(bool) setting('dopisy_used')) {
        return;   // dům dopisy neposílá, tabulku kvůli úloze nezakládat
    }
    dopisy_ready();
    if (dopis_service_ready()) {
        dopisy_run(60.0);
    }
    $before = date('Y-m-d H:i:s', strtotime('-' . DOPIS_KEEP_MONTHS . ' months'));
    $old = all("SELECT kind, files FROM letters WHERE created_at < ?", [$before]);
    if (!$old) {
        return;
    }
    q('DELETE FROM letters WHERE created_at < ?', [$before]);
    foreach ($old as $l) {
        if ($l['kind'] !== 'pozvanka') {
            continue;   // soubory vyúčtování patří vyúčtování
        }
        foreach (json_decode((string) $l['files'], true) ?: [] as $f) {
            if (!(int) val('SELECT COUNT(*) FROM letters WHERE files LIKE ?', ['%' . $f . '%'])) {
                @unlink(UPLOAD_DIR . '/' . basename((string) $f));
            }
        }
    }
}
/** Věta o dopisech k dané věci: „Dopisem 28. 12. 2026: 3 jednotky“ ('' = žádný). */
function dopisy_summary(string $kind, int $refId): string
{
    $by = array_filter(dopisy_by_unit($kind, $refId), fn($l) => $l['status'] === 'sent');
    if (!$by) {
        return '';
    }
    return 'Dopisem předáno poště ' . cz_date(max(array_column($by, 'posted_on'))) . ' – ' . cz_plural(count($by), 'jednotka', 'jednotky', 'jednotek') . '. ';
}
