<?php
declare(strict_types=1);

// Obsah ukázek oborů mimo SVJ (app/ext/obory_lib.php). Lidé, čísla i dokumenty jsou smyšlené, e-maily vedou na example.cz.
require_once __DIR__ . '/seed_demo.php';

/** Členové ukázky: [jméno, výměra – hektary u honebního společenstva, m² u zahrádek, u spolku 0]. První je vedení, druhý člen z ukázky. */
const OBOR_SEED_MEMBERS = [
    'honebni' => [['Jana Lesní', 41.6], ['Petr Polák', 18.35], ['Obec Ukázková Lhota', 126.4], ['Marie Lukešová', 9.02], ['Zemědělská ukázková s.r.o.', 88.75], ['Tomáš Remeš', 27.1],
        ['Eva Stráňská', 33.48], ['Karel Mezník', 12.0], ['Hana Lipová', 54.9], ['Jiří Úvoz', 6.4], ['Alena Dubová', 22.71], ['Martin Hájek', 61.3]],
    'zahradky' => [['Jana Hrušková', 320], ['Petr Záhonek', 285], ['Marie Rybízová', 310], ['Tomáš Jabloň', 400], ['Eva Jahodová', 265], ['Karel Koprník', 350], ['Hana Mrkvová', 290],
        ['Jiří Ořech', 375], ['Alena Meduňková', 300], ['Martin Kompost', 330]],
    'spolek' => [['Jana Spolková', 0], ['Petr Novotný', 0], ['Marie Benešová', 0], ['Tomáš Veselý', 0], ['Eva Králová', 0], ['Karel Beran', 0], ['Hana Tichá', 0], ['Jiří Kolář', 0],
        ['Alena Křížová', 0], ['Martin Holub', 0], ['Lenka Šímová', 0], ['Pavel Žák', 0], ['Ivana Malá', 0], ['Ondřej Bláha', 0]],
];

