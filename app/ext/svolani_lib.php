<?php
declare(strict_types=1);

/*
 * Průvodce „Svolat shromáždění“ (12/2026): dosavadní roztroušené kroky (termín v /admin/terminy, program po bodech,
 * podklady, e-mail s pozvánkou) v jedné cestě o čtyřech krocích – 1. kdy, kde a forma, 2. program, 3. podklady, 4. pozvánka.
 *
 * Průvodce nevytváří nic vlastního: shromáždění je řádek events (kind = 'shromazdeni', app/ext/shromazdeni_lib.php),
 * forma je v hybrid_events (app/ext/hybrid_lib.php), body programu v meeting_points (assembly_points_save), podklady
 * v documents + event_documents a rozeslaná pozvánka v mailings / mailing_recipients (mailing_deliver). Stránky prezence,
 * přihlášek, zápisu a protokolu proto fungují beze změny. Krok 1 shromáždění uloží (aby šly připojit body a podklady);
 * dokud pozvánka neodejde, je v seznamu shromáždění se štítkem „pozvánku rozešlete do …“.
 *
 * Lhůta pozvánky (ověřeno na zakonyprolidi.cz, znění 1. 1. 2026): oddíl o společenství vlastníků (§ 1194–1222 OZ)
 * počet dní neurčuje; § 1221 odst. 1 odkazuje přiměřeně na ustanovení o spolku a § 249 odst. 1 říká, že zasedání
 * „se svolá vhodným způsobem ve lhůtě určené stanovami, jinak nejméně třicet dnů před jeho konáním. Z pozvánky musí být
 * zřejmé místo, čas a pořad zasedání.“ Stanovy SVJ lhůtu obvykle určují (často 15 dní). Web proto hlídá lhůtu podle stanov
 * (nastavení meeting_notice_days, nejméně 15 dní), datum předvyplní 30 dní dopředu a upozorní i na zákonných 30 dní.
 */

/** Kroky průvodce. */
const SVOLANI_STEPS = [1 => 'Kdy a kde', 2 => 'Program', 3 => 'Podklady', 4 => 'Pozvánka'];
/** Lhůta, která platí, když stanovy lhůtu neurčují (§ 1221 odst. 1 a § 249 odst. 1 OZ). */
const SVOLANI_LAW_DAYS = 30;
/** Nejkratší lhůta, kterou web přijme jako lhůtu podle stanov (kratší by nebyla „bezpečná“ – web na ni neupozorní). */
const SVOLANI_MIN_DAYS = ASSEMBLY_NOTICE_DAYS;

/** Lhůta pozvánky podle stanov ve dnech (nastavení domu, výchozí 15 dní). */
function svolani_notice_days(): int
{
    return assembly_notice_days();
}
/** Uloží lhůtu podle stanov; vrací text chyby, nebo null. */
function svolani_notice_days_save(string $value): ?string
{
    if (!ctype_digit($value) || (int) $value < SVOLANI_MIN_DAYS || (int) $value > 90) {
        return 'Lhůtu pozvánky podle stanov zadejte jako počet dní od ' . SVOLANI_MIN_DAYS . ' do 90.';
    }
    if ((int) $value !== svolani_notice_days()) {
        q('INSERT INTO settings (`key`, value) VALUES (?,?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value', ['meeting_notice_days', (string) (int) $value]);
        setting('__reset');
        audit('Lhůta pozvánky na shromáždění', (int) $value . ' dní podle stanov');
    }
    return null;
}
/** Předvyplněné datum shromáždění: 30 dní ode dneška (pokryje lhůtu podle stanov i zákonných 30 dní), nebo delší lhůta stanov. */
function svolani_default_date(?string $today = null): string
{
    $today ??= date('Y-m-d');
    return date('Y-m-d', strtotime($today . ' +' . max(SVOLANI_LAW_DAYS, svolani_notice_days()) . ' days'));
}
/**
 * Lhůta mezi rozesláním pozvánky ($sent, výchozí dnes) a dnem konání:
 * ['days' => dní předem, 'need' => lhůta podle stanov, 'short' => kratší než lhůta stanov, 'law' => kratší než 30 dní,
 *  'latest' => nejpozdější den rozeslání podle stanov].
 */
