<?php
declare(strict_types=1);

/** Jednoduché jednostránkové PDF s nadpisem – ukázkové dokumenty, aby šly v ukázce opravdu otevřít. */
function demo_pdf(string $title, array $lines = [], string $house = 'SVJ Zahradní 12'): string
{
    // Česká písmena přes /Differences standardního písma Helvetica (12/2026). Dřív byl text ukázkových PDF bez diakritiky
    // („Shromazdeni je usnasenischopne“), a tak bez ní vyšel i výtah ze stanov pro AI a Rozbor stanov v ukázce.
    static $glyphs = ['á' => 'aacute', 'č' => 'ccaron', 'ď' => 'dcaron', 'é' => 'eacute', 'ě' => 'ecaron', 'í' => 'iacute', 'ň' => 'ncaron', 'ó' => 'oacute', 'ř' => 'rcaron',
        'š' => 'scaron', 'ť' => 'tcaron', 'ú' => 'uacute', 'ů' => 'uring', 'ý' => 'yacute', 'ž' => 'zcaron', 'Á' => 'Aacute', 'Č' => 'Ccaron', 'Ď' => 'Dcaron', 'É' => 'Eacute',
        'Ě' => 'Ecaron', 'Í' => 'Iacute', 'Ň' => 'Ncaron', 'Ó' => 'Oacute', 'Ř' => 'Rcaron', 'Š' => 'Scaron', 'Ť' => 'Tcaron', 'Ú' => 'Uacute', 'Ů' => 'Uring', 'Ý' => 'Yacute',
        'Ž' => 'Zcaron', '–' => 'endash', '„' => 'quotedblbase', '“' => 'quotedblleft'];
    $codes = [];
    foreach (array_keys($glyphs) as $i => $ch) {
        $codes[$ch] = chr(128 + $i);
    }
    $enc = fn(string $s) => strtr(str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s), $codes);
    $text = $enc($title);
    $stream = "BT /F1 20 Tf 60 760 Td ($text) Tj ET\nBT /F1 12 Tf 60 730 Td (" . $enc('Ukázkový dokument – ' . $house) . ') Tj ET';
    foreach ($lines as $i => $line) {
        $stream .= "\nBT /F1 10 Tf 60 " . (700 - $i * 16) . ' Td (' . $enc($line) . ') Tj ET';
    }
    $diff = '128 /' . implode(' /', array_values($glyphs));
    $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream", "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding << /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [$diff] >> >>"];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $i => $o) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($offsets as $off) {
        $pdf .= sprintf("%010d 00000 n \n", $off);
    }
    return $pdf . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

