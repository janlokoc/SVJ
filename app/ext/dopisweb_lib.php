<?php
declare(strict_types=1);

/*
 * Web domu z papírového dopisu (12/2026): každý dopis výboru má vlastní QR kód a adresu /pro/{dům}-{kód}. Stránka ukáže náhled webu
 * právě toho domu a jedním klepnutím ho založí zdarma, bez e-mailu a hesla.
 *
 *  - Kód je u adresáta v operator_letters (posta_lib.php). Web podle něj pozná, který dům dopis dostal; část s názvem domu je jen pro
 *    čtenáře. Otevření stránky se u domu nezapisuje, do návštěvnosti jde jen souhrnně jako /pro.
 *  - Nový web vidí jen ten, kdo ho založil. Dokud neuloží jméno a e-mail (/prevzeti), nejde na něm nic změnit ani vložit
 *    (nastavení 'letter_claim'), takže v něm nejsou žádné údaje sousedů a kód z dopisu může zatím sloužit jako vstup.
 *    Po uložení kód vstup nedává a platí běžné potvrzení e-mailu.
 *  - Nepřevzatý web se sám nemaže: nic v něm není a dopis do něj dál pustí. Smazat ho jde v konzoli, dopis ho pak založí znovu.
 *  - Kód a název domu vloží web do PDF až při odeslání, na místa označená odkazy LETTER_SPOTS (letter_stamp).
 */
const LETTER_CODE_CHARS = '23456789abcdefghjkmnpqrstuvwxyz';
const LETTER_CODE_LEN = 6;
/** Nejvýš tolik neplatných kódů za hodinu z jedné adresy. */
const LETTER_MISSES = 20;
/** E-mail správce webu, který ještě nikdo nepřevzal: send_mail() na něj nic neposílá. */
const LETTER_NO_EMAIL = 'zatim-bez-emailu@web-z-dopisu.invalid';
/** Místa v dopise: odkaz končící tímto textem => co na jeho plochu web vytiskne. */
const LETTER_SPOTS = ['/pro/KOD-QR' => 'qr', '/pro/KOD-ADRESA' => 'url', '/pro/KOD-DUM' => 'house', '/pro/KOD-OSOBA' => 'person', '/pro/KOD-OSLOVENI' => 'greeting'];

/** Hodnota převodu starého webu v Kč, stejně jako v dopise: hodina práce podle ceníku (rozhodnutí provozovatele 29. 12. 2026). */
const LETTER_MIGRATION_VALUE = 900;

// ---------- Kód a adresa ----------

function letter_code_new(): string
{
    do {
        $code = '';
        for ($i = 0; $i < LETTER_CODE_LEN; $i++) {
            $code .= LETTER_CODE_CHARS[random_int(0, strlen(LETTER_CODE_CHARS) - 1)];
        }
    } while (pq('SELECT 1 FROM operator_letters WHERE code = ?', [$code])->fetchColumn());
    return $code;
}
/** „/pro/zahradni-12-k7m4pq“: název domu pro čtenáře, za poslední pomlčkou kód. */
function letter_path(array $l): string
{
    $words = '';
    foreach (explode('-', slugify(ares_short_name((string) $l['company']))) as $w) {
        if (strlen($words . '-' . $w) > 25) {
            break;
        }
        $words = ltrim($words . '-' . $w, '-');
    }
    return '/pro/' . ($words !== '' ? $words . '-' : '') . $l['code'];
}
/** Dopis podle adresy z QR kódu; překlep v názvu domu nevadí, rozhoduje kód na konci. */
function letter_by_path(string $path): ?array
{
    if (!preg_match('~^/pro/(?:[^/]{0,80}-)?([a-z0-9]{' . LETTER_CODE_LEN . '})$~i', $path, $m)) {
        return null;
    }
    posta_ready();
    $l = pq("SELECT l.*, b.confirmed_at FROM operator_letters l JOIN operator_batches b ON b.id = l.batch_id WHERE l.code = ?", [strtolower($m[1])])->fetch(PDO::FETCH_ASSOC);
    return $l ?: null;
}
/** Smí tato adresa kód ještě zkoušet? $miss = zapsat neplatný pokus. */
function letter_try_ok(bool $miss = false): bool
{
    $key = 'dopis:' . client_ip();
    if ($miss) {
        pq('DELETE FROM attempts WHERE ip LIKE ? AND at < ?', ['dopis:%', time() - 3600]);
        pq('INSERT INTO attempts (ip, at) VALUES (?,?)', [$key, time()]);
    }
    return (int) pq('SELECT COUNT(*) FROM attempts WHERE ip = ? AND at >= ?', [$key, time() - 3600])->fetchColumn() < LETTER_MISSES;
}