/** Texty ukázky podle oboru. Dokument: [klíč, název, kategorie, kdo vidí, stáří ve dnech, řádky textu]. */
function obor_seed_texts(string $kind): array
{
    return [
        'honebni' => [
            'intro' => 'Ukázkový web smyšleného honebního společenstva. Prohlédněte si veřejnou část, pohled člena i honebního starosty. Změny se v ukázce neukládají.',
            'docs' => [['stanovy', 'Stanovy honebního společenstva', 'zakladni', 'public', -900, ['Orgány: valná hromada, honební starosta, honební výbor.']],
                ['pozvanka', 'Pozvánka na valnou hromadu', 'pozvanky', 'public', -6, ['Pořad: hospodaření, nájemní smlouva, volba zapisovatele.']],
                ['zapis', 'Zápis z loňské valné hromady', 'zapisy', 'residents', -340, ['Podepsáni honební starosta a zvolený zapisovatel.']],
                ['najem', 'Návrh smlouvy o nájmu honitby', 'nabidky', 'residents', -6, ['K nahlédnutí před valnou hromadou.']],
                ['hospodareni', 'Návrh hospodaření a použití čistého výtěžku', 'uzaverky', 'residents', -6, ['K nahlédnutí před valnou hromadou.']],
                ['mapa', 'Mapový zákres honitby', 'technicke', 'public', -900, []]],
            'posts' => [['Pozvánka na valnou hromadu', "Honební starosta svolává valnou hromadu. Na pořadu je hospodaření, použití čistého výtěžku a **nová smlouva o nájmu honitby**.\n\nÚčast prosím potvrďte na webu. Předem tak uvidíme, kolik hlasů bude přítomno.", 'public', 1, -6, ['pozvanka']],
                ['Návrhy jsou k nahlédnutí', 'Návrh nájemní smlouvy a hospodaření najdete po přihlášení v Dokumentech.', 'residents', 0, -6, ['najem', 'hospodareni']],
                ['Výplata podílů za loňský rok', 'Podíly z čistého výtěžku odešly podle výměry na účty členů. Kdo změnil číslo účtu, ať to nahlásí honebnímu starostovi.', 'residents', 0, -60, []],
                ['Prodali jste pozemek v honitbě?', 'Napište nám to prosím. Podle výměry se počítají hlasy i podíl na výtěžku.', 'public', 0, -95, []]],
            'contacts' => [['vybor', 'Honební starosta', 'Jana Lesní', '602 000 101', 'jana.lesni@example.cz', ''], ['vybor', 'Honební místostarosta', 'Martin Hájek', '602 000 102', 'martin.hajek@example.cz', ''],
                ['vybor', 'Honební výbor', 'Hana Lipová', '602 000 103', 'hana.lipova@example.cz', ''], ['sprava', 'Nájemce honitby', 'Myslivecký spolek Ukázková Lhota', '602 000 104', 'myslivci@example.cz', 'Škody zvěří hlaste co nejdřív.'],
                ['havarie', 'Srážka se zvěří', 'Policie ČR', '158', '', 'Poraněné ani mrtvé zvěře se nedotýkejte.']],
            'event' => ['Valná hromada', 24, '18:00', 'sál obecního úřadu', 'Prezence od 17:30. Zástupce si prosím přineste plnou moc.', "1. Zahájení a volba zapisovatele\n2. Hospodaření a použití čistého výtěžku\n3. Smlouva o nájmu honitby na další období\n4. Různé"],
            'events' => [['Sčítání zvěře', 62, '6:00', 'sraz u hájovny', '']],
            'poll' => ['Oprava lesní cesty z čistého výtěžku', 'Rozhodnutí mimo valnou hromadu. Kdo se do konce lhůty nevyjádří, souhlasí (§ 22 odst. 7 zákona o myslivosti).', 'Souhlasíte s příspěvkem 40 000 Kč na opravu lesní cesty?'],
            'survey' => ['Který večer Vám vyhovuje valná hromada?', ['Čtvrtek', 'Pátek', 'Neděle odpoledne']],
            'forum' => ['Seznam pozemků k valné hromadě', 'Stačí poslat list vlastnictví e-mailem, nebo ho mám přinést?', 'Stačí e-mailem. Výměru podle něj opravíme před valnou hromadou.'],
        ],
        'zahradky' => [
            'intro' => 'Ukázkový web smyšlené zahrádkářské osady. Prohlédněte si veřejnou část, pohled člena i výboru. Změny se v ukázce neukládají.',
            'docs' => [['stanovy', 'Stanovy spolku', 'zakladni', 'public', -900, ['Nejvyšší orgán: členská schůze.']], ['rad', 'Osadní řád', 'zakladni', 'public', -500, []],
                ['pacht', 'Pachtovní smlouva s obcí', 'zakladni', 'residents', -800, ['Doba určitá deset let.']], ['pozvanka', 'Pozvánka na členskou schůzi', 'pozvanky', 'public', -8, []],
                ['zapis', 'Zápis z loňské členské schůze', 'zapisy', 'residents', -330, []], ['hospodareni', 'Hospodaření za loňský rok', 'uzaverky', 'residents', -40, []]],
            'posts' => [['Pozvánka na členskou schůzi', "Na programu je hospodaření, cena vody a **oprava čerpadla**.\n\nÚčast prosím potvrďte na webu.", 'public', 1, -8, ['pozvanka']],
                ['Odečet vody a elektřiny', 'Stav vodoměru a elektroměru zapište po přihlášení v části Odečty. Kdo nemůže, řekne ho výboru.', 'residents', 0, -12, []],
                ['Voda se na zimu vypíná', 'Vypusťte prosím potrubí a nechte otevřený kohout. Vodu pustíme zase v dubnu.', 'public', 0, -50, []],
                ['Volná parcela č. 11', 'Máme volnou parcelu 280 m². Zájemci ať napíšou předsedovi.', 'public', 0, -70, []]],
            'contacts' => [['vybor', 'Předseda', 'Jana Hrušková', '602 000 201', 'jana.hruskova@example.cz', ''], ['vybor', 'Pokladník', 'Tomáš Jabloň', '602 000 202', 'tomas.jablon@example.cz', ''],
                ['sprava', 'Správce vody', 'Karel Koprník', '602 000 203', 'karel.koprnik@example.cz', ''], ['havarie', 'Prasklé potrubí', 'Karel Koprník', '602 000 203', '', 'Hlavní uzávěr je u vchodu do osady.']],
            'event' => ['Členská schůze', 40, '17:00', 'klubovna osady', 'Prezence od 16:45.', "1. Zahájení a volba předsedy schůze\n2. Hospodaření za loňský rok\n3. Cena vody a oprava čerpadla\n4. Různé"],
            'events' => [['Jarní brigáda', 95, '9:00', 'sraz u klubovny', 'Rukavice s sebou, nářadí máme.'], ['Puštění vody', 105, '', '', '']],
            'poll' => ['Oprava čerpadla', 'Rozhodnutí mimo schůzi, stanovy ho připouštějí (§ 158 odst. 2 občanského zákoníku). Hlasuje člen, ne parcela.', 'Souhlasíte s opravou čerpadla do 30 000 Kč?'],
            'survey' => ['Kdy uspořádat jarní brigádu?', ['Sobota dopoledne', 'Neděle dopoledne', 'Je mi to jedno']],
            'forum' => ['Přebytky sazenic', 'Mám navíc asi dvacet sazenic rajčat, kdo je chce?', 'Pět bych si vzal, děkuji.'],
        ],
        'spolek' => [
            'intro' => 'Ukázkový web smyšleného spolku. Prohlédněte si veřejnou část, pohled člena i výboru. Změny se v ukázce neukládají.',
            'docs' => [['stanovy', 'Stanovy spolku', 'zakladni', 'public', -900, ['Nejvyšší orgán: členská schůze.']], ['pozvanka', 'Pozvánka na členskou schůzi', 'pozvanky', 'public', -4, []],
                ['zapis', 'Zápis z loňské členské schůze', 'zapisy', 'residents', -335, []], ['hospodareni', 'Hospodaření za loňský rok', 'uzaverky', 'residents', -30, []],
                ['prihlaska', 'Přihláška za člena', 'formulare', 'public', -400, []]],
            'posts' => [['Pozvánka na členskou schůzi', "Na programu je hospodaření, členský příspěvek a **plán akcí na příští rok**.\n\nÚčast prosím potvrďte na webu.", 'public', 1, -4, ['pozvanka']],
                ['Členský příspěvek na nový rok', 'Příspěvek je 600 Kč. Platební údaje a QR kód najdete po přihlášení v části Platby.', 'residents', 0, -15, []],
                ['Poděkování za pomoc na slavnosti', 'Děkujeme všem, kdo pomohli se stavbou pódia a s úklidem.', 'public', 0, -55, []],
                ['Hledáme nové členy', 'Přihlášku najdete v Dokumentech. Přijímá výbor na nejbližší schůzi.', 'public', 0, -80, ['prihlaska']]],
            'contacts' => [['vybor', 'Předseda', 'Jana Spolková', '602 000 301', 'jana.spolkova@example.cz', ''], ['vybor', 'Místopředseda', 'Tomáš Veselý', '602 000 302', 'tomas.vesely@example.cz', ''],
                ['vybor', 'Hospodář', 'Hana Tichá', '602 000 303', 'hana.ticha@example.cz', ''], ['havarie', 'Klubovna: voda a elektřina', 'Karel Beran', '602 000 304', '', 'Klíč je u předsedy.']],
            'event' => ['Členská schůze', 35, '18:00', 'klubovna', 'Prezence od 17:45.', "1. Zahájení a volba předsedy schůze\n2. Hospodaření za loňský rok\n3. Výše členského příspěvku\n4. Plán akcí\n5. Různé"],
            'events' => [['Výlet pro členy a rodiny', 75, '8:30', 'parkoviště u klubovny', ''], ['Letní slavnost', 170, '14:00', 'hřiště', 'Hledáme pomocníky na stavbu pódia.']],
            'poll' => ['Nákup projektoru do klubovny', 'Rozhodnutí mimo schůzi, stanovy ho připouštějí (§ 158 odst. 2 občanského zákoníku).', 'Souhlasíte s nákupem projektoru do 12 000 Kč?'],
            'survey' => ['Kam pojedeme na jarní výlet?', ['Na hrad', 'Do jeskyní', 'K přehradě']],
            'forum' => ['Doprava na výlet', 'Mám v autě dvě volná místa, kdo by jel se mnou?', 'Já, děkuji.'],
        ],
    ][$kind];
}

