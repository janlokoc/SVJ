<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Ruční oprava kreditu v konzoli: jedno odeslání formuláře = jeden pohyb, i když ho provozovatel při zaseknutí serveru odešle dvakrát. */
final class KreditOpravaJednouTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        pq('DELETE FROM credit_ledger WHERE tenant = ?', [TENANT]);
    }

    protected function tearDown(): void
    {
        pq('DELETE FROM credit_ledger WHERE tenant = ?', [TENANT]);
        parent::tearDown();
    }

    private function pohybu(): int
    {
        return (int) pq('SELECT COUNT(*) FROM credit_ledger WHERE tenant = ?', [TENANT])->fetchColumn();
    }

    public function testDruheOdeslaniKreditNepripise(): void
    {
        $once = bin2hex(random_bytes(16));
        $this->assertNull(credit_fix(TENANT, 20000, 'zkouška', 'op', $once));
        $this->assertStringContainsString('už je zapsaná', (string) credit_fix(TENANT, 20000, 'zkouška', 'op', $once));
        $this->assertSame(20000, credit_balance_h(TENANT));
        $this->assertSame(1, $this->pohybu());
        // Nově otevřený formulář má jinou značku, stejná oprava pak projde.
        $this->assertNull(credit_fix(TENANT, 20000, 'zkouška', 'op', bin2hex(random_bytes(16))));
        $this->assertSame(40000, credit_balance_h(TENANT));
    }

    public function testDruheOdeslaniKreditNeodecte(): void
    {
        credit_fix(TENANT, 20000, 'zkouška', 'op');
        $once = bin2hex(random_bytes(16));
        $this->assertNull(credit_fix(TENANT, -5000, 'odečtení', 'op', $once));
        $this->assertNotNull(credit_fix(TENANT, -5000, 'odečtení', 'op', $once));
        $this->assertSame(15000, credit_balance_h(TENANT));
    }

    public function testOdmitnutaOpravaZnackuNespotrebuje(): void
    {
        $once = bin2hex(random_bytes(16));
        $this->assertNotNull(credit_fix(TENANT, 20000, '', 'op', $once), 'chybí poznámka');
        $this->assertNull(credit_fix(TENANT, 20000, 'doplněná', 'op', $once));
        $this->assertSame(20000, credit_balance_h(TENANT));
    }

    public function testFormularZnackuPosilaAKonzoleJiPreda(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertMatchesRegularExpression('~value="fix"><input type="hidden" name="once" value="<\?= e\(bin2hex\(random_bytes\(16\)\)\) \?>">~', (string) file_get_contents($root . '/app/views/ext/credit/console.php'));
        $this->assertSame(2, substr_count((string) file_get_contents($root . '/app/views/ext/credit/console.php'), 'data-busy-dlouho'), 'oprava i vrácení: „Odesílám…“ svítí, dokud server neodpoví');
        $this->assertStringContainsString("hasAttribute('data-busy-dlouho') ? 70000 : 12000", (string) file_get_contents($root . '/assets/app.js'));
        $this->assertStringContainsString("post('once')", (string) file_get_contents($root . '/app/ext/console_kredit.php'));
    }
}