// ---------- Náhled a založení ----------

/** Údaje domu z rejstříku; když rejstřík neodpovídá nebo dopis nemá IČO, stačí název a adresa z obálky. */
function letter_house(array $l): array
{
    $zip = (string) $l['zip'];
    $name = 'SVJ ' . ares_short_name((string) $l['company']);
    $h = ['name' => $name, 'full' => (string) $l['company'], 'address' => $l['street'] . ', ' . substr($zip, 0, 3) . ' ' . substr($zip, 3) . ' ' . $l['city'], 'ico' => (string) $l['ico'], 'officers' => []];
    $r = $h['ico'] !== '' ? ares_by_ico($h['ico']) : ['ok' => false];
    if (!empty($r['ok']) && $r['subject']['svj'] && !$r['subject']['closed']) {
        $s = $r['subject'];
        $h = ['name' => (string) $s['site_name'], 'full' => (string) $s['name'], 'address' => $s['address'] !== '' ? (string) $s['address'] : $h['address']] + $h;
        $o = ares_officers($h['ico']);
        $h['officers'] = !empty($o['ok']) ? array_map(fn($m) => array_intersect_key($m, array_flip(['name', 'function', 'position', 'body'])), $o['members']) : [];
    }
    if (!empty($r['ok']) && (!$r['subject']['svj'] || $r['subject']['closed'])) {
        $h['ico'] = '';   // IČO v seznamu patří někomu jinému: na web ani jeho lidi do návrhu nedávat
    }
    $h['name'] = mb_substr($h['name'], 0, 120);
    return $h;
}
/**
 * Stav domu z dopisu: 'new' (jde založit), 'mine' (web z tohoto dopisu, ještě nepřevzatý), 'taken' (web už někdo má).
 * U 'taken' vrací web jen tehdy, když vznikl z tohoto dopisu; adresu cizího webu stránka neprozrazuje.
 * @return array{0: string, 1: ?array}
 */
function letter_state(array $l): array
{
    $t = $l['site'] !== '' ? tenant_row((string) $l['site']) : null;
    if ($t) {
        return [(tenant_settings($t['slug'])['letter_claim'] ?? '') === (string) $l['id'] ? 'mine' : 'taken', $t];
    }
    return [$l['ico'] !== '' && tenant_with_ico((string) $l['ico']) !== '' ? 'taken' : 'new', null];
}
/** Založí web domu z dopisu. Vrací [chyba, web]. */
function letter_site_create(array $l): array
{
    if ($l['confirmed_at'] === '') {
        return ['Dopis ještě neodešel. Web půjde založit až potom.', null];
    }
    if ($limit = signup_limit_problem()) {
        signup_stat($limit[0]);
        return [$limit[1], null];
    }
    $h = letter_house($l);
    $slug = prep_free_slug($h['name']);
    // Podmínka na předchozí hodnotu: dvojí klepnutí založí jen jeden web.
    if (pq('UPDATE operator_letters SET site = ?, site_at = ? WHERE id = ? AND site = ?', [$slug, date('Y-m-d H:i:s'), $l['id'], $l['site']])->rowCount() !== 1) {
        return ['Web už se zakládá. Obnovte prosím stránku.', null];
    }
    try {
        $now = date('Y-m-d H:i:s');
        tenant_create(['slug' => $slug, 'name' => $h['name'], 'title' => ares_short_name($h['full']), 'full' => $h['full'], 'address' => mb_substr($h['address'], 0, 200), 'billing' => 1, 'terms_at' => $now, 'note' => 'založeno z dopisu výboru']);
        tenant_set($slug, 'letter_claim', (string) $l['id']);
        signup_verify_token($slug, '');   // návštěvníci vidí jen „Web se připravuje“
        tenant_pdo($slug)->prepare('DELETE FROM users WHERE email = ?')->execute([LETTER_NO_EMAIL]);   // zbytek po nedokončeném založení
        tenant_pdo($slug)->prepare("INSERT INTO users (name, email, role, kind, email_notify, password_hash) VALUES (?,?,'admin','owner',0,?)")->execute(['Výbor', LETTER_NO_EMAIL, NO_PASSWORD]);
        tenant_set($slug, 'ico', $h['ico']);
        if (pset('mail_from') !== '') {
            tenant_set($slug, 'mail_from', pset('mail_from'));
        }
        prep_auto($slug, $h['officers']);
    } catch (Throwable $e) {
        tenant_delete_storage($slug);
        pq('DELETE FROM tenants WHERE slug = ?', [$slug]);
        pq("UPDATE operator_letters SET site = '', site_at = '' WHERE id = ?", [$l['id']]);
        throw $e;
    }
    signup_record();
    signup_stat('dopis:web');
    platform_log('Registrace z dopisu', $slug . ' · ' . $h['name']);
    try {
        visitor_signup($slug);
    } catch (Throwable $e) {
        error_log('SVJ web, zdroj registrace: ' . $e->getMessage());
    }
    return ['', tenant_row($slug)];
}
/** Jednorázový odkaz, který z webu služby přihlásí na nepřevzatý web domu (platí 10 minut, /vitejte/…). */
function letter_site_entry(array $t): string
{
    $token = bin2hex(random_bytes(32));
    tenant_set($t['slug'], 'signup_login', hash('sha256', $token) . '|' . (time() + 600));
    return tenant_url($t, '/vitejte/' . $token);
}