function seed_obor(PDO $pdo, string $uploads, string $kind): void
{
    $day = fn(int $n) => date('Y-m-d', strtotime(($n < 0 ? '' : '+') . $n . ' days'));
    $at = fn(int $n, string $time = '18:30:00') => $day($n) . ' ' . $time;
    $ins = obor_seed_insert($pdo);
    $x = obor_seed_texts($kind);
    $o = OBORY[$kind];
    $nologin = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);

    // Členové: jednotka webu = člen (u zahrádek jeho parcela), podíl = počet hlasů z celku.
    $members = OBOR_SEED_MEMBERS[$kind];
    $votes = array_map(fn($m) => $kind === 'honebni' ? hunting_votes((float) $m[1]) : 1, $members);
    $total = array_sum($votes);
    $uid = $unit = [];
    foreach ($members as $i => [$name]) {
        $unit[] = $ins('units', ['entrance' => '', 'number' => (string) ($i + 1), 'floor' => '', 'share' => $votes[$i] . '/' . $total, 'owner_note' => $name, 'owner_contact' => 'Ukázková Lhota ' . ($i + 11)]);
        if ($i < 8) {
            $mail = $i === 0 ? 'vedeni' : 'clen' . $i;
            $uid[] = $ins('users', ['name' => $name, 'email' => $mail . '@example.cz', 'role' => $i === 0 ? 'admin' : 'resident', 'kind' => 'owner', 'phone' => '', 'password_hash' => $nologin, 'last_login_at' => $at(-$i - 1)]);
            $ins('user_units', ['user_id' => $uid[$i], 'unit_id' => $unit[$i]]);
        }
    }

    $doc = [];
    foreach ($x['docs'] as [$key, $title, $cat, $vis, $days, $lines]) {
        $file = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents($uploads . '/' . $file, demo_pdf($title, $lines, $o['name']));
        $doc[$key] = $ins('documents', ['title' => $title, 'category' => $cat, 'visibility' => $vis, 'filename' => $file, 'original_name' => $key . '.pdf', 'size' => filesize($uploads . '/' . $file), 'doc_date' => $day($days)]);
    }
    foreach ($x['posts'] as [$title, $body, $vis, $pin, $days, $docs]) {
        $pid = $ins('posts', ['title' => $title, 'body' => $body, 'visibility' => $vis, 'pinned' => $pin, 'published_at' => $day($days), 'author_id' => $uid[0]]);
        foreach ($docs as $k) {
            $ins('post_documents', ['post_id' => $pid, 'document_id' => $doc[$k]]);
        }
    }
    foreach ($x['contacts'] as $i => [$grp, $role, $name, $phone, $email, $note]) {
        $ins('contacts', ['grp' => $grp, 'role' => $role, 'name' => $name, 'phone' => $phone, 'email' => $email, 'note' => $note, 'sort' => ($i + 1) * 10]);
    }

    // Schůze s potvrzením účasti: člen z ukázky ještě neodpověděl.
    [$title, $in, $time, $place, $note, $program] = $x['event'];
    $ev = $ins('events', ['title' => $title, 'event_date' => $day($in), 'event_time' => $time, 'place' => $place, 'note' => $note, 'program' => $program, 'rsvp' => 1]);
    $ins('event_documents', ['event_id' => $ev, 'document_id' => $doc['pozvanka']]);
    foreach ([0 => 'yes', 2 => 'proxy', 3 => 'yes', 4 => 'no', 5 => 'yes', 6 => 'proxy', 7 => 'yes'] as $i => $status) {
        $ins('event_rsvp', ['event_id' => $ev, 'unit_id' => $unit[$i], 'user_id' => $uid[$i], 'status' => $status, 'proxy_name' => $status === 'proxy' ? $members[0][0] : '', 'updated_at' => $at(-2)]);
    }
    foreach ($x['events'] as [$title, $in, $time, $place, $note]) {
        $ins('events', ['title' => $title, 'event_date' => $day($in), 'event_time' => $time, 'place' => $place, 'note' => $note]);
    }

    // Dvě hlasování mimo schůzi: ukončené s výsledkem a běžící, ve kterém člen z ukázky ještě nehlasoval.
    [$title, $body, $question] = $x['poll'];
    foreach ([[$title, $body, $question, -30, -9, [0 => 'yes', 1 => 'yes', 3 => 'no', 5 => 'yes', 7 => 'abstain', 4 => 'yes', 6 => 'yes', 2 => 'yes']],
        ['Zasílání pozvánek e-mailem', $body, 'Souhlasíte se zasíláním pozvánek e-mailem?', -3, 18, [0 => 'yes', 3 => 'yes']]] as [$t, $b, $q, $from, $to, $cast]) {
        if ($kind === 'honebni' && $to < 0) {
            unset($cast[2], $cast[4]);   // dva členové se nevyjádřili – na nich je vidět mlčení jako souhlas
        }
        $poll = $ins('polls', ['title' => $t, 'body' => $b, 'opens_at' => $day($from), 'closes_at' => $day($to), 'threshold' => 50, 'online' => 1, 'published' => 1, 'created_by' => $uid[0]]);
        $item = $ins('poll_items', ['poll_id' => $poll, 'question' => $q, 'sort' => 1]);
        foreach ($cast as $i => $choice) {
            $ins('poll_votes', ['item_id' => $item, 'unit_id' => $unit[$i], 'user_id' => $uid[$i], 'choice' => $choice, 'voted_at' => $at($from + 1)]);
        }
    }

    [$title, $q, $a] = $x['forum'];
    $th = $ins('forum_posts', ['title' => $title, 'body' => $q, 'author_id' => $uid[3], 'created_at' => $at(-7), 'last_activity_at' => $at(-6)]);
    $ins('forum_posts', ['parent_id' => $th, 'body' => $a, 'author_id' => $uid[0], 'created_at' => $at(-6), 'last_activity_at' => $at(-6)]);

    if ($kind === 'zahradky') {
        foreach ($unit as $i => $id) {
            foreach (['sv' => [40 + $i * 13, 11 + $i % 5 * 3], 'el' => [900 + $i * 210, 35 + $i % 4 * 18]] as $rk => [$state, $use]) {
                $no = strtoupper($rk) . '-' . (510 + $i);
                $ins('readings', ['unit_id' => $id, 'kind' => $rk, 'meter_no' => $no, 'amount' => $state, 'read_date' => $day(-375)]);
                $ins('readings', ['unit_id' => $id, 'kind' => $rk, 'meter_no' => $no, 'amount' => $state + $use, 'read_date' => $day(-10)]);
            }
        }
    }
    if ($kind === 'spolek') {
        $room = $ins('resources', ['name' => 'Klubovna', 'note' => 'Pro 40 osob. Klíč je u předsedy.']);
        $ins('reservations', ['resource_id' => $room, 'user_id' => $uid[3], 'res_date' => $day(9), 'time_from' => '15:00', 'time_to' => '19:00', 'note' => 'Oslava']);
    }

    $hidden = ['zavady', 'zpravy', 'asistent', ...($kind === 'zahradky' ? ['rezervace'] : ($kind === 'spolek' ? ['odecty'] : ['odecty', 'platby', 'rezervace']))];
    foreach (['intro' => $x['intro'], 'address' => 'Ukázková Lhota 1', 'ico' => '00000000', 'account' => $kind === 'honebni' ? '' : '000000-0000000000/0000', 'webmaster_email' => '', 'remote_kinds' => '-',
        'emergency_note' => $kind === 'honebni' ? 'Srážku se zvěří ohlaste policii.' : 'Zavolejte prosím hned, voda se dá zavřít hlavním uzávěrem.',
        'forum_note' => 'Diskuze není oficiální cesta, jak něco oznámit vedení. Urážlivé příspěvky správce maže.', 'hidden_features' => implode(',', $hidden)] as $k => $v) {
        $ins('settings', ['key' => $k, 'value' => $v]);
    }
}

