<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Zjednodušení webu domu pro obyvatele (12/2026): vyúčtování ke stažení v Mém bytě, nájemník bez výzvy k doplacení
 * nedoplatku, přihlášení hned po obnově hesla, odkaz na hlášení provozovateli v zápatí a výbor v Kontaktech jen jednou.
 */
final class ObyvatelZjednoduseniTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private array $docs = [];
    private array $restore = [];

    protected function tearDown(): void
    {
        foreach ($this->docs as $id) {
            q('DELETE FROM documents WHERE id = ?', [$id]);
        }
        foreach ($this->restore as [$sql, $args]) {
            q($sql, $args);
        }
        $this->docs = $this->restore = [];
        setting('__reset');
        parent::tearDown();
    }

    private function signIn(array $u): void
    {
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    /** Vlastník s jednotkou a druhý vlastník s jinou jednotkou (bez společné jednotky). */
    private function owners(): array
    {
        $a = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND u.role = 'resident' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $b = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND u.active = 1 AND u.id <> ?
            AND u.id NOT IN (SELECT user_id FROM user_units WHERE unit_id IN (SELECT unit_id FROM user_units WHERE user_id = ?)) ORDER BY u.id LIMIT 1", [$a['id'], $a['id']]);
        $this->assertNotNull($a);
        $this->assertNotNull($b);
        return [$a, $b];
    }

    private function unitOf(array $u): int
    {
        return (int) val('SELECT unit_id FROM user_units WHERE user_id = ? ORDER BY unit_id LIMIT 1', [$u['id']]);
    }

    private function doc(string $title, int $unit, string $date): int
    {
        q("INSERT INTO documents (title, category, visibility, filename, original_name, size, unit_id, doc_date) VALUES (?, 'oznameni', 'residents', ?, 'soubor.pdf', 10, ?, ?)",
            [$title, bin2hex(random_bytes(16)) . '.pdf', $unit, $date]);
        return $this->docs[] = (int) db()->lastInsertId();
    }

    private function view(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require self::ROOT . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    private function row(array $rows, int $unit): array
    {
        foreach ($rows as $r) {
            if ((int) $r['unit']['id'] === $unit) {
                return $r;
            }
        }
        $this->fail('jednotka v přehledu chybí');
    }

    // ---------- 1. Můj byt: vyúčtování ke stažení ----------

    public function testMujBytOffersLatestOwnStatementDocumentForDownload(): void
    {
        [$a, $b] = $this->owners();
        $ua = $this->unitOf($a);
        $ub = $this->unitOf($b);
        $old = $this->doc('Vyúčtování služeb 2024 TEST', $ua, '2025-04-01');
        $new = $this->doc('Vyúčtování služeb 2025 TEST', $ua, date('Y-m-d', strtotime('-1 day')));
        $this->doc('Předpis záloh 2027 TEST', $ua, date('Y-m-d'));   // novější, ale není to vyúčtování
        $foreign = $this->doc('Vyúčtování služeb 2025 SOUSED', $ub, '2026-05-01');

        $r = $this->row(mujbyt_data($a), $ua);
        $this->assertSame($new, (int) $r['statementDoc']['id'], 'poslední vyúčtování jednotky, ne předpis ani starší');
        $html = $this->view('ext/mujbyt/page', ['rows' => mujbyt_data($a), 'tickets' => null]);
        $this->assertStringContainsString('<h3>Vyúčtování</h3>', $html);
        $this->assertStringContainsString(url('/soubor/' . $new) . '?stahnout', $html);
        $this->assertStringContainsString('Stáhnout vyúčtování', $html);
        $this->assertStringNotContainsString('/soubor/' . $old . '?', $html);
        $this->assertStringNotContainsString('/soubor/' . $foreign . '?', $html, 'cizí vyúčtování se v Mém bytě neukáže');
        $this->assertStringNotContainsString('SOUSED', $html);

        // Jen jednotky uživatele: ani podstrčená cizí jednotka nic nevrátí.
        $this->assertSame([], mujbyt_statement_docs($a, [$ub]));
        // Nájemník vyúčtování v přehledu nemá (je pro vlastníky jako Moje vyúčtování).
        $this->assertSame([], mujbyt_statement_docs(['kind' => 'tenant'] + $a, [$ua]));
        $t = $this->row(mujbyt_data(['kind' => 'tenant'] + $a), $ua);
        $this->assertNull($t['statementDoc']);
        $this->assertFalse($t['statementOn']);
        $this->assertStringNotContainsString('<h3>Vyúčtování</h3>', $this->view('ext/mujbyt/page', ['rows' => [$t], 'tickets' => null]));
    }

    /** Samostatný proces: my_unit_ids() si jednotky přihlášeného pamatuje po celý požadavek. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testForeignStatementCannotBeDownloaded(): void
    {
        [$a, $b] = $this->owners();
        $foreign = $this->doc('Vyúčtování služeb 2025 SOUSED', $this->unitOf($b), '2026-05-01');
        $own = $this->doc('Vyúčtování služeb 2025 TEST', $this->unitOf($a), '2026-05-01');
        $this->signIn($a);
        $this->assertFalse(can_open_document(one('SELECT * FROM documents WHERE id = ?', [$foreign])), 'dokument cizí jednotky nejde otevřít ani stáhnout');
        $this->assertTrue(can_open_document(one('SELECT * FROM documents WHERE id = ?', [$own])));
        user(true);
        $_SESSION = [];
        user(true);
        $this->assertFalse(can_open_document(one('SELECT * FROM documents WHERE id = ?', [$own])), 'nepřihlášený ne');
    }

    public function testMujBytSaysNoStatementYet(): void
    {
        [, $b] = $this->owners();   // ukázkové vyúčtování má jednotka prvního vlastníka, druhý žádné
        $r = $this->row(mujbyt_data($b), $this->unitOf($b));
        if ($r['statement'] || $r['statementDoc']) {
            $this->markTestSkipped('jednotka už vyúčtování má');
        }
        $this->assertNull($r['statementDoc']);
        $this->assertTrue($r['statementOn']);
        $html = $this->view('ext/mujbyt/page', ['rows' => [$r], 'tickets' => null]);
        $this->assertMatchesRegularExpression('~<h3>Vyúčtování</h3>\s*<p class="empty">Zatím žádné\.</p>~', $html);
    }

    // ---------- 2. Nájemník a nedoplatek ----------

    private static function loadHome(): void
    {
        if (!function_exists('home_for_me')) {
            $route = function (): void {};
            require_once self::ROOT . '/app/routes_public.php';
        }
    }

    /** Obsluha trasy vyjmutá ze souboru tras (soubor se celý načíst nedá – jeho funkce už můžou být načtené). */
    private static function handler(string $file, string $start): callable
    {
        $src = (string) file_get_contents(self::ROOT . '/app/' . $file);
        $from = strpos($src, $start);
        self::assertNotFalse($from, $start);
        $code = substr($src, $from, strpos($src, "\n});", $from) + 4 - $from);
        $h = null;
        $route = function (string $m, string $p, callable $fn) use (&$h): void {
            $h = $fn;
        };
        if (!function_exists('account_qr')) {
            $noop = function (): void {};
            (function () use ($noop) {
                $route = $noop;
                require_once ObyvatelZjednoduseniTest::ROOT . '/app/routes_more.php';
            })();
        }
        eval($code);
        return $h;
    }

    /** Samostatný proces: my_unit_ids() si jednotky přihlášeného pamatuje po celý požadavek. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTenantGetsNoDebtPrompt(): void
    {
        self::loadHome();
        $tenant = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.role = 'resident' AND u.active = 1 ORDER BY u.id LIMIT 1");
        $this->assertNotNull($tenant, 'ukázkový dům má nájemníka');
        $unit = $this->unitOf($tenant);
        $owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.kind = 'owner' AND u.active = 1 ORDER BY u.id LIMIT 1", [$unit]);
        $this->assertNotNull($owner, 'jednotka nájemníka má vlastníka s účtem');
        $prev = one('SELECT * FROM unit_accounts WHERE unit_id = ?', [$unit]);
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$unit]);
        q("INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?, 3200, -150000, '777', ?, '')", [$unit, date('Y-m-d')]);
        $this->restore[] = ['DELETE FROM unit_accounts WHERE unit_id = ?', [$unit]];
        if ($prev) {
            $this->restore[] = ['INSERT INTO unit_accounts (' . implode(',', array_keys($prev)) . ') VALUES (' . implode(',', array_fill(0, count($prev), '?')) . ')', array_values($prev)];
        }
        if (setting('account') === '') {
            q("INSERT INTO settings (`key`, value) VALUES ('account', '2000145399/2010') ON CONFLICT(`key`) DO UPDATE SET value = excluded.value");
            $this->restore[] = ["DELETE FROM settings WHERE `key` = 'account'", []];
            setting('__reset');
        }
        $platby = self::handler('routes_more.php', "\$route('GET', '/platby'");
        $render = function () use ($platby): string {
            $GLOBALS['PATH'] = '/platby';
            ob_start();
            $platby();
            return (string) ob_get_clean();
        };

        // Vlastník: upozornění na úvodu i blok Doplatit nedoplatek.
        $this->signIn($owner);
        $this->assertTrue(pay_debt_visible());
        if (plan_has('platby') && feature_on('platby')) {
            $this->assertContains('Nedoplatek na zálohách', array_column(home_for_me(), 0));
        }
        $html = $render();
        $this->assertStringContainsString('Doplatit nedoplatek', $html);
        $this->assertStringContainsString('Zaplatit měsíční zálohu', $html);

        // Nájemník téže jednotky: bez výzvy k doplacení, záloha zůstává.
        $this->signIn($tenant);
        $this->assertFalse(pay_debt_visible());
        $this->assertNotContains('Nedoplatek na zálohách', array_column(home_for_me(), 0));
        $html = $render();
        $this->assertStringNotContainsString('Doplatit nedoplatek', $html);
        $this->assertStringContainsString('Zaplatit měsíční zálohu', $html, 'zálohu nájemník vidí dál');
        $this->assertStringContainsString('Měsíční záloha', $html);
        $mb = $this->view('ext/mujbyt/page', ['rows' => mujbyt_data($tenant), 'tickets' => null]);
        $this->assertStringNotContainsString('Zaplatit QR kódem', $mb);
        // Stav plateb (nedoplatek/přeplatek) je informace pro vlastníka – nájemník ji nevidí nikde (rozhodnutí 12/2026).
        $this->assertFalse(pay_state_visible());
        $this->assertStringNotContainsString('nedoplatek', $html);
        $this->assertStringNotContainsString('Stav plateb', $mb);
        $this->assertStringNotContainsString('nedoplatek', $mb);
        $this->assertNull(mujbyt_data($tenant)[0]['account']['balance']);
        if (function_exists('api_me')) {
            foreach (api_me((int) $tenant['id']) as $me) {
                $this->assertArrayNotHasKey('balance', (array) ($me['payments'] ?? []), 'osobní přístup nájemníka bez stavu plateb');
            }
        }
        // Kniha pohledávek jednotky: nájemníkovi 404 (not_found ukončí požadavek, proto kontrola podmínky v trase).
        $this->assertStringContainsString("pay_state_visible(\$u) && in_array(\$unitId", (string) file_get_contents(self::ROOT . '/app/ext/routes_kniha.php'));
        // Vlastník stav plateb vidí.
        $this->signIn($owner);
        $this->assertTrue(pay_state_visible());
        $this->assertStringContainsString('Stav plateb', $this->view('ext/mujbyt/page', ['rows' => mujbyt_data($owner), 'tickets' => null]));
        $this->signIn($tenant);

        // Správce (i kdyby byl v evidenci nájemník) výzvu vidí.
        $this->assertTrue(pay_debt_visible(['role' => 'admin', 'kind' => 'tenant']));
    }

    // ---------- 3. Obnova hesla ----------

    public function testPasswordResetLogsInWithoutSecondFactor(): void
    {
        [$a] = $this->owners();
        q('UPDATE users SET totp_enabled = 0 WHERE id = ?', [$a['id']]);
        $this->restore[] = ['UPDATE users SET totp_enabled = ? WHERE id = ?', [(int) $a['totp_enabled'], $a['id']]];
        $u = one('SELECT * FROM users WHERE id = ?', [$a['id']]);
        $_SESSION = [];
        $to = @password_reset_login($u);
        $this->assertSame('/', $to);
        $this->assertSame((int) $u['id'], $_SESSION['uid'] ?? null, 'přihlášený rovnou');
        $this->assertSame(pw_fingerprint($u['password_hash']), $_SESSION['pv']);
        $this->assertArrayNotHasKey('pending', $_SESSION);
        $src = (string) file_get_contents(self::ROOT . '/app/routes_public.php');
        $this->assertStringContainsString("redirect(password_reset_login(one('SELECT * FROM users WHERE id = ?', [\$u['id']])));", $src);
        $this->assertStringNotContainsString('Přihlaste se novým heslem', $src);
        // Odkaz je dál jednorázový: token se smaže ve stejném kroku jako změna hesla.
        $this->assertStringContainsString('must_change_password = 0, invite_hash = NULL, invite_expires = NULL WHERE id = ?', $src);
    }

    public function testPasswordResetWithTwoFactorGoesToVerification(): void
    {
        [$a] = $this->owners();
        q("UPDATE users SET totp_enabled = 1, totp_secret = 'JBSWY3DPEHPK3PXP' WHERE id = ?", [$a['id']]);
        $this->restore[] = ['UPDATE users SET totp_enabled = ?, totp_secret = ? WHERE id = ?', [(int) $a['totp_enabled'], $a['totp_secret'], $a['id']]];
        $u = one('SELECT * FROM users WHERE id = ?', [$a['id']]);
        $_SESSION = [];
        $to = @password_reset_login($u);
        $this->assertSame('/prihlaseni/overeni', $to);
        $this->assertArrayNotHasKey('uid', $_SESSION, 'bez kódu z aplikace se nepřihlásí');
        $this->assertSame((int) $u['id'], $_SESSION['pending']['uid']);
        user(true);
        $this->assertNull(user());
    }

    // ---------- 4. Zápatí ----------

    public function testFooterReportLinkIsAboutTheWebsite(): void
    {
        foreach (['app/views/layout.php', 'app/views/platform/site_layout.php'] as $f) {
            $s = (string) file_get_contents(self::ROOT . '/' . $f);
            $this->assertStringContainsString('data-report-open>Chyba nebo nápad k webu</a>', $s, $f);
        }
        foreach (['en', 'sk', 'uk', 'vi'] as $lang) {
            $this->assertNotSame('Chyba nebo nápad k webu', t('Chyba nebo nápad k webu', $lang), $lang);
            $tr = (string) file_get_contents(self::ROOT . '/app/lang/' . $lang . '.php');
            $this->assertStringNotContainsString("'Nahlásit problém nebo nápad'", $tr, $lang);
        }
    }

    // ---------- 5. Kontakty ----------

    public function testBoardIsListedOncePerPerson(): void
    {
        // Od 12/2026 se výbor sestavuje z účtů s funkcí; telefon a e-mail jen zveřejněné (board_contacts, KontaktyVyborTest).
        $people = [['id' => 5, 'name' => 'Jana Výborová', 'email' => 'jana@example.cz', 'phone' => '602 111 222', 'position' => 'predseda', 'units' => 'A/1',
                'show_phone' => 1, 'show_email' => 1, 'pub_phone' => '', 'pub_email' => 'vybor@example.cz', 'note' => 'Vchod A'],
            ['id' => 6, 'name' => 'Ing. Petr Novák', 'email' => 'petr@example.cz', 'phone' => '603 000 000', 'position' => 'clen_kk', 'units' => '',
                'show_phone' => 1, 'show_email' => 0, 'pub_phone' => '', 'pub_email' => '', 'note' => ''],
            ['id' => 7, 'name' => 'Eva Svobodová', 'email' => 'eva@example.cz', 'phone' => '604 000 000', 'position' => 'clen_vyboru', 'units' => '']];
        $manual = [['role' => 'Správce budovy', 'name' => 'Karel Ruční', 'phone' => '', 'email' => 'karel@example.cz', 'note' => '']];
        $b = contacts_board($people, $manual);
        $this->assertSame(['Jana Výborová', 'Eva Svobodová', 'Karel Ruční'], array_column($b['board'], 'name'));
        $this->assertSame(['Ing. Petr Novák'], array_column($b['kk'], 'name'));
        $this->assertSame(['Předseda výboru', '602 111 222', 'vybor@example.cz', 'Vchod A', 5], [$b['board'][0]['role'], $b['board'][0]['phone'], $b['board'][0]['email'], $b['board'][0]['note'], $b['board'][0]['user_id']], 'zveřejněno, jiný e-mail pro web');
        $this->assertSame(['603 000 000', ''], [$b['kk'][0]['phone'], $b['kk'][0]['email']], 'telefon z účtu ano, e-mail nezveřejněn');
        $this->assertSame(['', ''], [$b['board'][1]['phone'], $b['board'][1]['email']], 'bez nastavení se nic nezveřejní');
        $this->assertSame(0, $b['board'][2]['user_id'], 'ruční kontakt bez účtu zůstává');

        // Stránka: každé jméno jednou, „Napsat zprávu“ jen přihlášenému, nezveřejněný e-mail účtu nikde.
        $groups = ['vybor' => $manual, 'havarie' => [['role' => '', 'name' => 'Havárie s.r.o.', 'phone' => '800 100 200', 'email' => '', 'note' => '']]];
        $html = $this->view('contacts', ['groups' => $groups, 'board' => $b]);
        $this->assertSame(1, substr_count($html, 'Výborová'));
        $this->assertSame(1, substr_count($html, 'Novák'));
        $this->assertSame(1, substr_count($html, '<h2>Výbor SVJ</h2>'));
        $this->assertStringNotContainsString('jana@example.cz', $html);
        $this->assertStringNotContainsString('eva@example.cz', $html);
        $this->assertStringNotContainsString('604 000 000', $html);
        $this->assertStringNotContainsString('Napsat zprávu', $html, 'nepřihlášený');
        $this->assertStringNotContainsString('jednotka A/1', $html, 'jednotku vidí jen přihlášení');
        $this->assertStringContainsString('Havárie s.r.o.', $html);
        [$a] = $this->owners();
        $this->signIn($a);
        $html = $this->view('contacts', ['groups' => $groups, 'board' => $b]);
        if (feature_on('zpravy')) {
            $this->assertStringContainsString(url('/zpravy/5'), $html);
            $this->assertStringNotContainsString('/zpravy/0', $html);
        }
        $this->assertStringContainsString('jednotka A/1', $html);
    }

    public function testDemoHouseContactsHaveNoDuplicateBoardMember(): void
    {
        $people = board_people();   // převede i ruční kontakty výboru ukázkového domu
        $loose = all("SELECT * FROM contacts WHERE grp = 'vybor'");
        $b = contacts_board($people, $loose);
        $names = array_map('contact_name_key', array_column(array_merge($b['board'], $b['kk']), 'name'));
        $this->assertSame(count($names), count(array_unique($names)), 'každý člověk jednou');
        $this->assertSame('jana vyborova', contact_name_key('Ing. Výborová  Jana'));
    }
}
