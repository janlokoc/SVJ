<?php
declare(strict_types=1);

/*
 * Blok C – technika: opakované činnosti s potvrzením přes QR kód (funkce 'cinnosti', edice Standard).
 *
 * - Výbor založí činnost (úklid schodiště každý pátek, údržba zeleně měsíčně, kontrola kotelny, zimní údržba chodníku…) a přiřadí dodavatele z evidence.
 * - Každá činnost má neuhodnutelnou adresu /hotovo/{token} (160 bitů náhody) – A5 list s QR kódem visí na místě.
 * - Pracovník firmy načte QR, zadá PIN firmy (nastaví výbor, uložen jen jako hash), volitelně poznámku a fotku, potvrdí „Hotovo“.
 *   Ukládá se čas a zkrácená IP adresa. Stránka bez přihlášení ukáže jen název a místo činnosti; špatný PIN se počítá
 *   do limitu pokusů (vlastní tabulka cin_attempts, princip jako login_attempts u přihlášení).
 * - Potvrzení se přiřadí k nejbližšímu termínu. Chybějící potvrzení den po termínu → e-mail správcům (denní úloha).
 * - Obyvatelé volitelně vidí „Kdy se naposledy uklízelo“ (/uklid).
 */

const CIN_FREQ = ['weekly' => 'Každý týden', 'biweekly' => 'Každý druhý týden', 'monthly' => 'Každý měsíc'];
const CIN_WEEKDAYS = [1 => 'pondělí', 2 => 'úterý', 3 => 'středa', 4 => 'čtvrtek', 5 => 'pátek', 6 => 'sobota', 7 => 'neděle'];
/** Limit pokusů o PIN: za 15 minut nejvýš tolik chybných z jedné IP adresy a na jednu činnost (ze všech adres). */
const CIN_FAIL_IP = 8;
const CIN_FAIL_TASK = 20;
/** Fotka k potvrzení: nejvýš tolik bajtů (před zmenšením). */
const CIN_PHOTO_BYTES = 15 * 1048576;

$GLOBALS['EXT_ADMIN_NAV']['/admin/cinnosti'] = ['Práce dodavatelů (QR)', 'Provoz domu'];
$GLOBALS['EXT_RESIDENT_NAV']['/uklid'] = ['Práce v domě', fn() => cin_public_visible()];
$GLOBALS['EXT_DAILY'][] = 'cin_daily';
$GLOBALS['EXT_DASHBOARD'][] = 'cin_dashboard_html';

function cin_ready(?PDO $pdo = null): void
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
    $text = $mysql ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''";
    $id = 'id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    // freq: weekly|biweekly|monthly; day: den v týdnu 1–7 (weekly/biweekly), den v měsíci 1–31 (monthly; 31 = poslední den).
    $pdo->exec("CREATE TABLE IF NOT EXISTS cin_tasks ($id, title {$s(191)}, place {$s(191)}, supplier_id $int, freq {$s(10)}, day $int, start_date {$s(10)},"
        . " token {$s(64)}, active $int, public_last $int, note $text, created_at {$s(19)})$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cin_pins (supplier_id $int, pin_hash {$s(255)}, updated_at {$s(19)}, PRIMARY KEY (supplier_id))$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cin_confirms ($id, task_id $int, due_date {$s(10)}, done_at {$s(19)}, supplier_id $int, note $text, photo {$s(80)}, ip {$s(64)})$end");
    // Chybné PINy (vzor login_attempts; vlastní tabulka, aby překlep pracovníka neblokoval přihlašování obyvatel ze stejné sítě).
    $pdo->exec("CREATE TABLE IF NOT EXISTS cin_attempts (ip {$s(45)}, at $int, task_id $int)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cin_alerts (task_id $int, due_date {$s(10)}, sent_at {$s(19)}, PRIMARY KEY (task_id, due_date))$end");
}

// ---------- Rozvrh ----------

