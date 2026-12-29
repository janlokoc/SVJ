<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Paměť jednoho požadavku nad databází (app/db_lib.php): šetří opakované dotazy, ale nikdy nesmí vrátit starý stav. */
final class DbPametTest extends TestCase
{
    /** Dvě spojení na stejnou databázi, jako když je dům otevřený přes db() a zároveň z konzole. */
    private function open(string $file): \SvjPdo
    {
        return new \SvjPdo('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STATEMENT_CLASS => [\SvjStatement::class]]);
    }

    public function testMemoDropsOnEveryKindOfWrite(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'pamet');
        $pdo = $this->open($file);
        $pdo->exec('CREATE TABLE t (n INTEGER)');
        $reads = 0;
        $count = function () use ($pdo, &$reads): int {
            return db_once('test:count', function () use ($pdo, &$reads) {
                $reads++;
                return (int) $pdo->query('SELECT COUNT(*) FROM t')->fetchColumn();
            });
        };
        $this->assertSame([0, 0], [$count(), $count()]);
        $this->assertSame(1, $reads, 'podruhé bez dotazu');
        $pdo->exec('INSERT INTO t VALUES (1)');
        $this->assertSame(1, $count(), 'exec');
        $st = $pdo->prepare('INSERT INTO t VALUES (?)');
        $this->assertSame(1, $count(), 'samotná příprava nic nezapsala');
        $st->execute([2]);
        $this->assertSame(2, $count(), 'připravený zápis');
        $st->execute([3]);
        $this->assertSame(3, $count(), 'opakovaný připravený zápis');
        $pdo->query('DELETE FROM t WHERE n = 3');
        $this->assertSame(2, $count(), 'query');
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM t');
        $this->assertSame(0, $count());
        $pdo->rollBack();
        $this->assertSame(2, $count(), 'po vrácení transakce platí původní stav');
        $this->open($file)->exec('INSERT INTO t VALUES (9)');
        $this->assertSame(3, $count(), 'zápis druhým spojením');
        unlink($file);
    }

