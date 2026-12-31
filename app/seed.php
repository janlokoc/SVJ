<?php
declare(strict_types=1);

/** Naplní novou databázi webu jednoho domu (bez platformy) krátkým výchozím obsahem. Vše je smyšlené, výbor si obsah přepíše. */
function seed_database(PDO $pdo): void
{
    $st = $pdo->prepare('INSERT INTO posts (title, body, pinned, published_at) VALUES (?,?,?,?)');
    foreach ([
        ['Pozvánka na shromáždění vlastníků', "Výbor zve všechny vlastníky jednotek na shromáždění.\n\nPokud se nemůžete zúčastnit osobně, využijte prosím plnou moc.", 1, '-3 days'],
        ['Výměna vodoměrů ve vchodech A a B', 'Technik bude procházet byty mezi 8. a 14. hodinou. Zpřístupněte mu prosím vodoměry.', 0, '-20 days'],
        ['Nový web společenství', 'Spustili jsme nový web. Najdete tu oznámení výboru, dokumenty a kontakty.', 0, '-45 days'],
    ] as [$title, $body, $pinned, $when]) {
        $st->execute([$title, $body, $pinned, date('Y-m-d', strtotime($when))]);
    }

    $contacts = [
        ['vybor', 'Předseda SVJ', 'Ing. Pavel Novotný', '777 123 451', 'predseda@example.cz', ''],
        ['vybor', 'Místopředseda SVJ', 'Martin Dvořák', '777 123 452', 'mistopredseda@example.cz', 'Zástupce vchodu B'],
        ['vybor', 'Člen výboru', 'Mgr. Lucie Malá', '777 123 453', 'vybor@example.cz', 'Zástupce vchodu A'],
        ['sprava', 'Účetní', 'Účetnictví Příklad s.r.o., Ing. Jana Veselá', '777 123 454', 'ucetni@example.cz', ''],
        ['havarie', 'Voda, plyn, elektřina, topení', 'Instalatér nonstop (příklad)', '777 123 456', '', ''],
        ['havarie', 'Elektro', 'Elektro Servis (příklad)', '777 123 455', 'elektro@example.cz', ''],
    ];
    $st = $pdo->prepare('INSERT INTO contacts (grp, role, name, phone, email, note, sort) VALUES (?,?,?,?,?,?,?)');
    foreach ($contacts as $i => $c) {
        $st->execute([...$c, ($i + 1) * 10]);
    }

    $pdo->prepare('INSERT INTO events (title, event_date, note, rsvp) VALUES (?,?,?,1)')
        ->execute(['Shromáždění vlastníků SVJ', date('Y-m-d', strtotime('+30 days')), 'Čas, místo a program doplní výbor.']);

    $settings = [
        'intro' => 'Web Společenství vlastníků jednotek Zahradní 12. Najdete tu aktuální oznámení výboru, pozvánky a zápisy ze shromáždění, dokumenty společenství a kontakty na výbor i havarijní servis.',
        'address' => 'Zahradní 12, Brno',
        'ico' => '12345678',
        'account' => '123456789/0800',
        'emergency_note' => "V případě jakékoliv závady či problému v domě volejte uvedená čísla.\n\n**Objednání havarijního servisu musí odsouhlasit alespoň jeden člen výboru** – kromě stavů ohrožujících život nebo hrozící nenávratné škody na majetku. Neschválený výjezd servisní služby hradí objednatel.",
        'forum_note' => 'Diskuze není oficiální komunikační kanál s výborem – členové výboru nejsou povinni reagovat. Uveďte prosím, kterého vchodu či bytu se příspěvek týká. Vulgární a urážlivé příspěvky správce maže.',
        'webmaster_email' => '',
    ];
    $st = $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?,?)');
    foreach ($settings as $k => $v) {
        $st->execute([$k, $v]);
    }
}

/** Naplní novou databázi: jediný web (bez platformy) dostane smyšlený výchozí obsah, nové společenství na platformě začíná prázdné s vlastním názvem. */
function seed_for(PDO $pdo, string $tenant): void
{
    if ($tenant === '') {
        seed_database($pdo);
        return;
    }
    $row = function_exists('tenant_row') ? (tenant_row($tenant) ?? []) : [];
    if (($row['seed'] ?? '') === 'demo') {
        require_once __DIR__ . '/seed_demo.php';
        seed_demo($pdo, tenant_storage($tenant) . '/uploads');
    } elseif (function_exists('obor_of_tenant') && obor_of_tenant($row) !== '' && empty($row['demo'])) {
        obor_web_seed($pdo, obor_of_tenant($row));   // skutečný web jiného oboru (app/ext/oborweb_lib.php)
    } elseif (function_exists('obor_of_tenant') && obor_of_tenant($row) !== '') {
        require_once __DIR__ . '/seed_obory.php';
        seed_obor($pdo, tenant_storage($tenant) . '/uploads', obor_of_tenant($row));
    } else {
        $st = $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?,?)');
        foreach ([
            'intro' => 'Web našeho společenství vlastníků jednotek. Najdete tu oznámení výboru, dokumenty a kontakty.',
            'address' => '', 'ico' => '', 'account' => '', 'webmaster_email' => '',
            'emergency_note' => 'V případě havárie volejte uvedená čísla.',
            'forum_note' => 'Diskuze není oficiální komunikační kanál s výborem. Vulgární a urážlivé příspěvky správce maže.',
        ] as $k => $v) {
            $st->execute([$k, $v]);
        }
        $pdo->prepare('INSERT INTO posts (title, body, pinned, published_at) VALUES (?,?,1,?)')
            ->execute(['Vítejte na novém webu', 'Web je připraven. Výbor zde bude zveřejňovat oznámení, dokumenty a termíny shromáždění.', date('Y-m-d')]);
    }
    // Název, vzhled a značení jednotek podle toho, co zadal správce platformy při založení.
    $st = $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?,?)');
    foreach (['name', 'title', 'accent', 'tagline', 'full', 'unit_prefix', 'entrances', 'look', 'style', 'lang'] as $k) {
        if (isset($row[$k])) {
            $st->execute(['site_' . $k, (string) $row[$k]]);
        }
    }
    if (!empty($row['address'])) {
        $pdo->prepare('UPDATE settings SET value = ? WHERE `key` = ?')->execute([$row['address'], 'address']);
    }
}

/** Doplní obsah, který potřebuje tabulky přidané po základním schématu. */
function seed_after(PDO $pdo, string $tenant): void
{
    $row = $tenant !== '' && function_exists('tenant_row') ? (tenant_row($tenant) ?? []) : [];
    if (($row['seed'] ?? '') === 'demo') {
        require_once __DIR__ . '/seed_demo.php';
        seed_demo_more($pdo);
        if (!empty($row['demo'])) {
            seed_demo_dash($pdo);   // grafy Přehledu jen na veřejné ukázce (ne v domech se stejným výchozím obsahem, např. testovacím)
        }
        if ((int) ($row['demo'] ?? 0) === 1) {
            seed_demo_meeting($pdo);   // proběhlé shromáždění pro průvodce ukázkou (app/ext/ukazka_lib.php)
        }
    } elseif (!empty($row['demo']) && function_exists('obor_of_tenant') && obor_of_tenant($row) !== '') {
        require_once __DIR__ . '/seed_obory.php';
        seed_obor_after($pdo, obor_of_tenant($row));
    }
}
