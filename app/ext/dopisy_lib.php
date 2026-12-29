<?php
declare(strict_types=1);

/*
 * Papírové dopisy vlastníkům (funkce 'dopisy', výchozí stav vypnuto) přes DopisOnline České pošty: pošta dopis vytiskne,
 * vloží do obálky a doručí. Dům je posílá u pozvánky na shromáždění, u vyúčtování nebo jako vlastní dopis vlastníkům bez e-mailu.
 * V jedné obálce může být text z webu, vlastní PDF výboru, plná moc a u pozvánky i vyúčtování jednotky.
 *
 * - Postup: výběr adresátů → kontrola adres a cena (návrh v relaci) → potvrzení. Potvrzené dopisy jsou v tabulce letters
 *   se stavem queued a zaplacené; dopisy_run() je odešle, co nestihne, dokončí tlačítko „Dokončit odeslání“ nebo denní úloha.
 * - Placení: z kreditu služeb (druh 'dopis', cena podle typu a počtu listů). Odmítnutý nebo zrušený dopis se do kreditu vrací.
 * - Nejistý výsledek (výpadek spojení, chyba 500): dopis zůstane 'unsure' a pošle se znovu se STEJNÝM názvem souboru a duplicita=1.
 *   Pošta zdvojenou zásilku nepřijme a vrátí údaje té první (kód -35), takže dopis neodejde dvakrát.
 * - Zkušební prostředí a ukázkový dům nic neposílají: dopis se jen zapíše do storage/dopisy-log.jsonl.
 *
 * Kam dopis poslat: app/ext/adresy_lib.php. Jestli doporučený dopis došel: app/ext/dopisy_stav_lib.php.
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
/** Nejvíc listů v dopise: víc se nevejde do běžné obálky (C5/6) ani do 50 g. Tiskne se oboustranně, každý soubor začíná na novém listu. */
const DOPIS_MAX_SHEETS = 8;
/** Nejvíc vlastních PDF v jednom dopise. */
const DOPIS_MAX_FILES = 5;
/** Předlohy vlastního dopisu: klíč => [název, předmět, text]. */
const DOPIS_TEMPLATES = [
    'odecty' => ['Odečty měřičů', 'Oznámení o odečtu měřičů', "Dobrý den,\n\ndne [doplnit datum a čas] proběhne odečet měřičů v bytech.\n\nZpřístupněte prosím v tuto dobu svůj byt. Když nemůžete být doma, domluvte si náhradní termín: [doplnit jméno a telefon]."],
    'revize' => ['Revize v bytech', 'Oznámení o revizi', "Dobrý den,\n\ndne [doplnit datum a čas] proběhne v domě [doplnit, čeho se revize týká].\n\nTechnik potřebuje přístup do Vašeho bytu. Když nemůžete být doma, domluvte si náhradní termín: [doplnit jméno a telefon]."],
    'odstavka' => ['Odstávka vody, tepla nebo elektřiny', 'Oznámení o odstávce', "Dobrý den,\n\ndne [doplnit datum a čas od do] nepoteče v domě [doplnit].\n\nDůvod: [doplnit].\n\nS dotazy se obraťte na výbor: [doplnit jméno a telefon]."],
    'kontakt' => ['Žádost o e-mail', 'Žádost o kontakt', "Dobrý den,\n\nna webu našeho domu najdete dokumenty, termíny i vyúčtování. Přístup Vám zřídíme, když nám dáte svůj e-mail.\n\nNapište ho prosím výboru: [doplnit e-mail a telefon].\n\nPokud e-mail nepoužíváte, budeme Vám důležité zprávy dál posílat poštou."],
];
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
    adr_ready($pdo);
    if ($mysql ? $pdo->query("SHOW TABLES LIKE 'letters'")->fetch() : $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'letters'")->fetch()) {
        dopis_track_columns($pdo, $mysql);
        return;
    }
    $s = fn(int $n) => $mysql ? "VARCHAR($n) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec('CREATE TABLE letters (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT')
        . ", kind {$s(20)}, ref_id $int NOT NULL DEFAULT 0, unit_id $int NOT NULL DEFAULT 0, subject {$s(200)}, name {$s(50)}, street {$s(45)}, zip {$s(5)}, city {$s(50)},"
        . " type {$s(8)}, sheets $int NOT NULL DEFAULT 1, price_h $int NOT NULL DEFAULT 0, files {$s(2000)}, status {$s(12)}, provider {$s(12)}, send_key {$s(40)}, credit_ref {$s(40)}, settlement_id $int NOT NULL DEFAULT 0,"
        . " order_code {$s(40)}, tracking {$s(30)}, posted_on {$s(10)}, error {$s(255)}, claimed_at {$s(19)}, created_at {$s(19)}, created_by $int NOT NULL DEFAULT 0)"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    $pdo->exec('CREATE INDEX letters_ref ON letters (kind, ref_id)');
    dopis_track_columns($pdo, $mysql);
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
        'adrosloveni' => '', 'adrfirma' => $l['company'] ?? '', 'adrosoba' => $l['name'], 'adrulice' => $l['street'], 'adrcp' => '', 'adrco' => '', 'adrobec' => $l['city'], 'adr_cast_obce' => '', 'adrpsc' => $l['zip'],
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
 * Odpověď pošty => ['state' => sent|failed|unsure|later, 'order', 'tracking', 'date', 'error', u přijatého i 'cost' = cena pošty v haléřích s DPH].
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
        return ['state' => 'sent', 'order' => mb_substr($order, 0, 40), 'tracking' => mb_substr(trim((string) $xml->podaci_cislo), 0, 30), 'date' => valid_date($d) ? $d : date('Y-m-d'), 'error' => '', 'cost' => dopis_cost_parse((string) $xml->cena)];
    }
    if (array_intersect($codes, [-8, -19])) {
        return ['state' => 'later', 'error' => in_array(-8, $codes, true) ? 'Pošta odmítla přihlášení služby.' : 'Pošta má teď příliš mnoho požadavků.'] + $out;
    }
    if ($codes) {
        return ['state' => 'failed', 'error' => mb_substr('Pošta dopis odmítla: ' . implode('; ', array_filter($texts)), 0, 250)] + $out;
    }
    return $out;
}
/** Předá jeden dopis poště (nebo jen zapíše do záznamu). $sender: jiný odesílatel než dům (dopisy provozovatele). Vrací výsledek jako dopis_parse_response(). */
function dopis_transmit(array $l, ?array $sender = null): array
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
    $body .= "--$b\r\nContent-Disposition: form-data; name=\"soubor\"; filename=\"dopis-{$l['send_key']}.xml\"\r\nContent-Type: text/xml\r\n\r\n" . dopis_xml($l, $sender ?? dopis_sender(), $pdfs) . "\r\n--$b--\r\n";
    $r = (dopis_transport())('POST', $c['url'] . '/dopisonline/donApi.php', ["Content-Type: multipart/form-data; boundary=$b", 'Content-Length: ' . strlen($body)], $body, 60);
    $out = dopis_parse_response((int) $r['status'], (string) $r['body']);
    if ($out['state'] === 'sent' && !str_contains($c['url'], '.test.')) {   // zkušební prostředí pošty vrací staré ceny
        try {
            dopis_cost_note((string) $l['type'], (int) $l['sheets'], $out['cost'], $out['date']);
        } catch (Throwable $e) {
            error_log('SVJ web, cena dopisu: ' . $e->getMessage());   // dopis odešel, hlídání ceny ho nesmí shodit
        }
    }
    return $out;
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
/** Proč PDF nejde poslat dopisem ('' = jde). */
function dopis_pdf_error(string $pdf): string
{
    if (dopis_pdf_pages($pdf) === 0) {
        return 'není PDF, které jde přečíst, nebo je zamčené heslem';
    }
    // Pošta tiskne jen A4. Rozměr ve zkomprimované části PDF nevidíme, takový soubor posoudí pošta a odmítnutý dopis se vrátí do kreditu.
    preg_match_all('~/MediaBox\s*\[\s*(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s*\]~', $pdf, $m, PREG_SET_ORDER);
    foreach ($m as [, $x1, $y1, $x2, $y2]) {
        $side = [abs((float) $x2 - (float) $x1), abs((float) $y2 - (float) $y1)];
        sort($side);
        if (abs($side[0] - 595) > 12 || abs($side[1] - 842) > 12) {
            return 'nemá stránky velikosti A4';
        }
    }
    return '';
}
/** Prázdná plná moc na dané shromáždění, jeden list. Znění jako app/views/proxy_print.php. */
function dopis_proxy_pdf(array $ev): PdfDoc
{
    $pdf = new PdfDoc('Plná moc', (string) site('full'));
    [$L, $R] = [62.0, PdfDoc::W - 62.0];
    $dots = fn(int $n) => str_repeat('.', $n);
    $pdf->text(PdfDoc::W / 2, 90, 'Plná moc', 18, true, 'c');
    $y = 140.0;
    foreach (['Já, níže podepsaný(á) ' . $dots(70) . ',', 'vlastník jednotky ' . $dots(30) . ' v domě ' . setting('address') . ',', '', 'zmocňuji', '',
        'pana / paní ' . $dots(80) . ',', 'datum narození ' . $dots(30) . ', bytem ' . $dots(70) . ',', '',
        'aby mě zastupoval(a) na shromáždění ' . site('full') . ', které se koná dne ' . cz_date((string) $ev['event_date'], true) . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '') . ($ev['place'] !== '' ? ', ' . $ev['place'] : '')
            . ', a aby za mě hlasoval(a) o všech bodech programu.', '', '', 'V ' . $dots(30) . ' dne ' . $dots(24)] as $par) {
        foreach ($par === '' ? [''] : PdfDoc::wrap($par, $R - $L, 11) as $l) {
            $par === 'zmocňuji' ? $pdf->text(PdfDoc::W / 2, $y, $l, 12, true, 'c') : $pdf->text($L, $y, $l, 11);
            $y += 20;
        }
    }
    $y += 60;
    foreach ([[$L, 'podpis zmocnitele (vlastníka)'], [$L + 250, 'zmocnění přijímám, podpis zmocněnce']] as [$x, $what]) {
        $pdf->text($x, $y, $dots(52), 11);
        $pdf->text($x, $y + 16, $what, 9);
    }
    $y += 60;
    foreach (PdfDoc::wrap('U jednotky ve spoluvlastnictví nebo ve společném jmění manželů podepisují všichni spoluvlastníci, případně jejich společný zástupce. Další požadavky mohou být ve stanovách.', $R - $L, 9) as $l) {
        $pdf->text($L, $y, $l, 9, false, 'l', '#616e7c');
        $y += 13;
    }
    return $pdf;
}
/** List do obálky: vlastník napíše, kam mu dopisy posílat, a vrátí ho výboru. */
function dopis_question_pdf(): PdfDoc
{
    $s = dopis_sender();
    $pdf = new PdfDoc('Kam Vám máme posílat dopisy?', (string) site('full'));
    [$L, $R] = [62.0, PdfDoc::W - 62.0];
    $dots = fn(int $n) => str_repeat('.', $n);
    $pdf->text($L, 80, 'Kam Vám máme posílat dopisy?', 16, true);
    $y = 112.0;
    foreach (['Tento dopis jsme poslali na adresu, kterou má společenství v evidenci. Pokud chcete další dopisy dostávat jinam, vyplňte ji prosím a list vraťte výboru. Když Vám adresa vyhovuje, nemusíte dělat nic.', '',
        'Jméno a příjmení: ' . $dots(86), '', 'Číslo jednotky: ' . $dots(40), '', 'Dopisy mi posílejte na adresu:', '', 'Ulice a číslo: ' . $dots(92), '', 'PSČ a obec: ' . $dots(94), '',
        'E-mail, pokud chcete zprávy dostávat i na web (nepovinné): ' . $dots(44), '', '', 'Datum: ' . $dots(30) . '        Podpis: ' . $dots(50)] as $par) {
        foreach ($par === '' ? [''] : PdfDoc::wrap($par, $R - $L, 11) as $l) {
            $pdf->text($L, $y, $l, 11);
            $y += $par === '' ? 12 : 18;
        }
    }
    $y += 34;
    foreach (['List vraťte do schránky výboru nebo pošlete na adresu: ' . $s['name'] . ', ' . adr_text($s) . '.',
        'Pokud máte účet na webu ' . preg_replace('~^https?://~', '', rtrim(absolute_url('/'), '/')) . ', adresu zadáte sami v části Můj účet.', 'Údaje použije společenství jen k doručování písemností a ke kontaktu s Vámi.'] as $par) {
        foreach (PdfDoc::wrap($par, $R - $L, 9.5) as $l) {
            $pdf->text($L, $y, $l, 9.5, false, 'l', '#616e7c');
            $y += 14;
        }
    }
    return $pdf;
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
 * Podklad pro výběr: co se posílá a komu. $kind = 'pozvanka' (termín) | 'vyuctovani' (vyúčtování) | 'vlastni' (cokoli, $refId 0). null = neexistuje.
 * rows: [['key' => 'jednotka-pořadí', 'unit' => [...], 'noemail' => bool, 'sent' => poslední dopis|null, 'files' => [...], 'sheets', 'problem' => text] + řádek adr_rows (jméno, předvybraná adresa a další možnosti)]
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
        $files = dopis_settlement_files($refId);
        $src = ['subject' => mb_substr((string) $s['title'], 0, 200), 'back' => '/admin/vyuctovani/' . $refId, 'body' => null, 'type' => 'dop', 'event' => null,
            'closed' => $s['published_at'] === '' ? 'Vyúčtování nejdřív zveřejněte. Potom ho pošlete dopisem vlastníkům bez e-mailu.' : ''];
        $units = array_values(array_filter(all_units(), fn($u) => isset($files[(int) $u['id']])));
        $missing = array_flip(array_map('intval', array_column(rcpt_units_without_email('owners', ''), 'id')));
    } elseif ($kind === 'vlastni' && $refId === 0) {
        $src = ['subject' => '', 'back' => '/admin/dopisy', 'body' => '', 'type' => 'obyc', 'event' => null, 'closed' => ''];
        $units = all_units();
        $missing = array_flip(array_map('intval', array_column(rcpt_units_without_email('owners', ''), 'id')));
    } else {
        return null;
    }
    $sent = $kind === 'vlastni' ? [] : dopisy_by_unit($kind, $refId);
    $rows = [];
    $adr = adr_context();
    foreach ($units as $u) {
        $uid = (int) $u['id'];
        if (!$all && !isset($missing[$uid])) {
            continue;
        }
        $f = $files[$uid] ?? ['files' => [], 'sheets' => 0, 'problem' => ''];
        foreach (adr_rows($u, $adr) as $i => $a) {
            $rows[$uid . '-' . $i] = ['key' => $uid . '-' . $i, 'unit' => $u, 'noemail' => isset($missing[$uid]), 'sent' => $sent[$uid] ?? null, 'files' => $f['files'], 'sheets' => $f['sheets'], 'problem' => $f['problem']] + $a;
        }
    }
    return $src + ['kind' => $kind, 'ref' => $refId, 'rows' => $rows, 'units' => count($units), 'missing' => count($missing)];
}
/** Soubory vyúčtování podle jednotek: [unit_id => ['files' => [...], 'sheets' => n, 'problem' => text]]. */
function dopis_settlement_files(int $id): array
{
    $out = [];
    foreach (modf_items($id) as $it) {
        $uid = (int) $it['unit_id'];
        if ($uid <= 0 || $it['filename'] === '') {
            continue;
        }
        $out[$uid] ??= ['files' => [], 'sheets' => 0, 'problem' => ''];
        $n = dopis_pdf_pages((string) @file_get_contents(UPLOAD_DIR . '/' . basename((string) $it['filename'])));
        $out[$uid]['files'][] = (string) $it['filename'];
        $out[$uid]['sheets'] += (int) ceil($n / 2);
        $out[$uid]['problem'] = $n === 0 ? 'soubor PDF nejde přečíst nebo je zamčený, vytiskněte ho' : $out[$uid]['problem'];
    }
    foreach ($out as $uid => $f) {
        if ($f['problem'] === '' && $f['sheets'] > DOPIS_MAX_SHEETS) {
            $out[$uid]['problem'] = 'vyúčtování má ' . $f['sheets'] . ' listů, dopisem jde poslat nejvýš ' . DOPIS_MAX_SHEETS;
        }
    }
    return $out;
}
/** Zveřejněná vyúčtování, která jde přiložit k pozvánce (nejnovější tři). */
function dopis_settlement_choices(): array
{
    return array_slice(array_values(array_filter(modf_settlements(), fn($s) => $s['published_at'] !== '' && (int) $s['units'] > 0)), 0, 3);
}
/** Uloží nahrané vlastní PDF. Vrací text chyby, nebo ['file', 'name', 'sheets']. */
function dopis_attachment_store(string $tmp, string $orig, ?callable $move = null): string|array
{
    $orig = mb_substr(basename(mb_scrub($orig)), 0, 120);
    if (strtolower(pathinfo($orig, PATHINFO_EXTENSION)) !== 'pdf') {
        return $orig . ': přiložit jde jen PDF. Z Wordu ho uložíte přes „Uložit jako PDF“.';
    }
    if ($err = upload_check($orig, $tmp, (int) @filesize($tmp))) {
        return $orig . ': ' . $err;
    }
    $pdf = (string) file_get_contents($tmp);
    if (($err = dopis_pdf_error($pdf)) !== '') {
        return $orig . ': soubor ' . $err . '.';
    }
    $file = 'dopis-' . bin2hex(random_bytes(16)) . '.pdf';
    if (!($move ?? 'move_uploaded_file')($tmp, UPLOAD_DIR . '/' . $file)) {
        return $orig . ': soubor se nepodařilo uložit.';
    }
    return ['file' => $file, 'name' => $orig, 'sheets' => (int) ceil(dopis_pdf_pages($pdf) / 2)];
}
/** Smaže soubory dopisů (dopis-*.pdf), které po dvou dnech nepatří k žádnému dopisu (nedokončené formuláře). */
function dopisy_files_cleanup(): void
{
    clearstatcache();
    foreach (glob(UPLOAD_DIR . '/dopis-*.pdf') ?: [] as $path) {
        if (filemtime($path) < time() - 2 * 86400 && !(int) val('SELECT COUNT(*) FROM letters WHERE files LIKE ?', ['%' . basename($path) . '%'])) {
            @unlink($path);
        }
    }
}
/** Poslední platný dopis každé jednotky k dané věci: [unit_id => dopis]. Vyúčtování přiložené k pozvánce se počítá k oběma. */
function dopisy_by_unit(string $kind, int $refId): array
{
    dopisy_ready();
    $out = [];
    foreach (all("SELECT * FROM letters WHERE ((kind = ? AND ref_id = ?) OR settlement_id = ?) AND status NOT IN ('failed','cancelled') ORDER BY id", [$kind, $refId, $kind === 'vyuctovani' ? $refId : -1]) as $l) {
        $out[(int) $l['unit_id']] = $l;
    }
    return $out;
}
/**
 * Návrh z formuláře: vybraní adresáti s opravenou adresou, typ, text a cena. Nic neukládá.
 * Vrací [chyby, návrh]. Jednotky a soubory se berou z $src, z formuláře jen adresa. $uploads = vlastní PDF nahraná v této relaci
 * [soubor => ['name', 'sheets']]; jiný soubor formulář přiložit nemůže.
 */
