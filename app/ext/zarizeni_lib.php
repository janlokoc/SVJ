<?php
declare(strict_types=1);

/*
 * Konzole → Co je potřeba zařídit: externí účty a smlouvy (data v app/operator_todo_data.php) s podrobným postupem
 * a stavem, který web pozná sám (údaje v storage/config.php, stav funkce v Beta programu). Nahrazuje čtení souboru
 * UKOLY-PROVOZOVATELE.md. Od 1/2027 jdou úkoly přidávat a měnit i přes MCP konzole bez nasazení (operator_todo_save, tabulka operator_todos).
 */

/** Úkoly, jejichž splnění web nepozná – provozovatel je potvrdí tlačítkem „Hotovo“ (pset todo_done_<klíč>). */
const OPERATOR_TODO_MANUAL = ['rozhovory', 'test-odpovedi-emailem', 'dmarc', 'dns-caa', 'search-dotazy', 'ucetni-kredit', 'ukazky-exportu', 'pentest', 'google-search', 'seznam-webmaster', 'bing-webmaster', 'propagace', 'sklik-dotazy', 'zaloha-otevrit', 'jednani-domu', 'sms-smlouva', 'facebook-stranka', 'dopisy-vyborum', 'api-klic', 'provozovatel', 'hosting-provozovatel', 'google-play', 'app-store', 'bankid-sign', 'katastr-cena', 'hosting-vypadky', 'hlas-videa', 'banky-api', 'edc-podklady', 'ai-limit', 'datova-schranka', 'prispevek', 'prispevek-dopisy'];
/**
 * Kdy úkol vznikl (řazení od nejnovějšího). Každý nový úkol v operator_todo_data.php sem musí dostat datum
 * (hlídá OperatorTodoTest).
 */