// ---------- Převzetí ----------

/** Vznikl web z dopisu výboru? Platí, dokud je dopis v evidenci (POSTA_KEEP_MONTHS). */
function letter_origin(string $slug): bool
{
    if ($slug === '') {
        return false;
    }
    posta_ready();
    return (bool) pq('SELECT 1 FROM operator_letters WHERE site = ?', [$slug])->fetchColumn();
}

/** Čeká tento web na převzetí (založený z dopisu, zatím bez jména a e-mailu)? */
function letter_unclaimed(): bool
{
    return TENANT !== '' && setting('letter_claim') !== '';
}
/** Vstup kódem z dopisu končí převzetím webu; dál pokračuje jen ten, kdo ho převzal. */
function letter_entry_ended(): bool
{
    return !empty($_SESSION['letter']) && !letter_unclaimed();
}
/** Smí požadavek na nepřevzatém webu proběhnout? Prohlížet jde vše kromě účtu a průvodce spuštěním, uložit jde jen převzetí. */
function letter_request_ok(string $method, string $path): bool
{
    if (in_array($path, ['/prevzeti', '/odhlaseni'], true)) {
        return true;
    }
    return $method === 'GET' && !preg_match('~^/(muj-ucet|admin/start|oauth|sso)(/|$)~', $path);
}
/**
 * Zakladatel, který ještě nemá heslo ani potvrzený e-mail (web z dopisu po uložení přístupu, web připravený za výbor), nebo null.
 * E-mail s odkazem na heslo ho zároveň potvrzuje, samotné potvrzení by ho nechalo bez hesla.
 */