function dopisy_draft(array $src, array $in, array $uploads = []): array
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
    if (adr_error($s) !== '') {
        $errors[] = 'V Nastavení doplňte adresu společenství ve tvaru „Zahradní 12, 602 00 Brno“. Vytiskne se na obálku jako odesílatel.';
    }
    $str = fn(string $k) => is_string($in[$k] ?? null) ? $in[$k] : '';
    $subject = $src['kind'] === 'vlastni' ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $str('subject'))), 0, 200) : $src['subject'];
    if ($subject === '') {
        $errors[] = 'Doplňte předmět dopisu.';
    }
    $attach = [];
    foreach (array_unique(array_filter((array) ($in['att'] ?? []), 'is_string')) as $f) {
        if (isset($uploads[$f])) {
            $attach[] = ['file' => $f] + $uploads[$f];
        }
    }
    if (count($attach) > DOPIS_MAX_FILES) {
        $errors[] = 'Přiložit jde nejvýš ' . DOPIS_MAX_FILES . ' souborů.';
    }
    $proxy = $src['event'] !== null && !empty($in['proxy']);
    $question = !empty($in['question']);
    $settlement = null;
    $unitFiles = [];
    if ($src['kind'] === 'pozvanka' && (int) $str('settlement') > 0) {
        foreach (dopis_settlement_choices() as $s2) {
            if ((int) $s2['id'] === (int) $str('settlement')) {
                $settlement = ['id' => (int) $s2['id'], 'title' => (string) $s2['title']];
                $unitFiles = dopis_settlement_files((int) $s2['id']);
            }
        }
    }
    $body = $src['body'] === null ? null : trim(str_replace("\r\n", "\n", mb_substr($str('body'), 0, 12000)));
    $shared = array_sum(array_column($attach, 'sheets')) + ($proxy ? 1 : 0);
    if ($body === '' && $attach) {
        $body = null;   // jen vlastní PDF, bez dopisu z webu
    } elseif ($body !== null) {
        if ($body === '' || str_contains($body, '[doplnit')) {
            $errors[] = $body === '' ? 'Napište text dopisu, nebo přiložte vlastní PDF.' : 'V textu dopisu zůstalo místo označené [doplnit …]. Doplňte ho.';
        }
        $shared += (int) ceil(dopis_letter_pdf($subject, $body)->pageCount() / 2);
    }
    if ($shared > DOPIS_MAX_SHEETS) {
        $errors[] = 'Dopis má ' . $shared . ' listů, poslat jde nejvýš ' . DOPIS_MAX_SHEETS . '. Zkraťte text nebo uberte přílohu.';
    }
    $letters = [];
    foreach ((array) ($in['r'] ?? []) as $key => $r) {
        $row = $src['rows'][$key] ?? null;
        if (!$row || !is_array($r) || empty($r['on'])) {
            continue;
        }
        $f = fn(string $k) => trim((string) preg_replace('/\s+/u', ' ', is_string($r[$k] ?? null) ? mb_scrub($r[$k]) : ''));
        [$zip, $city] = adr_split_city($f('city'));
        $a = ['name' => $f('name'), 'street' => $f('street'), 'zip' => $zip, 'city' => $city];
        $pick = $f('adr');
        $opt = null;
        if ($pick !== '' && $pick !== 'jina') {
            // Zvolená známá adresa se bere z webu, ne z formuláře.
            $opt = $row['options'][$pick] ?? ['street' => '', 'zip' => '', 'city' => '', 'label' => ''];
            $a = ['name' => $a['name'], 'street' => $opt['street'], 'zip' => $opt['zip'], 'city' => $opt['city']];
        }
        $err = $row['problem'] !== '' ? $row['problem'] : ($opt && $opt['label'] === '' ? 'adresa se mezitím změnila, vyberte ji znovu' : adr_error($a));
        $ask = $question && $row['ask'];
        $rowType = isset(DOPIS_TYPES[$f('type')]) ? $f('type') : $type;   // jiný druh jen pro tohoto vlastníka
        if ($err !== '') {
            $errors[] = unit_name($row['unit']) . ': ' . $err . '.';
        }
        $own = $unitFiles[(int) $row['unit']['id']] ?? ['files' => [], 'sheets' => 0, 'problem' => ''];
        if ($own['problem'] !== '') {
            $errors[] = unit_name($row['unit']) . ': ' . $own['problem'] . '.';
        }
        $sheets = $shared + $row['sheets'] + $own['sheets'] + ($ask ? 1 : 0);
        if ($shared <= DOPIS_MAX_SHEETS && $sheets > DOPIS_MAX_SHEETS && $row['problem'] . $own['problem'] === '') {
            $errors[] = unit_name($row['unit']) . ': dopis má i s vyúčtováním nebo dotazem na adresu ' . $sheets . ' listů, poslat jde nejvýš ' . DOPIS_MAX_SHEETS . '.';
        }
        $letters[] = $a + ['unit_id' => (int) $row['unit']['id'], 'unit' => unit_name($row['unit']), 'files' => [...$row['files'], ...$own['files']], 'sheets' => $sheets, 'type' => $rowType, 'price_h' => dopis_price_h($rowType, max(1, $sheets)),
            'no_settlement' => $settlement !== null && !$own['files'], 'question' => $ask, 'from' => $opt['label'] ?? 'jiná adresa', 'keep' => !$opt && !empty($r['keep'])];
    }
    if (!$letters) {
        $errors[] = 'Vyberte aspoň jednoho adresáta.';
    }
    return [$errors, ['kind' => $src['kind'], 'ref' => $src['ref'], 'subject' => $subject, 'type' => $type, 'body' => $body, 'attach' => $attach, 'proxy' => $proxy, 'question' => (bool) array_filter($letters, fn($l) => $l['question']), 'settlement' => $settlement, 'letters' => $letters, 'total_h' => array_sum(array_column($letters, 'price_h'))]];
}