const OPERATOR_TODO_ADDED = [
    'zaloha-otevrit' => '2027-01-02 15:00', 'jednani-domu' => '2027-01-02 15:00', 'sms-smlouva' => '2027-01-02 15:00', 'facebook-stranka' => '2027-01-02 15:00', 'dopisy-vyborum' => '2027-01-02 15:00',
    'prispevek-dopisy' => '2027-01-02 13:10', 'hosting-provozovatel' => '2027-01-02 10:10', 'prispevek' => '2026-12-31 23:50',
    'zkouska-zaloh' => '2026-12-31 00:10', 'zalohy-r2' => '2026-12-31 00:30',
    'podklad-pravnik' => '2027-01-01 23:40', 'podklad-ucetni' => '2026-12-30 23:05',
    'smlouva-ai' => '2026-12-30 21:55', 'datova-schranka' => '2026-12-30 22:00',
    'kompas' => '2026-12-06 07:15', 'cron' => '2026-12-01 17:24', 'inbound' => '2026-12-01 19:41', 'priprava' => '2026-12-09 19:48',
    'monitor' => '2026-12-01 21:04', 'monitor-api' => '2026-12-04 18:31', 'katastr-cena' => '2026-12-05 07:13',
    'rozhovory' => '2026-12-12 23:30', 'nasazeni-tlacitkem' => '2026-12-12 20:00', 'konzole-2fa' => '2026-12-12 21:00', 'test-odpovedi-emailem' => '2026-12-12 21:01', 'dmarc' => '2026-12-12 21:02', 'dns-caa' => '2026-12-22 09:00', 'search-dotazy' => '2026-12-12 21:03', 'ucetni-kredit' => '2026-12-12 21:04', 'ukazky-exportu' => '2026-12-12 21:06', 'pentest' => '2026-12-12 21:07', 'google-search' => '2026-12-01 18:00', 'seznam-webmaster' => '2026-12-01 18:00',
    'bing-webmaster' => '2026-12-09 08:24', 'propagace' => '2026-12-01 18:00', 'sklik-dotazy' => '2027-01-02 15:00', 'ai-limit' => '2026-12-25 12:00', 'api-klic' => '2026-12-01 17:24',
    'provozovatel' => '2026-12-01 17:24', 'sso-google' => '2026-12-01 08:36', 'sso-microsoft' => '2026-12-01 08:36',
    'sso-facebook' => '2026-12-01 08:36', 'sso-apple' => '2026-12-23 18:00', 'sms' => '2026-12-01 08:36', 'dopisy' => '2026-12-28 19:00', 'katastr' => '2026-12-01 08:36', 'katastr-api' => '2026-12-01 19:20',
    'exekuce' => '2026-12-01 08:36', 'bankid' => '2026-12-01 08:36', 'google-play' => '2026-12-01 08:36', 'app-store' => '2026-12-01 22:34',
    'bankid-sign' => '2026-12-01 22:34', 'edc-podklady' => '2026-12-25 00:40', 'hosting-vypadky' => '2026-12-09 06:12', 'hlas-videa' => '2026-12-07 12:33',
    'kdo-za-tim' => '2026-12-08 08:50', 'isir' => '2026-12-01 08:36', 'banky-api' => '2026-12-09 23:50',
];
/** Úkoly s nejvyšší prioritou (rozhodnutí provozovatele): v seznamu jsou vždy nahoře, se štítkem. */
const OPERATOR_TODO_PRIORITY = [];
/** Na řadě teď, v pořadí podle naléhavosti (rozhodnutí provozovatele 2. 1. 2027: mít v konzoli vše, co je na něm). Ostatní úkoly jsou pod nimi jako „Později“. */
const OPERATOR_TODO_NEXT = ['hosting-provozovatel', 'sso-facebook', 'podklad-pravnik', 'sklik-dotazy', 'zaloha-otevrit', 'sms-smlouva', 'jednani-domu', 'prispevek', 'facebook-stranka', 'katastr-api', 'dopisy-vyborum', 'search-dotazy'];
/** Opakované úkoly: „Hotovo“ platí čtyři týdny, pak se úkol sám vrátí (ukládá se datum). */
const OPERATOR_TODO_MONTHLY = ['search-dotazy'];
/** Zaparkované od začátku: další přihlašovací služby se přidají, až o ně bude zájem (rozhodnutí provozovatele 25. 12. 2026; Facebook se zařizuje od 2. 1. 2027). Vrátit jdou tlačítkem. */
const OPERATOR_TODO_PARKED = ['sso-microsoft', 'sso-apple', 'google-play', 'app-store'];   // aplikace v obchodech: počkat na zájem SVJ (28. 12. 2026)
/** Položky s vypočteným stavem: [key => data + 'ready' (údaje nastavené), 'stage' (off/beta/on/''), 'missing' (co chybí)]. */
function operator_todo(): array
{
    $out = [];
    $data = (array) require __DIR__ . '/../operator_todo_data.php';
    $saved = operator_todo_saved();
    $order = operator_todo_next();
    foreach ($data + array_map(fn() => ['', '', [], '', '', '', ''], $saved) as $key => [$title, $why, $steps, $config, $cost, $beta, $callback]) {
        $key = (string) $key;
        $own = !isset($data[$key]);   // úkol jen z databáze, v kódu není
        $row = $saved[$key] ?? null;
        if ($row && $row['title'] !== '') {
            [$title, $why, $steps, $cost] = [$row['title'], $row['why'], (array) json_decode($row['steps'], true), $row['cost']];
        }
        $missing = '';
        if ($own) {
            $ready = pset('todo_done_' . $key) === '1';
        } elseif (str_starts_with($key, 'sso-')) {
            $p = substr($key, 4);
            $miss = function_exists('sso_missing') ? sso_missing($p) : ['client_id'];
            $ready = !$miss;
            $missing = $miss ? trim('V config.php chybí: ' . implode(', ', $miss) . '. ' . (function_exists('sso_missing_hint') ? sso_missing_hint($p) : '')) : '';
        } elseif ($key === 'sms') {
            // Brána vybraná v konzoli (SMS) a všechny její údaje v config.php.
            $prov = pset('sms_provider');
            $miss = in_array($prov, ['gosms', 'bulkgate'], true) && function_exists('sms_config_missing') ? sms_config_missing($prov) : [];
            $ready = in_array($prov, ['gosms', 'bulkgate'], true) && !$miss;
            $missing = !in_array($prov, ['gosms', 'bulkgate'], true)
                ? 'V konzoli → SMS ještě není vybraná brána (teď „Jen záznam“ – nic se neodešle). Vyberte GoSMS nebo BulkGate.'
                : ($miss ? 'V config.php chybí pro ' . (SMS_PROVIDERS[$prov] ?? $prov) . ': ' . implode(', ', $miss) : '');
        } elseif ($key === 'podklad-ucetni') {
            $ready = pset('udot_done_at') !== '';
            $missing = $ready ? '' : (udot_code() === '' ? 'Odkaz pro účetní ještě není vytvořený.' : 'Účetní zatím odpovědi neodeslala.');
        } elseif ($key === 'podklad-pravnik') {
            $ready = udot_done_at('pravnik') !== '';
            $missing = $ready ? '' : (udot_code('pravnik') === '' ? 'Odkaz pro právníka ještě není vytvořený.' : 'Právník zatím odpovědi neodeslal.');
        } elseif ($key === 'smlouva-ai') {
            $ready = dpaz_announced() && !dpaz_waiting_all();
            $missing = $ready ? '' : (!dpaz_announced() ? 'Oznámení domům ještě neodešlo.' : 'Některým domům oznámení neodešlo.');
        } elseif ($key === 'zkouska-zaloh') {
            $z = zalohy_state();
            $ready = $z !== null && zalohy_ok($z);
            $missing = $ready ? '' : ($z === null ? 'Záloha hostingu ještě nebyla zkontrolovaná.' : ($z['found'] ? 'Poslední kontrola našla nedostatky.' : (!empty($z['blocked']) ? 'Web nesměl číst složku se zálohou, povolte ji podle postupu.' : 'Při poslední kontrole web zálohu nenašel.')));
        } elseif ($key === 'zalohy-r2') {
            $ready = kopie_config() !== null && pset('kopie_zkouska') !== '';
            $missing = $ready ? '' : (kopie_config() === null ? 'V config.php chybí část zaloha_r2, nebo některý údaj nemá správný tvar.' : 'Spojení s úložištěm ještě nebylo vyzkoušené.');
        } elseif ($key === 'dopisy') {
            $ready = dopis_configured();
            $missing = $ready ? '' : 'V config.php chybí část dopisonline (user, password).';
        } elseif ($key === 'cron') {
            $ready = function_exists('cron_healthy') && cron_healthy();
            $missing = $ready ? '' : ((string) (app_config()['cron_key'] ?? '') === ''
                ? 'V config.php chybí cron_key.'
                : 'Klíč v config.php je, ale plánovač za posledních 26 hodin neběžel – zkontrolujte secret CRON_URL na GitHubu a spusťte „Denní úlohy webů“ ručně.');
        } elseif ($key === 'priprava') {
            $ready = filter_var(pset('contact_email'), FILTER_VALIDATE_EMAIL) !== false;
        } elseif ($key === 'monitor') {
            $ready = preg_match('~^https://~', pset('status_monitor_url')) === 1;
        } elseif ($key === 'monitor-api') {
            [$ready, $missing] = function_exists('uptime_todo_state') ? uptime_todo_state() : [false, ''];
        } elseif ($key === 'inbound') {
            // Bez části inbound v config.php je funkce vypnutá (nepovinná); jinak hotovo, dokud poslední kontrola neskončila chybou.
            $st = function_exists('inbound_on') && inbound_on() ? inbound_state() : [];
            $err = (string) ($st['last_error'] ?? '') !== '' && (string) ($st['last_error_at'] ?? '') >= (string) ($st['last_ok'] ?? '');
            $ready = !$err;
            $missing = $err ? 'Poslední kontrola schránky (' . substr((string) $st['last_error_at'], 0, 16) . '): ' . mb_strimwidth((string) $st['last_error'], 0, 200, '…') : '';
        } elseif ($key === 'konzole-2fa') {
            $ready = (int) pq('SELECT COUNT(*) FROM super_admins WHERE totp_enabled = 1')->fetchColumn() > 0;
            $missing = $ready ? '' : 'Žádný správce konzole nemá ověření kódem zapnuté.';
        } elseif ($key === 'nasazeni-tlacitkem') {
            $ready = function_exists('release_config') && release_config()['ok'];
            $missing = $ready ? '' : 'V config.php chybí část release (repo a github_token).';
        } elseif ($key === 'katastr-api') {
            $ready = trim((string) ((app_config()['katastr_api'] ?? [])['key'] ?? '')) !== '';
            $missing = $ready ? '' : 'V config.php chybí klíč katastr_api.';
        } elseif ($key === 'google-play' || $key === 'app-store') {
            // Nastavení web pozná sám, zveřejnění v obchodě ne: úkol zůstane čekat, dokud ho provozovatel nepotvrdí.
            if ($key === 'google-play') {
                $where = 'V Nastavení služby → Web a vyhledávače → Aplikace pro Android';
                $miss = array_keys(array_filter(['název balíčku' => pset('twa_package'), 'otisk certifikátu SHA-256' => pset('twa_sha256')], fn($v) => trim($v) === ''));
                $todo = $miss ? $where . ' chybí: ' . implode(', ', $miss) . '.' : '';
            } else {
                $apns = (array) (app_config()['apns'] ?? []);
                $miss = array_filter(['key_id', 'team_id', 'key'], fn($k) => !is_scalar($apns[$k] ?? null) || trim((string) $apns[$k]) === '');
                $todo = trim((trim(pset('ios_app_id')) === '' ? 'V Nastavení služby → Web a vyhledávače → Aplikace pro iPhone chybí identifikátor s Team ID. ' : '')
                    . ($miss ? 'V config.php chybí v části apns: ' . implode(', ', $miss) . '.' : ''));
            }
            $ready = $todo === '' && pset('todo_done_' . $key) === '1';
            $missing = $ready ? '' : ($todo !== '' ? $todo . ' Bez toho úkol nejde uzavřít.' : 'Nastavení na webu je hotové. Zbývá nahrání do obchodu a schválení, pak klikněte na „Hotovo“.');
        } elseif (in_array($key, OPERATOR_TODO_MONTHLY, true)) {
            $ready = pset('todo_done_' . $key) > date('Y-m-d', strtotime('-28 days'));   // starší potvrzení („1“) už neplatí
        } elseif (in_array($key, OPERATOR_TODO_MANUAL, true)) {
            $ready = pset('todo_done_' . $key) === '1';   // web to sám nepozná – provozovatel potvrdí tlačítkem
        } elseif ($key === 'kompas') {
            $ready = kompas_enabled();
        } elseif ($key === 'kdo-za-tim') {
            $ready = function_exists('about_has_content') && about_has_content();
            $missing = $ready ? '' : 'Sekce „Kdo za tím stojí“ zatím nemá obsah, na úvodní stránce se nezobrazuje.';
        } elseif ($key === 'isir') {
            $ready = true;
        } else {
            $ready = function_exists('beta_ready') && beta_ready($key);
        }
        $stage = $beta !== '' && function_exists('beta_stage') ? beta_stage($beta) : '';
        $manual = $own || in_array($key, OPERATOR_TODO_MANUAL, true);
        $added = OPERATOR_TODO_ADDED[$key] ?? ($row['added'] ?? '');
        $edited = $row['updated_at'] ?? '';
        $park = pset('todo_parked_' . $key);
        $letters = $key === 'prispevek-dopisy' && !$ready && posta_campaign_sent();   // do odeslání dopisů odložené, pak hned nahoře
        if ($key === 'prispevek-dopisy' && !$ready && !$letters) {
            $missing = 'Dopisy ještě neodešly. Úkol se sám ozve, až je odešlete; zkušební dopis na vlastní adresu se nepočítá.';
            $park = $park === '' ? '1' : $park;
        }
        $parked = !$ready && ($park === '1' || ($park === '' && in_array($key, OPERATOR_TODO_PARKED, true)));   // zaparkovaný úkol bez termínu, dokud ho provozovatel nevrátí
        $out[$key] = compact('key', 'title', 'why', 'steps', 'config', 'cost', 'beta', 'callback', 'ready', 'stage', 'missing', 'manual', 'added', 'parked', 'own', 'edited')
            + ['next' => in_array($key, $order, true), 'priority' => $letters || !empty($row['urgent']) || in_array($key, OPERATOR_TODO_PRIORITY, true)];
    }
    $rank = array_flip($order);
    $pos = fn(array $t): int => $t['priority'] ? -1 : ($rank[$t['key']] ?? count($rank));
    uasort($out, fn($a, $b) => [$pos($a), $b['added']] <=> [$pos($b), $a['added']]);   // priorita, na řadě podle pořadí, pak nejnovější nahoře
    return $out;
}
/** Kolik položek ještě čeká (údaje nenastavené, nezaparkované). */
function operator_todo_open(): int
{
    return count(array_filter(operator_todo(), fn($t) => !$t['ready'] && !$t['parked']));
}
/**
 * Naléhavé úkoly – čekají na akci teď (nejvyšší priorita, OPERATOR_TODO_PRIORITY). Jen ty se počítají do odznaku
 * v menu konzole a na Přehledu; ostatní čekající úkoly jsou dlouhodobé („ve frontě“, operator_todo_queue()).
 */
