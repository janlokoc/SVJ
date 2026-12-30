<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Dotaz na uživatele domu nesmí zrušit přihlášení do konzole (31. 12. 2026: konzole po první stránce odhlašovala). */
final class KonzoleRelaceTest extends TestCase
{
    protected function tearDown(): void
    {
        $_SESSION = [];
        user(true);
        parent::tearDown();
    }
    public function testUserLookupKeepsConsoleSession(): void
    {
        $_SESSION = $console = ['t' => '#platform', 'sid' => 1, 'pv' => 'otisk', 'seen' => time()];
        $this->assertNull(user(true));
        $this->assertSame($console, $_SESSION);
    }
    public function testInvalidHouseSessionIsStillCleared(): void
    {
        $id = (int) val("SELECT id FROM users WHERE role = 'admin' AND active = 1 LIMIT 1");
        $_SESSION = ['t' => TENANT, 'uid' => $id, 'pv' => 'neplatný otisk'];
        $this->assertNull(user(true));
        $this->assertSame(['t' => TENANT], $_SESSION);
    }
}
