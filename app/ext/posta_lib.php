<?php
declare(strict_types=1);

/*
 * Dopisy výborům (12/2026): provozovatel pošle z konzole jeden dopis (PDF) na seznam adres (CSV) přes DopisOnline České pošty.
 * Odesílatelem je provozovatel služby, platí se z jeho účtu u pošty, ne z kreditu domů. Napojení na poštu: dopisy_lib.php.
 *
 * Postup: nahrát PDF a CSV → zásilka se uloží jako návrh → kontrola adres → potvrzení. Bez potvrzení nic neodejde.
 * Opakované odeslání po výpadku je bezpečné stejně jako u domů (stejný název souboru, pošta zdvojenou zásilku nepřijme).
 */
const POSTA_MAX_ROWS = 500;
const POSTA_KEEP_MONTHS = 12;
/** Sloupce CSV: klíč => přijatelné názvy v prvním řádku. */
const POSTA_COLUMNS = ['company' => ['název', 'firma', 'společnost'], 'name' => ['k rukám', 'jméno', 'osoba'], 'street' => ['ulice', 'ulice a číslo'], 'city' => ['město', 'obec'], 'zip' => ['psč'], 'country' => ['země', 'stát'], 'ico' => ['ičo', 'ico', 'ič'], 'greeting' => ['oslovení']];