function founder_pending(?array $u): ?array
{
    $vp = explode('|', setting('verify_pending') . '|');
    return $u && $u['role'] === 'admin' && $u['password_hash'] === NO_PASSWORD && $vp[0] !== '' && strcasecmp($vp[1], (string) $u['email']) === 0 ? $u : null;
}
/** Pošle zakladateli bez hesla odkaz, kterým si nastaví heslo a potvrdí e-mail; dřívější odkaz tím přestane platit. */
function founder_mail(array $u, string $extra = ''): bool
{
    $token = bin2hex(random_bytes(32));
    q('UPDATE users SET invite_hash = ?, invite_expires = ? WHERE id = ?', [hash('sha256', $token), date('Y-m-d H:i:s', time() + 14 * 86400), $u['id']]);
    $t = tenant_row(TENANT);
    return platform_mail((string) $u['email'], 'Nastavte si heslo – web ' . $t['name'], "Dobrý den,\n\nweb " . $t['name'] . ' je Váš. Najdete ho na adrese ' . rtrim(tenant_url($t), '/') . ".\n\n"
        . "Nastavte si heslo, tím zároveň potvrdíte svůj e-mail (odkaz platí 14 dní):\n" . tenant_url($t, '/pozvanka/' . $token) . "\n\n"
        . "Dokud e-mail nepotvrdíte, web vidíte jen Vy. Návštěvníci uvidí „Web se připravuje“.\n\n" . $extra);
}
/** Oprava překlepu v e-mailu zakladatele, dokud nemá heslo; bez ní by se na web už nedostal. Vrací chybu, nebo ''. */
function founder_email_change(array $u, string $email): string
{
    $email = trim($email);
    if (!founder_pending($u) || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || str_ends_with(strtolower($email), '.invalid')) {
        return 'Zadejte platný e-mail.';
    }
    if (val('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $u['id']])) {
        return 'Tento e-mail už na webu má jiný účet.';
    }
    q('UPDATE users SET email = ?, invite_hash = NULL WHERE id = ?', [$email, $u['id']]);
    pq('UPDATE tenants SET owner_email = ? WHERE slug = ? AND owner_email = ?', [$email, TENANT, $u['email']]);
    if (strcasecmp(setting('webmaster_email'), (string) $u['email']) === 0) {
        tenant_set(TENANT, 'webmaster_email', $email);
    }
    signup_verify_token(TENANT, $email);
    setting('__reset');
    audit('signup_email_changed', $email);
    return '';
}
/** Upozornění zakladateli bez hesla: kam odkaz odešel, poslat znovu, opravit e-mail. '' = netýká se ho. */
function founder_notice_html(): string
{
    if (!($u = founder_pending(user()))) {
        return '';
    }
    return '<strong>Nastavte si heslo.</strong> Odkaz jsme poslali na ' . e((string) $u['email']) . '. Do té doby web vidíte jen Vy. '
        . '<form method="post" action="' . url('/overit-email/znovu') . '" class="inline-form">' . csrf_field() . '<button class="btn btn-small btn-ghost" type="submit">Poslat znovu</button></form>'
        . '<details class="founder-mail"><summary>Je e-mail špatně?</summary><form method="post" action="' . url('/overit-email/znovu') . '" class="form">' . csrf_field()
        . '<label>Správný e-mail <input type="email" name="email" value="' . e((string) $u['email']) . '" required maxlength="190" autocomplete="email"></label>'
        . '<div class="actions"><button class="btn btn-small" type="submit">Uložit a poslat odkaz</button></div></form></details>';
}
/** Uloží správci jméno a e-mail, pošle odkaz na heslo a připíše poděkování. Vrací chybu, nebo ''; $sent = e-mail odešel, $gift = věta o poděkování. */
function letter_claim(string $person, string $email, ?bool &$sent = null, ?string &$gift = null): string
{
    $person = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $person)), 0, 120);
    $email = trim($email);
    if (mb_strlen($person) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || str_ends_with(strtolower($email), '.invalid')) {
        return 'Vyplňte jméno a platný e-mail.';
    }
    if (setting_consume('letter_claim', fn($v) => true) === null) {
        return 'Web už je převzatý. Přihlaste se e-mailem.';
    }
    unset($_SESSION['letter']);
    tenant_set(TENANT, 'signup_login', '');   // ani nepoužitý vstup z dopisu už neplatí
    setting('__reset');
    $u = one('SELECT id FROM users WHERE email = ?', [LETTER_NO_EMAIL]);
    $position = '';
    $o = setting('ico') !== '' ? ares_officers(setting('ico')) : [];
    foreach (!empty($o['ok']) ? $o['members'] : [] as $m) {
        if (ares_name_key($m['name']) === ares_name_key($person)) {
            $position = (string) $m['position'];
        }
    }
    q('UPDATE users SET name = ?, email = ?, position = ?, email_notify = 1 WHERE id = ?', [$person, $email, $position, $u['id']]);
    pq('UPDATE tenants SET owner_name = ?, owner_email = ?, terms_at = ? WHERE slug = ?', [$person, $email, date('Y-m-d H:i:s'), TENANT]);
    tenant_set(TENANT, 'webmaster_email', $email);
    tenant_set(TENANT, 'letter_question', 'time');
    signup_verify_token(TENANT, $email);   // web se zveřejní až po otevření odkazu z e-mailu
    setting('__reset');
    $gift = letter_gift(TENANT);
    $t = tenant_row(TENANT);
    audit('signup_claimed', $email);
    platform_log('Registrace z dopisu: web převzat', TENANT . ' · ' . $email);
    $sent = founder_mail(['email' => $email] + $u, ($gift !== '' ? $gift . "\n\n" : '') . 'Základní edice je zdarma bez časového omezení a nic se samo neobjedná.');
    if (pset('contact_email') !== '') {
        platform_mail(pset('contact_email'), 'Web z dopisu: ' . $t['name'], 'Výbor si založil web z dopisu: ' . $t['name'] . ' (' . tenant_address(TENANT) . ").\nKontakt: " . $person . ', ' . $email, $email);
    }
    return '';
}
/** Poděkování za založení webu z dopisu: Premium na OPINION_GIFT_MONTHS měsíce, jednou za web. Vrací větu pro výbor, nebo ''. */
function letter_gift(string $slug): string
{
    $ends = date('Y-m-d', strtotime('+' . OPINION_GIFT_MONTHS . ' months'));
    if (pq("UPDATE tenants SET trial_ends = ?, trial_plan = 'premium', trial_used = ? WHERE slug = ? AND trial_used = ''", [$ends, date('Y-m-d H:i:s'), $slug])->rowCount() !== 1) {
        return '';
    }
    return 'Jako poděkování máte do ' . cz_date($ends) . ' zdarma edici Premium. Potom web sám přejde do edice Zdarma.';
}

