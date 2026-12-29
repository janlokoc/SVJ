<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Dotazy psané pro SQLite musí fungovat i v MySQL/MariaDB, kde běží domy v produkci (12/2026). Testy běží nad tou
 * databází, kterou zvolí tests/bootstrap.php (SVJ_TEST_DB=mysql → MariaDB, jinak SQLite) – v GitHub Actions nad oběma.
 * Každý test hlídá chybu, kterou běh testů nad MariaDB našel.
 */
final class MysqlKompatibilitaTest extends TestCase
{
    protected function tearDown(): void
    {
        q("DELETE FROM settings WHERE `key` LIKE 'mk\\_%' ESCAPE '\\'");
        setting('__reset');
        parent::tearDown();
    }

    /** sql(): 'now' s posunem (dřív v MySQL chyba syntaxe, např. kalendář pro AI pomocníka: date('now','localtime','-60 day')). */
    public function testNowWithOffsetIsComputedByPhp(): void
    {
        $this->assertSame("SELECT '" . date('Y-m-d', strtotime('-60 day')) . "'", sql("SELECT date('now','localtime','-60 day')"));
        $this->assertSame("SELECT '" . date('Y-m-d', strtotime('+24 month')) . "'", sql("SELECT date('now', 'localtime', '+24 months')"));
        $this->assertMatchesRegularExpression("/^SELECT '" . date('Y-m-d', strtotime('-30 day')) . " \\d{2}:\\d{2}:\\d{2}'$/", sql("SELECT datetime('now', 'localtime', '-30 days')"));
        $this->assertSame(date('Y-m-d', strtotime('-60 day')), (string) val("SELECT date('now','localtime','-60 day')"));
        // Bez 'localtime' je to v SQLite čas UTC: SQLite zápis nechá, MySQL dostane stejný den v UTC.
        $utc = sql("SELECT date('now','-90 days')");
        $utcNow = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));   // posun se počítá v UTC, jako v SQLite
        $this->assertSame(self::isMysql() ? "SELECT '" . $utcNow->modify('-90 days')->format('Y-m-d') . "'" : "SELECT date('now','-90 days')", $utc);
        $this->assertSame($utcNow->modify('-90 days')->format('Y-m-d'), (string) val("SELECT date('now','-90 days')"));
        $this->assertSame($utcNow->modify('-1 month')->format('Y-m'), (string) val("SELECT strftime('%Y-%m', 'now', '-1 month')"));
        // Chyba z 12/2026: 22. 12. v 0:30 UTC minus 90 dní je v UTC 23. 9. (v českém čase to přes letní čas vyšlo na 22. 9.).
        $at = gmmktime(0, 30, 0, 12, 22, 2026);
        $this->assertSame('2026-09-23', sql_time('Y-m-d', '-90 days', false, $at));
        $this->assertSame('2026-09-23', sql_time('Y-m-d', '-90 day', true, $at));
        $this->assertSame('2026-12-22 01:30:00', sql_time('Y-m-d H:i:s', '', true, $at));
        // Sloupce a jiné časy se nepřepisují.
        $this->assertSame("SELECT date(created_at) FROM posts", sql("SELECT date(created_at) FROM posts"));
    }

    /** || spojuje texty a zpětné lomítko v LIKE … ESCAPE '\' platí (MySQL bez PIPES_AS_CONCAT vracelo 0, ESCAPE '\' byla chyba). */
    public function testConcatAndLikeEscapeBehaveLikeSqlite(): void
    {
        $this->assertSame('ab12', (string) val("SELECT 'ab' || '12'"));
        q("INSERT INTO settings (`key`, value) VALUES ('mk_a', '1'), ('mkxb', '1')");
        $this->assertSame(1, (int) val("SELECT COUNT(*) FROM settings WHERE `key` LIKE 'mk\\_%' ESCAPE '\\'"));
        $this->assertSame('mk_a', (string) val("SELECT `key` FROM settings WHERE `key` = 'mk' || '_a'"));
        q("DELETE FROM settings WHERE `key` = 'mkxb'");
    }

    /** INSERT OR REPLACE (dřív v MySQL chyba syntaxe). */
    public function testInsertOrReplace(): void
    {
        q("INSERT OR REPLACE INTO settings (`key`, value) VALUES ('mk_r', '1')");
        q("INSERT OR REPLACE INTO settings (`key`, value) VALUES ('mk_r', '2')");
        $this->assertSame([['value' => '2']], all("SELECT value FROM settings WHERE `key` = 'mk_r'"));
    }

    /** Jednotky: vchod, číslo a podlaží do 20 znaků (import přes API je přijímá; MySQL měl VARCHAR 5/10/10 a import padal). */
    public function testLongEntranceNumberAndFloorAreStored(): void
    {
        $entrance = 'Zahradní 12A';
        q('INSERT INTO units (entrance, number, floor, share) VALUES (?,?,?,?)', [$entrance, 'NP-2024/0015', '1. podzemní p.', '1/100']);
        try {
            $this->assertSame(['NP-2024/0015', '1. podzemní p.'], array_values(one('SELECT number, floor FROM units WHERE entrance = ?', [$entrance])));
            $this->assertGreaterThanOrEqual(21, self::dbVersion(db()));
        } finally {
            q('DELETE FROM units WHERE entrance = ?', [$entrance]);
        }
    }

    /** Obnova zálohy nechá verzi struktury databáze (MySQL ji dřív přepsalo na 16 a další otevření webu skončilo chybou). */
    public function testRestoreKeepsSchemaVersionAndDatabaseStillOpens(): void
    {
        $before = self::dbVersion(db());
        restore_data(backup_data());
        $this->assertSame($before, self::dbVersion(db()));
        // Nové spojení projde kontrolou verzí, jako další požadavek na web (dřív „Duplicate column name 'area'“).
        $this->assertSame($before, self::dbVersion(open_database(STORAGE_DIR, TENANT)));
    }

    /** Přehled využití v konzoli: aktualita za 90 dní (dřív v MySQL vždy „nepoužívá“ – chyba dotazu se tiše spolkla). */
    public function testTenantUsageSeesRecentPost(): void
    {
        q("INSERT INTO posts (title, body, published_at) VALUES ('Využití mk', 'x', ?)", [date('Y-m-d')]);
        try {
            $this->assertTrue(tenant_usage(TENANT)['aktuality']);
        } finally {
            q("DELETE FROM posts WHERE title = 'Využití mk'");
        }
    }

    /** Nasazení čeká na probíhající online shromáždění – v MySQL se dřív nepoznalo (dotaz na sqlite_master) a nasazovalo se. */
    public function testLiveMeetingIsDetected(): void
    {
        hybrid_ready();
        q("INSERT INTO hybrid_attendance (event_id, unit_id, user_id, joined_at, left_at, ip, verified) VALUES (999001, 1, 1, ?, '', '127.0.0.1', '')", [date('Y-m-d H:i:s')]);
        meeting_live_mark();
        try {
            $this->assertTrue(meeting_live_anywhere());
        } finally {
            q('DELETE FROM hybrid_attendance WHERE event_id = 999001');
        }
    }
}
