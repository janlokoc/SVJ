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

    /** Hlášení 24. 12. 2026: stránka vypisovala všechny termíny (i proběhlé) a založit brigádu nešlo. */
    public function testListShowsOnlyBrigadesAndNewOneCreatesEvent(): void
    {
        $day = date('Y-m-d', strtotime('+20 days'));
        q("INSERT INTO events (title, event_date, event_time, place, note) VALUES ('Pasport VZT test', ?, '', '', ''), ('Starý termín test', '2020-01-01', '', '', '')", [$day]);
        $plain = (int) val("SELECT id FROM events WHERE title = 'Pasport VZT test'");
        $this->assertSame(['Vyplňte název.', 'Zadejte platné datum.', 'Čas zadejte ve tvaru HH:MM, nebo pole nechte prázdné.'], brigade_event_errors(['title' => ' ', 'event_date' => 'x', 'event_time' => '25:00']));
        $new = ['id' => 0, 'title' => 'Jarní brigáda test', 'event_date' => $day, 'event_time' => '09:00', 'place' => 'Dvůr'];
        $this->assertSame([], brigade_event_errors($new));
        $id = brigade_event_save($new);
        try {
            brigade_save($id, 'Hrabání', '');
            $l = brigade_lists();
            $this->assertContains('Jarní brigáda test', array_column($l['upcoming'], 'title'));
            $this->assertNotContains('Pasport VZT test', array_column($l['upcoming'], 'title'));
            $this->assertContains('Pasport VZT test', array_column($l['others'], 'title'));
            $this->assertNotContains('Starý termín test', [...array_column($l['others'], 'title'), ...array_column($l['past'], 'title')]);
            q("UPDATE events SET note = 'zůstane' WHERE id = ?", [$id]);
            $this->assertSame($id, brigade_event_save(['id' => $id, 'title' => 'Podzimní brigáda test'] + $new));
            $this->assertSame(['Podzimní brigáda test', 'zůstane'], array_values(one('SELECT title, note FROM events WHERE id = ?', [$id])));
            $html = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/brigady/admin.php');
            $this->assertStringNotContainsString('Založit brigádu', $html, 'zakládá se jen tlačítkem v záhlaví, na telefonu +');
            $this->assertSame([[0 => '<?= url(\'/admin/brigady/nova\') ?>', 1 => 'Nová brigáda']], page_create($html)[1], 'na telefonu pod tlačítkem +');
        } finally {
            brigade_remove($id);
            q('DELETE FROM events WHERE id IN (?, ?)', [$id, $plain]);
            q("DELETE FROM events WHERE title = 'Starý termín test'");
        }
    }

    /** Prázdný seznam nemá na telefonu vedle + ještě jedno tlačítko pro založení. */
    public function testEmptyListsHideSecondCreateButtonOnPhone(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['contacts', 'posts', 'crud_list'] as $v) {
            $this->assertStringContainsString('<p class="empty-new"><a class="btn"', (string) file_get_contents("$root/app/views/admin/$v.php"), $v);
        }
        $this->assertStringContainsString('.empty-new) { display: none; }', (string) file_get_contents($root . '/assets/ds-app.css'));
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('brigade_event_box($ev)', (string) file_get_contents($root . '/app/views/event.php'));
        $r = (string) file_get_contents($root . '/app/ext/routes_brigady.php');
        $this->assertSame(2, substr_count($r, 'require_admin();'), 'seznam a společný formulář');
        $this->assertStringContainsString('require_login();', $r);
        $this->assertStringContainsString('required', (string) file_get_contents($root . '/app/views/ext/brigady/_box.php'));
    }
}