    public function testTablesAndColumnsFollowChanges(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'pamet');
        [$a, $b] = [$this->open($file), $this->open($file)];
        $this->assertFalse(db_has_table($a, 't'));
        $this->assertSame([], db_columns($a, 't'));
        $b->exec('CREATE TABLE t (n INTEGER)');
        $this->assertTrue(db_has_table($a, 't'), 'tabulku založilo druhé spojení');
        $this->assertSame(['n'], db_columns($a, 't'));
        $b->exec("ALTER TABLE t ADD COLUMN x TEXT NOT NULL DEFAULT ''");
        $this->assertSame(['n', 'x'], db_columns($a, 't'));
        // Souběžný požadavek (jiný proces) paměť nezahodí; „chybí“ se proto vždy ověří znovu.
        $other = new PDO('sqlite:' . $file);
        $this->assertFalse(db_has_table($a, 'jina'));
        $other->exec('CREATE TABLE jina (n INTEGER)');
        $this->assertTrue(db_has_table($a, 'jina'));
        $this->assertTrue(db_has_table($other, 'jina'), 'obyčejné spojení (nástroje)');
        $this->assertFalse(db_has_table($other, 'neni'));
        // Rozdělaná změna struktury, kterou transakce vrátila.
        $a->beginTransaction();
        $a->exec('CREATE TABLE docasna (n INTEGER)');
        $this->assertTrue(db_has_table($a, 'docasna'));
        $a->rollBack();
        $this->assertFalse(db_has_table($a, 'docasna'));
        $a->exec('DROP TABLE t');
        $this->assertFalse(db_has_table($a, 't'));
        $a->exec('CREATE TABLE IF NOT EXISTS t (n INTEGER)');
        $this->assertTrue(db_has_table($a, 't'), 'smazaná tabulka se založí znovu');
        unlink($file);
    }

    /** Nový dům musí mít i indexy modulů: podmínka „tabulka je nová“ se vyhodnocuje před jejím založením. */
    public function testNewHouseGetsModuleIndexes(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'pamet');
        $pdo = $this->open($file);
        listing_ready($pdo);
        modf_ready($pdo);
        $have = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['listings_unit', 'listing_photos_listing', 'listing_hits_ip', 'modf_items_settlement', 'modf_objections_item'] as $index) {
            $this->assertContains($index, $have);
        }
        unlink($file);
    }

    public function testListsReadOnceAndStayCurrent(): void
    {
        q("INSERT INTO units (entrance, number, floor, share) VALUES ('Z', '901', '9', '1/100')");
        $unit = (int) db()->lastInsertId();
        $this->assertArrayHasKey($unit, unit_options());
        $this->assertContains($unit, array_map('intval', array_column(all_units(), 'id')));
        $a = $this->person('a');
        $b = $this->person('b');
        $this->assertSame([], user_unit_ids($a));
        q('INSERT INTO user_units (user_id, unit_id) VALUES (?, ?)', [$a, $unit]);
        $this->assertSame([$unit], user_unit_ids($a), 'přiřazení jednotky platí hned');
        $this->assertSame([], user_unit_ids($b), 'cizí jednotku nikdo nedostane');
        q('DELETE FROM user_units WHERE user_id = ?', [$a]);
        $this->assertSame([], user_unit_ids($a), 'odebrání také');

        moder_ready();
        [$ua, $ub] = [['id' => $a], ['id' => $b]];
        $this->assertFalse(moder_between($ua, $ub));
        q('INSERT INTO user_blocks (user_id, blocked_id, created_at) VALUES (?, ?, ?)', [$a, $b, date('Y-m-d H:i:s')]);
        $this->assertTrue(moder_between($ua, $ub) && moder_between($ub, $ua), 'blokování platí oběma směry');
        q('DELETE FROM user_blocks WHERE user_id = ?', [$a]);

        $names = fn() => array_map('intval', array_column(mail_recipients('all'), 'id'));
        $this->assertContains($a, $names());
        q('UPDATE users SET email_notify = 0 WHERE id = ?', [$a]);
        $this->assertNotContains($a, $names(), 'kdo e-maily vypne, hned vypadne z příjemců');
        q('DELETE FROM users WHERE id IN (?, ?)', [$a, $b]);
        q('DELETE FROM units WHERE id = ?', [$unit]);
        $this->assertArrayNotHasKey($unit, unit_options());
    }

    /** Dva odečty měřidla ve stejný den: platí později zapsaný; starší datum zapsané později nic nemění. */
    public function testMeterListTakesLatestReading(): void
    {
        $unit = (int) all_units()[0]['id'];
        $user = $this->person('m');
        foreach ([['2026-05-01', 10], ['2026-06-01', 20], ['2026-06-01', 21], ['2026-04-01', 5]] as [$date, $amount]) {
            q("INSERT INTO readings (unit_id, kind, meter_no, amount, read_date, user_id, note) VALUES (?, 'cold', 'PAMET-1', ?, ?, ?, '')", [$unit, $amount, $date, $user]);
        }
        $m = array_values(array_filter(meter_list(), fn($m) => $m['meter_no'] === 'PAMET-1'))[0];
        $this->assertSame([4, '2026-06-01', 21.0, $unit], [$m['count'], $m['last_date'], $m['last_amount'], $m['unit_id']]);
        q("DELETE FROM readings WHERE meter_no = 'PAMET-1'");
        q('DELETE FROM users WHERE id = ?', [$user]);
    }

    /** Oprava založená ze závady: při více opravách platí nejstarší. */
    public function testRepairForTicketIsTheOldest(): void
    {
        opr_ready();
        $ids = [];
        foreach (['První', 'Druhá'] as $title) {
            q('INSERT INTO opr_repairs (ticket_id, title, description) VALUES (987654, ?, ?)', [$title, '']);
            $ids[] = (int) db()->lastInsertId();
        }
        $this->assertSame($ids[0], (int) opr_for_ticket(987654)['id']);
        $this->assertNull(opr_for_ticket(987655));
        q('DELETE FROM opr_repairs WHERE ticket_id = 987654');
        $this->assertNull(opr_for_ticket(987654));
    }

    private function person(string $tag): int
    {
        q("INSERT INTO users (email, password_hash, name, role, kind, active, email_notify) VALUES (?, 'x', ?, 'resident', 'owner', 1, 1)", ["pamet-$tag-" . uniqid() . '@example.test', "Paměť $tag"]);
        return (int) db()->lastInsertId();
    }
}
