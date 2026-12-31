<?php
declare(strict_types=1);

/*
 * Skutečný web honebního společenstva, zahrádkářů nebo spolku (1/2027): výchozí obsah, seznam členů, schůze, rozhodnutí mimo schůzi
 * a roční platby. Pravidla hlasů a názvy jsou v app/ext/obory_lib.php, stránky v app/ext/routes_oborweb.php.
 *
 * Člen = řádek v units (number = pořadí nebo číslo parcely, owner_note = jméno, owner_contact = adresa, area = ha nebo m²,
 * share = hlasy/celkem). Podíly se po každé změně seznamu přepočtou, takže hlasování počítá stejně jako u SVJ.
 */

/** Části webu domu, které skutečný web oboru nemá (jsou psané pro byty nebo patří do placených edic SVJ). */
const OBOR_WEB_HIDDEN = ['diskuze', 'zavady', 'ankety', 'platby', 'zpravy', 'odecty', 'rezervace', 'asistent'];
/** Co smí běžet v denních úlohách; ostatní připomínky (revize, spotřeba, autopilot…) jsou jen pro domy. */
const OBOR_WEB_DAILY = ['tenant_facts_daily', 'sentlog_daily', 'sessions_daily', 'adr_cleanup'];
/** Nejvýš tolik členů v jednom vložení seznamu. */
const OBOR_IMPORT_MAX = 300;

/** Výchozí obsah nového webu (seed_for v app/seed.php): bez smyšlených lidí a čísel. */
function obor_web_seed(PDO $pdo, string $kind): void
{
    $o = OBORY[$kind];
    $st = $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?,?)');
    foreach ([
        'intro' => ['honebni' => 'Web našeho honebního společenstva.', 'zahradky' => 'Web naší zahrádkářské osady.', 'spolek' => 'Web našeho spolku.'][$kind] . ' Najdete tu aktuality, dokumenty a kontakty.',
        'address' => '', 'ico' => '', 'account' => '', 'webmaster_email' => '', 'emergency_note' => '', 'forum_note' => '',
        'hidden_features' => implode(',', OBOR_WEB_HIDDEN),
        'ai_enabled' => '0',   // AI se platí z kreditu a ceník pro tyto weby zatím není
    ] as $k => $v) {
        $st->execute([$k, $v]);
    }
    $pdo->prepare('INSERT INTO posts (title, body, pinned, published_at) VALUES (?,?,1,?)')
        ->execute(['Vítejte na novém webu', 'Budeme tu zveřejňovat aktuality, dokumenty a termíny. ' . ['Valná hromada' => 'Pozvánku na valnou hromadu', 'Členská schůze' => 'Pozvánku na členskou schůzi'][$o['meeting']] . ' najdete v Termínech.', date('Y-m-d')]);
}

// ---------- Členové ----------

/** Číslo z formuláře: „18,35“ i „1 250“; prázdné, záporné nebo nesmyslné = null. */
function obor_number(string $raw, float $max = 999999.99): ?float
{
    $s = str_replace(',', '.', (string) preg_replace('/[\s\x{a0}]+/u', '', $raw));
    return preg_match('/^\d{1,9}(\.\d{1,4})?$/', $s) && (float) $s <= $max ? (float) $s : null;
}
/** Přepočte podíly všech členů podle výměry (honební společenstvo), nebo jeden hlas na člena. */
function obor_shares_update(string $kind): void
{
    $votes = [];
    foreach (all('SELECT id, area FROM units') as $u) {
        $votes[(int) $u['id']] = $kind === 'honebni' ? hunting_votes((float) $u['area']) : 1;
    }
    $total = array_sum($votes);
    foreach ($votes as $id => $n) {
        q('UPDATE units SET share = ? WHERE id = ?', [$n . '/' . max(1, $total), $id]);
    }
}
/** Další volné pořadové číslo člena. */
function obor_next_number(): string
{
    return (string) (1 + max([0, ...array_map('intval', array_column(all('SELECT number FROM units'), 'number'))]));
}
/**
 * Zkontroluje údaje člena. $in: number, name, address, area, email, note. Vrací [upravené údaje, chyby].
 * Výměra je povinná jen u honebního společenstva, protože se z ní počítají hlasy.
 */