/** Text rozvrhu: „Každý týden v pátek“, „Každý měsíc 15. den“. */
function cin_schedule_label(array $t): string
{
    $day = (int) $t['day'];
    return match ($t['freq']) {
        'monthly' => 'Každý měsíc ' . ($day >= 31 ? 'poslední den' : $day . '. den'),
        'biweekly' => 'Každý druhý týden – ' . (CIN_WEEKDAYS[$day] ?? ''),
        default => 'Každý týden – ' . (CIN_WEEKDAYS[$day] ?? ''),
    };
}
/** Termíny činnosti ve dnech $from–$to (včetně), nejdřív od data začátku. Vrací seznam 'Y-m-d' vzestupně. */
function cin_occurrences(array $t, string $from, string $to): array
{
    $start = (string) ($t['start_date'] ?: $from);
    $from = max($from, $start);
    if ($from > $to) {
        return [];
    }
    $out = [];
    $day = (int) $t['day'];
    if ($t['freq'] === 'monthly') {
        $m = new DateTimeImmutable(substr($from, 0, 7) . '-01');
        while ($m->format('Y-m-d') <= $to) {
            $d = $m->setDate((int) $m->format('Y'), (int) $m->format('n'), min(max(1, $day), (int) $m->format('t')))->format('Y-m-d');
            if ($d >= $from && $d <= $to) {
                $out[] = $d;
            }
            $m = $m->modify('+1 month');
        }
        return $out;
    }
    $day = min(7, max(1, $day));
    $d = new DateTimeImmutable($from);
    $d = $d->modify('+' . (($day - (int) $d->format('N') + 7) % 7) . ' days');
    // Každý druhý týden: počítá se od prvního termínu po datu začátku.
    $anchor = new DateTimeImmutable($start);
    $anchor = $anchor->modify('+' . (($day - (int) $anchor->format('N') + 7) % 7) . ' days');
    while ($d->format('Y-m-d') <= $to) {
        if ($t['freq'] !== 'biweekly' || intdiv((int) $anchor->diff($d)->days, 7) % 2 === 0) {
            $out[] = $d->format('Y-m-d');
        }
        $d = $d->modify('+7 days');
    }
    return $out;
}
/** Polovina periody ve dnech: potvrzení se přiřadí k nejbližšímu termínu, jen když je od něj nejvýš tak daleko. */
function cin_half_period(array $t): int
{
    return match ($t['freq']) {
        'monthly' => 15,
        'biweekly' => 7,
        default => 3,
    };
}
/** Termín, ke kterému se počítá potvrzení ze dne $date (nejbližší; při shodě dřívější), nebo '' když žádný není blízko. */
function cin_due_for(array $t, string $date): string
{
    $h = cin_half_period($t);
    $occ = cin_occurrences($t, date('Y-m-d', strtotime($date . ' -' . $h . ' days')), date('Y-m-d', strtotime($date . ' +' . $h . ' days')));
    $best = '';
    $bestDist = PHP_INT_MAX;
    foreach ($occ as $o) {
        $dist = abs((int) ((strtotime($o) - strtotime($date)) / 86400));
        if ($dist < $bestDist) {
            [$best, $bestDist] = [$o, $dist];
        }
    }
    return $best;
}
/** Další termín ode dne $today (včetně), nebo ''. */
function cin_next_due(array $t, ?string $today = null): string
{
    $today ??= date('Y-m-d');
    return cin_occurrences($t, $today, date('Y-m-d', strtotime($today . ' +62 days')))[0] ?? '';
}

// ---------- Činnosti ----------

