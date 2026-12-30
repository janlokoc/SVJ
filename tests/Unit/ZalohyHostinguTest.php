<?php
declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use Tests\TestCase;

/** Kontrola připojené zálohy hostingu (app/ext/zalohy_lib.php) nad smyšleným webem v dočasné složce. */
final class ZalohyHostinguTest extends TestCase
{
    private string $base;
    private string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = (string) realpath(sys_get_temp_dir()) . '/zalohy-' . bin2hex(random_bytes(4));
        $this->store = $this->base . '/www/storage';
        $this->db($this->store . '/platform-abc.sqlite');
        $this->db($this->store . '/tenants/dum/svj-1.sqlite');
        foreach (['config.php', 'tenants/dum/uploads/a.pdf', 'platform-sessions/sess_1', 'tmp/x.zip'] as $f) {
            $this->put($this->store . '/' . $f, 'obsah');
        }
        exec('find ' . escapeshellarg($this->store) . ' -type f -exec touch -d "2 days ago" {} +');
    }
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
        parent::tearDown();
    }
    private function put(string $f, string $s): void
    {
        @mkdir(dirname($f), 0700, true);
        file_put_contents($f, $s);
    }
    private function db(string $f): void
    {
        @mkdir(dirname($f), 0700, true);
        $pdo = new PDO('sqlite:' . $f);
        $pdo->exec('CREATE TABLE a (x TEXT)');
        for ($i = 0; $i < 300; $i++) {
            $pdo->exec("INSERT INTO a VALUES ('" . str_repeat('radek', 40) . "')");
        }
    }
    /** Připojí zálohu do backups/<složka>/www/storage tak, jak byla včera. */
    private function mount(string $dir = 'backups/2026-12-29/www'): string
    {
        $to = $this->base . '/' . $dir;
        @mkdir($to, 0700, true);
        exec('cp -a ' . escapeshellarg($this->store) . ' ' . escapeshellarg($to) . ' && rm -r ' . escapeshellarg($to . '/storage/platform-sessions') . ' ' . escapeshellarg($to . '/storage/tmp'));
        touch($to . '/storage/config.php', time() - 86400);
        return $to . '/storage';
    }

    public function testNotMounted(): void
    {
        $this->assertFalse(zalohy_check($this->store)['found']);
        $this->assertFalse(zalohy_ok(zalohy_check($this->store)));
    }
    public function testCompleteBackupIsOk(): void
    {
        $at = $this->mount();
        $this->assertSame($at, zalohy_find($this->store));
        $this->put($this->store . '/tenants/dum/uploads/novy.pdf', 'dnešní soubor v záloze být nemůže');
        $r = zalohy_check($this->store);
        $this->assertSame([2, 2, 0, 0, 0, 0, true], [$r['db'], $r['db_ok'], $r['db_bad'], $r['db_left'], $r['missing'], $r['differ'], $r['config']]);
        $this->assertSame(2, $r['files']);
        $this->assertSame(!self::isMysql(), zalohy_ok($r), 'databáze MySQL kontrola neověří');
        $this->assertSame([], glob($this->store . '/tmp/kontrola-*'), 'dočasné kopie zmizí');
    }
    public function testBackupMayBeMountedDirectly(): void
    {
        $this->assertSame($this->mount('backups'), zalohy_find($this->store));
    }
    public function testBackupOfAnotherWebIsIgnored(): void
    {
        $at = $this->mount('backups/2026-12-29/staging');
        rename($at . '/platform-abc.sqlite', $at . '/platform-jiny.sqlite');
        $this->assertNull(zalohy_find($this->store));
    }
    public function testMissingAndDamagedFilesAreReported(): void
    {
        $at = $this->mount();
        unlink($at . '/tenants/dum/uploads/a.pdf');
        $f = $at . '/tenants/dum/svj-1.sqlite';
        file_put_contents($f, substr((string) file_get_contents($f), 0, 9000));
        $r = zalohy_check($this->store);
        $this->assertSame([1, 1, 1], [$r['missing'], $r['db_ok'], $r['db_bad']]);
        $this->assertFalse(zalohy_ok($r));
    }
    public function testMissingHouseDatabaseIsReported(): void
    {
        $at = $this->mount();
        unlink($at . '/tenants/dum/svj-1.sqlite');
        touch($at . '/config.php', time() + 60);
        $this->assertSame(1, zalohy_check($this->store)['missing']);
    }
    public function testOutOfTimeIsNotOk(): void
    {
        $this->mount();
        $r = zalohy_check($this->store, 0.0);
        $this->assertSame(2, $r['db_left']);
        $this->assertFalse(zalohy_ok($r));
    }
    public function testOperatorTaskIsDoneAfterGoodCheck(): void
    {
        $before = pset('zalohy_kontrola');
        try {
            pset_save('zalohy_kontrola', '');
            $this->assertFalse(operator_todo()['zkouska-zaloh']['ready']);
            pset_save('zalohy_kontrola', (string) json_encode(['at' => time(), 'found' => true, 'from' => time(), 'db' => 2, 'db_ok' => 2, 'db_bad' => 0, 'db_left' => 0, 'files' => 5, 'missing' => 0,
                'differ' => 0, 'config' => true, 'mysql' => false]));
            $this->assertTrue(operator_todo()['zkouska-zaloh']['ready']);
        } finally {
            pset_save('zalohy_kontrola', $before);
        }
    }
}