function posta_ready(): void
{
    static $done = [];
    $key = pdo_key(platform_db());
    if (!isset($done[$key])) {
        platform_db()->exec("CREATE TABLE IF NOT EXISTS operator_batches (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, file TEXT NOT NULL, type TEXT NOT NULL, sheets INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL, confirmed_at TEXT NOT NULL DEFAULT '')");
        platform_db()->exec("CREATE TABLE IF NOT EXISTS operator_letters (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_id INTEGER NOT NULL, company TEXT NOT NULL DEFAULT '', name TEXT NOT NULL DEFAULT '', street TEXT NOT NULL DEFAULT '',
            zip TEXT NOT NULL DEFAULT '', city TEXT NOT NULL DEFAULT '', problem TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'draft', provider TEXT NOT NULL DEFAULT '', send_key TEXT NOT NULL,
            order_code TEXT NOT NULL DEFAULT '', tracking TEXT NOT NULL DEFAULT '', posted_on TEXT NOT NULL DEFAULT '', error TEXT NOT NULL DEFAULT '', claimed_at TEXT NOT NULL DEFAULT '')");
        // Vlastní QR kód a web domu z dopisu (dopisweb_lib.php).
        $have = array_column(platform_db()->query('PRAGMA table_info(operator_letters)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach (['code', 'ico', 'site', 'site_at', 'greeting'] as $c) {
            if (!in_array($c, $have, true)) {
                platform_db()->exec("ALTER TABLE operator_letters ADD COLUMN $c TEXT NOT NULL DEFAULT ''");
            }
        }
        platform_db()->exec("CREATE UNIQUE INDEX IF NOT EXISTS operator_letters_code ON operator_letters (code) WHERE code <> ''");
        platform_db()->exec('CREATE INDEX IF NOT EXISTS operator_letters_batch ON operator_letters (batch_id)');
        $done[$key] = true;
    }
}
/** Odesílatel = provozovatel služby (konzole → Nastavení služby). */
function posta_sender(): array
{
    $op = operator();
    [$street, $zip, $city] = acct_split_address((string) $op['address']);
    return ['name' => mb_substr((string) $op['name'], 0, 50), 'street' => $street, 'zip' => $zip, 'city' => $city];
}
/** Pošta bere v názvu nejvýš 50 znaků: dlouhý název společenství se zkrátí na „SVJ …“. */
function posta_company(string $s): string
{
    return mb_strlen($s) <= 50 ? $s : trim((string) preg_replace('/^společenství\s+(pro\s+dům|vlastníků(\s+jednotek)?)(\s+(pro\s+dům|bytového\s+domu|bytový\s+dům|v\s+domě|domu))?[\s,]+/iu', 'SVJ ', $s));
}
/**
 * Adresy z CSV (středník nebo čárka, UTF-8, sloupce podle názvů v prvním řádku). Vrací [chyba, řádky]; chyba řádku je v 'problem'.
 * @return array{0: string, 1: list<array<string, string>>}
 */
function posta_parse_csv(string $csv): array
{
    if (!mb_check_encoding($csv, 'UTF-8')) {
        return ['Soubor s adresami není v kódování UTF-8. V Excelu ho uložte jako „CSV UTF-8“.', []];
    }
    $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
    $sep = substr_count(strtok($csv, "\n") ?: '', ';') > 0 ? ';' : ',';
    $h = fopen('php://temp', 'r+');
    fwrite($h, $csv);
    rewind($h);
    $head = array_map(fn($c) => mb_strtolower(trim((string) $c)), fgetcsv($h, null, $sep, '"', '') ?: []);
    $col = [];
    foreach (POSTA_COLUMNS as $k => $names) {
        $i = array_keys(array_intersect($head, $names))[0] ?? null;
        if ($i !== null) {
            $col[$k] = $i;
        }
    }
    if (!isset($col['company'], $col['street'], $col['city'], $col['zip'])) {
        return ['V prvním řádku souboru s adresami chybí názvy sloupců. Potřebujeme Název, Ulice, Město a PSČ, sloupec K rukám je nepovinný.', []];
    }
    $rows = [];
    $seen = [];
    while (($r = fgetcsv($h, null, $sep, '"', '')) !== false) {
        if (implode('', array_map(fn($c) => trim((string) $c), $r)) === '') {
            continue;
        }
        if (count($rows) >= POSTA_MAX_ROWS) {
            return ['V souboru je víc než ' . POSTA_MAX_ROWS . ' adres. Rozdělte ho.', []];
        }
        $f = fn(string $k) => trim((string) preg_replace('/\s+/u', ' ', (string) (isset($col[$k]) ? ($r[$col[$k]] ?? '') : '')));
        $a = ['company' => posta_company($f('company')), 'name' => $f('name'), 'street' => $f('street'), 'zip' => str_replace(' ', '', $f('zip')), 'city' => $f('city'), 'ico' => (string) preg_replace('/\s+/', '', $f('ico')), 'greeting' => rtrim($f('greeting'), ' ,')];
        $country = mb_strtolower($f('country'));
        $key = posta_address_key($a);
        $a['problem'] = match (true) {
            mb_strlen($a['name']) > 50 => '„K rukám“ je delší než 50 znaků, zkraťte ho',
            $country !== '' && !str_starts_with($country, 'česk') && $country !== 'cz' && $country !== 'čr' => 'posílat jde jen po České republice',
            mb_strlen($a['greeting']) > 80 => 'oslovení je delší než 80 znaků, zkraťte ho',
            $a['greeting'] !== '' && $a['name'] === '' => 'k oslovení chybí jméno ve sloupci „K rukám“',
            $a['ico'] !== '' && ares_ico($a['ico']) === null => 'IČO není platné',
            isset($seen[$key]) => 'stejná adresa je v souboru dvakrát',
            default => adr_error(['name' => $a['company']] + $a),
        };
        $a['ico'] = (string) ares_ico($a['ico']);
        $seen[$key] = true;
        $rows[] = $a;
    }
    return $rows ? ['', $rows] : ['V souboru s adresami není žádný řádek.', []];
}
function posta_address_key(array $a): string
{
    return mb_strtolower($a['street'] . '|' . $a['zip']);
}
/** Uloží návrh zásilky. Vrací [chyba, id]. */
function posta_draft(string $title, string $type, string $pdf, string $csv): array
{
    posta_ready();
    $title = mb_substr(trim($title), 0, 120);
    $pages = dopis_pdf_pages($pdf);
    $sheets = (int) ceil($pages / 2);
    [$err, $rows] = posta_parse_csv($csv);
    $err = match (true) {
        $title === '' => 'Zásilku pojmenujte, ať ji potom poznáte.',
        !isset(DOPIS_TYPES[$type]) => 'Vyberte druh dopisu.',
        ($bad = dopis_pdf_error($pdf)) !== '' => 'Dopis ' . $bad . '.',
        $sheets > DOPIS_MAX_SHEETS => 'Dopis má ' . $sheets . ' listů, poslat jde nejvýš ' . DOPIS_MAX_SHEETS . '.',
        default => $err,
    };
    if ($err !== '') {
        return [$err, 0];
    }
    $sent = [];
    foreach (pq("SELECT street, zip, posted_on FROM operator_letters WHERE status IN ('queued','sending','unsure','sent') AND provider <> 'log'")->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $sent[posta_address_key($l)] = $l['posted_on'];
    }
    $file = bin2hex(random_bytes(16)) . '.pdf';
    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0775, true);
    }
    if (file_put_contents(UPLOAD_DIR . '/' . $file, $pdf) === false) {
        return ['Dopis se nepodařilo uložit.', 0];
    }
    $personal = letter_personal($pdf);   // dopis s místem pro QR kód: každý dům dostane vlastní
    $db = platform_db();
    $db->beginTransaction();
    try {
        pq('INSERT INTO operator_batches (title, file, type, sheets, created_at) VALUES (?,?,?,?,?)', [$title, $file, $type, $sheets, date('Y-m-d H:i:s')]);
        $id = (int) $db->lastInsertId();
        foreach ($rows as $a) {
            $was = $sent[posta_address_key($a)] ?? null;
            $problem = $a['problem'] !== '' ? $a['problem'] : ($was !== null ? 'na tuto adresu už dopis šel' . ($was !== '' ? ' ' . cz_date($was) : '') : '');
            pq('INSERT INTO operator_letters (batch_id, company, name, street, zip, city, problem, send_key, code, ico, greeting) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$id, $a['company'], $a['name'], $a['street'], $a['zip'], $a['city'], $problem, bin2hex(random_bytes(16)),
                $personal ? letter_code_new() : '', $a['ico'], $a['greeting']]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        @unlink(UPLOAD_DIR . '/' . $file);
        throw $e;
    }
    return ['', $id];
}
function posta_batch(int $id): ?array
{
    posta_ready();
    $b = pq('SELECT * FROM operator_batches WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC);
    return $b ? $b + ['letters' => pq("SELECT * FROM operator_letters WHERE batch_id = ? ORDER BY problem = '', id", [$id])->fetchAll(PDO::FETCH_ASSOC)] : null;
}
function posta_batches(): array
{
    posta_ready();
    return pq("SELECT b.*, COUNT(l.id) total, SUM(l.status = 'sent') sent, SUM(l.status IN ('queued','sending','unsure')) waiting, SUM(l.status = 'failed') failed
        FROM operator_batches b LEFT JOIN operator_letters l ON l.batch_id = b.id GROUP BY b.id ORDER BY b.id DESC")->fetchAll(PDO::FETCH_ASSOC);
}
/** Potvrdí zásilku: dopisy bez chyby v adrese se zařadí k odeslání, ostatní zůstanou neodeslané. Vrací chybu, nebo ''. */
function posta_confirm(int $id): string
{
    posta_ready();
    if (!dopis_service_ready()) {
        return 'Nejdřív nastavte účet u České pošty (Co je potřeba zařídit → Dopisy přes Českou poštu).';
    }
    $s = posta_sender();
    if (adr_error($s) !== '') {
        return 'V Nastavení služby doplňte název a adresu provozovatele ve tvaru „Ulice 1, 602 00 Brno“. Vytiskne se na obálku jako odesílatel.';
    }
    if ((int) pq("SELECT COUNT(*) FROM operator_letters WHERE batch_id = ? AND status = 'draft' AND problem = ''", [$id])->fetchColumn() === 0) {
        return 'V zásilce není žádná adresa, na kterou jde dopis poslat.';
    }
    // Podmínka na confirmed_at: dvojí kliknutí zásilku nepotvrdí dvakrát.
    if (pq("UPDATE operator_batches SET confirmed_at = ? WHERE id = ? AND confirmed_at = ''", [date('Y-m-d H:i:s'), $id])->rowCount() !== 1) {
        return 'Zásilka už je potvrzená.';
    }
    pq("UPDATE operator_letters SET status = 'queued', provider = ? WHERE batch_id = ? AND status = 'draft' AND problem = ''", [dopis_provider(), $id]);
    return '';
}
/** Pošle potvrzené dopisy, dokud stačí čas. Vrací ['sent', 'failed', 'left', 'error']. */
function posta_run(float $seconds = 20.0): array
{
    posta_ready();
    $out = ['sent' => 0, 'failed' => 0, 'left' => 0, 'error' => ''];
    $waiting = "SELECT COUNT(*) FROM operator_letters WHERE status IN ('queued','sending','unsure')";
    if (!dopis_service_ready()) {
        return ['left' => (int) pq($waiting)->fetchColumn(), 'error' => 'Účet u České pošty není nastavený.'] + $out;
    }
    $end = microtime(true) + $seconds;
    $silent = 0;
    $sender = posta_sender();
    pq("UPDATE operator_letters SET status = 'unsure' WHERE status = 'sending' AND claimed_at < ?", [date('Y-m-d H:i:s', time() - 300)]);
    foreach (pq("SELECT l.*, b.file, b.type, b.sheets FROM operator_letters l JOIN operator_batches b ON b.id = l.batch_id WHERE l.status IN ('queued','unsure') ORDER BY l.id")->fetchAll(PDO::FETCH_ASSOC) as $l) {
        if (microtime(true) > $end) {
            break;
        }
        if (pq("UPDATE operator_letters SET status = 'sending', claimed_at = ? WHERE id = ? AND status = ?", [date('Y-m-d H:i:s'), $l['id'], $l['status']])->rowCount() !== 1) {
            continue;   // zabral ho souběžný běh
        }
        $own = '';
        try {
            if ($l['code'] !== '') {   // dopis s vlastním QR kódem: soubor jen na dobu odeslání
                $own = 'dopis-' . $l['send_key'] . '.pdf';
                if (file_put_contents(UPLOAD_DIR . '/' . $own, letter_pdf($l, (string) file_get_contents(UPLOAD_DIR . '/' . basename((string) $l['file'])))) === false) {
                    throw new RuntimeException('dopis se nepodařilo připravit');
                }
            }
            $r = dopis_transmit(['files' => json_encode([$own !== '' ? $own : $l['file']])] + $l, $sender);
        } catch (Throwable $e) {
            error_log('SVJ web, dopis výboru ' . $l['id'] . ': ' . $e->getMessage());
            $r = dopis_parse_response(0, '');
        } finally {
            if ($own !== '') {
                @unlink(UPLOAD_DIR . '/' . $own);
            }
        }
        pq('UPDATE operator_letters SET status = ?, order_code = ?, tracking = ?, posted_on = ?, error = ? WHERE id = ?',
            [$r['state'] === 'later' ? $l['status'] : $r['state'], $r['order'], $r['tracking'], $r['date'], $r['error'], $l['id']]);
        if ($r['state'] === 'sent') {
            $out['sent']++;
            continue;
        }
        $out['error'] = $r['error'];
        if ($r['state'] === 'failed') {
            $out['failed']++;
        } elseif ($r['state'] === 'later' || ++$silent >= 2) {
            break;
        }
    }
    $out['left'] = (int) pq($waiting)->fetchColumn();
    return $out;
}
/** Smaže nepotvrzený návrh i s dopisem. */
/** Příspěvek na facebookovou stránku v den odeslání dopisů (rozhodnutí provozovatele 2. 1. 2027): kdo dopis dostal, si ověří, že je od nás. */
const POSTA_FACEBOOK_POST = "Přišel Vám od nás dopis?\n\nPíšeme výborům SVJ, u kterých jsme web domu nenašli. Název domu a jméno předsedy jsou z veřejného rejstříku.\n\n"
    . "Kód v dopise vede na spolecnyweb.cz. Prohlédnete si náhled a nic tím neobjednáváte. Další dopis nepošleme.\n\nNejste si jistí, že je dopis od nás? Napište na podpora@spolecnyweb.cz.";
/** Odešla poště opravdová zásilka? Jeden dopis je zkouška na vlastní adresu, zápis bez pošty (log) se nepočítá. $batch = jen tato zásilka. */
function posta_campaign_sent(int $batch = 0): bool
{
    posta_ready();
    return (bool) pq("SELECT 1 FROM operator_letters WHERE status = 'sent' AND provider <> 'log'" . ($batch ? ' AND batch_id = ' . $batch : '') . ' GROUP BY batch_id HAVING COUNT(*) > 1 LIMIT 1')->fetchColumn();
}
/** Má se u zásilky připomenout příspěvek? Zmizí po „Hotovo“ tady i v Co je potřeba zařídit. */
function posta_post_due(int $batch): bool
{
    return pset('todo_done_prispevek-dopisy') !== '1' && posta_campaign_sent($batch);
}
function posta_delete(int $id): bool
{
    posta_ready();
    $file = pq("SELECT file FROM operator_batches WHERE id = ? AND confirmed_at = ''", [$id])->fetchColumn();
    if ($file === false || pq("DELETE FROM operator_batches WHERE id = ? AND confirmed_at = ''", [$id])->rowCount() !== 1) {
        return false;
    }
    pq('DELETE FROM operator_letters WHERE batch_id = ?', [$id]);
    @unlink(UPLOAD_DIR . '/' . basename((string) $file));
    return true;
}
/** Denně: dokončí potvrzené dopisy a po roce smaže zásilky i s adresami. */
function posta_daily(): void
{
    try {
        dopis_price_daily();   // ohlášená změna cen pro domy (dopisy_ceny_lib.php)
        posta_ready();
        if ((int) pq("SELECT COUNT(*) FROM operator_letters WHERE status IN ('queued','sending','unsure')")->fetchColumn()) {
            posta_run(20.0);
        }
        foreach (pq('SELECT id, file FROM operator_batches WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-' . POSTA_KEEP_MONTHS . ' months'))])->fetchAll(PDO::FETCH_ASSOC) as $b) {
            pq('DELETE FROM operator_letters WHERE batch_id = ?', [$b['id']]);
            pq('DELETE FROM operator_batches WHERE id = ?', [$b['id']]);
            @unlink(UPLOAD_DIR . '/' . basename((string) $b['file']));
        }
    } catch (Throwable $e) {
        error_log('SVJ web, dopisy výborům: ' . $e->getMessage());
    }
}
