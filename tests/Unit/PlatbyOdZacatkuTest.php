<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Konzole → Platby a faktury: smazání zrušených a stornovaných plateb a číslování od 1. */
final class PlatbyOdZacatkuTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        platform_db()->beginTransaction();   // ostatní testy o platby nepřijdou
        pq('DELETE FROM payments');
    }

    protected function tearDown(): void
    {
        if (platform_db()->inTransaction()) {
            platform_db()->rollBack();
        }
        parent::tearDown();
    }

    private function pay(string $status, string $invoice = '', string $storno = ''): int
    {
        pq("INSERT INTO payments (tenant, amount, months, status, created_at, invoice_no, storno_no) VALUES ('dum', 990, 12, ?, ?, ?, ?)", [$status, date('Y-m-d H:i:s'), $invoice, $storno]);
        return (int) platform_db()->lastInsertId();
    }

    public function testOnlyWhenNothingIsPaidOrOpen(): void
    {
        $this->assertFalse(payments_reset_allowed(), 'bez plateb není co mazat');
        $this->pay('cancelled');
        $this->pay('storno', date('Y') . '0001', 'D' . date('Y') . '0001');
        $this->assertTrue(payments_reset_allowed());
        foreach (['pending', 'claimed', 'paid'] as $live) {
            $id = $this->pay($live);
            $this->assertFalse(payments_reset_allowed(), $live);
            $this->assertNull(payments_reset('test@example.cz'), $live . ': nic se nesmaže');
            $this->assertSame(3, (int) pq('SELECT COUNT(*) FROM payments')->fetchColumn());
            pq('DELETE FROM payments WHERE id = ?', [$id]);
        }
    }

    public function testNumbersStartFromOneAndOldOrdersLosePayment(): void
    {
        $this->pay('cancelled');
        $old = $this->pay('storno', date('Y') . '0001', 'D' . date('Y') . '0001');
        pq("INSERT INTO migrations (tenant, url, status, payment_id, created_at) VALUES ('dum', 'https://example.cz', 'cancelled', ?, ?)", [$old, date('Y-m-d H:i:s')]);
        $mig = (int) platform_db()->lastInsertId();

        $this->assertSame(2, payments_reset('test@example.cz'));
        $this->assertSame(0, (int) pq('SELECT COUNT(*) FROM payments')->fetchColumn());
        $this->assertSame(0, (int) pq('SELECT payment_id FROM migrations WHERE id = ?', [$mig])->fetchColumn(), 'stará objednávka nesmí ukazovat na novou platbu');
        $this->assertStringContainsString('2 zrušených', (string) pq('SELECT detail FROM platform_log ORDER BY id DESC LIMIT 1')->fetchColumn());
        $this->assertSame(1, $this->pay('pending'), 'z pořadí platby se skládá variabilní symbol');
        $this->assertSame(0, (int) pq('SELECT COUNT(*) FROM payments WHERE invoice_no LIKE ?', [date('Y') . '%'])->fetchColumn(), 'další faktura bude 0001');
    }

    public function testFormIsOfferedOnlyWhenAllowed(): void
    {
        $view = function (bool $canReset): string {
            $rows = pq('SELECT p.*, NULL AS tenant_name, NULL AS partner_name FROM payments p')->fetchAll();
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/platform/payments.php';
            return (string) ob_get_clean();
        };
        $this->pay('cancelled');
        $html = $view(true);
        $this->assertStringContainsString('/platby/smazat-stare', $html);
        $this->assertStringContainsString('name="confirm" value="1" required', $html);
        $this->assertStringContainsString('data-confirm="Smazat všechny platby', $html);
        $this->assertStringNotContainsString('/platby/smazat-stare', $view(false));
        $console = (string) file_get_contents(dirname(__DIR__, 2) . '/app/platform_console.php');
        $this->assertStringContainsString("if (post('confirm') !== '1')", $console, 'potvrzení hlídá i server');
    }
}