/** Naplní ukázkový web smyšleným společenstvím: lidé, jednotky, dokumenty, shromáždění, hlasování, závady… */
function seed_demo(PDO $pdo, string $uploads): void
{
    $day = fn(int $n) => date('Y-m-d', time() + $n * 86400);
    $at = fn(int $n, string $time = '18:30:00') => $day($n) . ' ' . $time;
    $ins = function (string $table, array $row) use ($pdo): int {
        $pdo->prepare("INSERT INTO $table (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $pdo->lastInsertId();
    };
    $nologin = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);   // do ukázky se vstupuje tlačítkem, ne heslem

    // Lidé (smyšlení) a jednotky
    $people = [['Jana Výborová', 'jana.vyborova@example.cz', 'admin', 'owner', '602 111 222'], ['Petr Novák', 'petr.novak@example.cz', 'resident', 'owner', '603 222 333'],
        ['Marie Nováková', 'marie.novakova@example.cz', 'resident', 'owner', ''], ['Tomáš Dvořák', 'tomas.dvorak@example.cz', 'resident', 'owner', '604 333 444'],
        ['Eva Svobodová', 'eva.svobodova@example.cz', 'resident', 'owner', ''], ['Lukáš Černý', 'lukas.cerny@example.cz', 'resident', 'tenant', '605 444 555'],
        ['Hana Procházková', 'hana.prochazkova@example.cz', 'resident', 'owner', ''], ['Martin Kučera', 'martin.kucera@example.cz', 'resident', 'owner', '606 555 666'],
        // Vlastník bytu A/5, který pronajímá Lukáši Černému (nájemník bez vlastníka s účtem vzniknout nemůže).
        ['Jiří Horák', 'jiri.horak@example.cz', 'resident', 'owner', '']];
    $uid = [];
    foreach ($people as $i => [$name, $email, $role, $kind, $phone]) {
        $uid[] = $ins('users', ['name' => $name, 'email' => $email, 'role' => $role, 'kind' => $kind, 'phone' => $phone, 'password_hash' => $nologin, 'last_login_at' => $at(-$i - 1, '19:1' . $i . ':00')]);
    }
    $pdo->exec("UPDATE users SET invited_by = {$uid[1]} WHERE id = {$uid[2]}");
    $owners = ['Výborová Jana', 'Novák Petr a Nováková Marie (SJM)', 'Dvořák Tomáš', 'Svobodová Eva', 'Horák Jiří', 'Procházková Hana', 'Kučera Martin', 'Veselá Alena', 'Marek Pavel', 'Pokorná Lenka', 'Král Zdeněk', 'Němcová Ivana'];
    $shares = [812, 954, 640, 812, 954, 640, 890, 1010, 705, 890, 1010, 683];
    $unit = [];
    foreach ($owners as $i => $owner) {
        $unit[] = $ins('units', ['entrance' => $i < 6 ? 'A' : 'B', 'number' => (string) ($i % 6 + 1), 'floor' => (string) (intdiv($i % 6, 2) + 1), 'share' => $shares[$i] . '/10000', 'owner_note' => $owner,
            'owner_contact' => 'Zahradní 12, 602 00 Brno']);
    }
    foreach ([[0, 0], [1, 1], [2, 1], [3, 2], [4, 3], [5, 4], [6, 5], [7, 6], [8, 4]] as [$u, $j]) {
        $ins('user_units', ['user_id' => $uid[$u], 'unit_id' => $unit[$j]]);
    }

    // Dokumenty (skutečné soubory PDF, ať jdou otevřít)
    $doc = [];
    foreach ([['stanovy', 'Stanovy společenství', 'zakladni', 'public', -900, null], ['dum', 'Domovní řád', 'zakladni', 'public', -400, null], ['pozv', 'Pozvánka na shromáždění', 'pozvanky', 'public', -5, null],
        ['zapis', 'Zápis ze shromáždění', 'zapisy', 'residents', -200, null], ['uzav', 'Účetní závěrka za loňský rok', 'uzaverky', 'residents', -150, null], ['rozp', 'Návrh rozpočtu na příští rok', 'nabidky', 'residents', -6, null],
        ['zmena', 'Formulář – změna počtu osob v bytě', 'formulare', 'public', -300, null], ['vyuct', 'Vyúčtování služeb – jednotka 12A/2', 'oznameni', 'residents', -120, 1]] as [$key, $title, $cat, $vis, $days, $forUnit]) {
        $file = bin2hex(random_bytes(16)) . '.pdf';
        // Stanovy s textem pro ukázku Rozboru stanov (app/ext/stanovy_lib.php): per rollam a e-mail ano, účast na dálku a ověření totožnosti chybí.
        file_put_contents($uploads . '/' . $file, demo_pdf($title, $key !== 'stanovy' ? [] : ['Článek 8 Shromáždění. Shromáždění svolává výbor pozvánkou vyvěšenou v domě nejméně 15 dnů předem.',
            'Shromáždění je usnášeníschopné, jsou-li přítomni vlastníci s většinou hlasů.', 'Článek 9 Rozhodování. Shromáždění může rozhodovat i per rollam; návrh rozhodnutí zasílá výbor vlastníkům. O běžných záležitostech lze hlasovat i na webu společenství.',
            'Článek 10 Doručování. Pozvánky a oznámení lze vlastníkům zasílat také na e-mailovou adresu, kterou sdělili.', 'Článek 12 Výbor. Výbor má tři členy, funkční období je pět let.']));
        $doc[$key] = $ins('documents', ['title' => $title, 'category' => $cat, 'visibility' => $vis, 'filename' => $file, 'original_name' => $key . '.pdf', 'size' => filesize($uploads . '/' . $file),
            'doc_date' => $day($days), 'unit_id' => $forUnit === null ? null : $unit[$forUnit]]);
    }

    // Aktuality
    $posts = [['Pozvánka na shromáždění vlastníků', "Výbor svolává shromáždění vlastníků. Na programu je schválení účetní závěrky, rozpočet na příští rok a **výměna vstupních dveří**.\n\nÚčast prosím potvrďte přímo na webu – výbor tak předem ví, zda bude shromáždění usnášeníschopné.", 'public', 1, -5, ['pozv', 'rozp']],
        ['Odečty vodoměrů do konce měsíce', "Prosíme o zapsání stavu vodoměrů na stránce Odečty měřidel. Kdo nemůže, vhodí lístek do schránky výboru.", 'residents', 0, -9, []],
        ['Revize plynu proběhne ve čtvrtek', "Revizní technik bude procházet byty mezi 8. a 14. hodinou. Zpřístupněte prosím plynoměr a spotřebiče.", 'public', 0, -20, []],
        ['Nový web společenství', "Spustili jsme nový web. Najdete tu dokumenty, kontakty na výbor, hlášení závad i hlasování.", 'public', 0, -45, ['dum']]];
    foreach ($posts as [$title, $body, $vis, $pin, $days, $docs]) {
        $pid = $ins('posts', ['title' => $title, 'body' => $body, 'visibility' => $vis, 'pinned' => $pin, 'published_at' => $day($days), 'author_id' => $uid[0]]);
        foreach ($docs as $k) {
            $ins('post_documents', ['post_id' => $pid, 'document_id' => $doc[$k]]);
        }
    }

    // Kontakty
    foreach ([['vybor', 'Předsedkyně výboru', 'Jana Výborová', '602 111 222', 'jana.vyborova@example.cz', ''], ['vybor', 'Člen výboru', 'Tomáš Dvořák', '604 333 444', 'tomas.dvorak@example.cz', 'Vchod A'],
        ['vybor', 'Člen výboru', 'Martin Kučera', '606 555 666', 'martin.kucera@example.cz', 'Vchod B'], ['sprava', 'Účetní', 'Účetnictví Domov s.r.o.', '541 000 111', 'ucetni@example.cz', ''],
        ['havarie', 'Voda a topení', 'Instalatér nonstop', '800 000 111', '', ''], ['havarie', 'Výtah', 'Servis výtahů', '800 000 222', '', 'Uveďte číslo výtahu ze štítku v kabině.']] as $i => [$g, $role, $name, $phone, $email, $note]) {
        $ins('contacts', ['grp' => $g, 'role' => $role, 'name' => $name, 'phone' => $phone, 'email' => $email, 'note' => $note, 'sort' => ($i + 1) * 10]);
    }

    // Shromáždění s potvrzením účasti a hlasováním
    $ev = $ins('events', ['title' => 'Shromáždění vlastníků', 'event_date' => $day(90), 'event_time' => '18:00', 'place' => 'společenská místnost, vchod A', 'rsvp' => 1,
        'note' => 'Prezence od 17:30. Kdo nemůže přijít, může udělit plnou moc.', 'program' => "1. Zahájení a kontrola usnášeníschopnosti\n2. Účetní závěrka za loňský rok\n3. Rozpočet na příští rok\n4. Výměna vstupních dveří\n5. Různé"]);
    $ins('events', ['title' => 'Odečet vodoměrů a měřičů tepla', 'event_date' => $day(20), 'note' => 'Technik prochází byty 16–19 h.']);
    $ins('events', ['title' => 'Jarní úklid okolí domu', 'event_date' => $day(140), 'event_time' => '9:00', 'place' => 'před vchodem A']);
    foreach (['pozv', 'rozp', 'uzav'] as $k) {
        $ins('event_documents', ['event_id' => $ev, 'document_id' => $doc[$k]]);
    }
    foreach ([[0, 0, 'yes', ''], [1, 1, 'yes', ''], [2, 3, 'proxy', 'Jana Výborová'], [3, 4, 'yes', ''], [5, 6, 'no', ''], [6, 7, 'yes', '']] as [$j, $u, $status, $proxy]) {
        $ins('event_rsvp', ['event_id' => $ev, 'unit_id' => $unit[$j], 'user_id' => $uid[$u], 'status' => $status, 'proxy_name' => $proxy, 'updated_at' => $at(-3)]);
    }
    $poll = $ins('polls', ['title' => 'Výměna vstupních dveří a nové schránky', 'body' => 'Hlasování mimo zasedání (per rollam). Podklady a nabídky dodavatelů jsou v dokumentech.', 'opens_at' => $day(-7), 'closes_at' => $day(60),
        'threshold' => 50, 'online' => 1, 'published' => 1, 'created_by' => $uid[0]]);
    $q1 = $ins('poll_items', ['poll_id' => $poll, 'question' => 'Souhlasíte s výměnou vstupních dveří v obou vchodech za cenu do 280 000 Kč?', 'sort' => 1]);
    $q2 = $ins('poll_items', ['poll_id' => $poll, 'question' => 'Souhlasíte s pořízením nových poštovních schránek?', 'sort' => 2]);
    foreach ([[0, 0, 'yes', 'yes'], [1, 1, 'yes', 'no'], [3, 4, 'yes', 'yes'], [5, 6, 'no', 'abstain'], [6, 7, 'yes', 'yes']] as [$j, $u, $c1, $c2]) {
        $ins('poll_votes', ['item_id' => $q1, 'unit_id' => $unit[$j], 'user_id' => $uid[$u], 'choice' => $c1, 'voted_at' => $at(-2)]);
        $ins('poll_votes', ['item_id' => $q2, 'unit_id' => $unit[$j], 'user_id' => $uid[$u], 'choice' => $c2, 'voted_at' => $at(-2)]);
    }

    // Závady, diskuze
    $ins('tickets', ['user_id' => $uid[1], 'subject' => 'Nesvítí světlo ve 3. patře', 'location' => 'vchod A, chodba 3. patro', 'body' => 'Od víkendu nesvítí světlo u výtahu.', 'status' => 'in_progress',
        'admin_note' => 'Elektrikář objednán na středu.', 'created_at' => $at(-4), 'updated_at' => $at(-3)]);
    $ins('tickets', ['user_id' => $uid[5], 'subject' => 'Kape radiátor v kočárkárně', 'location' => 'vchod A, přízemí', 'body' => 'Pod radiátorem je louže.', 'status' => 'new', 'created_at' => $at(-1), 'updated_at' => $at(-1)]);
    $ins('tickets', ['user_id' => $uid[3], 'subject' => 'Prosba o druhý čip ke vchodu', 'location' => 'vchod A', 'body' => 'Potřebovali bychom ještě jeden čip pro dceru.', 'status' => 'done',
        'admin_note' => 'Čip vydán, zapsáno v evidenci.', 'created_at' => $at(-30), 'updated_at' => $at(-27)]);
    $th = $ins('forum_posts', ['title' => 'Kola v kočárkárně', 'body' => 'Dalo by se domluvit, aby kola stála jen u zadní stěny? Kočárky se tam pak nevejdou.', 'author_id' => $uid[4], 'created_at' => $at(-12), 'last_activity_at' => $at(-10)]);
    $ins('forum_posts', ['parent_id' => $th, 'body' => 'Souhlas. Navrhuji dát na shromáždění do bodu Různé stojan na kola před dům.', 'author_id' => $uid[1], 'created_at' => $at(-11), 'last_activity_at' => $at(-11)]);
    $ins('forum_posts', ['parent_id' => $th, 'body' => 'Výbor to zařadí do programu.', 'author_id' => $uid[0], 'created_at' => $at(-10), 'last_activity_at' => $at(-10)]);
    $ins('forum_posts', ['title' => 'Doporučení na malíře', 'body' => 'Nemáte někdo dobrou zkušenost s malířem v okolí?', 'author_id' => $uid[6], 'created_at' => $at(-6), 'last_activity_at' => $at(-6)]);

    // Provoz domu
    foreach ([['Revize plynového zařízení', 'Plynoservis Brno', -340, 12], ['Revize výtahů', 'Servis výtahů', -70, 3], ['Kontrola hasicích přístrojů a hydrantů', 'Požární servis', -350, 12],
        ['Revize hromosvodu', 'Elektro revize', -1200, 48], ['Čištění komínů a spalinových cest', 'Kominictví', -200, 12]] as [$title, $who, $last, $months]) {
        $ins('maintenance', ['title' => $title, 'contractor' => $who, 'last_date' => $day($last), 'interval_months' => $months, 'next_date' => date('Y-m-d', strtotime($day($last) . " +$months month"))]);
    }
    foreach ([[1, 1, 'sv', 'SV-20417', 312.4], [1, 1, 'tv', 'TV-20418', 148.9], [4, 3, 'sv', 'SV-20431', 201.0], [6, 5, 'sv', 'SV-20440', 95.7]] as [$j, $u, $kind, $meter, $amount]) {
        $ins('readings', ['unit_id' => $unit[$j], 'kind' => $kind, 'meter_no' => $meter, 'amount' => $amount, 'read_date' => $day(-8), 'user_id' => $uid[$u]]);
    }
    $room = $ins('resources', ['name' => 'Společenská místnost', 'note' => 'Kapacita 20 osob. Klíč u výboru, úklid po akci.']);
    $ins('resources', ['name' => 'Sušárna', 'note' => 'Vchod B, suterén.']);
    $ins('reservations', ['resource_id' => $room, 'user_id' => $uid[3], 'res_date' => $day(6), 'time_from' => '15:00', 'time_to' => '19:00', 'note' => 'Oslava narozenin']);
    $ins('reservations', ['resource_id' => $room, 'user_id' => $uid[0], 'res_date' => $day(90), 'time_from' => '17:00', 'time_to' => '21:00', 'note' => 'Shromáždění vlastníků']);
    foreach ([['Čip č. 014', 1, 'Petr Novák', -300, null], ['Čip č. 015', 1, 'Marie Nováková', -300, null], ['Klíč od kočárkárny', 4, 'Eva Svobodová', -90, null], ['Klíč od společenské místnosti', 3, 'Tomáš Dvořák', -2, null],
        ['Čip č. 009', 8, 'Pavel Marek', -500, -40]] as [$label, $j, $holder, $issued, $returned]) {
        $ins('keys_log', ['label' => $label, 'unit_id' => $unit[$j], 'holder' => $holder, 'issued_at' => $day($issued), 'returned_at' => $returned === null ? null : $day($returned)]);
    }

    // Rozeslaný e-mail s přehledem doručení
    $mail = $ins('mailings', ['subject' => 'Pozvánka na shromáždění vlastníků', 'body' => "Vážení vlastníci,\n\nzveme Vás na shromáždění. Účast prosím potvrďte na webu.", 'audience' => 'owners', 'sent_count' => 6, 'tracked' => 1,
        'sent_by' => $uid[0], 'sent_at' => $at(-5, '10:00:00')]);
    foreach ([1, 2, 3, 4, 6, 7] as $n => $u) {
        $ins('mailing_recipients', ['mailing_id' => $mail, 'user_id' => $uid[$u], 'name' => $people[$u][0], 'email' => $people[$u][1], 'token' => bin2hex(random_bytes(16)), 'sent_ok' => 1,
            'opened_at' => $n < 4 ? $at(-5, '1' . $n . ':20:00') : null, 'clicked_at' => $n < 3 ? $at(-5, '1' . $n . ':25:00') : null]);
    }

    foreach (['intro' => 'Ukázkový web smyšleného společenství vlastníků. Prohlédněte si veřejnou část, část pro obyvatele i administraci – změny se v ukázce neukládají.',
        'address' => 'Zahradní 12, Brno', 'ico' => '00000000', 'account' => '000000-0000000000/0000', 'webmaster_email' => '',
        'emergency_note' => "V případě havárie volejte uvedená čísla.\n\n**Výjezd havarijní služby musí odsouhlasit člen výboru** – kromě situací, kdy hrozí škoda na zdraví nebo majetku.",
        'forum_note' => 'Diskuze není oficiální komunikační kanál s výborem. Vulgární a urážlivé příspěvky správce maže.',
        'core_doc_stanovy' => (string) $doc['stanovy']] as $k => $v) {
        $ins('settings', ['key' => $k, 'value' => $v]);
    }
}