function cin_token(): string
{
    do {
        $t = bin2hex(random_bytes(20));   // 160 bitů
    } while (ctype_digit($t));   // směrovač by čistě číselnou část adresy převedl na číslo
    return $t;
}
/** Vstup formuláře činnosti → [data, chyby]. */
function cin_input(array $in): array
{
    $g = fn(string $k) => trim((string) ($in[$k] ?? ''));
    $d = ['title' => mb_substr($g('title'), 0, 191), 'place' => mb_substr($g('place'), 0, 191), 'supplier_id' => (int) $g('supplier_id'), 'freq' => $g('freq'),
        'day' => (int) ($g('day') !== '' ? $g('day') : ($g('freq') === 'monthly' ? $g('monthday') : $g('weekday'))), 'start_date' => $g('start_date') ?: date('Y-m-d'), 'active' => isset($in['active']) ? 1 : 0,
        'public_last' => isset($in['public_last']) ? 1 : 0, 'note' => mb_substr($g('note'), 0, 1000)];
    $errors = [];
    if ($d['title'] === '') {
        $errors[] = 'Napište, o jakou činnost jde (např. Úklid schodiště).';
    }
    if (!isset(CIN_FREQ[$d['freq']])) {
        $errors[] = 'Vyberte, jak často se činnost opakuje.';
    } elseif ($d['freq'] === 'monthly' ? ($d['day'] < 1 || $d['day'] > 31) : !isset(CIN_WEEKDAYS[$d['day']])) {
        $errors[] = $d['freq'] === 'monthly' ? 'Zadejte den v měsíci (1–31).' : 'Vyberte den v týdnu.';
    }
    if (!$d['supplier_id'] || !val('SELECT 1 FROM suppliers WHERE id = ?', [$d['supplier_id']])) {
        $errors[] = 'Vyberte firmu (dodavatele), která činnost provádí.';
    }
    if (!valid_date($d['start_date'])) {
        $errors[] = 'Platí od: zadejte platné datum.';
    }
    return [$d, $errors];
}
function cin_save(array $d, int $id = 0): int
{
    cin_ready();
    $cols = ['title', 'place', 'supplier_id', 'freq', 'day', 'start_date', 'active', 'public_last', 'note'];
    $vals = array_map(fn($c) => $d[$c], $cols);
    if ($id) {
        q('UPDATE cin_tasks SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ?', [...$vals, $id]);
        return $id;
    }
    q('INSERT INTO cin_tasks (' . implode(', ', $cols) . ', token, created_at) VALUES (' . implode(',', array_fill(0, count($cols) + 2, '?')) . ')', [...$vals, cin_token(), date('Y-m-d H:i:s')]);
    return (int) db()->lastInsertId();
}
function cin_task(int $id): ?array
{
    cin_ready();
    return one('SELECT t.*, s.name supplier FROM cin_tasks t LEFT JOIN suppliers s ON s.id = t.supplier_id WHERE t.id = ?', [$id]);
}
/** Činnost podle tokenu z QR kódu (jen aktivní a jen platný tvar tokenu), nebo null. */
function cin_task_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
        return null;
    }
    cin_ready();
    $t = one('SELECT * FROM cin_tasks WHERE token = ? AND active = 1', [$token]);
    return $t && hash_equals((string) $t['token'], $token) ? $t : null;
}
function cin_tasks(bool $onlyActive = false): array
{
    cin_ready();
    return all('SELECT t.*, s.name supplier FROM cin_tasks t LEFT JOIN suppliers s ON s.id = t.supplier_id' . ($onlyActive ? ' WHERE t.active = 1' : '') . ' ORDER BY t.active DESC, t.title');
}
/** Nová adresa QR (starý vytištěný list přestane platit). */
function cin_token_renew(int $id): void
{
    cin_ready();
    q('UPDATE cin_tasks SET token = ? WHERE id = ?', [cin_token(), $id]);
}
function cin_delete(int $id): void
{
    cin_ready();
    foreach (all('SELECT photo FROM cin_confirms WHERE task_id = ?', [$id]) as $c) {
        cin_photo_unlink((string) $c['photo']);
    }
    q('DELETE FROM cin_confirms WHERE task_id = ?', [$id]);
    q('DELETE FROM cin_alerts WHERE task_id = ?', [$id]);
    q('DELETE FROM cin_attempts WHERE task_id = ?', [$id]);
    q('DELETE FROM cin_tasks WHERE id = ?', [$id]);
}

// ---------- PIN firmy ----------