function obor_member_check(string $kind, array $in, int $id = 0): array
{
    $m = ['number' => mb_substr(trim((string) ($in['number'] ?? '')), 0, 10), 'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 190), 'address' => mb_substr(trim((string) ($in['address'] ?? '')), 0, 300),
        'email' => mb_strtolower(trim((string) ($in['email'] ?? ''))), 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 250), 'area' => null];
    $errors = [];
    if (mb_strlen($m['name']) < 2) {
        $errors[] = 'Vyplňte jméno nebo název člena.';
    }
    if ($kind !== 'spolek') {
        $raw = trim((string) ($in['area'] ?? ''));
        $m['area'] = $raw === '' ? null : obor_number($raw);
        if ($raw !== '' && $m['area'] === null) {
            $errors[] = 'Výměru napište jako číslo, například ' . ($kind === 'honebni' ? '18,35.' : '320.');
        } elseif ($kind === 'honebni' && !$m['area']) {
            $errors[] = 'Vyplňte výměru honebních pozemků v hektarech. Podle ní web počítá hlasy.';
        }
    }
    if ($m['number'] === '') {
        $m['number'] = obor_next_number();
    } elseif (val("SELECT 1 FROM units WHERE entrance = '' AND number = ? AND id <> ?", [$m['number'], $id])) {
        $errors[] = ($kind === 'zahradky' ? 'Parcelu' : 'Číslo') . ' ' . $m['number'] . ' už má jiný člen.';
    }
    if ($m['email'] !== '' && !filter_var($m['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'E-mail nemá správný tvar.';
    }
    return [$m, $errors];
}
/** Uloží člena a přepočte hlasy; vrací jeho id. */
function obor_member_save(string $kind, array $m, int $id = 0): int
{
    $args = [$m['number'], $m['name'], $m['address'], $m['area'], $m['note']];
    if ($id) {
        q('UPDATE units SET number = ?, owner_note = ?, owner_contact = ?, area = ?, note = ? WHERE id = ?', [...$args, $id]);
    } else {
        q("INSERT INTO units (entrance, number, owner_note, owner_contact, area, note) VALUES ('',?,?,?,?,?)", $args);
        $id = (int) db()->lastInsertId();
    }
    obor_shares_update($kind);
    return $id;
}
/** Smaže člena. Jeho účet se vypne, když už nepatří k jinému členovi a nevede web. */
function obor_member_delete(string $kind, int $id): void
{
    $users = array_column(all('SELECT user_id FROM user_units WHERE unit_id = ?', [$id]), 'user_id');
    q('DELETE FROM user_units WHERE unit_id = ?', [$id]);
    q('DELETE FROM units WHERE id = ?', [$id]);
    foreach ($users as $uid) {
        q("UPDATE users SET active = 0 WHERE id = ? AND role = 'resident' AND NOT EXISTS (SELECT 1 FROM user_units WHERE user_id = ?)", [$uid, $uid]);
    }
    obor_shares_update($kind);
}
/** Účty členů: id člena => [účet…] (id, name, email, role, active, čeká na heslo). */
function obor_member_accounts(): array
{
    $out = [];
    foreach (all('SELECT uu.unit_id, u.id, u.name, u.email, u.role, u.active, u.password_hash FROM user_units uu JOIN users u ON u.id = uu.user_id ORDER BY u.id') as $r) {
        $out[(int) $r['unit_id']][] = ['id' => (int) $r['id'], 'name' => $r['name'], 'email' => $r['email'], 'role' => $r['role'], 'active' => (int) $r['active'], 'waiting' => $r['password_hash'] === NO_PASSWORD];
    }
    return $out;
}
/**
 * Seznam členů vložený jako text, jeden na řádek: jméno; adresa; e-mail; výměra; číslo parcely (oddělené středníkem nebo tabulátorem,
 * tedy i zkopírované z Excelu). Vrací [[řádek, údaje, chyby]…]. Nic neukládá.
 */
function obor_import_parse(string $kind, string $text): array
{
    $rows = $seen = $mails = [];
    $next = (int) obor_next_number();
    foreach (array_slice(preg_split('/\R/u', $text) ?: [], 0, OBOR_IMPORT_MAX + 1) as $i => $line) {
        if (trim($line) === '') {
            continue;
        }
        $c = array_pad(array_map('trim', explode(str_contains($line, "\t") ? "\t" : ';', $line)), 5, '');
        if (!$rows && preg_match('/^(jméno|název|člen)/iu', $c[0]) && !str_contains($line, '@')) {
            continue;   // záhlaví tabulky
        }
        $number = $kind === 'zahradky' && $c[4] !== '' ? $c[4] : '';
        while ($number === '' && (isset($seen[(string) $next]) || val("SELECT 1 FROM units WHERE entrance = '' AND number = ?", [(string) $next]))) {
            $next++;
        }
        [$m, $errors] = obor_member_check($kind, ['number' => $number !== '' ? $number : (string) $next, 'name' => $c[0], 'address' => $c[1], 'email' => $c[2], 'area' => $c[3]]);
        if (isset($seen[$m['number']])) {
            $errors[] = 'Číslo ' . $m['number'] . ' je v seznamu dvakrát.';
        }
        if ($m['email'] !== '' && isset($mails[$m['email']])) {
            $errors[] = 'E-mail ' . $m['email'] . ' je v seznamu dvakrát.';
        }
        $seen[$m['number']] = $mails[$m['email']] = true;
        $rows[] = [$i + 1, $m, $errors];
    }
    return $rows;
}

// ---------- Schůze a rozhodnutí mimo ni ----------

/** Návrh programu; výbor ho upraví. */
function obor_program(string $kind): string
{
    return $kind === 'honebni' ? "1. Zahájení, zjištění přítomných hlasů a volba zapisovatele\n2. Hospodaření a použití čistého výtěžku\n3. Různé\n4. Závěr"
        : "1. Zahájení, ověření přítomných a volba předsedy schůze\n2. Hospodaření za uplynulý rok\n3. Plán na další rok\n4. Různé\n5. Závěr";
}
/** Rozešle členům e-mail a upozornění; vrací větu pro toho, kdo ho poslal, a zda se to povedlo. */
function obor_mail_members(string $subject, string $body, int $authorId): array
{
    if (!filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) {
        return ['E-mail se neposlal: web nemá nastavenou adresu odesílatele.', false];
    }
    $n = count(rcpt_users('owners', ''));
    if ($limit = plan_limit_error('mails', $n)) {
        return ['E-mail se neposlal: ' . $limit, false];
    }
    $r = mailing_deliver(['subject' => mb_substr($subject, 0, 150), 'body' => $body, 'audience' => 'owners', 'scope' => ''], $authorId);
    $note = 'E-mail jsme předali k odeslání, příjemců: ' . $r['sent'] . '.';
    $without = (int) val('SELECT COUNT(*) FROM units un WHERE NOT EXISTS (SELECT 1 FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE uu.unit_id = un.id AND u.active = 1)');
    return [$note . ($without ? ' Bez účtu na webu: ' . cz_plural($without, 'člen', 'členové', 'členů') . ', těm dejte vědět jinak.' : ''), $r['failed'] === []];
}
/** Pozvánka na schůzi nebo akci: [předmět, text]. */
function obor_event_mail(string $kind, array $ev): array
{
    $when = cz_date($ev['event_date'], true) . ($ev['event_time'] !== '' ? ' v ' . $ev['event_time'] : '') . ($ev['place'] !== '' ? ', ' . $ev['place'] : '');
    return [$ev['title'] . ' ' . cz_date($ev['event_date']), "Dobrý den,\n\nzveme Vás: **" . $ev['title'] . "**\n" . $when . ($ev['note'] !== '' ? "\n\n" . $ev['note'] : '')
        . ($ev['program'] !== '' ? "\n\nPořad jednání:\n" . $ev['program'] : '')
        . "\n\n" . ($ev['rsvp'] ? 'Účast nebo zástupce prosím potvrďte na webu:' : 'Podrobnosti na webu:') . "\n" . absolute_url($ev['rsvp'] ? '/terminy/' . (int) $ev['id'] : '/terminy') . "\n\n" . site('name')];
}
/** Oznámení o rozhodování mimo schůzi: [předmět, text]. U honebního společenstva musí říct, že mlčení je souhlas. */
function obor_poll_mail(string $kind, array $poll): array
{
    return ['Rozhodnutí mimo schůzi: ' . $poll['title'], "Dobrý den,\n\nprosíme o Vaše vyjádření: **" . $poll['title'] . "**\n\n" . ($poll['body'] !== '' ? $poll['body'] . "\n\n" : '')
        . 'Lhůta končí ' . cz_date($poll['closes_at'], true) . '.' . ($kind === 'honebni' ? ' **Kdo se do konce lhůty nevyjádří, souhlasí** (§ 22 odst. 7 zákona o myslivosti).' : '')
        . "\n\nHlas odevzdáte po přihlášení na webu:\n" . absolute_url('/hlasovani/' . (int) $poll['id']) . "\n\n" . site('name')];
}

// ---------- Roční platby (parcely, členské příspěvky) ----------

/** Sazby osady: pachtovné za m² a rok, voda za m³, elektřina za kWh. */
function obor_rates(): array
{
    if (!obor_live()) {
        return OBOR_GARDEN_RATES;
    }
    return array_map(fn($k) => (float) setting('obor_rate_' . $k, '0'), ['sv' => 'sv', 'el' => 'el', 'm2' => 'm2']);
}
/** Kolik má člen letos zaplatit: příspěvek spolku, nebo parcela podle výměry a spotřeby. */
function obor_due(string $kind, array $member, array $readings): float
{
    return $kind === 'zahradky' ? (float) obor_garden_bill($member['area'], obor_garden_use($readings), obor_rates())['total'] : (float) setting('obor_fee', '0');
}
/** Předepíše platbu všem členům: dosavadní předpis nahradí, variabilní symbol = rok a číslo člena. Vrací počet členů. */
function obor_charge(string $kind, int $year): int
{
    $readings = [];
    foreach (all('SELECT unit_id, kind, amount, read_date FROM readings ORDER BY read_date') as $r) {
        $readings[(int) $r['unit_id']][] = $r;
    }
    $members = obor_members();
    foreach ($members as $m) {
        $due = obor_due($kind, $m, $readings[$m['id']] ?? []);
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$m['id']]);
        q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?,?,?,?,?,?)', [$m['id'], $due, -$due, $year . str_pad((string) $m['id'], 4, '0', STR_PAD_LEFT), date('Y-m-d'), (string) $year]);
    }
    return count($members);
}
/** Označí platbu člena za zaplacenou, nebo to vezme zpět. */
function obor_paid(int $unitId, bool $paid): void
{
    q('UPDATE unit_accounts SET balance = ' . ($paid ? '0' : '-prescribed') . ', as_of = ? WHERE unit_id = ?', [date('Y-m-d'), $unitId]);
}

/** První kroky na Přehledu: [hotovo?, co udělat, adresa]. */
function obor_first_steps(string $kind): array
{
    return [
        [(int) val('SELECT COUNT(*) FROM units') > 0, 'Doplnit seznam členů', '/admin/clenove'],
        [(bool) val("SELECT 1 FROM documents WHERE category = 'zakladni' LIMIT 1"), 'Nahrát stanovy', '/admin/dokumenty/novy'],
        [(bool) val('SELECT 1 FROM contacts LIMIT 1'), 'Přidat kontakt na vedení', '/admin/kontakty/novy'],
        [(bool) val('SELECT 1 FROM events WHERE rsvp = 1 LIMIT 1'), $kind === 'honebni' ? 'Svolat valnou hromadu' : 'Svolat členskou schůzi', '/admin/schuze/nova'],
    ];
}
