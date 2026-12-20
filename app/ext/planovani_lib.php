<?php
declare(strict_types=1);

/*
 * Naplánované odeslání (edice Standard, funkce 'planovani'): hromadný e-mail i aktualita „později“ – v den a čas, který zvolí výbor.
 *
 * - Naplánované položky jsou v tabulce domu sched_items (kind 'mailing' | 'post', run_at, status waiting/running/done/failed/canceled,
 *   payload = obsah zprávy nebo aktuality). Dokud neodešly, jdou upravit nebo zrušit (/admin/naplanovano).
 * - Kdy se odešlou: soubor storage/sched-due/<dům> nese čas nejbližší položky.
 *   · každá návštěva webu domu po tom čase je odešle po vyřízení požadavku (app/ext/routes_planovani.php),
 *   · plánovač hostingu (webcron /cron/<klíč>, README: každých 15–30 minut) probudí domy, kterým čas nastal (sched_cron).
 *   Proto se v administraci uvádí „nejpozději do SCHED_CRON_MINUTES minut po zvoleném čase“.
 * - E-maily jdou přes frontu (app/mailq_lib.php): nad hodinový limit hostingu odcházejí postupně.
 * - Aktualita se do tabulky posts zapíše až při zveřejnění (posts.published_at je jen datum), stejně jako přílohy do Dokumentů –
 *   do té doby ji obyvatelé nevidí ani v hledání.
 */

/** Jak často běží plánovač hostingu (webcron) – nastavuje se u hostingu, README doporučuje 15–30 minut. */
const SCHED_CRON_MINUTES = 30;
const SCHED_KINDS = ['mailing' => 'E-mail', 'post' => 'Aktualita'];
const SCHED_STATUS = ['waiting' => 'čeká', 'running' => 'odesílá se', 'done' => 'odesláno', 'failed' => 'nepodařilo se', 'canceled' => 'zrušeno'];

$GLOBALS['EXT_ADMIN_NAV']['/admin/naplanovano'] = ['Naplánované odeslání', 'Komunikace'];
$GLOBALS['EXT_CRON'][] = 'sched_cron';

