<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Návrh #3: potvrzení o dluzích při prodeji jednotky (§ 1186 OZ) – částka z účetnictví nebo ze zůstatku jednotky. */
final class DebtCertificateTest extends TestCase
{
    public function testAmountFromUnitAccountAndView(): void
    {
        $unit = one('SELECT * FROM units ORDER BY id LIMIT 1');
        $this->assertNotNull($unit);
        $this->assertNull(debt_certificate(999999));
        $old = one('SELECT * FROM unit_accounts WHERE unit_id = ?', [$unit['id']]);
        q('DELETE FROM unit_accounts WHERE unit_id = ?', [$unit['id']]);
        try {
            $c = debt_certificate((int) $unit['id'], '2026-12-02');
            if ($c['source'] === '') {
                $this->assertNull($c['amount'], 'bez údajů se částka nevymýšlí');
                q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?,?,?,?,?,?)', [$unit['id'], 2500, -3750.5, '', '2026-11-30', '']);
                $c = debt_certificate((int) $unit['id'], '2026-12-02');
                $this->assertSame(3750.5, $c['amount']);
                $this->assertSame('přehled plateb jednotky', $c['source']);
            }
            ob_start();
            require dirname(__DIR__, 2) . '/app/views/ext/potvrzeni/print.php';
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('§ 1186 odst. 2', $html);
            $this->assertStringContainsString(unit_name($unit), $html);
            $this->assertStringNotContainsString('style="', $html, 'CSP: žádné vložené styly');
        } finally {
            q('DELETE FROM unit_accounts WHERE unit_id = ?', [$unit['id']]);
            if ($old) {
                q('INSERT INTO unit_accounts (unit_id, prescribed, balance, vs, as_of, note) VALUES (?,?,?,?,?,?)', [$old['unit_id'], $old['prescribed'], $old['balance'], $old['vs'], $old['as_of'], $old['note']]);
            }
        }
    }

    public function testRouteAdminOnlyAndLinked(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('require_admin();', (string) file_get_contents($root . '/app/ext/routes_potvrzeni.php'));
        $this->assertStringContainsString('/potvrzeni-dluhy', (string) file_get_contents($root . '/app/views/admin/unit_form.php'));
    }
}
