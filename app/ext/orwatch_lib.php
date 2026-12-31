<?php
declare(strict_types=1);

/*
 * Hlídání zápisu ve veřejném rejstříku (návrh #5). Ověřeno 12/2026: otevřená data justice.cz (dataor.justice.cz)
 * nabízejí pro společenství vlastníků po krajských soudech soubor „svj-actual-<soud>-<rok>“ s platnými údaji (název,
 * sídlo, členové výboru a kontrolní komise s funkcí a daty). Sbírku listin otevřená data NEOBSAHUJÍ – tu web jen
 * připomíná s odkazem na justice.cz. Jak často justice.cz soubory obnovuje, neověřeno.
 *
 * Cron platformy (EXT_CRON) zpracuje jednou denně jeden soud (7 soudů = za týden všechny): soubor stáhne do dočasné
 * složky, projde ho po částech (XMLReader) a u domů na platformě se stejným IČO uloží zápis do platformní tabulky
 * or_records. Ukládají se jen jména, funkce a data – bez dat narození a adres členů. Výbor na stránce Zápis v rejstříku
 * vidí zapsaný výbor, srovnání s funkcemi na webu a datum poslední změny; při změně zápisu přijde správcům e-mail.
 */
const ORW_COURTS = ['praha' => 'Městský soud v Praze', 'plzen' => 'Krajský soud v Plzni', 'ceske_budejovice' => 'Krajský soud v Českých Budějovicích',
    'usti_nad_labem' => 'Krajský soud v Ústí nad Labem', 'hradec_kralove' => 'Krajský soud v Hradci Králové', 'brno' => 'Krajský soud v Brně', 'ostrava' => 'Krajský soud v Ostravě'];
const ORW_BASE = 'https://dataor.justice.cz/api/file/';
/** Funkce na webu, které patří do statutárního orgánu (výbor / předseda společenství) a do kontrolní komise. */
const ORW_WEB_ORGANS = ['predseda_svj' => 'vybor', 'predseda' => 'vybor', 'mistopredseda' => 'vybor', 'clen_vyboru' => 'vybor', 'predseda_kk' => 'kk', 'clen_kk' => 'kk'];

$GLOBALS['EXT_ADMIN_NAV']['/admin/zapis-v-rejstriku'] = ['Zápis v rejstříku', 'Správa webu'];
$GLOBALS['EXT_CRON'][] = 'orw_cron';
$GLOBALS['EXT_DAILY'][] = 'orw_daily';

function orw_ready(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    platform_db()->exec("CREATE TABLE IF NOT EXISTS or_records (ico TEXT PRIMARY KEY, court TEXT NOT NULL DEFAULT '', data TEXT NOT NULL DEFAULT '',
        hash TEXT NOT NULL DEFAULT '', checked_at TEXT NOT NULL DEFAULT '', changed_at TEXT NOT NULL DEFAULT '')");
}

/** IČO bez mezer a úvodních nul (tak ho uvádí rejstřík). */
function orw_ico(string $ico): string
{
    $ico = preg_replace('/\D/', '', $ico);
    return ltrim($ico, '0');
}

/** Soud, který se zpracuje v daný den (střídají se dokola). */
function orw_court_for(string $date): string
{
    $keys = array_keys(ORW_COURTS);
    return $keys[(int) date('z', strtotime($date)) % count($keys)];
}

/**
 * Projde soubor otevřených dat (XML, případně .gz) a vrátí zápisy hledaných IČO: [ico => ['name', 'seat', 'members' => [[organ, name, role, since]]]].
 * $icos = [ico => true] (bez úvodních nul).
 */
