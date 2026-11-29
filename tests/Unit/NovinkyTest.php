<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Novinky a verze služby (app/ext/novinky_lib.php, app/changelog_data.php) a servisní okno. */
final class NovinkyTest extends TestCase
{
    private array $saved = [];

    protected function tearDown(): void
    {
        foreach ($this->saved as $k => $v) {
            $v === null ? pq('DELETE FROM platform_settings WHERE key = ?', [$k]) : pset_save($k, $v);
        }
        pset('__reset');
        q("DELETE FROM settings WHERE `key` LIKE 'novinky_seen_%'");
        setting('__reset');
        parent::tearDown();
    }

    private function pset(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->saved)) {
            $v = pq('SELECT value FROM platform_settings WHERE key = ?', [$key])->fetchColumn();
            $this->saved[$key] = $v === false ? null : (string) $v;
        }
        pset_save($key, $value);
    }

    /** Každý zápis: platná verze RRRR.MM.DD.N odpovídající datu, nejnovější první, verze jedinečné, známé druhy, neprázdné texty. */
    public function testChangelogIsWellFormed(): void
    {
        $all = changelog(true);
        $this->assertNotEmpty($all);
        $versions = array_column($all, 'version');
        $this->assertSame(count($versions), count(array_unique($versions)), 'verze jsou jedinečné');
        $sorted = $versions;
        usort($sorted, fn($a, $b) => version_compare($b, $a));
        $this->assertSame($sorted, $versions, 'nejnovější první');
        $pendingSeen = false;
        foreach ($all as $i => $r) {
            $this->assertTrue(changelog_version_ok($r), 'verze a datum: ' . ($r['version'] ?? '?'));
            $this->assertNotSame('', trim((string) $r['title']));
            $this->assertNotEmpty($r['items']);
            foreach ($r['items'] as [$kind, $text]) {
                $this->assertArrayHasKey($kind, CHANGELOG_KINDS);
                $this->assertGreaterThan(15, mb_strlen($text));
            }
            if (!empty($r['pending'])) {
                $this->assertFalse($pendingSeen && $i > 0 && empty($all[$i - 1]['pending']), 'čekající verze jsou jen nahoře');
            }
            $pendingSeen = $pendingSeen || !empty($r['pending']);
        }
        $this->assertFalse(changelog_version_ok(['version' => '2026.11.31.1', 'date' => '2026-11-31']));
        $this->assertFalse(changelog_version_ok(['version' => '2026.11.30.1', 'date' => '2026-11-29']));
    }

    /** Na produkci se čekající (jen staging) verze neukazují a verze služby je nejnovější nasazená. */
    public function testPendingHiddenOutsideStaging(): void
    {
        $prod = changelog(false);
        $this->assertSame([], array_filter($prod, fn($r) => !empty($r['pending'])));
        $this->assertSame(is_staging() ? changelog(true)[0]['version'] : $prod[0]['version'], app_version());
    }

    public function testUnseenCountForAdmin(): void
    {
        $u = one("SELECT * FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        $this->assertSame(0, novinky_unseen_for($u), 'první návštěva: nic nového, verze se zapamatuje');
        $this->assertSame(app_version(), setting(novinky_seen_key((int) $u['id'])));
        q('UPDATE settings SET value = ? WHERE `key` = ?', ['2000.01.01.1', novinky_seen_key((int) $u['id'])]);
        setting('__reset');
        $this->assertSame(count(changelog()), novinky_unseen_for($u));
        novinky_mark_seen($u);
        $this->assertSame(0, novinky_unseen_for($u));
    }

    public function testMaintenanceWindowShowsFrom24HoursBefore(): void
    {
        $from = time() + 30 * 3600;
        $this->pset('maint_from', date('Y-m-d H:i', $from));
        $this->pset('maint_to', date('Y-m-d H:i', $from + 2 * 3600));
        $this->pset('maint_note', 'Nasazujeme novou verzi.');
        $this->assertNull(maintenance_window(), '30 hodin předem ještě ne');
        $this->assertNotNull(maintenance_window($from - 20 * 3600), '20 hodin předem ano');
        $this->assertNotNull(maintenance_window($from + 3600), 'během okna ano');
        $this->assertNull(maintenance_window($from + 3 * 3600), 'po konci ne');
        $this->pset('maint_from', date('Y-m-d H:i', time() + 3600));
        $this->pset('maint_to', date('Y-m-d H:i', time() + 7200));
        $this->assertStringContainsString('Servisní okno', maintenance_bar());
        $this->assertStringContainsString('Nasazujeme novou verzi.', staging_bar(), 'pruh je na všech stránkách (spolu s pruhem zkušebního prostředí)');
        $this->pset('maint_to', date('Y-m-d H:i', time() - 7200));
        $this->assertSame('', maintenance_bar(), 'konec před začátkem = neplatné');
    }

    public function testMeetingLiveIsBooleanOnly(): void
    {
        $this->assertIsBool(meeting_live_anywhere());
    }
}