function svolani_deadline(string $eventDate, ?string $sent = null): array
{
    $sent ??= date('Y-m-d');
    $need = svolani_notice_days();
    $days = (int) round((strtotime($eventDate . ' 12:00') - strtotime($sent . ' 12:00')) / 86400);
    return ['days' => $days, 'need' => $need, 'short' => $days < $need, 'law' => $days < SVOLANI_LAW_DAYS,
        'latest' => date('Y-m-d', strtotime($eventDate . ' -' . $need . ' days'))];
}
/** Text upozornění na krátkou lhůtu (prázdný, když je lhůta v pořádku). */
function svolani_deadline_warning(array $d): string
{
    if ($d['days'] < 0) {
        return 'Datum shromáždění je v minulosti.';
    }
    if ($d['short']) {
        return 'Pozvánka by odešla jen ' . cz_plural($d['days'], 'den', 'dny', 'dní') . ' přede dnem konání, lhůta podle Vašich stanov je ' . $d['need'] . ' dní. '
            . 'Shromáždění svolané pozdě může být napadnutelné – zvolte pozdější datum, nebo potvrďte, že víte, co děláte.';
    }
    return '';
}

// ---------- Krok 1: kdy, kde a forma ----------

/** Údaje nového shromáždění (předvyplnění průvodce; z Co je potřeba může přijít datum a program). */
function svolani_new(array $get = [], ?string $today = null): array
{
    $date = valid_date((string) ($get['datum'] ?? '')) && (string) $get['datum'] > ($today ?? date('Y-m-d')) ? (string) $get['datum'] : svolani_default_date($today);
    return ['id' => 0, 'title' => 'Shromáždění vlastníků ' . substr($date, 0, 4), 'event_date' => $date, 'event_time' => '18:00', 'place' => '', 'note' => '', 'rsvp' => 1,
        'program' => mb_substr(trim((string) ($get['program'] ?? '')), 0, 4000), 'kind' => ASSEMBLY_KIND];
}
/**
 * Kontrola a uložení kroku 1 (nové i dosavadní shromáždění). $in = $_POST: title, event_date, event_time, place, note, rsvp,
 * notice_days, short_ok (potvrzení krátké lhůty), hybrid_* (forma). Vrací [id, chyby, upozornění na lhůtu, údaje z formuláře].
 */
function svolani_save_when(array $in, array $ev, int $userId, ?string $today = null): array
{
    assembly_ready();
    $s = fn(string $k, int $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
    $ev = array_merge($ev, ['title' => $s('title', 200), 'event_date' => $s('event_date', 10), 'event_time' => $s('event_time', 5), 'place' => $s('place', 200),
        'note' => $s('note', 500), 'rsvp' => !empty($in['rsvp']) ? 1 : 0]);
    $errors = [];
    $warning = '';
    if ($err = svolani_notice_days_save($s('notice_days', 3))) {
        $errors[] = $err;
    }
    if ($ev['title'] === '') {
        $errors[] = 'Vyplňte název shromáždění.';
    }
    if (!valid_date($ev['event_date'])) {
        $errors[] = 'Zadejte platné datum shromáždění.';
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ev['event_time'])) {
        $errors[] = 'Zadejte čas začátku ve tvaru 18:00 – pozvánka musí uvést čas.';
    }
    $form = function_exists('hybrid_enabled') && hybrid_enabled() && isset(HYBRID_FORMS[(string) ($in['hybrid_form'] ?? '')]) ? (string) $in['hybrid_form'] : 'prezencni';
    if ($ev['place'] === '' && $form !== 'online') {
        $errors[] = 'Vyplňte místo konání – pozvánka musí uvést místo.';
    }
    if ($ev['place'] === '' && $form === 'online') {
        $ev['place'] = 'online (připojení na stránce shromáždění)';
    }
    if (!$errors) {
        $d = svolani_deadline($ev['event_date'], $today);
        if ($d['days'] < 1) {
            $errors[] = 'Datum shromáždění musí být v budoucnosti.';
        } elseif ($d['short'] && empty($in['short_ok'])) {
            $warning = svolani_deadline_warning($d);
        }
    }
    $id = (int) $ev['id'];
    $wasAssembly = $id && assembly_is($id);
    if (!$id || !$wasAssembly) {
        // Limit edice „Shromáždění a hlasování ročně“ (app/plan_lib.php): stejně jako ve formuláři termínu.
        if ($limitError = plan_limit_error('polls')) {
            $errors[] = $limitError;
        }
    }
    if (function_exists('hybrid_event_check')) {
        $errors = [...$errors, ...hybrid_event_check($in, $id)];
    }
    if ($errors || $warning !== '') {
        return [$id, $errors, $warning, $ev];
    }
    $args = [$ev['title'], $ev['event_date'], $ev['event_time'], $ev['place'], $ev['note'], $ev['rsvp']];
    if ($id) {
        q('UPDATE events SET title = ?, event_date = ?, event_time = ?, place = ?, note = ?, rsvp = ? WHERE id = ?', [...$args, $id]);
    } else {
        q('INSERT INTO events (title, event_date, event_time, place, note, rsvp, program) VALUES (?,?,?,?,?,?,?)', [...$args, '']);
        $id = (int) db()->lastInsertId();
        // Program z Co je potřeba (text s odrážkami) se rovnou rozdělí na body – v kroku 2 je jde upravit.
        if (trim((string) $ev['program']) !== '' && ($pts = assembly_points_from_text((string) $ev['program']))) {
            assembly_points_save($id, svolani_points_post($pts));
        }
    }
    assembly_set_kind($id, true);
    if (function_exists('hybrid_event_store')) {
        hybrid_event_store($id, $in, $userId);
    }
    if (function_exists('aif_tr_queue')) {
        aif_tr_queue('event', $id);
    }
    audit('Svolání shromáždění', $ev['title'] . ' · ' . cz_date($ev['event_date']) . ' · krok 1 (kdy a kde)', $userId ?: null);
    return [$id, [], '', $ev];
}