/** Obsah v tabulkách, které vznikají až po základním schématu: anketa, výměry a platby. */
function seed_obor_after(PDO $pdo, string $kind): void
{
    $ins = obor_seed_insert($pdo);
    $uid = array_map('intval', array_column($pdo->query('SELECT id FROM users ORDER BY id')->fetchAll(), 'id'));
    $unit = array_map('intval', array_column($pdo->query('SELECT id FROM units ORDER BY id')->fetchAll(), 'id'));
    [$title, $options] = obor_seed_texts($kind)['survey'];
    $s = $ins('surveys', ['title' => $title, 'body' => '', 'closes_at' => date('Y-m-d', strtotime('+12 days')), 'anonymous' => 1, 'published' => 1, 'created_at' => date('Y-m-d H:i:s', strtotime('-3 days'))]);
    $opt = [];
    foreach ($options as $i => $label) {
        $opt[] = $ins('survey_options', ['survey_id' => $s, 'label' => $label, 'sort' => $i]);
    }
    foreach ([0 => 0, 2 => 1, 3 => 0, 4 => 2, 5 => 0] as $u => $n) {
        $ins('survey_answers', ['survey_id' => $s, 'user_id' => $uid[$u], 'option_id' => $opt[$n], 'answered_at' => date('Y-m-d H:i:s', strtotime('-2 days'))]);
    }
    foreach ($unit as $i => $id) {
        $area = (float) OBOR_SEED_MEMBERS[$kind][$i][1];
        if ($area > 0) {   // honební společenstvo v hektarech, zahrádky v m²
            $pdo->prepare('UPDATE units SET area = ? WHERE id = ?')->execute([$area, $id]);
        }
        if ($kind === 'honebni') {
            continue;
        }
        $rows = $pdo->query('SELECT kind, amount, read_date FROM readings WHERE unit_id = ' . $id)->fetchAll();
        $due = $kind === 'spolek' ? 600.0 : (float) obor_garden_bill($area, obor_garden_use($rows))['total'];
        $paid = !in_array($i, [1, 4, 9], true);
        $ins('unit_accounts', ['unit_id' => $id, 'prescribed' => $due, 'balance' => $paid ? 0 : -$due, 'vs' => date('Y') . sprintf('%03d', $i + 1), 'as_of' => date('Y-m-01'), 'note' => '']);
    }
}

function obor_seed_insert(PDO $pdo): callable
{
    return function (string $table, array $row) use ($pdo): int {
        $pdo->prepare("INSERT INTO $table (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $pdo->lastInsertId();
    };
}