// ---------- Kód a název domu v PDF ----------

/**
 * Objekty jednoduchého PDF (jedna klasická tabulka xref, jak ho ukládá Chrome): [číslo => obsah] a slovník traileru, nebo null.
 * @return array{0: array<int, string>, 1: string}|null
 */
function letter_pdf_objects(string $pdf): ?array
{
    if (!preg_match('~startxref\s+(\d+)\s+%%EOF\s*$~', $pdf, $m) || !preg_match('~\Gxref\s+0 (\d+)\s+((?:\d{10} \d{5} [nf]\s{1,2})+)trailer\s*(<<.*?>>)\s*startxref~s', $pdf, $x, 0, (int) $m[1])
        || str_contains($x[3], '/Prev') || str_contains($x[3], '/Encrypt')) {
        return null;
    }
    $obj = [];
    $at = [];
    foreach (preg_split('/\s*\n/', trim($x[2])) as $i => $row) {
        if (str_ends_with(trim($row), 'n')) {
            $at[$i] = (int) substr($row, 0, 10);
        }
    }
    $sorted = array_values($at);
    sort($sorted);
    $sorted[] = (int) $m[1];
    foreach ($at as $i => $from) {
        $to = $sorted[array_search($from, $sorted, true) + 1];
        if (!preg_match('~^\s*' . $i . ' 0 obj\s*(.*)endobj\s*$~s', substr($pdf, $from, $to - $from), $o)) {
            return null;
        }
        $obj[$i] = $o[1];
    }
    return [$obj, $x[3]];
}
/**
 * Místa v dopise, kam patří kód, adresa a název domu: [['page' => číslo objektu strany, 'what' => qr|url|house, 'rect' => [x1, y1, x2, y2]]].
 */