// ---------- Krok 2: program ----------

/**
 * Obvyklé body programu řádného shromáždění (§ 1208 OZ: účetní závěrka, zpráva o hospodaření, rozpočet a příspěvky, volba orgánů).
 * 'on' = předem zaškrtnuté (zahájení, volba činovníků, závěr; závěrka a zpráva o hospodaření v první polovině roku).
 */
function svolani_typical_points(string $eventDate): array
{
    $y = (int) substr($eventDate, 0, 4);
    $spring = substr($eventDate, 5, 2) <= '06';
    return [
        ['title' => 'Zahájení a kontrola usnášeníschopnosti', 'vote' => 0, 'body' => '', 'motion' => '', 'majority' => 'half', 'on' => true],
        ['title' => 'Volba předsedajícího, zapisovatele a ověřovatele zápisu', 'vote' => 1, 'body' => '', 'motion' => 'Shromáždění volí předsedajícím [doplnit], zapisovatelem [doplnit] a ověřovatelem zápisu [doplnit].', 'majority' => 'half', 'on' => true],
        ['title' => 'Schválení účetní závěrky za rok ' . ($y - 1), 'vote' => 1, 'body' => '', 'motion' => 'Shromáždění schvaluje účetní závěrku společenství za rok ' . ($y - 1) . '.', 'majority' => 'half', 'on' => $spring],
        ['title' => 'Zpráva o hospodaření a správě domu za rok ' . ($y - 1), 'vote' => 1, 'body' => '', 'motion' => 'Shromáždění schvaluje zprávu o hospodaření společenství a správě domu a pozemku za rok ' . ($y - 1) . '.', 'majority' => 'half', 'on' => $spring],
        ['title' => 'Rozpočet a výše příspěvků na správu domu na rok ' . $y, 'vote' => 1, 'body' => '', 'motion' => 'Shromáždění schvaluje rozpočet na rok ' . $y . ' a celkovou výši příspěvků na správu domu a pozemku [doplnit].', 'majority' => 'half', 'on' => false],
        ['title' => 'Volba členů výboru', 'vote' => 1, 'body' => '', 'motion' => 'Shromáždění volí členy výboru: [doplnit jména].', 'majority' => 'half', 'on' => false],
        ['title' => 'Různé a diskuze', 'vote' => 0, 'body' => '', 'motion' => '', 'majority' => 'half', 'on' => true],
        ['title' => 'Závěr', 'vote' => 0, 'body' => '', 'motion' => '', 'majority' => 'half', 'on' => true],
    ];
}
/** Řádky formuláře kroku 2: uložené body (zaškrtnuté), k nim obvyklé body, které v programu nejsou (nezaškrtnuté). Bez bodů: obvyklé body. */
function svolani_program_rows(array $points, string $eventDate): array
{
    $norm = fn(string $t) => search_norm(preg_replace('/\s+/u', ' ', $t));
    if (!$points) {
        return array_map(fn($p) => $p + ['typical' => true], svolani_typical_points($eventDate));
    }
    $rows = [];
    $have = [];
    foreach ($points as $p) {
        $rows[] = ['title' => (string) $p['title'], 'vote' => (int) $p['vote'], 'body' => (string) $p['body'], 'motion' => (string) $p['motion'], 'majority' => (string) ($p['majority'] ?? 'half'), 'on' => true, 'typical' => false];
        $have[$norm((string) $p['title'])] = true;
    }
    foreach (svolani_typical_points($eventDate) as $p) {
        if (!isset($have[$norm($p['title'])])) {
            $rows[] = ['on' => false, 'typical' => true] + $p;
        }
    }
    return $rows;
}
/** Závěrečný bod programu (různé, diskuze, závěr, ukončení) – patří na konec. */
function svolani_closing_point(string $title): bool
{
    return (bool) preg_match('/^(různé|diskuz|závěr|ukončení)/iu', trim($title));
}
/** Body (z textu nebo z řádků) jako vstup assembly_points_save(). */
function svolani_points_post(array $points): array
{
    $in = [];
    foreach (array_values($points) as $i => $p) {
        $in['title'][$i] = (string) $p['title'];
        $in['body'][$i] = (string) ($p['body'] ?? '');
        $in['motion'][$i] = (string) ($p['motion'] ?? '');
        $in['majority'][$i] = (string) ($p['majority'] ?? 'half');
        if (!empty($p['vote'])) {
            $in['vote'][$i] = '1';
        }
    }
    return $in;
}
/**
 * Uloží program z kroku 2: obvyklé body (typical[i]) jen zaškrtnuté v „Zařadit“ (include[i]), vlastní body vždy, prázdné se vynechají.
 * Vrací [chyby, počet bodů].
 */
