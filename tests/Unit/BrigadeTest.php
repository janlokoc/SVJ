<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #20: brigáda u termínu – úkoly, poučení o bezpečnosti, přihláška jen s potvrzeným poučením. */
final class BrigadeTest extends TestCase
{
    public function testSignupNeedsSafety(): void
    {
        q("INSERT INTO events (title, event_date, event_time, place, note) VALUES ('Brigáda test', '2031-05-01', '9:00', 'Dvůr', '')");
        $ev = (int) db()->lastInsertId();
        $user = (int) val('SELECT id FROM users ORDER BY id LIMIT 1');
        try {
            $this->assertNotNull(brigade_signup($ev, $user, 'x', true), 'bez brigády se nepřihlásí');
            brigade_save($ev, "Hrabání\nÚklid sklepa\n", '');
            $this->assertSame(['Hrabání', 'Úklid sklepa'], brigade($ev)['tasks']);
            $this->assertNotNull(brigade_signup($ev, $user, 'Hrabání', false), 'bez potvrzení poučení ne');
            $this->assertNull(brigade_signup($ev, $user, 'Hrabání', true));
            $this->assertNull(brigade_signup($ev, $user, 'Neexistující', true), 'neznámý úkol = cokoli');
            $s = brigade_signups($ev);
            $this->assertCount(1, $s);
            $this->assertSame('', $s[0]['task']);
            $this->assertNotSame('', $s[0]['safety_at']);
            brigade_cancel($ev, $user);
            $this->assertSame([], brigade_signups($ev));
        } finally {
            brigade_remove($ev);
            q('DELETE FROM events WHERE id = ?', [$ev]);
        }
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('brigade_event_box($ev)', (string) file_get_contents($root . '/app/views/event.php'));
        $r = (string) file_get_contents($root . '/app/ext/routes_brigady.php');
        $this->assertSame(3, substr_count($r, 'require_admin();'));
        $this->assertStringContainsString('require_login();', $r);
        $this->assertStringContainsString('required', (string) file_get_contents($root . '/app/views/ext/brigady/_box.php'));
    }
}