function orw_parse(string $path, array $icos): array
{
    $r = new XMLReader();
    if (!$icos || !@$r->open((str_ends_with($path, '.gz') ? 'compress.zlib://' : '') . $path)) {
        return [];
    }
    $out = [];
    // Na první <Subjekt> a pak už jen po sourozencích (next přeskočí obsah – read by vstoupil dovnitř a další subjekt minul).
    while (@$r->read() && !($r->nodeType === XMLReader::ELEMENT && $r->name === 'Subjekt')) {
    }
    $more = $r->nodeType === XMLReader::ELEMENT && $r->name === 'Subjekt';
    for (; $more; $more = @$r->next('Subjekt')) {
        $xml = $r->readOuterXml();
        if (preg_match('~<ico>(\d+)</ico>~', $xml, $m) && isset($icos[ltrim($m[1], '0')])) {
            $sx = @simplexml_load_string($xml);
            if ($sx) {
                $out[ltrim($m[1], '0')] = orw_subject($sx);
            }
        }
    }
    $r->close();
    return $out;
}
/** Údaje jednoho subjektu: název, sídlo a členové orgánů (jen jméno, funkce a od kdy). */
function orw_subject(SimpleXMLElement $sx): array
{
    $seat = '';
    foreach ($sx->xpath("udaje/Udaj[udajTyp/kod='SIDLO']/adresa") ?: [] as $a) {
        $street = trim((string) $a->ulice . ' ' . trim((string) $a->cisloPo . ((string) $a->cisloOr !== '' ? '/' . $a->cisloOr : '')));
        $seat = trim($street . ', ' . trim((string) $a->psc . ' ' . $a->obec), ', ');
    }
    $members = [];
    foreach (['STATUTARNI_ORGAN_CLEN' => 'vybor', 'KONTROLNI_KOMISE_CLEN' => 'kk'] as $kod => $organ) {
        foreach ($sx->xpath("//Udaj[udajTyp/kod='$kod']") ?: [] as $u) {
            if ((string) $u->vymazDatum !== '' || !isset($u->osoba)) {
                continue;
            }
            $o = $u->osoba;
            $name = trim(implode(' ', array_filter([(string) $o->titulPred, (string) $o->jmeno, (string) $o->prijmeni]))) . ((string) $o->titulZa !== '' ? ', ' . $o->titulZa : '');
            $members[] = ['organ' => $organ, 'name' => $name, 'first' => (string) $o->jmeno, 'last' => (string) $o->prijmeni,
                'role' => trim((string) $u->funkce) ?: trim((string) $u->hlavicka), 'since' => (string) ($u->funkceOd ?: $u->clenstviOd ?: $u->zapisDatum)];
        }
    }
    usort($members, fn($a, $b) => [$a['organ'], $a['last']] <=> [$b['organ'], $b['last']]);
    return ['name' => (string) $sx->nazev, 'seat' => $seat, 'members' => $members];
}

/** Uloží zápisy; u změněného (jiný otisk) nastaví datum změny. Vrací počet změněných. */
function orw_store(array $records, string $court, string $today): int
{
    orw_ready();
    $changed = 0;
    foreach ($records as $ico => $rec) {
        $json = json_encode($rec, JSON_UNESCAPED_UNICODE);
        $hash = hash('sha256', $json);
        $old = pq('SELECT hash, changed_at FROM or_records WHERE ico = ?', [(string) $ico])->fetch();
        $isChange = $old && $old['hash'] !== $hash;
        $changed += $isChange ? 1 : 0;
        pq('INSERT OR REPLACE INTO or_records (ico, court, data, hash, checked_at, changed_at) VALUES (?,?,?,?,?,?)',
            [(string) $ico, $court, $json, $hash, $today, $isChange ? $today : ($old['changed_at'] ?? '')]);
    }
    return $changed;
}

/** IČO domů na platformě (bez ukázkových, neaktivních a webů jiných spolků). */
function orw_platform_icos(): array
{
    $out = [];
    foreach (pq("SELECT slug FROM tenants WHERE active = 1 AND demo = 0 AND obor = ''")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        try {
            $st = tenant_pdo((string) $slug)->prepare("SELECT value FROM settings WHERE `key` = 'ico'");
            $st->execute();
            $ico = orw_ico((string) $st->fetchColumn());
            if ($ico !== '') {
                $out[$ico] = true;
            }
        } catch (Throwable) {
        }
    }
    return $out;
}

/** Stáhne soubor otevřených dat do $dest. Vrací chybu, nebo ''. */
function orw_download(string $dataset, string $dest): string
{
    if (isset($GLOBALS['ORW_HTTP']) && is_callable($GLOBALS['ORW_HTTP'])) {
        return (string) ($GLOBALS['ORW_HTTP'])($dataset, $dest);
    }
    if (!function_exists('curl_init')) {
        return 'Na serveru chybí curl.';
    }
    $fh = fopen($dest, 'wb');
    $ch = curl_init(ORW_BASE . $dataset . '.xml.gz');
    curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_USERAGENT => 'spolecnyweb-rejstrik/1.0']);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_errno($ch) ? curl_error($ch) : '';
    curl_close($ch);
    fclose($fh);
    return $err !== '' ? $err : ($status !== 200 ? 'HTTP ' . $status : '');
}