function svolani_save_program(int $eventId, array $in): array
{
    foreach (array_keys((array) ($in['title'] ?? [])) as $i) {
        if (!empty($in['typical'][$i]) && empty($in['include'][$i])) {
            $in['title'][$i] = $in['body'][$i] = $in['motion'][$i] = '';
        }
    }
    // Bez čísla v poli Pořadí: pořadí formuláře, jen závěrečné body (diskuze, různé, závěr, ukončení) zůstanou na konci –
    // vlastní bod připsaný do prázdného řádku se tak zařadí před ně.
    foreach (array_keys((array) ($in['title'] ?? [])) as $n => $i) {
        if (!is_numeric(trim((string) ($in['order'][$i] ?? '')))) {
            $in['order'][$i] = (string) ((svolani_closing_point((string) $in['title'][$i]) ? 2000 : 1000) + $n);
        }
    }
    $kept = array_filter((array) ($in['title'] ?? []), fn($t) => trim((string) $t) !== '');
    if (!$kept) {
        return [['Program musí mít aspoň jeden bod – pozvánka musí uvést pořad zasedání.'], 0];
    }
    return assembly_points_save($eventId, $in);
}

// ---------- Krok 3: podklady ----------

/**
 * Připojí podklady ke shromáždění (stejně jako formulář termínu): vybrané společné dokumenty (bez jednotky) a nově nahrané soubory
 * ($uploads = [[filename, original_name, size], …] ze store_upload). Nové dokumenty dostanou název ze souboru, kategorii podle názvu
 * (jinak Pozvánky) a viditelnost $vis. Vrací id nových dokumentů.
 */