function sched_ready(?PDO $pdo = null): void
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
    $int = $mysql ? 'INT' : 'INTEGER';
    $pdo->exec('CREATE TABLE IF NOT EXISTS sched_items (id ' . ($mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT')
        . ", kind {$s(10)}, run_at {$s(19)}, status {$s(10)}, title {$s(200)}, payload " . ($mysql ? 'MEDIUMTEXT NOT NULL' : "TEXT NOT NULL DEFAULT ''")
        . ", created_by $int NOT NULL DEFAULT 0, created_at {$s(19)}, done_at {$s(19)}, result_id $int NOT NULL DEFAULT 0, error {$s(500)})"
        . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
}

function sched_on(): bool
{
    return plan_has('planovani');
}

/** Čas z formuláře (datetime-local „2026-12-01T18:30“ nebo „2026-12-01 18:30“) → „2026-12-01 18:30:00“, jinak null. */
function sched_parse_time(string $input): ?string
{
    $input = str_replace('T', ' ', trim($input));
    foreach (['!Y-m-d H:i', '!Y-m-d H:i:s'] as $f) {
        $d = DateTime::createFromFormat($f, $input);
        if ($d && $d->format($f === '!Y-m-d H:i' ? 'Y-m-d H:i' : 'Y-m-d H:i:s') === $input) {
            return $d->format('Y-m-d H:i:00');
        }
    }
    return null;
}
/** Chyba zvoleného času, nebo null. Čas musí být aspoň 5 minut dopředu a nejvýš rok. */
function sched_time_error(?string $at, ?int $now = null): ?string
{
    $now ??= time();
    if ($at === null) {
        return 'Zadejte platné datum a čas odeslání.';
    }
    $t = strtotime($at);
    if ($t < $now + 300) {
        return 'Čas odeslání musí být alespoň 5 minut od teď.';
    }
    if ($t > $now + 366 * 86400) {
        return 'Naplánovat jde nejvýš rok dopředu.';
    }
    return null;
}
/** Text pro administraci: kdy nejpozději položka odejde (poctivě podle toho, jak často běží plánovač). */
function sched_delay_note(): string
{
    return 'Odejde nejpozději do ' . SCHED_CRON_MINUTES . ' minut po zvoleném čase (tak často běží plánovač služby); když web v tu dobu někdo otevře, odejde hned.';
}

function sched_add(string $kind, string $at, array $payload, string $title, int $by): int
{
    sched_ready();
    q('INSERT INTO sched_items (kind, run_at, status, title, payload, created_by, created_at) VALUES (?,?,?,?,?,?,?)',
        [$kind, $at, 'waiting', mb_substr($title, 0, 200), json_encode($payload, JSON_UNESCAPED_UNICODE), $by, date('Y-m-d H:i:s')]);
    $id = (int) db()->lastInsertId();
    sched_marker_refresh();
    return $id;
}
function sched_get(int $id): ?array
{
    sched_ready();
    $r = one('SELECT * FROM sched_items WHERE id = ?', [$id]);
    if ($r) {
        $r['data'] = (array) json_decode((string) $r['payload'], true);
    }
    return $r;
}
/** Úprava čekající položky. Vrací false, když už odešla nebo byla zrušena. */
function sched_update(int $id, string $at, array $payload, string $title): bool
{
    sched_ready();
    $ok = q("UPDATE sched_items SET run_at = ?, payload = ?, title = ? WHERE id = ? AND status = 'waiting'",
        [$at, json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($title, 0, 200), $id])->rowCount() > 0;
    sched_marker_refresh();
    return $ok;
}
/** Zrušení čekající položky (u aktuality se smažou i nahrané přílohy, které zatím nikde nejsou). */
function sched_cancel(int $id): bool
{
    $item = sched_get($id);
    if (!$item || q("UPDATE sched_items SET status = 'canceled', done_at = ? WHERE id = ? AND status = 'waiting'", [date('Y-m-d H:i:s'), $id])->rowCount() === 0) {
        return false;
    }
    foreach ((array) ($item['data']['uploads'] ?? []) as $up) {
        $f = basename((string) ($up[0] ?? ''));
        if ($f !== '' && is_file(UPLOAD_DIR . '/' . $f)) {
            @unlink(UPLOAD_DIR . '/' . $f);
        }
    }
    sched_marker_refresh();
    return true;
}
/** Čekající položky (nejbližší nahoře) a posledních 20 vyřízených. */
function sched_list(): array
{
    sched_ready();
    return [
        all("SELECT s.*, u.name author FROM sched_items s LEFT JOIN users u ON u.id = s.created_by WHERE s.status IN ('waiting','running') ORDER BY s.run_at, s.id"),
        all("SELECT s.*, u.name author FROM sched_items s LEFT JOIN users u ON u.id = s.created_by WHERE s.status NOT IN ('waiting','running') ORDER BY s.id DESC LIMIT 20"),
    ];
}

// ---------- Spuštění ----------

/** Odešle / zveřejní položky, jejichž čas nastal. Vrací počet vyřízených. */
function sched_run(?int $now = null): int
{
    sched_ready();
    $now ??= time();
    $done = 0;
    foreach (all("SELECT id FROM sched_items WHERE status = 'waiting' AND run_at <= ? ORDER BY run_at, id", [date('Y-m-d H:i:s', $now)]) as $r) {
        // Převzetí položky: jen jeden běh (souběžné návštěvy, cron) ji smí odeslat.
        if (q("UPDATE sched_items SET status = 'running' WHERE id = ? AND status = 'waiting'", [$r['id']])->rowCount() === 0) {
            continue;
        }
        $item = sched_get((int) $r['id']);
        try {
            [$resultId, $error] = sched_exec($item);
        } catch (Throwable $e) {
            error_log('SVJ web, naplánované odeslání: ' . $e->getMessage());
            [$resultId, $error] = [0, 'Chyba při odesílání.'];
        }
        q('UPDATE sched_items SET status = ?, done_at = ?, result_id = ?, error = ? WHERE id = ?',
            [$error === null ? 'done' : 'failed', date('Y-m-d H:i:s'), $resultId, mb_substr((string) $error, 0, 500), $item['id']]);
        $done++;
    }
    sched_marker_refresh();
    return $done;
}
/** Provede jednu položku. Vrací [id výsledku (zpráva / aktualita), chyba|null]. */
function sched_exec(array $item): array
{
    $d = $item['data'];
    $by = (int) $item['created_by'];
    if ($item['kind'] === 'mailing') {
        if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
            return [0, 'Není nastavená adresa odesílatele e-mailů (Nastavení).'];
        }
        [$who, $where] = rcpt_normalize((string) ($d['audience'] ?? 'owners'), (string) ($d['scope'] ?? ''));
        if ($limitError = plan_limit_error('mails', count(rcpt_users($who, $where)))) {
            return [0, $limitError];
        }
        $res = mailing_deliver(['subject' => (string) $d['subject'], 'body' => (string) $d['body'], 'audience' => $who, 'scope' => $where], $by);
        return [$res['id'], $res['failed'] && !$res['sent'] ? 'Zprávu se nepodařilo odeslat nikomu.' : null];
    }
    if ($item['kind'] === 'post') {
        $visKey = isset(VISIBILITY[$d['visibility'] ?? '']) ? $d['visibility'] : 'public';
        [$vis, $own] = vis_store($visKey);
        owners_only_ready();
        $today = date('Y-m-d');
        q('INSERT INTO posts (title, body, visibility, owners_only, pinned, published_at, author_id) VALUES (?,?,?,?,?,?,?)',
            [(string) $d['title'], (string) ($d['body'] ?? ''), $vis, $own, empty($d['pinned']) ? 0 : 1, $today, $by ?: null]);
        $postId = (int) db()->lastInsertId();
        $docs = array_map('intval', (array) ($d['documents'] ?? []));
        foreach ((array) ($d['uploads'] ?? []) as [$filename, $orig, $size]) {
            if (!is_file(UPLOAD_DIR . '/' . basename((string) $filename))) {
                continue;
            }
            q('INSERT INTO documents (title, category, visibility, owners_only, filename, original_name, size, doc_date) VALUES (?,?,?,?,?,?,?,?)',
                [pathinfo((string) $orig, PATHINFO_FILENAME), 'oznameni', $vis, $own, basename((string) $filename), (string) $orig, (int) $size, $today]);
            $docs[] = (int) db()->lastInsertId();
        }
        foreach (array_unique($docs) as $docId) {
            if (val('SELECT 1 FROM documents WHERE id = ?', [$docId])) {
                q('INSERT INTO post_documents (post_id, document_id) VALUES (?,?)', [$postId, $docId]);
            }
        }
        push_notify(vis_recipient_ids(array_diff(push_all_user_ids(), [$by]), $visKey), site('name'), 'Nová aktualita: ' . $d['title'], '/aktuality/' . $postId);
        function_exists('aif_tr_queue') && aif_tr_queue('post', $postId);   // AI blok F: překlad při zveřejnění
        audit('Naplánovaná aktualita zveřejněna', (string) $d['title'], $by ?: null);
        // „Rozeslat e-mailem obyvatelům“: e-mail odejde až se zveřejněním. Aktualita je venku i tehdy, když e-mail neodejde.
        if (!empty($d['mail']) && ($out = post_mail_out($postId, $by)) && $out['error']) {
            return [$postId, 'Aktualita je zveřejněná. ' . $out['error']];
        }
        return [$postId, null];
    }
    return [0, 'Neznámý druh položky.'];
}