function letter_spots(array $obj): array
{
    $spots = [];
    foreach ($obj as $n => $body) {
        if (!preg_match('~/Type\s*/Page(?![A-Za-z])~', $body) || !preg_match('~/Annots\s*(?:(\d+) 0 R|\[(.*?)\]\s*(?=/[A-Z]|>>\s*$))~s', $body, $a)) {
            continue;
        }
        $list = $a[1] !== '' ? $obj[(int) $a[1]] ?? '' : $a[2];
        preg_match_all('~(\d+) 0 R~', $list, $refs);
        foreach ($refs[1] ?: [] as $r) {
            $ann = $obj[(int) $r] ?? '';
            foreach (LETTER_SPOTS as $end => $what) {
                if (preg_match('~/URI\s*\([^)]*' . preg_quote($end, '~') . '\)~', $ann) && preg_match('~/Rect\s*\[\s*([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)~', $ann, $q)) {
                    $spots[] = ['page' => $n, 'what' => $what, 'rect' => array_map('floatval', array_slice($q, 1, 4)), 'annot' => (int) $r];
                }
            }
        }
    }
    return $spots;
}
/** Má dopis místo pro QR kód domu? */
function letter_personal(string $pdf): bool
{
    $p = letter_pdf_objects($pdf);
    return $p !== null && in_array('qr', array_column(letter_spots($p[0]), 'what'), true);
}
/** Dopis pro jeden dům: na označená místa vytiskne QR kód, adresu a název domu. Bez označených míst vrátí PDF beze změny. */
function letter_stamp(string $pdf, string $url, array $texts): string
{
    $p = letter_pdf_objects($pdf);
    if ($p === null || !($spots = letter_spots($p[0]))) {
        return $pdf;
    }
    [$obj, $trailer] = $p;
    foreach (array_unique(array_column($spots, 'page')) as $page) {
        $doc = new PdfDoc('');
        foreach ($spots as $s) {
            if ($s['page'] !== $page) {
                continue;
            }
            [$x1, $y1, $x2, $y2] = $s['rect'];
            $w = $x2 - $x1;
            $h = $y2 - $y1;
            if ($s['what'] === 'qr') {
                $m = qr_matrix($url) ?? [];
                $size = min($w, $h);
                $c = $size / max(1, count($m));
                foreach ($m as $r => $row) {
                    for ($i = 0; $i < count($row); $i++) {
                        if ($row[$i]) {
                            $from = $i;
                            while (!empty($row[$i + 1])) {
                                $i++;
                            }
                            // Malý přesah: mezi řádky a sloupci by při tisku mohly zůstat bílé vlasové čáry.
                            $doc->rect($x1 + ($w - $size) / 2 + $from * $c, PdfDoc::H - $y2 + $r * $c, ($i - $from + 1) * $c + 0.02, $c + 0.02, '#000000');
                        }
                    }
                }
            } else {
                $text = $s['what'] === 'url' ? (string) preg_replace('~^https?://~', '', $url) : (string) ($texts[$s['what']] ?? '');
                $bold = in_array($s['what'], ['url', 'house'], true);
                $size = min($h * 0.75, $bold ? 11.0 : 12.0);
                $width = PdfDoc::width($text, $size, $bold);
                $size = $width > $w ? $size * $w / $width : $size;   // dlouhý název se zmenší, aby se vešel
                $doc->text($x1, PdfDoc::H - $y1 - $h * 0.27, $text, $size, $bold, 'l', $s['what'] === 'url' ? '#234a3c' : '#1a1a1a');
            }
            $obj[$s['annot']] = (string) preg_replace('~/URI\s*\([^)]*\)~', '/URI (' . $url . ')', $obj[$s['annot']]);
        }
        $first = max(array_keys($obj)) + 1;
        $obj += $doc->overlayObjects($first);
        $layer = $first + 10;
        $obj[$layer + 1] = "<< /Length 2 >>\nstream\nq\n\nendstream";
        $draw = "Q q /SvjDopis Do Q\n";
        $obj[$layer + 2] = '<< /Length ' . strlen($draw) . " >>\nstream\n" . $draw . "\nendstream";
        $body = (string) preg_replace('~/Contents\s*\[?\s*((?:\d+ 0 R\s*)+)\]?~', '/Contents [' . ($layer + 1) . ' 0 R $1 ' . ($layer + 2) . ' 0 R] ', $obj[$page], 1);
        $body = preg_match('~/XObject\s*<<~', $body) ? preg_replace('~/XObject\s*<<~', '/XObject << /SvjDopis ' . $layer . ' 0 R ', $body, 1)
            : preg_replace('~/Resources\s*<<~', '/Resources << /XObject << /SvjDopis ' . $layer . ' 0 R >> ', $body, 1);
        $obj[$page] = (string) $body;
    }
    ksort($obj);
    $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $n = max(array_keys($obj)) + 1;
    $rows = array_fill(0, $n, "0000000000 65535 f \n");
    foreach ($obj as $i => $body) {
        $rows[$i] = sprintf("%010d 00000 n \n", strlen($out));
        $out .= "$i 0 obj\n" . rtrim($body) . "\nendobj\n";
    }
    return $out . "xref\n0 $n\n" . implode('', $rows) . 'trailer ' . preg_replace('~/Size\s+\d+~', '/Size ' . $n, $trailer) . "\nstartxref\n" . strlen($out) . "\n%%EOF\n";
}
/** Texty jednoho dopisu: název domu, komu patří a oslovení. Bez oslovení v seznamu se dopis obrací na celý výbor. */
function letter_texts(array $l): array
{
    $greeting = rtrim((string) ($l['greeting'] ?? ''), ' ,');
    return ['house' => (string) $l['company'], 'person' => $greeting !== '' ? 'K rukám: ' . $l['name'] : 'K rukám výboru', 'greeting' => ($greeting !== '' ? $greeting : 'Vážené členky, vážení členové výboru') . ','];
}
/** PDF, které dostane jeden adresát (společný dopis beze změny). */
function letter_pdf(array $l, string $pdf): string
{
    return ($l['code'] ?? '') !== '' ? letter_stamp($pdf, platform_url(letter_path($l)), letter_texts($l)) : $pdf;
}

