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
            if (!empty($r['launch'])) {   // čeká na spuštění funkce, ne na nasazení
                $this->assertNotEmpty($r['pending'] ?? null);
                continue;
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

    /** Uložené obchodní podmínky se starou větou o dostupnosti dostanou 99,5 % (oprava: na stagingu migrace v40 větu nezměnila). */
    public function testTermsMigrationReplacesAvailabilitySentence(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE platform_settings (key TEXT PRIMARY KEY, value TEXT)');
        $old = 'Úvod. Poskytovatel zajišťuje provoz služby, její zabezpečení a pravidelné zálohování. Usiluje o nepřetržitou dostupnost, konkrétní míru dostupnosti však nezaručuje. Plánovanou údržbu provádí pokud možno v noci a delší odstávku oznamuje předem. Závěr.';
        $pdo->prepare('INSERT INTO platform_settings VALUES (?, ?), (?, ?)')->execute(['terms', $old, 'other', $old]);
        platform_terms_2026_11($pdo);
        platform_terms_2026_11($pdo);
        $new = (string) $pdo->query("SELECT value FROM platform_settings WHERE key = 'terms'")->fetchColumn();
        $this->assertStringContainsString('Cílová dostupnost služby je 99,5 %', $new);
        $this->assertStringStartsWith('Úvod. ', $new);
        $this->assertStringEndsWith(' Závěr.', $new);
        $this->assertSame(1, substr_count($new, '99,5 %'));
        $this->assertSame($old, $pdo->query("SELECT value FROM platform_settings WHERE key = 'other'")->fetchColumn(), 'jiná nastavení beze změny');
    }

    /** Podmínky: doba odpovědi na hlášení (Premium 4 hodiny) se doplní jednou, jen k původní větě o reklamaci. */
    public function testTermsSupportResponseTime(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE platform_settings (key TEXT PRIMARY KEY, value TEXT)');
        $old = 'A. Poskytovatel se k reklamaci vyjádří do 10 pracovních dnů. B.';
        $pdo->prepare('INSERT INTO platform_settings VALUES (?, ?), (?, ?)')->execute(['terms', $old, 'other', $old]);
        platform_terms_support_2026_11($pdo);
        platform_terms_support_2026_11($pdo);
        $new = (string) $pdo->query("SELECT value FROM platform_settings WHERE key = 'terms'")->fetchColumn();
        $this->assertSame(1, substr_count($new, 'cílová doba první odpovědi 4 hodiny'));
        $this->assertStringEndsWith(' B.', $new);
        $this->assertSame($old, $pdo->query("SELECT value FROM platform_settings WHERE key = 'other'")->fetchColumn());
        $this->assertStringContainsString('cílová doba první odpovědi 4 hodiny', (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_lib.php'), 'výchozí znění podmínek');
    }

    public function testMeetingLiveIsBooleanOnly(): void
    {
        $this->assertIsBool(meeting_live_anywhere());
    }

    /** Novinky po měsících: jeden blok na měsíc, verze téhož dne sloučené do jednoho bloku, dny rozepsané, sbalené jen celé starší měsíce. */
    public function testChangelogIsGroupedByMonthWithSameDayVersionsMerged(): void
    {
        $rows = [
            ['version' => '2026.12.22.3', 'date' => '2026-12-22', 'title' => 'B', 'items' => [['new', 'x'], ['fix', 'y']]],
            ['version' => '2026.12.22.1', 'date' => '2026-12-22', 'title' => 'A', 'items' => [['new', 'x']]],
            ['version' => '2026.12.21.1', 'date' => '2026-12-21', 'title' => 'C', 'items' => [['fix', 'x']]],
            ['version' => '2026.11.30.1', 'date' => '2026-11-30', 'title' => 'E', 'items' => [['new', 'x']]],
        ];
        $days = changelog_days($rows);
        $this->assertSame(['2026-12-22', '2026-12-21', '2026-11-30'], array_column($days, 'date'));
        $this->assertCount(2, $days[0]['rows'], 'verze téhož dne jsou jeden blok');
        $this->assertSame('Verze 2026.12.22.1 až 2026.12.22.3', $days[0]['versions']);
        $this->assertSame('Verze 2026.12.21.1', $days[1]['versions']);
        $this->assertSame([2, 1], [$days[0]['new'], $days[0]['fix']]);

        $months = changelog_months($days);
        $this->assertSame(['Prosinec 2026', 'Listopad 2026'], array_column($months, 'label'));
        $this->assertSame(['mesic-2026-12', 'mesic-2026-11'], array_column($months, 'id'));
        $this->assertSame([true, false], array_column($months, 'open'), 'rozbalený je jen poslední měsíc');
        $this->assertSame([2, 2], [$months[0]['new'], $months[0]['fix']]);
        $seen = changelog_months(changelog_days($rows, 4));
        $this->assertTrue($seen[1]['open'], 'měsíc s vydáním, které správce neviděl, je rozbalený');
        $this->assertSame(['1 novinka', '3 novinky', '5 novinek', '1 oprava', '2 opravy', '7 oprav'],
            [changelog_count_label(1, 'new'), changelog_count_label(3, 'new'), changelog_count_label(5, 'new'), changelog_count_label(1, 'fix'), changelog_count_label(2, 'fix'), changelog_count_label(7, 'fix')]);
        $all = changelog_months(changelog_days(changelog()));
        $n = 0;
        foreach ($all as $m) {
            foreach ($m['days'] as $d) {
                $n += count($d['rows']);
            }
        }
        $this->assertSame(count(changelog()), $n, 'žádné vydání se seskupením neztratí');

        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/novinky/list.php');
        $this->assertStringContainsString('aria-label="Na této stránce"', $view);
        $this->assertStringContainsString('<details class="card novinky-rel novinky-month', $view);
        $this->assertStringContainsString('<section class="novinky-day"', $view, 'dny jsou rozepsané, nerozklikávají se');
        $this->assertSame(1, substr_count($view, '<details'), 'sbalují se jen celé měsíce');
        $this->assertStringNotContainsString("Verze <?= e(\$r['version'])", $view, 'jednotlivé verze dne nemají vlastní řádek');
        $this->assertStringContainsString('class="novinky-legend"', $view);
        $this->assertStringContainsString("d.matches('details.novinky-day, details.novinky-month')", (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js'), 'odkaz z obsahu rozbalí sbalený měsíc i den');
    }

    /** Snímky u vydání: soubor existuje a má popis; od 24. 12. 2026 má každý zápis s novinkou snímek, nebo výslovně 'image' => false. */
    public function testReleasesWithNewFeaturesCarryAScreenshot(): void
    {
        $all = (array) require dirname(__DIR__, 2) . '/app/changelog_data.php';
        $withImage = 0;
        foreach ($all as $r) {
            $hasNew = (bool) array_filter((array) $r['items'], fn($it) => ($it[0] ?? '') === 'new');
            if (($r['date'] ?? '') >= CHANGELOG_IMAGE_FROM && $hasNew) {
                $this->assertArrayHasKey('image', $r, "Zápis {$r['version']} s novinkou potřebuje 'image' => [soubor, popis], nebo 'image' => false (novinka bez viditelné obrazovky).");
            }
            if (is_array($r['image'] ?? null)) {
                $withImage++;
                $this->assertFileExists(dirname(__DIR__, 2) . '/assets/' . $r['image'][0], "snímek u {$r['version']}");
                $this->assertGreaterThan(20, mb_strlen((string) ($r['image'][1] ?? '')), "snímek u {$r['version']} potřebuje popis pro čtečky");
                $img = changelog_image($r);
                $this->assertNotNull($img, "snímek u {$r['version']} musí být v assets/help, assets/novinky nebo assets/landing");
                $this->assertGreaterThan(0, $img['w']);
            } else {
                $this->assertNull(changelog_image($r));
            }
        }
        $this->assertGreaterThanOrEqual(12, $withImage);
        $this->assertNull(changelog_image(['image' => ['../storage/config.php', 'x']]), 'cesta mimo povolené složky se nepoužije');
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/novinky/list.php');
        $this->assertStringContainsString('loading="lazy"', $view);
        $this->assertStringContainsString('alt="<?= e($img[\'alt\']) ?>"', $view);
    }
}
