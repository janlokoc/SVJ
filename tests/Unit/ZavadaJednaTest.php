<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Jedna „Závada“ pro obyvatele (12/2026): stránka /zavady s volbou „společné prostory / můj byt“, jeden seznam hlášení
 * obou druhů a jedno pole popisu. Závada v bytě jde do Závad v bytě (unit_cases) a výbor ani jiní obyvatelé ji nevidí.
 */
final class ZavadaJednaTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private int $unit;
    private array $tenant;
    private ?array $owner;
    private array $admin;
    private ?array $stranger;
    private array $ticketIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        unitcase_ready();
        ticket_ready();
        $this->tenant = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.active = 1 ORDER BY u.id LIMIT 1") ?? [];
        if (!$this->tenant) {
            $this->markTestSkipped('ukázkový dům nemá nájemníka');
        }
        $this->unit = (int) val('SELECT unit_id FROM user_units WHERE user_id = ?', [$this->tenant['id']]);
        $this->owner = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE uu.unit_id = ? AND u.kind = 'owner' AND u.active = 1 ORDER BY u.id LIMIT 1", [$this->unit]);
        $this->admin = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 AND id NOT IN (SELECT user_id FROM user_units WHERE unit_id = ?) ORDER BY id LIMIT 1", [$this->unit]) ?? [];
        $this->stranger = one("SELECT u.* FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.active = 1 AND u.role <> 'admin' AND u.id NOT IN (SELECT user_id FROM user_units WHERE unit_id = ?) ORDER BY u.id LIMIT 1", [$this->unit]);
        q("DELETE FROM settings WHERE `key` = 'unitcase_enabled'");
        setting('__reset');
    }

    protected function tearDown(): void
    {
        if (isset($this->unit)) {
            q('DELETE FROM unit_case_messages WHERE case_id IN (SELECT id FROM unit_cases WHERE unit_id = ?)', [$this->unit]);
            q('DELETE FROM unit_case_reads WHERE case_id IN (SELECT id FROM unit_cases WHERE unit_id = ?)', [$this->unit]);
            q('DELETE FROM unit_cases WHERE unit_id = ?', [$this->unit]);
        }
        foreach ($this->ticketIds as $id) {
            q('DELETE FROM tickets WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` = 'unitcase_enabled'");
        setting('__reset');
        user(true);
        parent::tearDown();
    }

    private function needOwner(): void
    {
        if (!$this->owner || !$this->admin) {
            $this->markTestSkipped('ukázkový dům nemá vlastníka nájemníkova bytu nebo správce mimo byt');
        }
        if ((int) val('SELECT COUNT(*) FROM push_subs') > 0) {
            $this->markTestSkipped('push subscriptions present – push_notify() would contact a push service');
        }
    }

    private function login(array $u): void
    {
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['pv'] = pw_fingerprint($u['password_hash']);
        user(true);
    }

    /** Stránka Závady tak, jak ji sestaví trasa GET /zavady (app/routes_member.php). */
    private function page(array $u): string
    {
        $this->login($u);
        $tickets = all('SELECT t.*, NULL AS supplier_name FROM tickets t WHERE t.user_id = ? ORDER BY t.id DESC', [$u['id']]);
        $reports = fault_reports($tickets, unitcase_list($u));
        $dest = fault_destinations($u);
        $forAdmin = false;
        $side = unitcase_side($u);
        $noTarget = [];
        $files = [];
        $log = [];
        ob_start();
        require self::ROOT . '/app/views/tickets.php';
        return (string) ob_get_clean();
    }

    public function testSubjectFromDescription(): void
    {
        $this->assertSame('Nesvítí světlo na chodbě', fault_subject("Nesvítí světlo na chodbě.\nVe 3. patře, vchod C."));
        $this->assertSame('Ve sklepě teče voda', fault_subject('Ve sklepě teče voda. Prosím rychle, je to u kotelny.'));
        $this->assertSame('Kape kohoutek', fault_subject('  Kape kohoutek  '));
        $long = fault_subject(str_repeat('slovo ', 40));
        $this->assertLessThanOrEqual(81, mb_strlen($long));
        $this->assertStringEndsWith('…', $long);
        $this->assertSame('', fault_subject(''));
        $this->assertSame('Např. 3. patro nesvítí', fault_subject('Např. 3. patro nesvítí'), 'krátká zkratka s tečkou větu neukončí');
    }

    public function testDestinationsOnlyForWhoHasFaultsInFlat(): void
    {
        $this->needOwner();
        $this->assertSame(['dum', 'byt:' . $this->unit], array_keys(fault_destinations($this->tenant)));
        $this->assertArrayHasKey('byt:' . $this->unit, fault_destinations($this->owner), 'vlastník s nájemníkem může poslat závadu nájemníkovi');
        $this->assertSame(['dum' => null], fault_destinations($this->admin), 'správce mimo byt volbu nemá');
        $this->assertSame(['dum' => null], fault_destinations($this->tenant, true), 'správce zapisující závadu za obyvatele: jen výbor');
        if ($this->stranger) {
            $this->assertArrayNotHasKey('byt:' . $this->unit, fault_destinations($this->stranger));
        }
        unitcase_setting('unitcase_enabled', '0');   // Závady v bytě vypnuté v Nastavení → Menu
        $this->assertSame(['dum' => null], fault_destinations($this->tenant), 'vypnutá funkce: otázka se neukáže, závada jde výboru');
    }

    public function testFlatFaultGoesToOwnerAndStaysPrivate(): void
    {
        $this->needOwner();
        $tickets = (int) val('SELECT COUNT(*) FROM tickets');
        $id = fault_send_in_flat($this->tenant, 'byt:' . $this->unit, fault_subject('Kape kohoutek v kuchyni ZJ7. Jsem doma po 16. hodině.'), 'Kape kohoutek v kuchyni ZJ7. Jsem doma po 16. hodině.');
        $this->assertIsInt($id);
        $this->assertSame($tickets, (int) val('SELECT COUNT(*) FROM tickets'), 'závada v bytě se do závad pro výbor nezapíše');
        $this->assertSame(['zavada', 'new', 'Kape kohoutek v kuchyni ZJ7'], array_values(one('SELECT kind, status, subject FROM unit_cases WHERE id = ?', [$id])));
        $mail = array_values(array_filter($this->mails(), fn($m) => $m['to'] === $this->owner['email']));
        $this->assertNotEmpty($mail, 'vlastník dostal upozornění');
        $this->assertStringNotContainsString('Jsem doma', $mail[0]['body'], 'e-mail bez obsahu');
        $this->assertSame([], array_filter($this->mails(), fn($m) => $m['to'] === $this->admin['email']), 'výbor nedostal nic');

        // Kdo co vidí
        $this->assertContains($id, array_column(fault_reports([], unitcase_list($this->tenant)), 'id'));
        $this->assertContains($id, array_column(fault_reports([], unitcase_list($this->owner)), 'id'));
        $this->assertNotContains($id, array_map('intval', array_column(unitcase_list($this->admin), 'id')), 'výbor vlákno v seznamu nemá');
        $this->assertFalse(unitcase_can_see(['unit_id' => $this->unit], $this->admin));
        $this->assertStringNotContainsString('Kape kohoutek v kuchyni ZJ7', $this->page($this->admin), 'stránka Závady správce závadu v bytě neukáže');
        if ($this->stranger) {
            $this->assertStringNotContainsString('Kape kohoutek v kuchyni ZJ7', $this->page($this->stranger), 'jiný obyvatel ji nevidí');
        }
        $html = $this->page($this->tenant);
        $this->assertStringContainsString('Kape kohoutek v kuchyni ZJ7', $html);
        $this->assertStringContainsString('<span class="fault-to fault-to-byt">Vlastník bytu</span>', $html, 'štítek, kam hlášení šlo');
        $this->assertStringContainsString('href="' . url('/byt/' . $id) . '"', $html);
        $this->assertStringContainsString('<h2 id="fault-open-h">Stav Vašich hlášení</h2>', $html, 'otevřené hlášení je i nahoře');
        $this->assertStringContainsString('<span class="fault-to fault-to-byt">Nájemník</span>', $this->page($this->owner), 'vlastník vidí štítek Nájemník');
    }

    public function testCannotSendIntoForeignFlat(): void
    {
        $this->needOwner();
        $this->assertSame('Závadu v tomto bytě tu poslat nejde.', fault_send_in_flat($this->admin, 'byt:' . $this->unit, 'Cizí byt', 'Pokus'));
        if ($this->stranger) {
            $this->assertSame('Závadu v tomto bytě tu poslat nejde.', fault_send_in_flat($this->stranger, 'byt:' . $this->unit, 'Cizí byt', 'Pokus'));
        }
        $this->assertSame('Závadu v tomto bytě tu poslat nejde.', fault_send_in_flat($this->tenant, 'dum', 'x', 'y'));
        $this->assertSame(0, (int) val('SELECT COUNT(*) FROM unit_cases WHERE unit_id = ?', [$this->unit]));
    }

    public function testOneListBothKindsAndFormShape(): void
    {
        $this->needOwner();
        q("INSERT INTO tickets (user_id, subject, location, body, status, created_at, updated_at) VALUES (?, 'Nesvítí světlo ZJ', '', 'Nesvítí světlo ZJ.', 'in_progress', '2026-12-01 10:00:00', '2026-12-01 10:00:00')", [$this->tenant['id']]);
        $this->ticketIds[] = $tid = (int) db()->lastInsertId();
        $cid = fault_send_in_flat($this->tenant, 'byt:' . $this->unit, 'Kape kohoutek ZJ', 'Kape kohoutek ZJ.');
        $list = fault_reports(all('SELECT * FROM tickets WHERE id = ?', [$tid]), unitcase_list($this->tenant));
        $this->assertSame([['byt', $cid], ['dum', $tid]], array_map(fn($r) => [$r['type'], $r['id']], $list), 'jeden seznam, nejnovější první');

        $html = $this->page($this->tenant);
        $this->assertSame(1, substr_count($html, '<textarea name="body"'), 'jedno pole popisu');
        $this->assertStringNotContainsString('name="subject"', $html, 'bez zvláštního názvu');
        $this->assertStringNotContainsString('name="location"', $html, 'bez pole Kde');
        $this->assertStringContainsString('<legend>Kde je závada?</legend>', $html);
        $this->assertStringContainsString('value="byt:' . $this->unit . '"', $html);
        $this->assertStringContainsString('(dostane ji vlastník, výbor ji neuvidí)', $html);
        $this->assertStringContainsString('<span class="fault-to fault-to-dum">Výbor</span>', $html);
        $this->assertLessThan(strpos($html, 'id="nova"'), strpos($html, 'Stav Vašich hlášení'), 'stav vlastních hlášení nad formulářem');
        $this->assertLessThan(strpos($html, 'id="moje"'), strpos($html, 'id="nova"'), 'celý seznam pod formulářem');

        $this->assertStringNotContainsString('Kde je závada?', $this->page($this->admin), 'bez Závad v bytě se otázka neukáže');
        $this->assertStringContainsString('href="' . url('/byt/novy?druh=zprava') . '">Napsat zprávu vlastníkovi</a>', $html, 'zprávu (ne závadu) jde dál napsat');
        $this->assertStringContainsString('>Napsat zprávu nájemníkovi</a>', $this->page($this->owner));
        $this->assertStringNotContainsString('Napsat zprávu', $this->page($this->admin), 'odkaz jen tomu, kdo Závady v bytě má');
    }

    public function testMenuOldAddressesAndAiOffer(): void
    {
        $this->assertSame('Nahlásit závadu', RESIDENT_NAV_LABELS['/zavady']);
        $routes = (string) file_get_contents(self::ROOT . '/app/ext/routes_unitcase.php');
        $this->assertStringContainsString("redirect('/zavady#moje');", $routes, 'stará adresa /byt vede na Závady');
        $this->assertStringContainsString("redirect('/zavady?kde=byt#nova');", $routes, 'stará adresa /byt/novy vede na formulář s volbou bytu');
        $this->assertStringContainsString("feature_on('zavady') && (\$_GET['druh'] ?? '') !== 'zprava'", $routes, 'formulář zprávy se nepřesměruje');
        $form = (string) file_get_contents(self::ROOT . '/app/views/ext/unitcase/form.php');
        $this->assertStringContainsString("(post('kind') ?: (\$_GET['druh'] ?? '') ?: 'zavada') === \$k", $form, 'druh Zpráva předvybraný z odkazu');
        $this->needOwner();
        $id = unitcase_create($this->tenant, $this->unit, 'zprava', 'Odečet vodoměru ZJ', 'Pošlete mi prosím stav vodoměru.');
        if ($this->owner && is_int($id)) {
            $this->assertSame('zprava', (string) val('SELECT kind FROM unit_cases WHERE id = ?', [$id]));
            $this->assertStringContainsString('Odečet vodoměru ZJ', $this->page($this->owner), 'vlastník zprávu vidí v seznamu');
            $this->assertStringNotContainsString('Odečet vodoměru ZJ', $this->page($this->admin), 'výbor ne');
        }
        $member = (string) file_get_contents(self::ROOT . '/app/routes_member.php');
        $this->assertLessThan(strpos($member, "q('INSERT INTO tickets"), strpos($member, 'fault_send_in_flat($u, $kde'), 'závada v bytě odejde dřív, než se cokoli zapíše výboru');
        $view = (string) file_get_contents(self::ROOT . '/app/views/tickets.php');
        $this->assertStringContainsString('<details class="ai-offer"><summary>Pomoc AI s textem</summary>', $view, 'AI jen jako drobná nabídka');
        $this->assertStringContainsString("ai_budget_note('AI umí popis závady uhladit nebo zkrátit.')", $view, 'správce bez kreditu se dozví, co by AI udělala');
        $this->assertFalse(($GLOBALS['EXT_RESIDENT_NAV']['/byt'][1])() && feature_on('zavady'), 'Závady v bytě v menu jen když jsou závady pro výbor vypnuté');
    }
}
