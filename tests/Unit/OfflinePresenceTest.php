<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #27: prezence a hlasování bez internetu – fronta v zařízení, pruh na stránce, idempotentní zápis na serveru. */
final class OfflinePresenceTest extends TestCase
{
    public function testClientQueue(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString("const offlineQ", $js);
        $this->assertStringContainsString("f.set('_csrf', token)", $js, 'token z aktuální stránky');
        $this->assertStringContainsString("addEventListener('online', flush)", $js);
        $this->assertMatchesRegularExpression('/catch \(e\) \{\s*if \(e instanceof TypeError\) \{ offlineQ\.add/', $js, 'do fronty jen výpadek sítě');
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/presence.php');
        $this->assertStringContainsString('data-offline-banner', $view);
        $this->assertStringContainsString('data-offline-text', $view);
    }

    public function testServerWritesAreIdempotent(): void
    {
        // Opakované odeslání stejné změny (fronta po výpadku) nezaloží druhý záznam – prezence i hlas se jen přepíšou.
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_presence.php');
        $this->assertStringContainsString('ON CONFLICT(event_id, unit_id) DO UPDATE', $routes);
        $this->assertStringContainsString('ON CONFLICT(motion_id, unit_id) DO UPDATE', $routes);
        $ev = (int) val('SELECT id FROM events ORDER BY id LIMIT 1');
        $unit = (int) val('SELECT id FROM units ORDER BY id LIMIT 1');
        $sql = "INSERT INTO event_presence (event_id, unit_id, mode, proxy_name, proxy_ok, checked_by, checked_at) VALUES (?,?,?,?,?,?,?)
            ON CONFLICT(event_id, unit_id) DO UPDATE SET mode = excluded.mode, proxy_name = excluded.proxy_name, proxy_ok = excluded.proxy_ok, checked_by = excluded.checked_by, checked_at = excluded.checked_at";
        try {
            q($sql, [$ev, $unit, 'self', '', 0, 1, '2026-12-01 18:00:00']);
            q($sql, [$ev, $unit, 'self', '', 0, 1, '2026-12-01 18:05:00']);
            $this->assertSame(1, (int) val('SELECT COUNT(*) FROM event_presence WHERE event_id = ? AND unit_id = ?', [$ev, $unit]));
        } finally {
            q('DELETE FROM event_presence WHERE event_id = ? AND unit_id = ?', [$ev, $unit]);
        }
    }
}