// ---------- Kdy spustit ----------

function sched_marker_file(?string $tenant = null): string
{
    $tenant ??= defined('TENANT') ? TENANT : '';
    return ROOT_STORAGE . '/sched-due/' . ($tenant !== '' ? preg_replace('/[^a-z0-9\-]/', '', $tenant) : '_');
}
/** Zapíše čas nejbližší čekající položky (nebo soubor smaže, když nic nečeká). */
function sched_marker_refresh(): void
{
    $next = val("SELECT MIN(run_at) FROM sched_items WHERE status = 'waiting'");
    $file = sched_marker_file();
    if (!$next) {
        if (is_file($file)) {
            @unlink($file);
        }
        return;
    }
    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0700, true);
    }
    @file_put_contents($file, (string) strtotime((string) $next));
}
/** Nastal čas některé položky tohoto webu? (Levná kontrola souboru při každé návštěvě.) */
function sched_is_due(?int $now = null): bool
{
    $file = sched_marker_file();
    return is_file($file) && (int) @file_get_contents($file) <= ($now ?? time());
}
/**
 * Z plánovače hostingu (/cron/<klíč>): na platformě otevře úvodní stránku domů, kterým nastal čas naplánované položky
 * (návštěva je odešle), u samostatného webu je odešle hned. Vrací řádek do výpisu cronu.
 */
function sched_cron(): string
{
    if (!(function_exists('platform_enabled') && platform_enabled())) {
        if (!is_file(sched_marker_file()) || !sched_is_due()) {
            return '';
        }
        return 'Naplánované odeslání: vyřízeno ' . sched_run() . "\n";
    }
    $woke = 0;
    foreach (glob(ROOT_STORAGE . '/sched-due/*') ?: [] as $file) {
        if ((int) @file_get_contents($file) > time()) {
            continue;
        }
        $t = tenant_row(basename($file));
        if (!$t || empty($t['active'])) {
            @unlink($file);
            continue;
        }
        $ch = curl_init(tenant_url($t, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'spolecnyweb-cron/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        curl_exec($ch);
        $woke += curl_getinfo($ch, CURLINFO_RESPONSE_CODE) > 0 ? 1 : 0;
        curl_close($ch);
    }
    return $woke ? "Naplánované odeslání: probuzeno webů $woke\n" : '';
}

// Záloha dat ke stažení (app/extra_lib.php backup_ext_tables).
$GLOBALS['EXT_BACKUP'][] = ['ready' => 'sched_ready', 'tables' => ['sched_items']];