function operator_todo_urgent(?array $items = null): int
{
    return count(array_filter($items ?? operator_todo(), fn($t) => !$t['ready'] && !$t['parked'] && $t['priority']));
}
/** Dlouhodobé úkoly bez naléhavosti: v menu jen šedý text „N ve frontě“, ne odznak. */
function operator_todo_queue(): int
{
    return count(array_filter(operator_todo(), fn($t) => !$t['ready'] && !$t['parked'] && !$t['priority']));
}
/** Úkoly uložené v databázi: [klíč => řádek]. */
function operator_todo_saved(): array
{
    return array_column(pq('SELECT * FROM operator_todos ORDER BY key')->fetchAll(PDO::FETCH_ASSOC), null, 'key');
}
/** Pořadí „Na řadě teď“: uložené přes MCP, jinak z kódu. */
function operator_todo_next(): array
{
    $saved = json_decode(pset('todo_next'), true);
    return is_array($saved) ? array_values(array_filter($saved, 'is_string')) : OPERATOR_TODO_NEXT;
}
/**
 * Přidá nebo upraví úkol bez nasazení. Vynechané údaje zůstanou. Řádek do config.php ani návratovou adresu takhle změnit nejde:
 * kdo by získal klíč k MCP, nesmí provozovateli podstrčit, co má vložit na server. Vrátí chybu, nebo ''.
 */