/** Druhy dopisů v zásilce: „Doporučený“, nebo „Obyčejný 3×, Doporučený 1×“. */
function dopis_types_text(array $letters): string
{
    $n = array_count_values(array_column($letters, 'type'));
    $n = array_intersect_key(array_replace(DOPIS_TYPES, $n), $n);
    return count($n) === 1 ? DOPIS_TYPES[array_key_first($n)][0] : implode(', ', array_map(fn($t, $c) => DOPIS_TYPES[$t][0] . ' ' . $c . '×', array_keys($n), $n));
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
    $made = [];
    try {
        $save = function (PdfDoc $pdf) use (&$made): string {
            $made[] = $file = 'dopis-' . bin2hex(random_bytes(16)) . '.pdf';
            if (file_put_contents(UPLOAD_DIR . '/' . $file, $pdf->output()) === false) {
                throw new RuntimeException('Dopis se nepodařilo uložit.');
            }
            return $file;
        };
        $shared = $d['body'] !== null ? [$save(dopis_letter_pdf($d['subject'], $d['body']))] : [];
        foreach ($d['attach'] as $a) {
            if (!is_file(UPLOAD_DIR . '/' . $a['file'])) {
                throw new RuntimeException('Příloha dopisu chybí.');
            }
            $shared[] = $a['file'];
        }
        if ($d['proxy']) {
            $shared[] = $save(dopis_proxy_pdf(one('SELECT * FROM events WHERE id = ?', [$d['ref']]) ?? throw new RuntimeException('Shromáždění neexistuje.')));
        }
        $ask = $d['question'] ? $save(dopis_question_pdf()) : '';
        db()->beginTransaction();
        foreach ($d['letters'] as $i => $l) {
            $files = [...($d['kind'] === 'vyuctovani' ? [...$l['files'], ...$shared] : [...$shared, ...$l['files']]), ...($l['question'] ? [$ask] : [])];
            q('INSERT INTO letters (kind, ref_id, unit_id, subject, name, street, zip, city, type, sheets, price_h, files, status, provider, send_key, credit_ref, settlement_id, question, created_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$d['kind'], $d['ref'], $l['unit_id'], $d['subject'], $l['name'], $l['street'], $l['zip'], $l['city'], $l['type'], $l['sheets'], $l['price_h'],
                    json_encode($files), 'queued', dopis_provider(), bin2hex(random_bytes(16)), $managed ? $refs[$i] : '', $l['no_settlement'] ? 0 : (int) ($d['settlement']['id'] ?? 0), $l['question'] ? 1 : 0, date('Y-m-d H:i:s'), $userId]);
            if ($l['keep']) {
                adr_save($l['unit_id'], 'vybor', $l, $userId);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        foreach ($made as $file) {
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
    dopisy_track();
    dopisy_files_cleanup();
    $before = date('Y-m-d H:i:s', strtotime('-' . DOPIS_KEEP_MONTHS . ' months'));
    $old = all("SELECT files FROM letters WHERE created_at < ?", [$before]);
    if (!$old) {
        return;
    }
    q('DELETE FROM letters WHERE created_at < ?', [$before]);
    foreach ($old as $l) {
        foreach (json_decode((string) $l['files'], true) ?: [] as $f) {
            // Soubory bez předpony patří vyúčtování.
            if (str_starts_with((string) $f, 'dopis-') && !(int) val('SELECT COUNT(*) FROM letters WHERE files LIKE ?', ['%' . $f . '%'])) {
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