function svolani_save_docs(int $eventId, array $docIds, array $uploads, string $vis, string $docDate): array
{
    $new = [];
    if ($uploads) {
        owners_only_ready();
        [$v, $own] = vis_store(isset(VISIBILITY[$vis]) ? $vis : 'owners');
        foreach ($uploads as [$filename, $orig, $size]) {
            $title = doc_title_from_filename((string) $orig) ?: 'Podklad ke shromáždění';
            q('INSERT INTO documents (title, category, visibility, owners_only, filename, original_name, size, doc_date) VALUES (?,?,?,?,?,?,?,?)',
                [mb_substr($title, 0, 200), doc_category_guess((string) $orig) ?: 'pozvanky', $v, $own, $filename, $orig, (int) $size, $docDate]);
            $new[] = (int) db()->lastInsertId();
        }
    }
    q('DELETE FROM event_documents WHERE event_id = ? AND document_id NOT IN (SELECT id FROM documents WHERE category = ?)', [$eventId, 'zapisy']);
    foreach (array_unique([...array_map('intval', $docIds), ...$new]) as $docId) {
        if (val('SELECT 1 FROM documents WHERE id = ? AND unit_id IS NULL', [$docId]) && !val('SELECT 1 FROM event_documents WHERE event_id = ? AND document_id = ?', [$eventId, $docId])) {
            q('INSERT INTO event_documents (event_id, document_id) VALUES (?,?)', [$eventId, $docId]);
        }
    }
    return $new;
}
/** Podklady připojené ke shromáždění (bez zápisu). */
function svolani_docs(int $eventId): array
{
    return all("SELECT d.id, d.title, d.category, d.visibility, d.doc_date FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ? AND d.category <> 'zapisy' ORDER BY d.title", [$eventId]);
}

// ---------- Krok 4: pozvánka ----------

/** Předmět pozvánky: začíná názvem shromáždění – podle něj stránka shromáždění pozná rozeslanou pozvánku (assembly_invite_mailings). */
function svolani_invite_subject(array $ev): string
{
    return mb_substr((string) $ev['title'] . ' ' . cz_date((string) $ev['event_date']), 0, 150);
}
/**
 * Text pozvánky z kroků 1–3: kdy a kde (tučně), forma, program po bodech s návrhy usnesení, podklady, přihláška a plná moc.
 * Úvod a závěr jsou z upravitelné šablony „Pozvánka na shromáždění“ (app/ext/textyemailu_lib.php) jako u „Poslat pozvánku e-mailem“.
 */
function svolani_invite_body(array $ev): string
{
    $id = (int) $ev['id'];
    $url = absolute_url('/shromazdeni/' . $id);
    $when = weekday_name((int) date('w', strtotime((string) $ev['event_date']))) . ' ' . cz_date((string) $ev['event_date'], true) . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '');
    $core = $ev['title'] . ' se koná **' . $when . '**' . ($ev['place'] !== '' ? ', místo konání: **' . $ev['place'] . '**' : '') . '.' . ($ev['note'] !== '' ? ' ' . $ev['note'] : '');
    $h = function_exists('hybrid_remote') ? hybrid_remote($id) : null;
    if ($h) {
        $core .= "\n\n" . ($h['form'] === 'online' ? 'Shromáždění proběhne online' : 'Shromáždění proběhne hybridně – na místě i online')
            . ($h['statutes_ref'] !== '' ? ' (' . $h['statutes_ref'] . ')' : '') . '. Online se připojíte v den konání na stránce shromáždění po přihlášení na web tlačítkem „Připojit se online“; '
            . 'totožnost ověřujeme přihlášením (případně kódem z e-mailu). Online hlasujete na webu v čase, který určí předsedající; kdo hlas nepotvrdí, počítá se jako „zdržel se“.';
    }
    $points = assembly_points($id);
    if ($points) {
        $core .= "\n\nProgram:\n" . assembly_points_text($points);
    }
    $docs = svolani_docs($id);
    if ($docs) {
        $core .= "\n\nPodklady k programu najdete po přihlášení na stránce shromáždění:\n" . implode("\n", array_map(fn($d) => '- ' . $d['title'], $docs));
    }
    $core .= $ev['rsvp'] ? "\n\nDejte nám prosím vědět, zda přijdete – stačí jedno kliknutí po přihlášení:\n" . $url . "\n\nPotřebujeme vědět předem, zda bude shromáždění usnášeníschopné."
        : "\n\nPodrobnosti: " . $url;
    $core .= "\n\nKdo nemůže přijít, může se nechat zastoupit na základě plné moci – předvyplněnou plnou moc najdete na stránce shromáždění.";
    $vars = ['nazev' => (string) $ev['title'], 'datum' => cz_date((string) $ev['event_date'])];
    return function_exists('mail_tpl_text') ? mail_tpl_text('pozvanka-shromazdeni', $vars, $core) : 'Výbor SVJ Vás zve: ' . $core;
}
/**
 * Co musí pozvánka obsahovat (§ 249 odst. 1 OZ přiměřeně: místo, čas a pořad zasedání): [popis => je v textu?].
 * Kontroluje text, který výbor může v kroku 4 upravit.
 */
