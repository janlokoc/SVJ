<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Výbor v Kontaktech z uživatelů s funkcí (12/2026): ruční kontakty výboru se při prvním použití převedou k účtům bez
 * ztráty dat, funkce platí ta z účtu (rozdíl jde k ověření, nepřepíše se), zveřejnění telefonu a e-mailu je výchozí
 * vypnuté, kromě údajů, které ruční kontakt už zveřejňoval. Pravidla havarijního servisu jsou jen v Kontaktech.
 */
final class KontaktyVyborTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private array $contacts = [];
    private array $board = [];
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        board_contacts_ready();
        $this->contacts = all('SELECT * FROM contacts');
        $this->board = all('SELECT * FROM board_contacts');
        $this->users = all('SELECT id, position, active FROM users');
        q('DELETE FROM board_contacts');
        q("DELETE FROM contacts WHERE grp = 'vybor'");
        // Ruční kontakty výboru jako v ukázkovém domě (app/seed_demo.php) a dva navíc.
        foreach ([['Předsedkyně výboru', 'Jana Výborová', '602 111 222', 'jana.vyborova@example.cz', ''], ['Člen výboru', 'Tomáš Dvořák', '+420 604 333 444', 'tomas.dvorak@example.cz', 'Vchod A'],
            ['Člen výboru', 'Martin Kučera', '606 555 666', 'martin.kucera@example.cz', 'Vchod B'], ['Pokladník', 'Karel Ruční', '777 000 111', '', ''],
            ['Člen výboru', 'Petr Novák', '603 999 999', '', '']] as $i => [$role, $name, $phone, $email, $note]) {
            q("INSERT INTO contacts (grp, role, name, phone, email, note, sort) VALUES ('vybor',?,?,?,?,?,?)", [$role, $name, $phone, $email, $note, ($i + 1) * 10]);
        }
    }

    protected function tearDown(): void
    {
        q('DELETE FROM contacts');
        foreach ($this->contacts as $c) {
            q('INSERT INTO contacts (' . implode(',', array_keys($c)) . ') VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($c));
        }
        q('DELETE FROM board_contacts');
        foreach ($this->board as $c) {
            q('INSERT INTO board_contacts (' . implode(',', array_keys($c)) . ') VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($c));
        }
        foreach ($this->users as $u) {
            q('UPDATE users SET position = ?, active = ? WHERE id = ?', [$u['position'], $u['active'], $u['id']]);
        }
        setting('__reset');
        parent::tearDown();
    }

    private function uid(string $email): int
    {
        return (int) val('SELECT id FROM users WHERE email = ?', [$email]);
    }

    public function testManualBoardContactsMoveToAccountsWithoutLosingData(): void
    {
        $this->assertSame(3, board_contacts_sync(), 'Výborová, Dvořák a Kučera mají účet s funkcí');
        $left = all("SELECT name, phone, role FROM contacts WHERE grp = 'vybor' ORDER BY sort");
        $this->assertSame(['Karel Ruční', 'Petr Novák'], array_column($left, 'name'), 'bez účtu, nebo účet bez funkce: zůstávají jako obecné kontakty');
        $this->assertSame('603 999 999', $left[1]['phone'], 'Petr Novák má účet, ale bez funkce – nic se nezmění ani nepřiřadí');

        $jana = one('SELECT * FROM board_contacts WHERE user_id = ?', [$this->uid('jana.vyborova@example.cz')]);
        $this->assertSame([1, 1, '', '', ''], [(int) $jana['show_phone'], (int) $jana['show_email'], $jana['phone'], $jana['email'], (string) $jana['review']], 'stejné údaje jako v účtu, zveřejněné jako dosud');
        $tomas = one('SELECT * FROM board_contacts WHERE user_id = ?', [$this->uid('tomas.dvorak@example.cz')]);
        $this->assertSame(['', 'Vchod A'], [$tomas['phone'], $tomas['note']], 'stejný telefon v jiném zápisu = z účtu; poznámka zachovaná');
        $kucera = one('SELECT * FROM board_contacts WHERE user_id = ?', [$this->uid('martin.kucera@example.cz')]);
        $this->assertStringContainsString('„Člen výboru“, v účtu je „Člen kontrolní komise“', (string) $kucera['review'], 'rozpor funkcí jde k ověření');
        $this->assertSame('clen_kk', (string) val('SELECT position FROM users WHERE id = ?', [$this->uid('martin.kucera@example.cz')]), 'funkce v účtu se nepřepíše');
        $src = json_decode((string) $kucera['source'], true);
        $this->assertSame(['Člen výboru', 'Martin Kučera', '606 555 666', 'Vchod B'], [$src[0]['role'], $src[0]['name'], $src[0]['phone'], $src[0]['note']], 'původní ruční kontakt je uschovaný');

        $this->assertSame(0, board_contacts_sync(), 'podruhé nic – převod je idempotentní');
        $this->assertSame(2, (int) val("SELECT COUNT(*) FROM contacts WHERE grp = 'vybor'"));

        // Stránka Kontakty: výbor z účtů, Kučera v kontrolní komisi, každý jednou; zveřejněné jen převzaté údaje.
        $b = contacts_board(board_people(), all("SELECT * FROM contacts WHERE grp = 'vybor' ORDER BY sort"));
        $names = array_column($b['board'], 'name');
        $this->assertSame('Jana Výborová', $names[0], 'předsedkyně první');
        $this->assertContains('Martin Kučera', array_column($b['kk'], 'name'));
        $this->assertNotContains('Martin Kučera', $names);
        $this->assertSame(1, count(array_keys(array_column(array_merge($b['board'], $b['kk']), 'name'), 'Tomáš Dvořák')));
        $eva = array_values(array_filter($b['board'], fn($c) => $c['name'] === 'Eva Svobodová'))[0];
        $this->assertSame(['', ''], [$eva['phone'], $eva['email']], 'kdo ruční kontakt neměl, má údaje neveřejné');
        $jana = array_values(array_filter($b['board'], fn($c) => $c['name'] === 'Jana Výborová'))[0];
        $this->assertSame(['602 111 222', 'jana.vyborova@example.cz', 'Předseda výboru'], [$jana['phone'], $jana['email'], $jana['role']]);
        $this->assertContains('Karel Ruční', $names, 'nepárovaný ruční kontakt zůstává na stránce');
    }

    public function testDifferentPublishedPhoneAndSharedEmailAreKept(): void
    {
        q("UPDATE contacts SET phone = '800 123 456', email = 'vybor@zahradni.example.cz' WHERE name = 'Jana Výborová'");
        board_contacts_sync();
        $jana = one('SELECT * FROM board_contacts WHERE user_id = ?', [$this->uid('jana.vyborova@example.cz')]);
        $this->assertSame(['800 123 456', 'vybor@zahradni.example.cz'], [$jana['phone'], $jana['email']], 'jiný zveřejněný údaj než v účtu zůstává pro web');
        $row = array_values(array_filter(board_public_contacts(), fn($c) => $c['name'] === 'Jana Výborová'))[0];
        $this->assertSame(['800 123 456', 'vybor@zahradni.example.cz', 'vybor'], [$row['phone'], $row['email'], $row['grp']]);
        $this->assertStringContainsString('800 123 456', moda_print_contact(), 'tisk a vývěska berou výbor z účtů');
    }

    public function testSaveOnlyForPeopleWithPositionAndDefaultsHidden(): void
    {
        board_contacts_sync();
        $eva = $this->uid('eva.svobodova@example.cz');
        $petr = $this->uid('petr.novak@example.cz');   // bez funkce
        $this->assertSame(1, board_contacts_save([$eva => ['show_phone' => '1', 'phone' => '', 'email' => 'neni-email', 'note' => 'vchod A'], $petr => ['show_phone' => '1']]));
        $this->assertFalse((bool) val('SELECT 1 FROM board_contacts WHERE user_id = ?', [$petr]), 'obyvatel bez funkce se do výboru přidat nedá');
        $row = one('SELECT * FROM board_contacts WHERE user_id = ?', [$eva]);
        $this->assertSame([1, 0, '', 'vchod A'], [(int) $row['show_phone'], (int) $row['show_email'], $row['email'], $row['note']], 'neplatný e-mail se neuloží');
        // Člověk, kterému funkci odebereme, z výboru zmizí (zveřejnění zůstane uložené pro případ návratu).
        q("UPDATE users SET position = '' WHERE id = ?", [$eva]);
        $this->assertNotContains($eva, array_map('intval', array_column(board_people(), 'id')));
    }

    public function testBoardContactsReadyIsIdempotentOnFreshDatabase(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        board_contacts_ready($pdo);
        board_contacts_ready($pdo);
        $cols = array_column($pdo->query('PRAGMA table_info(board_contacts)')->fetchAll(\PDO::FETCH_ASSOC), 'name');
        $this->assertSame(['user_id', 'show_phone', 'show_email', 'phone', 'email', 'note', 'review', 'source'], $cols);
        $this->assertContains('board_contacts', backup_ext_tables(), 'v záloze dat domu');
    }

    public function testRoleBodyRecognition(): void
    {
        $this->assertSame('chair', contact_role_body('Předsedkyně výboru'));
        $this->assertSame('board', contact_role_body('Místopředseda'));
        $this->assertSame('board', contact_role_body('Člen výboru'));
        $this->assertSame('kk', contact_role_body('Předseda kontrolní komise'));
        $this->assertSame('', contact_role_body('Účetní'));
        $this->assertSame('kk', position_body('clen_kk'));
        $this->assertSame('', position_body('spravce_domu'));
        $this->assertSame('604333444', phone_digits('+420 604 333 444'));
    }

    public function testEmergencyRulesLiveInContactsOnly(): void
    {
        $routes = (string) file_get_contents(self::ROOT . '/app/routes_admin.php');
        $settings = (string) file_get_contents(self::ROOT . '/app/views/admin/settings.php');
        $admin = (string) file_get_contents(self::ROOT . '/app/views/admin/contacts.php');
        preg_match("/const SETTING_KEYS = \\[[^\\]]*\\]/", (string) file_get_contents(self::ROOT . '/app/house_settings_lib.php'), $m);
        $this->assertStringNotContainsString("'emergency_note'", $m[0], 'uložení Nastavení pravidla nevymaže');
        $this->assertStringNotContainsString('name="emergency_note"', $settings);
        $this->assertStringContainsString("url('/admin/kontakty#havarie')", $settings, 'v Nastavení odkaz na Kontakty');
        $this->assertStringContainsString('name="emergency_note"', $admin);
        $this->assertStringContainsString("\$route('POST', '/admin/kontakty/havarie', function () {\n    require_admin();", $routes);
        $this->assertNotSame('', setting('emergency_note'), 'dosavadní text zůstal');
        // Nový ruční kontakt už do skupiny výbor nejde (výbor = účty s funkcí); dřívější nepárovaný ji ponechá.
        $this->assertStringContainsString("(post('grp') !== 'vybor' || \$wasVybor)", $routes);
    }
}