// ---------- Krátké otázky po založení ----------

$GLOBALS['EXT_DASHBOARD'][] = 'letter_question_html';

/** Členové výboru z veřejného rejstříku pro doplnění jména (jednou za relaci). */
function letter_officers(): array
{
    if (!isset($_SESSION['letter_officers'])) {
        $o = setting('ico') !== '' ? ares_officers(setting('ico')) : [];
        $_SESSION['letter_officers'] = !empty($o['ok']) ? array_map(fn($m) => array_intersect_key($m, array_flip(['name', 'function', 'body'])), $o['members']) : [];
    }
    return $_SESSION['letter_officers'];
}
/** Otázka, na kterou se webu z dopisu právě ptáme (klíč LETTER_QUESTIONS), nebo null. */
const LETTER_QUESTIONS = ['time' => 'Co Vám ve výboru bere nejvíc času?', 'inform' => 'Jak dnes dáváte sousedům vědět, co se v domě děje?', 'blocker' => 'Co Vám na webu zatím chybí nebo Vám brání ho používat?'];
function letter_question(): ?string
{
    $q = TENANT !== '' ? setting('letter_question') : '';
    return isset(LETTER_QUESTIONS[$q]) ? $q : null;
}
/** Uloží odpověď (konzole → Odpovědi na dopisy) a připraví další otázku; prázdná odpověď = dál se neptat. */
function letter_question_done(string $answer): void
{
    $q = letter_question();
    if ($q === null) {
        return;
    }
    $keys = array_keys(LETTER_QUESTIONS);
    if (trim($answer) !== '') {
        opinion_save([$q => $answer, 'house' => site('name'), 'contact' => user()['email'] ?? '']);
    }
    tenant_set(TENANT, 'letter_question', trim($answer) === '' ? '' : ($keys[array_search($q, $keys, true) + 1] ?? ''));
    setting('__reset');
}
/** Karta s jednou otázkou na Spuštění webu a na Přehledu; '' když se neptáme. */
function letter_question_html(): string
{
    $q = is_admin() && !is_audit() && empty($_SESSION['partner']) ? letter_question() : null;
    if ($q === null) {
        return '';
    }
    $n = array_search($q, array_keys(LETTER_QUESTIONS), true) + 1;
    return '<form method="post" action="' . url('/admin/otazka-vyboru') . '" class="card form">' . csrf_field()
        . '<label>' . e(LETTER_QUESTIONS[$q]) . ' <textarea name="answer" rows="2" maxlength="' . OPINION_MAX . '"></textarea></label>'
        . '<p class="hint">Otázka ' . $n . ' ze ' . count(LETTER_QUESTIONS) . ', dobrovolná. Odpověď čtou lidé, kteří web tvoří.</p>'
        . '<div class="actions"><button class="btn btn-small" type="submit">Odeslat odpověď</button> <button class="btn btn-small btn-ghost" type="submit" name="ne" value="1">Neptejte se</button></div></form>';
}