function operator_todo_save(array $a): string
{
    $key = is_string($a['key'] ?? null) ? $a['key'] : '';
    if (!preg_match('~^[a-z][a-z0-9]*(-[a-z0-9]+)*$~', $key) || strlen($key) > 40) {
        return 'Klíč úkolu: malá písmena bez diakritiky, číslice a pomlčky, nejvýš 40 znaků.';
    }
    $old = operator_todo()[$key] ?? null;
    $texts = array_intersect_key($a, array_flip(['title', 'why', 'steps', 'cost']));
    if (!$old && array_diff(['title', 'why', 'steps'], array_keys($texts))) {
        return 'Nový úkol potřebuje title, why a steps.';
    }
    $new = [];
    foreach (['title' => 120, 'why' => 600, 'cost' => 120] as $f => $max) {
        $v = $texts[$f] ?? ($old[$f] ?? 'zdarma');
        $v = is_string($v) ? trim($v) : '';
        if ($v === '' || mb_strlen($v) > $max) {
            return "$f: vyplňte text, nejvýš $max znaků.";
        }
        $new[$f] = $v;
    }
    $steps = $texts['steps'] ?? ($old['steps'] ?? null);
    if (!is_array($steps) || !$steps || count($steps) > 20) {
        return 'steps: 1 až 20 kroků.';
    }
    foreach ($steps as $s) {
        if (!is_string($s) || trim($s) === '' || mb_strlen($s) > 1000) {
            return 'steps: každý krok je text, nejvýš 1000 znaků.';
        }
    }
    $section = $a['section'] ?? ($old ? '' : 'later');
    if (!in_array($section, ['', 'urgent', 'next', 'later'], true)) {
        return 'section: urgent, next, nebo later.';
    }
    $position = $a['position'] ?? null;
    if ($position !== null && (!is_int($position) || $position < 1 || $section !== 'next')) {
        return 'position: pořadí od 1, jen se section next.';
    }
    $row = operator_todo_saved()[$key] ?? null;
    $own = !$old || $old['own'];
    $keep = !$texts && !$own && (!$row || $row['title'] === '');   // jen zařazení: text dál bere z kódu
    $urgent = $section === '' ? (int) ($row['urgent'] ?? 0) : (int) ($section === 'urgent');
    $now = date('Y-m-d H:i');
    pq('INSERT OR REPLACE INTO operator_todos (key, title, why, steps, cost, urgent, added, updated_at) VALUES (?,?,?,?,?,?,?,?)', [$key,
        $keep ? '' : $new['title'], $keep ? '' : $new['why'], $keep ? '[]' : (string) json_encode(array_map('trim', array_values($steps)), JSON_UNESCAPED_UNICODE),
        $keep ? '' : $new['cost'], $urgent, $row['added'] ?? $now, $now]);
    if ($section !== '') {
        $order = array_values(array_diff(operator_todo_next(), [$key]));
        if ($section === 'next') {
            array_splice($order, $position === null ? count($order) : $position - 1, 0, [$key]);
        }
        pset_save('todo_next', (string) json_encode($order));
    }
    return '';
}
/** Potvrdit, vrátit mezi čekající, zaparkovat. Společné pro tlačítka v konzoli i MCP. Vrátí chybu, nebo ''. */
function operator_todo_set(string $key, string $status): string
{
    $t = operator_todo()[$key] ?? null;
    if (!$t) {
        return 'Úkol neexistuje.';
    }
    if ($status === 'parked') {
        if ($t['ready']) {
            return 'Splněný úkol zaparkovat nejde.';
        }
        pset_save('todo_parked_' . $key, '1');
        return '';
    }
    if (!in_array($status, ['done', 'open'], true)) {
        return 'Stav: open, done, nebo parked.';
    }
    if ($status === 'done' && !$t['manual']) {
        return 'Splnění tohoto úkolu pozná web sám, ručně ho potvrdit nejde.';
    }
    if ($t['manual']) {
        pset_save('todo_done_' . $key, $status === 'open' ? '' : (in_array($key, OPERATOR_TODO_MONTHLY, true) ? date('Y-m-d') : '1'));
    }
    if ($status === 'open') {
        pset_save('todo_parked_' . $key, '0');
    }
    return '';
}
/** Zahodí úpravu z databáze: úkol z kódu dostane původní znění, úkol jen z databáze zmizí. Vrátí chybu, nebo ''. */
function operator_todo_revert(string $key): string
{
    $t = operator_todo()[$key] ?? null;
    if (!$t || $t['edited'] === '') {
        return 'Úkol nemá žádnou úpravu, kterou by šlo vrátit.';
    }
    pq('DELETE FROM operator_todos WHERE key = ?', [$key]);
    if ($t['own']) {
        pq('DELETE FROM platform_settings WHERE key IN (?,?)', ['todo_done_' . $key, 'todo_parked_' . $key]);
        pset('__reset');
        pset_save('todo_next', (string) json_encode(array_values(array_diff(operator_todo_next(), [$key]))));
    }
    return '';
}
/** Výpis pro MCP: jeden úkol celý, jinak seznam v pořadí, jak ho ukazuje konzole. */
function operator_todo_text(string $key = '', string $status = 'open'): string
{
    $state = fn(array $t): string => $t['ready'] ? 'done' : ($t['parked'] ? 'parked' : 'open');
    $section = fn(array $t): string => $t['priority'] ? 'urgent' : ($t['next'] ? 'next' : 'later');
    $all = operator_todo();
    if ($key !== '') {
        if (!($t = $all[$key] ?? null)) {
            return '';
        }
        $out = "$key [{$state($t)}, {$section($t)}] {$t['title']}\n\n{$t['why']}\nNáklady: {$t['cost']}";
        foreach (array_values($t['steps']) as $i => $s) {
            $out .= "\n" . ($i + 1) . '. ' . $s;
        }
        return $out . ($t['missing'] !== '' ? "\nChybí: " . $t['missing'] : '') . "\nPotvrzuje: " . ($t['manual'] ? 'provozovatel' : 'web sám')
            . ($t['edited'] !== '' ? "\nUpraveno přes AI: " . $t['edited'] : '');
    }
    $lines = [];
    foreach ($all as $k => $t) {
        if ($status === 'all' || $state($t) === $status) {
            $lines[] = "$k [{$state($t)}, {$section($t)}] {$t['title']}";
        }
    }
    return $lines ? implode("\n", $lines) : 'Žádné úkoly.';
}