/** Nastaví PIN firmy (4–8 číslic). Vrací text chyby, nebo null. */
function cin_pin_set(int $supplierId, string $pin): ?string
{
    cin_ready();
    if (!preg_match('/^\d{4,8}$/', $pin)) {
        return 'PIN musí mít 4 až 8 číslic.';
    }
    if (!val('SELECT 1 FROM suppliers WHERE id = ?', [$supplierId])) {
        return 'Dodavatel v evidenci není.';
    }
    q('DELETE FROM cin_pins WHERE supplier_id = ?', [$supplierId]);
    q('INSERT INTO cin_pins (supplier_id, pin_hash, updated_at) VALUES (?,?,?)', [$supplierId, password_hash($pin, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    return null;
}
function cin_pin_check(int $supplierId, string $pin): bool
{
    cin_ready();
    $h = (string) val('SELECT pin_hash FROM cin_pins WHERE supplier_id = ?', [$supplierId]);
    return $h !== '' && preg_match('/^\d{4,8}$/', $pin) && password_verify($pin, $h);
}
function cin_pin_suppliers(): array
{
    cin_ready();
    return array_column(all('SELECT supplier_id, updated_at FROM cin_pins'), 'updated_at', 'supplier_id');
}

// ---------- Ochrana proti zkoušení PINu ----------

/** Je zkoušení PINu z této adresy nebo na tuto činnost zablokované (15 minut)? */
function cin_blocked(int $taskId, ?string $ip = null): bool
{
    cin_ready();
    $ip ??= client_ip();
    q('DELETE FROM cin_attempts WHERE at < ?', [time() - 900]);
    return (int) val('SELECT COUNT(*) FROM cin_attempts WHERE ip = ?', [$ip]) >= CIN_FAIL_IP
        || (int) val('SELECT COUNT(*) FROM cin_attempts WHERE task_id = ?', [$taskId]) >= CIN_FAIL_TASK;
}
function cin_fail(int $taskId, ?string $ip = null): void
{
    cin_ready();
    q('INSERT INTO cin_attempts (ip, at, task_id) VALUES (?,?,?)', [$ip ?? client_ip(), time(), $taskId]);
}
/** Zkrácená IP adresa (bez posledního bloku): 192.168.10.x, 2001:db8:1::. */
function cin_ip_short(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return preg_replace('/\.\d+$/', '.x', $ip);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $full = explode(':', (string) inet_ntop((string) inet_pton($ip)));
        $groups = array_slice(array_values(array_filter($full, fn($g) => $g !== '')), 0, 3);
        return implode(':', $groups) . '::';
    }
    return '';
}

/**
 * Potvrzení činnosti pracovníkem (stránka z QR kódu). Vrací ['ok' => bool, 'error' => text, 'due' => termín, 'at' => čas].
 * $photoPath: dočasný soubor fotky nebo null.
 */
function cin_confirm(array $t, string $pin, string $note, ?string $photoPath = null, ?string $ip = null, ?int $now = null): array
{
    cin_ready();
    $ip ??= client_ip();
    $now ??= time();
    if (cin_blocked((int) $t['id'], $ip)) {
        return ['ok' => false, 'error' => 'Příliš mnoho chybných pokusů. Zkuste to prosím za 15 minut.', 'blocked' => true];
    }
    if (!cin_pin_check((int) $t['supplier_id'], $pin)) {
        cin_fail((int) $t['id'], $ip);
        return ['ok' => false, 'error' => 'PIN nesouhlasí. Zkontrolujte ho a zkuste to znovu.'];
    }
    $photo = '';
    if ($photoPath !== null) {
        $r = function_exists('listing_photo_process') ? listing_photo_process($photoPath) : 'Fotku se nepodařilo zpracovat.';
        if (is_string($r)) {
            return ['ok' => false, 'error' => $r . ' Potvrzení se neuložilo – zkuste to bez fotky nebo s jinou fotkou.'];
        }
        $photo = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents(cin_photo_dir() . '/' . $photo, $r['large']) === false) {
            $photo = '';
        }
    }
    $today = date('Y-m-d', $now);
    $due = cin_due_for($t, $today);
    q('INSERT INTO cin_confirms (task_id, due_date, done_at, supplier_id, note, photo, ip) VALUES (?,?,?,?,?,?,?)',
        [(int) $t['id'], $due, date('Y-m-d H:i:s', $now), (int) $t['supplier_id'], mb_substr(trim($note), 0, 500), $photo, cin_ip_short($ip)]);
    return ['ok' => true, 'error' => '', 'due' => $due, 'at' => date('Y-m-d H:i:s', $now)];
}
function cin_photo_dir(): string
{
    $dir = UPLOAD_DIR . '/cinnosti';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}
function cin_photo_unlink(string $name): void
{
    if (preg_match('/^[a-f0-9]{32}\.jpg$/', $name)) {
        @unlink(cin_photo_dir() . '/' . $name);
    }
}

// ---------- Přehled ----------

/**
 * Stav termínů činnosti ve dnech $from–$to: [['date', 'state' => 'done'|'late'|'missing'|'today'|'planned', 'confirm' => první potvrzení nebo null]],
 * nejnovější první. 'late' = potvrzeno až po termínu.
 */
function cin_history(array $t, string $from, string $to, ?string $today = null): array
{
    cin_ready();
    $today ??= date('Y-m-d');
    $confirms = [];
    foreach (all('SELECT * FROM cin_confirms WHERE task_id = ? AND due_date BETWEEN ? AND ? ORDER BY done_at', [(int) $t['id'], $from, $to]) as $c) {
        $confirms[$c['due_date']][] = $c;
    }
    $out = [];
    foreach (array_reverse(cin_occurrences($t, $from, $to)) as $d) {
        $c = $confirms[$d][0] ?? null;
        $state = $c ? (substr($c['done_at'], 0, 10) > $d ? 'late' : 'done') : ($d < $today ? 'missing' : ($d === $today ? 'today' : 'planned'));
        $out[] = ['date' => $d, 'state' => $state, 'confirm' => $c, 'all' => $confirms[$d] ?? []];
    }
    return $out;
}
/** Poslední potvrzení činnosti, nebo null. */
function cin_last_confirm(int $taskId): ?array
{
    cin_ready();
    return one('SELECT * FROM cin_confirms WHERE task_id = ? ORDER BY done_at DESC LIMIT 1', [$taskId]);
}
/** Počet termínů bez potvrzení za posledních 30 dní (aktivní činnosti, do včerejška). */
function cin_missing_count(?string $today = null): int
{
    $today ??= date('Y-m-d');
    $n = 0;
    foreach (cin_tasks(true) as $t) {
        foreach (cin_history($t, date('Y-m-d', strtotime($today . ' -30 days')), date('Y-m-d', strtotime($today . ' -1 day')), $today) as $h) {
            $n += $h['state'] === 'missing' ? 1 : 0;
        }
    }
    return $n;
}

/**
 * Denní úloha: termíny z posledních 14 dní (nejpozději včera), ke kterým nepřišlo potvrzení a ještě se o nich nepsalo
 * → jeden e-mail správcům. Vrací počet nově ohlášených chybějících potvrzení.
 */
function cin_daily(?string $today = null): int
{
    if (function_exists('plan_has') && !plan_has('cinnosti')) {
        return 0;
    }
    cin_ready();
    $today ??= date('Y-m-d');
    $from = date('Y-m-d', strtotime($today . ' -14 days'));
    $to = date('Y-m-d', strtotime($today . ' -1 day'));
    $missing = [];
    foreach (cin_tasks(true) as $t) {
        foreach (cin_history($t, $from, $to, $today) as $h) {
            if ($h['state'] === 'missing' && !val('SELECT 1 FROM cin_alerts WHERE task_id = ? AND due_date = ?', [(int) $t['id'], $h['date']])) {
                $missing[] = [$t, $h['date']];
            }
        }
    }
    if (!$missing) {
        return 0;
    }
    $lines = array_map(fn($x) => '- ' . $x[0]['title'] . ($x[0]['place'] !== '' ? ' (' . $x[0]['place'] . ')' : '') . ': ' . cz_date($x[1]) . ($x[0]['supplier'] ? ', ' . $x[0]['supplier'] : ''), $missing);
    $text = "Dobrý den,\n\nk těmto pravidelným činnostem nepřišlo potvrzení, že jsou hotové:\n\n" . implode("\n", $lines)
        . "\n\nMožná pracovník zapomněl načíst QR kód, nebo se činnost neprovedla. Přehled potvrzení: " . absolute_url('/admin/cinnosti') . "\n";
    foreach (all("SELECT email FROM users WHERE role = 'admin' AND active = 1") as $a) {
        send_mail($a['email'], 'Chybí potvrzení práce dodavatele – ' . site('name'), $text);
    }
    foreach ($missing as [$t, $d]) {
        q('INSERT INTO cin_alerts (task_id, due_date, sent_at) VALUES (?,?,?)', [(int) $t['id'], $d, date('Y-m-d H:i:s')]);
    }
    return count($missing);
}
function cin_dashboard_html(): string
{
    if (function_exists('plan_has') && !plan_has('cinnosti')) {
        return '';
    }
    $n = cin_missing_count();
    return $n ? '<div class="flash flash-info">Chybí potvrzení práce dodavatele (za 30 dní): <strong>' . $n . '</strong>. <a href="' . e(url('/admin/cinnosti')) . '">Zobrazit přehled</a></div>' : '';
}
/** Ukazuje se obyvatelům stránka „Práce v domě“? (Funkce v edici a aspoň jedna činnost s volbou „ukázat obyvatelům“.) */
function cin_public_visible(): bool
{
    if (function_exists('plan_has') && !plan_has('cinnosti')) {
        return false;
    }
    cin_ready();
    return (bool) val('SELECT 1 FROM cin_tasks WHERE active = 1 AND public_last = 1 LIMIT 1');
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
// cin_alerts = odeslaná upozornění na nepotvrzený úklid (bez nich by se po obnově poslala znovu).
// cin_attempts se nezálohuje: chybné PINy z IP adres (ochrana proti hádání), mažou se samy.
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'cin_ready', 'tables' => ['cin_tasks', 'cin_pins', 'cin_confirms', 'cin_alerts']];