function svolani_invite_contains(array $ev, string $body): array
{
    $plain = str_replace('**', '', $body);
    $titles = array_column(assembly_points((int) $ev['id']), 'title');
    return [
        'Místo konání' => (string) $ev['place'] !== '' && str_contains($plain, (string) $ev['place']),
        'Datum a čas' => str_contains($plain, cz_date((string) $ev['event_date'], true)) || str_contains($plain, cz_date((string) $ev['event_date']))
            ? ((string) $ev['event_time'] === '' || str_contains($plain, (string) $ev['event_time'])) : false,
        'Program (pořad zasedání)' => $titles !== [] && !array_filter($titles, fn($t) => !str_contains($plain, (string) $t)),
        'Bez nedoplněných míst [doplnit]' => !str_contains($plain, '[doplnit'),
    ];
}
/** Kontrola před odesláním (bez odeslání): text chyby, nebo null. */
function svolani_send_error(array $ev, string $body, int $recipients): ?string
{
    if (trim($body) === '') {
        return 'Text pozvánky je prázdný.';
    }
    if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
        return 'Nejdřív v Nastavení vyplňte adresu odesílatele e-mailů.';
    }
    if ($recipients === 0) {
        return 'Žádný vlastník nemá na webu účet s e-mailem. Pozvánku vytiskněte a doručte jinak.';
    }
    if ($limitError = plan_limit_error('mails', $recipients)) {
        return $limitError;
    }
    if ((string) $ev['event_date'] <= date('Y-m-d')) {
        return 'Shromáždění už proběhlo nebo je dnes – pozvánku už rozeslat nejde.';
    }
    return null;
}
/**
 * Rozešle pozvánku všem vlastníkům stejnou cestou jako Zprávy e-mailem (mailing_deliver: historie, sledování otevření, fronta)
 * a volitelně ji zveřejní jako aktualitu (jen pro přihlášené, s podklady). Vrací ['mailing' => id, 'sent' => n, 'failed' => [...], 'post' => id|0].
 */
function svolani_send(array $ev, string $body, bool $publish, int $userId): array
{
    $out = mailing_deliver(['subject' => svolani_invite_subject($ev), 'body' => $body, 'audience' => 'owners', 'scope' => ''], $userId);
    $postId = 0;
    if ($publish) {
        owners_only_ready();
        q('INSERT INTO posts (title, body, visibility, pinned, published_at, owners_only, author_id) VALUES (?,?,?,?,?,?,?)',
            [mb_substr('Pozvánka: ' . $ev['title'] . ' ' . cz_date((string) $ev['event_date']), 0, 200), $body, 'residents', 0, date('Y-m-d'), 0, $userId ?: null]);
        $postId = (int) db()->lastInsertId();
        foreach (svolani_docs((int) $ev['id']) as $d) {
            q('INSERT INTO post_documents (post_id, document_id) VALUES (?,?)', [$postId, (int) $d['id']]);
        }
        if (function_exists('aif_tr_queue')) {
            aif_tr_queue('post', $postId);
        }
    }
    audit('Svolání shromáždění', $ev['title'] . ': pozvánka e-mailem ' . $out['sent'] . ' vlastníkům' . ($postId ? ' a aktualita #' . $postId : ''), $userId ?: null);
    return ['mailing' => (int) $out['id'], 'sent' => (int) $out['sent'], 'failed' => $out['failed'], 'post' => $postId];
}
/** Hotové kroky průvodce u uloženého shromáždění: [krok => bool]. */
function svolani_done(array $ev): array
{
    $id = (int) $ev['id'];
    return [1 => $id > 0, 2 => $id > 0 && (bool) assembly_points($id), 3 => $id > 0 && (bool) svolani_docs($id), 4 => $id > 0 && (bool) assembly_invite_mailings($ev)];
}