/** Cron platformy: jednou denně jeden soud. Vrací řádek do výpisu cronu. */
function orw_cron(?string $today = null): string
{
    $today ??= date('Y-m-d');
    if (pset('orw_last_run') === $today) {
        return '';
    }
    pset_save('orw_last_run', $today);
    $icos = orw_platform_icos();
    if (!$icos) {
        return '';
    }
    $court = orw_court_for($today);
    $tmp = rtrim(ROOT_STORAGE, '/') . '/tmp';
    @mkdir($tmp, 0775, true);
    $file = $tmp . '/or-' . bin2hex(random_bytes(6)) . '.xml.gz';
    @set_time_limit(150);
    try {
        // Soubor letošního roku; na začátku roku, dokud nevznikne, loňský.
        $year = (int) substr($today, 0, 4);
        $err = orw_download('svj-actual-' . $court . '-' . $year, $file);
        if ($err !== '') {
            $err = orw_download('svj-actual-' . $court . '-' . ($year - 1), $file);
        }
        if ($err !== '') {
            return 'Rejstřík (' . $court . '): ' . $err . "\n";
        }
        $found = orw_parse($file, $icos);
        $changed = orw_store($found, $court, $today);
        return 'Rejstřík (' . $court . '): nalezeno domů ' . count($found) . ', změněných zápisů ' . $changed . "\n";
    } finally {
        @unlink($file);
    }
}

/** Zápis tohoto domu (podle IČO v nastavení), nebo null. */
function orw_record(): ?array
{
    $ico = orw_ico(setting('ico'));
    if ($ico === '') {
        return null;
    }
    orw_ready();
    $r = pq('SELECT * FROM or_records WHERE ico = ?', [$ico])->fetch();
    if (!$r) {
        return null;
    }
    $r['data'] = json_decode((string) $r['data'], true) ?: [];
    return $r;
}

/** Bez diakritiky a velkých písmen – pro porovnání jmen z webu a z rejstříku. */
function orw_norm(string $s): string
{
    $s = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    return strtr($s, ['á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z']);
}

/**
 * Srovnání zapsaných členů s funkcemi na webu. Vrací ['only_register' => [jméno…], 'only_web' => [jméno…]] po orgánech
 * (vybor / kk). Web se porovnává podle jména a příjmení (bez titulů a diakritiky).
 */
function orw_compare(array $members, array $webUsers): array
{
    $reg = ['vybor' => [], 'kk' => []];
    foreach ($members as $m) {
        $reg[$m['organ']][orw_norm($m['first'] . ' ' . $m['last'])] = $m['name'];
    }
    $web = ['vybor' => [], 'kk' => []];
    foreach ($webUsers as $u) {
        $organ = ORW_WEB_ORGANS[$u['position'] ?? ''] ?? null;
        if ($organ) {
            $web[$organ][orw_norm(preg_replace('/^((Ing|Mgr|Bc|MUDr|JUDr|PhDr|RNDr|doc|prof)\.\s*)+/iu', '', (string) $u['name']))] = (string) $u['name'];
        }
    }
    $out = [];
    foreach (['vybor', 'kk'] as $o) {
        $out[$o] = ['only_register' => array_values(array_diff_key($reg[$o], $web[$o])), 'only_web' => array_values(array_diff_key($web[$o], $reg[$o]))];
    }
    return $out;
}

/** Denní úloha domu: změnil se zápis od posledního upozornění? Pošle správcům e-mail (jednou na změnu). */
function orw_daily(): void
{
    try {
        $r = orw_record();
    } catch (Throwable) {
        return;
    }
    if (!$r || $r['changed_at'] === '' || setting('orw_notified') === $r['changed_at']) {
        return;
    }
    q('DELETE FROM settings WHERE `key` = ?', ['orw_notified']);
    q('INSERT INTO settings (`key`, value) VALUES (?,?)', ['orw_notified', $r['changed_at']]);
    setting('__reset');
    $text = "Dobrý den,\n\nve veřejném rejstříku se změnil zápis společenství (zjištěno " . cz_date($r['changed_at']) . "). Pokud změnu podával výbor, je vše v pořádku."
        . " Pokud o ní nevíte, zkontrolujte ji.\n\nZapsaný výbor a srovnání s webem: " . absolute_url('/admin/zapis-v-rejstriku') . "\n";
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        send_mail($a['email'], 'Změna zápisu v rejstříku – ' . site('name'), $text);
    }
}