/** Obsah ukázky v tabulkách, které vznikají až po základním schématu (ankety). */
function seed_demo_more(PDO $pdo): void
{
    $day = fn(int $n) => date('Y-m-d', time() + $n * 86400);
    $at = fn(int $n, string $time = '18:30:00') => $day($n) . ' ' . $time;
    $ins = function (string $table, array $row) use ($pdo): int {
        $pdo->prepare("INSERT INTO $table (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $pdo->lastInsertId();
    };
    $uid = array_map('intval', array_column($pdo->query('SELECT id FROM users ORDER BY id')->fetchAll(), 'id'));
    if (count($uid) < 8) {
        return;
    }
    // Ankety: jedna běžící (obyvatel z ukázky v ní ještě neodpověděl, takže vidí možnosti) a jedna uzavřená s výsledky
    $survey = $ins('surveys', ['title' => 'Kdy uspořádat společnou brigádu?', 'body' => 'Čeká nás úklid dvora, natření laviček a výsadba u vchodu B. Vyberte termín, který Vám vyhovuje nejvíc – výbor pak pošle pozvánku.',
        'closes_at' => $day(10), 'anonymous' => 1, 'published' => 1, 'created_at' => $at(-4, '09:15:00')]);
    $opt = [];
    foreach (['Sobota dopoledne', 'Sobota odpoledne', 'Neděle dopoledne', 'Nezúčastním se, ale přispěji na občerstvení'] as $i => $label) {
        $opt[] = $ins('survey_options', ['survey_id' => $survey, 'label' => $label, 'sort' => $i]);
    }
    foreach ([[0, 0], [2, 0], [3, 1], [4, 0], [6, 3], [7, 2]] as $n => [$u, $o]) {
        $ins('survey_answers', ['survey_id' => $survey, 'user_id' => $uid[$u], 'option_id' => $opt[$o], 'answered_at' => $at(-3 + ($n % 3), '1' . $n . ':05:00')]);
    }
    $survey = $ins('surveys', ['title' => 'Máte zájem o kolárnu ve dvoře?', 'body' => 'Zjišťujeme zájem, než necháme zpracovat nabídku na uzamykatelný přístřešek pro 12 kol.',
        'closes_at' => $day(-20), 'anonymous' => 0, 'published' => 1, 'created_at' => $at(-45, '17:40:00')]);
    $opt = [];
    foreach (['Ano, využil(a) bych ji', 'Ne, kolo nemám nebo ho mám ve sklepě', 'Je mi to jedno'] as $i => $label) {
        $opt[] = $ins('survey_options', ['survey_id' => $survey, 'label' => $label, 'sort' => $i]);
    }
    foreach ([[0, 0], [1, 0], [2, 0], [3, 1], [4, 0], [5, 2], [6, 1], [7, 0]] as $n => [$u, $o]) {
        $ins('survey_answers', ['survey_id' => $survey, 'user_id' => $uid[$u], 'option_id' => $opt[$o], 'answered_at' => $at(-40 + $n, '18:1' . $n . ':00')]);
    }

    // Úkoly a usnesení: otevřené, po termínu i splněné
    foreach ([
        ['Oslovit tři firmy s poptávkou na výměnu vchodových dveří', 'Nabídky předložit na příštím jednání výboru. Požadujeme bezpečnostní třídu RC2 a samozavírač.', 'Jana Výborová', 21, 0, 'Usnesení shromáždění č. 3/2026', -30],
        ['Objednat revizi hromosvodu', 'Poslední revize proběhla před čtyřmi lety, lhůta je pět let.', 'Tomáš Dvořák', 45, 0, 'Jednání výboru', -12],
        ['Vyvěsit nový domovní řád ve vchodech A a B', 'Schválené znění je v Dokumentech.', 'Petr Novák', -5, 0, 'Usnesení shromáždění č. 5/2026', -40],
        ['Zjistit zájem o kolárnu ve dvoře', 'Anketa na webu, výsledek předložit výboru.', 'Jana Výborová', -25, 1, 'Jednání výboru', -50],
        ['Uzavřít smlouvu na úklid společných prostor', 'Vybrána nabídka s úklidem dvakrát týdně.', 'Jana Výborová', -60, 1, 'Usnesení shromáždění č. 2/2026', -120],
    ] as [$title, $note, $who, $due, $done, $source, $created]) {
        $ins('tasks', ['title' => $title, 'note' => $note, 'assignee' => $who, 'due_date' => $day($due), 'done' => $done, 'source' => $source, 'created_at' => $at($created, '19:00:00')]);
    }

    // Dodavatelé (smyšlení); první otevřená závada má přiřazeného instalatéra
    $sup = [];
    foreach ([
        ['Instalatérství Vodička', 'Voda, topení, kanalizace', '777 100 201', 'vodicka@example.cz', 'Havarijní výjezd do 2 hodin. Servisní smlouva na stoupačky.'],
        ['Výtahy Morava s.r.o.', 'Servis a revize výtahů', '777 100 202', 'servis@vytahy-morava.example.cz', 'Pravidelná prohlídka každé 3 měsíce, odborná zkouška jednou za 3 roky.'],
        ['Elektro Blesk', 'Elektroinstalace, hromosvody', '777 100 203', 'blesk@example.cz', 'Revize společné elektroinstalace a hromosvodu.'],
        ['Úklid Čistý dům', 'Úklid společných prostor', '777 100 204', 'info@cisty-dum.example.cz', 'Úklid dvakrát týdně, mytí oken na jaře a na podzim.'],
        ['Zámečnictví Klíč', 'Zámky, dveře, čipový systém', '777 100 205', 'klic@example.cz', 'Dodavatel čipů ke vchodovým dveřím; nové čipy do 3 pracovních dnů.'],
        ['Správa domů Jih s.r.o.', 'Účetnictví a správa', '777 100 206', 'sprava@sprava-jih.example.cz', 'Vede účetnictví, předpisy záloh a roční vyúčtování.'],
    ] as [$name, $field, $phone, $email, $note]) {
        $sup[] = $ins('suppliers', ['name' => $name, 'field' => $field, 'phone' => $phone, 'email' => $email, 'note' => $note]);
    }
    if (function_exists('rollam_ready')) {   // hlasovat přes web jde jen s článkem stanov; až tady, protože založení tabulky v MySQL ukončí transakci základních dat
        rollam_ready($pdo);
        $poll = (int) $pdo->query("SELECT MIN(id) FROM polls WHERE online = 1")->fetchColumn();
        $ins('rollam_polls', ['poll_id' => $poll, 'verify' => 'email', 'statutes_ref' => 'čl. 9', 'statutes_by' => 'Jana Výborová', 'statutes_at' => $at(-7)]);
    }
    if (function_exists('suprate_ready')) {
        // Hodnocení vlastních dodavatelů (návrh #16); ukázka na platformu nesdílí.
        suprate_ready($pdo);
        foreach ([[1, 5, 1], [3, 4, 1], [4, 3, 2]] as [$i, $score, $onTime]) {
            $ins('supplier_ratings', ['supplier_id' => $sup[$i], 'ico' => '', 'score' => $score, 'on_time' => $onTime, 'shared' => 0, 'updated_at' => date('Y-m-d')]);
        }
    }
    $ticket = (int) $pdo->query("SELECT id FROM tickets WHERE status <> 'done' ORDER BY id LIMIT 1")->fetchColumn();
    if ($ticket) {
        $pdo->prepare('UPDATE tickets SET supplier_id = ? WHERE id = ?')->execute([$sup[0], $ticket]);
    }

    // Platby na jednotku: předpis měsíčních záloh podle podílu a stav k 1. dni měsíce – většina v pořádku, pár přeplatků
    // a dva nedoplatky (jeden u obyvatele z ukázky, aby bylo vidět upozornění a QR platbu).
    $petrUnit = (int) $pdo->query('SELECT unit_id FROM user_units WHERE user_id = ' . $uid[1] . ' ORDER BY unit_id LIMIT 1')->fetchColumn();
    $balances = [0, 0, 350, 0, -7420, 0, 0, 1200, 0, 0, 0, 0];
    foreach ($pdo->query('SELECT id, entrance, number, share FROM units ORDER BY entrance, number + 0')->fetchAll() as $i => $un) {
        [$num, $den] = array_map('intval', explode('/', $un['share'] ?: '800/10000')) + [0, 1];
        $prescribed = round(32000 * ($den ? $num / $den : 0.08) / 10) * 10;   // dům: zálohy celkem asi 32 000 Kč měsíčně
        $balance = (int) $un['id'] === $petrUnit ? -1250.0 : (float) ($balances[$i % count($balances)] ?? 0);
        $note = $balance < -5000 ? 'Neuhrazené zálohy za září a říjen' : ($balance < 0 ? 'Nedoplatek z vyúčtování služeb za loňský rok' : ($balance > 0 ? 'Přeplatek – započte se do příští zálohy' : ''));
        $ins('unit_accounts', ['unit_id' => (int) $un['id'], 'prescribed' => $prescribed, 'balance' => $balance, 'vs' => ($un['entrance'] === 'A' ? '1' : '2') . sprintf('%02d', (int) $un['number']) . '12',
            'as_of' => date('Y-m-01'), 'note' => $note]);
    }

    // Kdo je kdo: výbor a kontrolní komise
    foreach ([0 => 'predseda', 4 => 'mistopredseda', 3 => 'clen_vyboru', 6 => 'predseda_kk', 7 => 'clen_kk'] as $i => $position) {
        $pdo->prepare('UPDATE users SET position = ? WHERE id = ?')->execute([$position, $uid[$i]]);
    }
    // Zprávy mezi sousedy: rozhovor obyvatele z ukázky s předsedkyní a jedna nepřečtená zpráva od sousedky
    foreach ([
        [1, 0, 'Dobrý den, paní Výborová, v kočárkárně už týden nesvítí světlo. Mám to zadat jako závadu, nebo to stačí takhle?', -3, '18:12:00', true],
        [0, 1, 'Dobrý den, děkuji za upozornění. Zadejte to prosím jako závadu, ať se to neztratí – elektrikář přijde ve čtvrtek kvůli hromosvodu a vezme to při jednom.', -3, '19:40:00', true],
        [1, 0, 'Zadáno, děkuji.', -3, '19:55:00', true],
        [0, 1, 'Opraveno, vyměnili zářivku i startér. Kdyby to zlobilo dál, dejte vědět.', -1, '16:05:00', true],
        [2, 1, 'Petře, půjčíš nám v sobotu vozík na přívěs? Vezeme starou skříň do sběrného dvora.', 0, '08:20:00', false],
    ] as [$from, $to, $body, $d, $time, $read]) {
        $ins('messages', ['from_id' => $uid[$from], 'to_id' => $uid[$to], 'body' => $body, 'created_at' => $at($d, $time), 'read_at' => $read ? $at($d, '23:00:00') : null]);
    }
}

/**
 * Ukázka pro Přehled administrace (grafy za rok): platby z banky po měsících, historie odečtů vody, starší vyřešené závady,
 * faktury letošního roku, fond oprav s plánem oprav. Vše smyšlené. Volá seed_after() po seed_demo_more().
 */
function seed_demo_dash(PDO $pdo, ?string $today = null): void
{
    $today ??= date('Y-m-d');
    $ins = function (string $table, array $row) use ($pdo): int {
        $pdo->prepare("INSERT INTO $table (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $pdo->lastInsertId();
    };
    $set = fn(string $k, string $v) => $pdo->prepare(sql('INSERT INTO settings (`key`, value) VALUES (?, ?) ON CONFLICT(`key`) DO UPDATE SET value = excluded.value'))->execute([$k, $v]);
    $year = (int) substr($today, 0, 4);
    $month = (int) substr($today, 5, 2);

    // Platby z banky za uzavřené měsíce letošního roku: většina platí včas, dlužníci poslední dva měsíce ne, pár plateb chodí pozdě.
    bank_ready($pdo);
    $accounts = $pdo->query('SELECT unit_id, prescribed, balance, vs FROM unit_accounts ORDER BY unit_id')->fetchAll();
    foreach ($accounts as $k => $a) {
        for ($m = 1; $m < $month; $m++) {
            $late = (float) $a['balance'] < -5000 && $m >= $month - 2;
            if ($late || ((float) $a['balance'] < 0 && $m === $month - 1) || ($k % 5 === 3 && $m % 4 === 0)) {
                continue;
            }
            $ins('bank_tx', ['tx_id' => 'ukazka-' . $year . '-' . $m . '-' . $a['unit_id'], 'tx_date' => sprintf('%04d-%02d-%02d', $year, $m, 8 + $k % 12), 'amount' => (float) $a['prescribed'],
                'vs' => (string) $a['vs'], 'counter_name' => 'Vlastník jednotky', 'message' => 'Zálohy ' . $m . '/' . $year, 'unit_id' => (int) $a['unit_id'], 'source' => 'demo',
                'created_at' => sprintf('%04d-%02d-%02d 06:00:00', $year, $m, 9 + $k % 12)]);
        }
    }

    // Odečty vody: stav k poslednímu dni každého z uplynulých 13 měsíců (spotřeba v zimě vyšší), u stávajících měřidel navazuje na poslední stav.
    $meters = $pdo->query("SELECT unit_id, kind, meter_no, MIN(amount) amount FROM readings WHERE kind IN ('sv', 'tv') GROUP BY unit_id, kind, meter_no")->fetchAll();
    $have = array_column($meters, 'unit_id');
    $n = 0;
    foreach ($pdo->query('SELECT id FROM units ORDER BY id')->fetchAll() as $un) {
        if (!in_array($un['id'], $have) && $n++ < 6) {
            $meters[] = ['unit_id' => $un['id'], 'kind' => 'sv', 'meter_no' => 'SV-3' . sprintf('%04d', $un['id']), 'amount' => 180 + 17 * $n];
            $meters[] = ['unit_id' => $un['id'], 'kind' => 'tv', 'meter_no' => 'TV-3' . sprintf('%04d', $un['id']), 'amount' => 90 + 11 * $n];
        }
    }
    foreach ($meters as $i => $mt) {
        $amount = (float) $mt['amount'];
        $base = $mt['kind'] === 'sv' ? 3.2 + ($i % 4) * .6 : 1.6 + ($i % 3) * .4;
        for ($back = 1; $back <= 13; $back++) {
            $t = strtotime('last day of -' . $back . ' month', strtotime(substr($today, 0, 7) . '-15'));
            $seasonal = 1 + .18 * cos(2 * M_PI * ((int) date('n', $t) - 1) / 12);
            $amount = round($amount - $base * $seasonal, 1);
            $ins('readings', ['unit_id' => (int) $mt['unit_id'], 'kind' => $mt['kind'], 'meter_no' => $mt['meter_no'], 'amount' => max(0, $amount), 'read_date' => date('Y-m-d', $t)]);
        }
    }

    // Starší závady za poslední rok (vyřešené), aby graf ukazoval provoz domu.
    foreach ([['Nefunguje zvonek u vchodu B', 330, 6], ['Zatéká okapem nad vchodem', 300, 12], ['Prasklá dlaždice na chodbě', 270, 20], ['Nejde zavřít okno ve sklepě', 240, 4],
        ['Bliká světlo na schodišti', 205, 3], ['Ucpaný odpad v prádelně', 180, 2], ['Poškozená schránka č. 7', 150, 15], ['Netopí radiátor v kočárkárně', 60, 5],
        ['Hlučné dveře výtahu', 95, 9], ['Rozbité sklo ve dveřích', 45, 7], ['Uvolněné zábradlí', 20, 6]] as [$subject, $ago, $took]) {
        $at = date('Y-m-d 10:00:00', strtotime($today . " -$ago days"));
        $ins('tickets', ['subject' => $subject, 'body' => 'Ukázková závada.', 'status' => 'done', 'admin_note' => 'Opraveno.', 'created_at' => $at,
            'updated_at' => date('Y-m-d 15:00:00', strtotime($today . ' -' . max(0, $ago - $took) . ' days'))]);
    }

    // Faktury letošního roku: po kategoriích, dvě neuhrazené (jedna po splatnosti) a jedna ke schválení.
    if (function_exists('vyd_ready')) {
        vyd_ready($pdo);
        $sup = array_column($pdo->query('SELECT id, name FROM suppliers ORDER BY id')->fetchAll(), 'name', 'id');
        $sid = array_keys($sup);
        $inv = [];
        for ($m = 1; $m < $month; $m++) {
            $inv[] = ['energie', 'Elektřina společné prostory ' . $m . '/' . $year, 4200 + 300 * ($m % 3), null, $m, 'paid'];
            $inv[] = ['uklid', 'Úklid společných prostor ' . $m . '/' . $year, 6800, 3, $m, 'paid'];
            if ($m % 3 === 0) {
                $inv[] = ['sprava', 'Správa a účetnictví ' . $m . '/' . $year, 9600, 5, $m, 'paid'];
            }
        }
        $inv[] = ['revize', 'Revize výtahů', 14500, 1, max(1, $month - 3), 'paid'];
        $inv[] = ['opravy', 'Výměna stoupačky vchod A', 48700, 0, max(1, $month - 5), 'paid'];
        $inv[] = ['pojisteni', 'Pojištění domu ' . $year, 31200, null, 1, 'paid'];
        $inv[] = ['opravy', 'Oprava zatékání u okapu', 12900, 0, $month, 'unpaid'];
        $inv[] = ['revize', 'Revize elektroinstalace', 8400, 2, max(1, $month - 1), 'late'];
        foreach ($inv as $k => [$cat, $title, $amount, $si, $m, $state]) {
            $issued = sprintf('%04d-%02d-%02d', $year, $m, min(25, 3 + $k % 20));
            $due = match ($state) { 'late' => date('Y-m-d', strtotime($today . ' -6 days')), 'unpaid' => date('Y-m-d', strtotime($today . ' +10 days')), default => date('Y-m-d', strtotime($issued . ' +14 days')) };
            $ins('vyd_invoices', ['supplier_id' => $si !== null && isset($sid[$si]) ? $sid[$si] : 0, 'supplier_name' => $si !== null && isset($sid[$si]) ? $sup[$sid[$si]] : 'Dodavatel energie',
                'number' => 'D' . $year . sprintf('%04d', $k + 1), 'issued_on' => $issued, 'due_on' => $due, 'amount' => $amount, 'vat' => 0, 'category' => $cat, 'description' => $title,
                'status' => $state === 'paid' ? 'paid' : 'unpaid', 'paid_on' => $state === 'paid' ? $due : '', 'approval' => $state === 'unpaid' ? 'pending' : 'approved',
                'created_at' => $issued . ' 09:00:00', 'updated_at' => $issued . ' 09:00:00']);
        }
    }

    // Hlídač přeplatků: úklid zdražil proti loňsku, servis výtahu patří k dražším (doklady jen jako údaje, bez souborů).
    if (function_exists('hlp_ready')) {
        hlp_ready($pdo);
        $d = fn(string $shift) => date('Y-m-d', strtotime($today . ' ' . $shift));
        foreach ([
            ['Faktura úklid loni.pdf', ['supplier' => 'Úklid Čistý dům', 'number' => '25-0113', 'date' => $d('-368 days'), 'period_from' => $d('-398 days'), 'period_to' => $d('-369 days'), 'service' => 'uklid', 'gross' => 5900]],
            ['Faktura úklid letos.pdf', ['supplier' => 'Úklid Čistý dům', 'number' => '26-0127', 'date' => $d('-3 days'), 'period_from' => $d('-33 days'), 'period_to' => $d('-4 days'), 'service' => 'uklid', 'gross' => 6800]],
            ['Faktura servis výtahů.pdf', ['supplier' => 'Výtahy Morava s.r.o.', 'number' => 'S-4418', 'date' => $d('-12 days'), 'period_from' => $d('-104 days'), 'period_to' => $d('-13 days'), 'service' => 'vytah', 'net' => 16200, 'gross' => 18144, 'lifts' => 2]],
        ] as $i => [$file, $data]) {
            $pdo->prepare('INSERT INTO hlp_docs (id, filename, original_name, hash, state, data, note, created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([str_pad(dechex($i + 1), 16, '0', STR_PAD_LEFT), '', $file, 'ukazka-' . $i, 'hotovo', json_encode(['kind' => 'faktura'] + $data, JSON_UNESCAPED_UNICODE), '', $today . ' 09:00:00']);
        }
    }

    if (function_exists('upo_ready')) {
        seed_demo_posta($pdo, $today, $ins);
    }
    if (function_exists('sdi_ready')) {
        seed_demo_sdileni($pdo, $today, $ins);
    }
    // Papíry domu: pět přečtených papírů čeká na potvrzení (na ukázce se AI nevolá a nic se neukládá).
    if (function_exists('pap_ready')) {
        pap_ready($pdo);
        foreach (pap_demo_docs() as $d) {
            $ins('pap_docs', ['files' => '', 'state' => 'navrh', 'data' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'result' => '', 'created_at' => $today . ' 09:00:00', 'decided_at' => '']);
        }
    }
    // Fond oprav a plán oprav na dalších 10 let.
    if (function_exists('modf_ready')) {
        modf_ready($pdo);
        foreach ([['Oprava střechy a klempířských prvků', $year + 1, 1250000, 1], ['Výměna vchodových dveří', $year + 1, 280000, 2], ['Výměna oken na schodišti', $year + 3, 640000, 2],
            ['Modernizace výtahu', $year + 5, 1900000, 1], ['Zateplení fasády', $year + 8, 3600000, 3]] as [$title, $y, $cost, $prio]) {
            $rid = $ins('modf_repairs', ['title' => $title, 'year' => $y, 'cost' => $cost, 'priority' => $prio, 'status' => 'planned', 'note' => '', 'created_at' => $today . ' 09:00:00']);
            if ($title === 'Zateplení fasády' && function_exists('modf_funding_ready')) {
                // Ukázka financování bezúročným úvěrem NZÚ (návrh #14).
                modf_funding_ready($pdo);
                $ins('modf_repair_funding', ['repair_id' => $rid, 'kind' => 'nzu', 'amount' => 2400000, 'years' => 15, 'rate' => '0']);
            }
            if ($title === 'Oprava střechy a klempířských prvků' && function_exists('opr_ready')) {
                seed_demo_repair($pdo, $rid, $today, $ins);
            }
        }
    }
    $set('modf_fund_balance', '1840000');
    $set('modf_fund_balance_date', substr($today, 0, 7) . '-01');
    $set('modf_fund_mode', 'shares');
    $set('modf_fund_monthly', '38000');
    $set('modf_fund_years', '10');

    // Rozpracovaný výpočet vyúčtování: období skončilo před dvěma měsíci, takže zákonná lhůta 4 měsíců ještě běží.
    if (function_exists('rzu_ready')) {
        rzu_ready($pdo);
        $to = date('Y-m-t', strtotime(substr($today, 0, 7) . '-01 -2 months'));
        $from = date('Y-m-d', strtotime($to . ' +1 day -12 months'));
        $sid = $ins('modf_settlements', ['title' => 'Vyúčtování služeb ' . date('n/Y', strtotime($from)) . '–' . date('n/Y', strtotime($to)), 'period_from' => $from, 'period_to' => $to,
            'delivery_date' => '', 'published_at' => '', 'note' => '', 'created_at' => $today . ' 09:00:00', 'created_by' => 0]);
        $c = ['services' => rzu_default_services(), 'units' => [], 'invoices' => [], 'house' => ['gj_teplo' => null, 'gj_tv' => null], 'note' => ''];
        $units = $pdo->query('SELECT id FROM units ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $n = count($units);
        foreach ([1 => 1450, 2 => 150, 3 => 520, 4 => 400, 5 => 250, 6 => 110, 7 => 60, 8 => 380] as $k => $monthly) {
            $c['services'][$k]['cost'] = (float) ($monthly * 12 * $n);
        }
        foreach ($units as $i => $id) {
            // Teplo od firmy: dvojice jednotek se vzájemně vyrovná, součet proto sedí s nákladem domu.
            $diff = $i === $n - 1 && $n % 2 ? 0 : ($i % 2 ? -1 : 1) * (600 + 350 * intdiv($i, 2));
            foreach (['plocha' => 48 + ($i % 4) * 9, 'osoby' => 1 + ($i * 2) % 4, 'odecet-sv' => 22 + ($i * 7) % 31, 'odecet-tv' => 11 + ($i * 5) % 17, 'castka-1' => 1450 * 12 + $diff,
                'zaloha-1' => 17400, 'zaloha-2' => 8040, 'zaloha-4' => 4800, 'zaloha-5' => 3000, 'zaloha-6' => 1320, 'zaloha-7' => 720, 'zaloha-8' => 4560] as $col => $v) {
                rzu_cell_set($c, $col, (int) $id, (float) $v);
            }
        }
        // Přečtené podklady (bez souborů): na ukázce se AI nevolá, je tu proto připravený návrh k prohlédnutí.
        rzd_ready($pdo);
        $names = array_map(fn($u) => $u['entrance'] . '/' . $u['number'], $pdo->query('SELECT * FROM units ORDER BY id')->fetchAll());
        $doc = fn(string $name, array $d) => $ins('rzu_docs', ['settlement_id' => $sid, 'filename' => '', 'original_name' => $name, 'hash' => '', 'state' => 'navrh', 'note' => '', 'created_at' => $today . ' 09:00:00',
            'data' => json_encode($d + ['number' => '', 'from' => $from, 'to' => $to, 'costs' => [], 'rows' => [], 'totals' => [], 'note' => ''], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)]);
        $doc('uklid-faktura.pdf', ['kind' => 'faktura', 'number' => 'U-118', 'costs' => [['service' => 5, 'name' => 'Úklid společných prostor', 'amount' => $c['services'][5]['cost']]]]);
        $doc('odecty-vody.pdf', ['kind' => 'odecty', 'rows' => array_map(fn($n, $i) => [$n, ['odecet-sv' => (float) (22 + ($i * 7) % 31), 'odecet-tv' => (float) (11 + ($i * 5) % 17)]], $names, array_keys($names))]);
        $pdo->prepare('INSERT INTO rzu_calc (settlement_id, data, updated_at, generated_at) VALUES (?,?,?,?)')->execute([$sid, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $today . ' 09:00:00', '']);
    }
}

/** Sdílení elektřiny: výrobna na střeše, devět bytů a společné prostory, půl roku uzavřených měsíců. Čísla odběrných míst jsou smyšlená. */
function seed_demo_sdileni(PDO $pdo, string $today, callable $ins): void
{
    sdi_ready($pdo);
    $plant = '859182400900000001';
    $ins('sdi_eans', ['ean' => $plant, 'kind' => 'D', 'unit_id' => SDI_NO_UNIT]);
    $places = [SDI_COMMON, ...array_map('intval', $pdo->query('SELECT id FROM units ORDER BY id LIMIT 9')->fetchAll(PDO::FETCH_COLUMN))];
    foreach ($places as $i => $unit) {
        $ins('sdi_eans', ['ean' => '8591824009000001' . sprintf('%02d', $i), 'kind' => 'O', 'unit_id' => $unit]);
    }
    for ($back = 1; $back <= 6; $back++) {
        $t = (int) strtotime(substr($today, 0, 7) . '-15 -' . $back . ' month');
        $ym = date('Y-m', $t);
        $sun = .55 - .4 * cos(2 * M_PI * ((int) date('n', $t) - 1) / 12);   // v létě panely vyrobí několikrát víc než v zimě
        $sum = 0;
        foreach ($places as $i => $unit) {
            $use = 130000 + ($i * 37 % 9) * 14000;
            $shared = (int) round(min($use * .55, (52000 + ($i * 5 % 7) * 9000) * $sun));
            $sum += $shared;
            $ean = '8591824009000001' . sprintf('%02d', $i);
            $ins('sdi_months', ['id' => $ean . '|' . $ym, 'ean' => $ean, 'ym' => $ym, 'days' => (int) date('t', $t), 'measured' => $use, 'shared' => $shared]);
        }
        $ins('sdi_months', ['id' => $plant . '|' . $ym, 'ean' => $plant, 'ym' => $ym, 'days' => (int) date('t', $t), 'measured' => (int) round($sum * 1.18), 'shared' => $sum]);
    }
    $ins('settings', ['key' => 'sdi_price', 'value' => '5.2']);
}

/** Úřední pošta: jedna přečtená zpráva se lhůtou k potvrzení a jedna vyřízená. Na ukázce se AI nevolá, shrnutí je proto připravené. */
function seed_demo_posta(PDO $pdo, string $today, callable $ins): void
{
    upo_ready($pdo);
    $day = fn(string $shift) => date('Y-m-d', strtotime($today . ' ' . $shift));
    $ai = upo_ai_clean(['summary' => 'Stavební úřad oznamuje sousedovi z vedlejšího domu zahájení řízení o nástavbě a posílá ho i Vašemu společenství jako účastníkovi. Chce vědět, jestli máte námitky.',
        'steps' => ['Nahlédněte do dokumentace stavby na úřadu.', 'Rozhodněte ve výboru, zda podáte námitky.', 'Námitky pošlete písemně ze schránky společenství.'], 'risk' => 'K námitkám podaným po lhůtě úřad nepřihlédne.',
        'deadlines' => [['what' => 'Podat námitky proti nástavbě', 'count' => 10, 'unit' => 'd', 'from' => 'doruceni', 'quote' => 'Námitky lze uplatnit do 10 dnů ode dne doručení tohoto oznámení.']]], 'Námitky lze uplatnit do 10 dnů ode dne doručení tohoto oznámení.');
    $m = ['ds_id' => '', 'arrived_on' => $day('-5 days'), 'deadline' => '', 'deadline_what' => '', 'note' => '', 'reminded' => '', 'created_by' => 'Výbor', 'done_at' => '', 'done_by' => ''];
    $ins('upo_msgs', ['subject' => 'Oznámení o zahájení řízení: nástavba sousedního domu', 'sender' => 'Městský úřad Vzorov, stavební úřad', 'ref_no' => 'MUV/1024/SU', 'delivered_on' => $day('-3 days'), 'status' => 'open',
        'ai' => json_encode($ai + ['skipped' => []], JSON_UNESCAPED_UNICODE), 'created_at' => $day('-3 days') . ' 18:00:00'] + $m);
    $ins('upo_msgs', ['subject' => 'Výzva k doplnění údajů v rejstříku', 'sender' => 'Krajský soud Vzorov', 'ref_no' => 'S 100/RV', 'delivered_on' => $day('-70 days'), 'status' => 'done', 'deadline' => $day('-40 days'), 'deadline_what' => 'Doplnit zápis ze shromáždění',
        'ai' => '', 'note' => 'Zápis ze shromáždění odeslán soudu.', 'created_at' => $day('-69 days') . ' 10:00:00', 'done_at' => $day('-50 days') . ' 10:00:00', 'done_by' => 'Výbor'] + $m);
}

/** Velká oprava ve stavu poptávky: tři nabídky přečtené pomocí AI a jejich srovnání. Na ukázce se AI nevolá, výsledek je proto připravený. */
function seed_demo_repair(PDO $pdo, int $planId, string $today, callable $ins): void
{
    opr_ready($pdo);
    $day = fn(string $shift) => date('Y-m-d', strtotime($today . ' ' . $shift));
    $r = ['title' => 'Oprava střechy a klempířských prvků', 'description' => 'Zatéká u komína a podél úžlabí. Výměna krytiny, oplechování a okapů nad vchody A a B.'];
    $id = $ins('opr_repairs', $r + ['estimate' => 1250000, 'status' => 'poptavka', 'plan_repair_id' => $planId, 'created_at' => $day('-30 days') . ' 09:00:00', 'updated_at' => $day('-5 days') . ' 09:00:00']);
    $offers = $reads = [];
    foreach ([
        ['Střechy Vzor s.r.o.', 1148000, '+150 days', 60, ['Lešení', 'Odvoz suti', 'Oplechování'], ['výměna latí'], 'pevna', 30],
        ['Klempířství Ukázka', 1065000, '+120 days', 36, ['Oplechování', 'Nové okapy'], ['lešení', 'odvoz suti'], 'odhad', 50],
        ['Tesařství Příklad a.s.', 1239000, '+165 days', 84, ['Lešení', 'Odvoz suti', 'Oplechování', 'Výměna latí do 20 %'], [], 'pevna', 20],
    ] as [$firm, $price, $deadline, $warranty, $in, $out, $kind, $advance]) {
        $d = opr_read_clean(['supplier' => $firm, 'price_net' => $price, 'price_gross' => round($price * 1.12), 'vat_rate' => 12, 'firm' => $kind, 'includes' => $in, 'excludes' => $out, 'deadline' => $day($deadline),
            'warranty_months' => $warranty, 'valid_until' => $day('+45 days'), 'advance_percent' => $advance]);
        $o = ['supplier_name' => $firm, 'asked_on' => $day('-28 days'), 'price' => $price, 'deadline' => $day($deadline), 'warranty_months' => $warranty, 'note' => opr_read_note($d)];
        $oid = $ins('opr_offers', $o + ['repair_id' => $id, 'created_at' => $day('-28 days') . ' 09:00:00', 'updated_at' => $day('-10 days') . ' 09:00:00']);
        $ins('opr_offer_docs', ['repair_id' => $id, 'offer_id' => $oid, 'state' => 'hotovo', 'data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'note' => '', 'created_at' => $day('-10 days') . ' 09:00:00']);
        $offers[] = $o + ['id' => $oid, 'supplier' => $firm];
        $reads[$oid] = $d;
    }
    [$a, $b, $c] = array_keys($reads);
    $rows = array_map(fn($x) => ['item' => $x[0], 'values' => [$a => $x[1], $b => $x[2], $c => $x[3]]], [['Lešení', 'ano', 'ne', 'ano'], ['Odvoz suti', 'ano', 'ne', 'ano'], ['Výměna latí', 'ne', 'neuvedeno', 'ano'],
        ['Nové okapy', 'neuvedeno', 'ano', 'neuvedeno'], ['Oplechování', 'ano', 'ano', 'ano']]);
    $questions = [$a => ['Kolik bude stát výměna latí, pokud bude potřeba?'], $b => ['Kolik bude stát lešení a odvoz suti?', 'Za jakých podmínek se může cena zvýšit?'], $c => ['Jsou v ceně nové okapy?']];
    $sig = md5((string) opr_compare_prompt($r, ['inquiry' => ''], $offers, $reads));
    $ins('opr_steps', ['repair_id' => $id, 'motion' => '', 'compare' => json_encode(['rows' => $rows, 'questions' => $questions, 'sig' => $sig, 'at' => $today . ' 09:00:00'], JSON_UNESCAPED_UNICODE)]);
    // Anketa k termínu prací a postup, který vidí i obyvatelé (stránka Opravy v domě).
    $survey = $ins('surveys', ['title' => 'Oprava střechy: kdy by Vám práce vyhovovaly nejvíc?', 'body' => 'Chystáme opravu střechy a chceme znát Váš názor. Anketa je jen orientační, o opravě nerozhoduje.',
        'closes_at' => $day('-12 days'), 'anonymous' => 1, 'published' => 1, 'created_at' => $day('-26 days') . ' 09:00:00']);
    $opt = [];
    foreach (['Na jaře', 'V létě', 'Je mi to jedno'] as $i => $label) {
        $opt[] = $ins('survey_options', ['survey_id' => $survey, 'label' => $label, 'sort' => $i]);
    }
    foreach ($pdo->query('SELECT id FROM users WHERE active = 1 ORDER BY id LIMIT 6')->fetchAll(PDO::FETCH_COLUMN) as $n => $userId) {
        $ins('survey_answers', ['survey_id' => $survey, 'user_id' => (int) $userId, 'option_id' => $opt[[1, 0, 1, 1, 2, 0][$n]], 'answered_at' => $day('-' . (20 - $n) . ' days') . ' 18:00:00']);
    }
    $ins('opr_links', ['repair_id' => $id, 'survey_id' => $survey, 'shown' => 1]);
}

/**
 * Proběhlé shromáždění s prezencí, hlasováním a zápisem – jen ukázka pro zájemce (seed_after), aby průvodce ukázal i schůzi
 * a hotový zápis. Výsledek je uložený stejně jako po uzavření hlasování (motion_result); shodu hlídá UkazkaPruvodceTest.
 */
function seed_demo_meeting(PDO $pdo): int
{
    $ins = function (string $table, array $row) use ($pdo): int {
        $pdo->prepare("INSERT INTO $table (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $pdo->lastInsertId();
    };
    $date = date('Y-m-d', strtotime('-207 days'));   // zápis v Dokumentech ukázky je o týden mladší
    $admin = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    $units = $pdo->query('SELECT id, entrance, number, share FROM units ORDER BY entrance, number + 0, number')->fetchAll(PDO::FETCH_ASSOC);
    $ev = $ins('events', ['title' => 'Shromáždění vlastníků', 'event_date' => $date, 'event_time' => '18:00', 'place' => 'společenská místnost, vchod A', 'rsvp' => 1, 'note' => '',
        'program' => "1. Zahájení a kontrola usnášeníschopnosti\n2. Účetní závěrka za loňský rok\n3. Rozpočet na letošní rok\n4. Smlouva na úklid společných prostor\n5. Různé"]);
    $mode = $weight = [];
    $total = $present = 0.0;
    foreach ($units as $u) {
        $key = $u['entrance'] . $u['number'];
        $mode[$u['id']] = in_array($key, ['B3', 'B5', 'B6'], true) ? '' : ($key === 'A3' ? 'proxy' : 'self');
        $weight[$u['id']] = (float) strtok((string) $u['share'], '/') / 10000;
        $total += $weight[$u['id']];
        if ($mode[$u['id']] !== '') {
            $present += $weight[$u['id']];
            $ins('event_presence', ['event_id' => $ev, 'unit_id' => $u['id'], 'mode' => $mode[$u['id']], 'proxy_name' => $key === 'A3' ? 'Jana Výborová' : '', 'proxy_ok' => $key === 'A3' ? 1 : 0,
                'checked_by' => $admin, 'checked_at' => $date . ' 17:45:00']);
        }
    }
    $against = array_column(array_filter($units, fn($u) => $u['entrance'] . $u['number'] === 'B4'), 'id');
    foreach ([['Shromáždění schvaluje účetní závěrku za loňský rok.', []], ['Shromáždění schvaluje rozpočet na letošní rok.', []], ['Shromáždění schvaluje smlouvu na úklid společných prostor dvakrát týdně.', $against]] as $i => [$title, $no]) {
        $sum = ['yes' => 0.0, 'no' => 0.0, 'abstain' => 0.0];
        $count = ['yes' => 0, 'no' => 0, 'abstain' => 0];
        $votes = $named = [];
        foreach ($units as $u) {
            $id = (int) $u['id'];
            if ($mode[$id] === '') {
                continue;
            }
            $votes[$id] = $c = in_array($id, array_map('intval', $no), true) ? 'no' : 'yes';
            $sum[$c] += $weight[$id];
            $count[$c]++;
            $named[$id] = ['mode' => $mode[$id], 'choice' => $c, 'pct' => round($weight[$id] / $total * 100, 4)] + ($mode[$id] === 'proxy' ? ['proxy' => 'Jana Výborová'] : []);
        }
        $result = ['yes' => $sum['yes'] / $present * 100, 'no' => $sum['no'] / $present * 100, 'abstain' => 0.0, 'count' => $count, 'yesOfAll' => $sum['yes'] / $total * 100, 'basis' => 'present',
            'label' => 'nadpoloviční většina přítomných', 'quorate' => true, 'passed' => true, 'presentPct' => $present / $total * 100, 'closed' => false, 'votes' => $votes,
            'byMode' => ['site' => $count, 'online' => ['yes' => 0, 'no' => 0, 'abstain' => 0]], 'units' => $named, 'negative' => false];
        $m = $ins('meeting_motions', ['event_id' => $ev, 'title' => $title, 'majority' => 'half', 'sort' => $i + 1, 'status' => 'closed', 'result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'closed_at' => $date . ' 18:' . (20 + $i * 15) . ':00']);
        foreach ($votes as $id => $c) {
            $ins('meeting_votes', ['motion_id' => $m, 'unit_id' => $id, 'choice' => $c]);
        }
    }
    $doc = $pdo->query("SELECT id FROM documents WHERE category = 'zapisy' ORDER BY id LIMIT 1")->fetchColumn();
    if ($doc) {
        $ins('event_documents', ['event_id' => $ev, 'document_id' => (int) $doc]);
    }
    return $ev;
}
