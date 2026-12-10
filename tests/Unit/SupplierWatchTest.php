<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Hlídání dodavatelů v ARES (app/ext/supw_lib.php). ARES se nevolá – $GLOBALS['ARES_FAKE'] vrací odpovědi ve tvaru ověřeném 12/2026. */
final class SupplierWatchTest extends TestCase
{
    private array $ids = [];
    private array $paths = [];

    protected function setUp(): void
    {
        parent::setUp();
        vyd_ready();
        supw_ready();
        q('DELETE FROM supw_firms');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['ARES_FAKE']);
        foreach ($this->ids as $id) {
            q('DELETE FROM vyd_invoices WHERE id = ?', [$id]);
        }
        q('DELETE FROM supw_firms');
        parent::tearDown();
    }

    private function fake(array $basic, ?array $vr = null): void
    {
        $this->paths = [];
        $GLOBALS['ARES_FAKE'] = function (string $path) use ($basic, $vr): ?array {
            $this->paths[] = $path;
            return str_contains($path, '-vr/') ? ($vr ?? ['zaznamy' => []]) : $basic;
        };
    }

    private static function basic(array $over = [], array $reg = []): array
    {
        return $over + ['ico' => '27082440', 'obchodniJmeno' => 'Výtahy Test s.r.o.', 'seznamRegistraci' => $reg + ['stavZdrojeVr' => 'AKTIVNI', 'stavZdrojeIr' => 'NEEXISTUJICI']];
    }

    private function invoice(string $dic, string $status = 'unpaid'): int
    {
        [$d, $err] = vyd_validate(['supplier_name' => 'Výtahy Test', 'supplier_dic' => $dic, 'amount' => '1000', 'category' => 'uklid', 'issued_on' => '2026-11-20', 'status' => $status,
            'paid_on' => $status === 'paid' ? '2026-11-25' : ''], '2026-12-02');
        $this->assertSame([], $err);
        [$id] = vyd_save($d, 0, ['id' => 1, 'name' => 'Test']);
        $this->ids[] = $id;
        return $id;
    }

    public function testIcoOnlyForCompanies(): void
    {
        $this->assertSame('27082440', supw_ico_from_dic('CZ27082440'));
        $this->assertNull(supw_ico_from_dic('CZ27082441'), 'neplatná kontrolní číslice');
        $this->assertNull(supw_ico_from_dic('CZ8001011234'), 'DIČ fyzické osoby (rodné číslo) se nehlídá');
    }

    public function testHealthyFirm(): void
    {
        $this->fake(self::basic(), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI', 'likvidace' => null, 'insolvence' => null]]]);
        $r = supw_refresh('27082440', 'Výtahy');
        $this->assertSame('ok', $r['state']);
        $this->assertSame('Výtahy Test s.r.o.', $r['name']);
        $this->assertSame([], $this->mails());
    }

    public function testLiquidationAndInsolvencyNotifyOnce(): void
    {
        $this->fake(self::basic([], ['stavZdrojeIr' => 'AKTIVNI']), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI',
            'likvidace' => [['datumZapisu' => '2026-11-01', 'datumVymazu' => null]], 'insolvence' => null]]]);
        $r = supw_refresh('27082440');
        $this->assertSame('bad', $r['state']);
        $this->assertStringContainsString('insolvenčním rejstříku', $r['text']);
        $this->assertStringContainsString('v likvidaci', $r['text']);
        $sent = count($this->mails());
        $this->assertGreaterThan(0, $sent, 'správci dostanou e-mail');
        supw_refresh('27082440');
        $this->assertCount($sent, $this->mails(), 'stejné upozornění se neposílá znovu');
    }

    public function testLiquidationFromNameAndOtherFacts(): void
    {
        // Tvar podle skutečné firmy v likvidaci (12/2026): pole likvidace je null, likvidaci prozradí název a ostatní skutečnosti.
        $this->fake(self::basic(['obchodniJmeno' => 'Stavby Test s.r.o. v likvidaci']), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI', 'likvidace' => null,
            'ostatniSkutecnosti' => [['datumZapisu' => '2017-08-31', 'hodnota' => 'Společnost ke dni 31.08.2017 vstupuje do likvidace.']]]]]);
        $r = supw_refresh('27082440');
        $this->assertSame('bad', $r['state']);
        $this->assertSame(1, substr_count($r['text'], 'je v likvidaci'));
        $this->fake(self::basic(), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI',
            'ostatniSkutecnosti' => [['datumZapisu' => '2017-08-31', 'datumVymazu' => '2018-01-01', 'hodnota' => 'Společnost vstupuje do likvidace.']]]]]);
        $this->assertSame('ok', supw_refresh('27082440')['state'], 'vymazaný zápis o likvidaci se nepočítá');
    }

    public function testDeletedLiquidationIgnoredAndDissolvedFirm(): void
    {
        $this->fake(self::basic(), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI', 'likvidace' => [['datumVymazu' => '2020-01-01']]]]]);
        $this->assertSame('ok', supw_refresh('27082440')['state']);
        $this->fake(self::basic(['datumZaniku' => '2026-10-31'], ['stavZdrojeVr' => 'HISTORICKY']));
        $r = supw_refresh('27082440');
        $this->assertSame('bad', $r['state']);
        $this->assertStringContainsString('zanikla 31. 10. 2026', $r['text']);
        $this->assertNotContains('/ekonomicke-subjekty-vr/27082440', $this->paths, 'bez aktivního zápisu ve VR se VR nevolá');
    }

    public function testAresOutageKeepsLastState(): void
    {
        $this->fake(self::basic(), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI']]]);
        supw_refresh('27082440');
        $GLOBALS['ARES_FAKE'] = fn() => null;
        $this->assertSame('ok', supw_refresh('27082440')['state']);
    }

    public function testDailyChecksTargetsOncePerWeek(): void
    {
        $this->invoice('CZ27082440');
        $this->invoice('CZ8001011234');
        $this->fake(self::basic(), ['zaznamy' => [['primarniZaznam' => true, 'stavSubjektu' => 'AKTIVNI']]]);
        $this->assertSame(['27082440'], array_map('strval', array_keys(supw_targets('2026-12-10'))));
        $this->assertSame(1, supw_daily(date('Y-m-d H:i:s')));
        $this->assertSame(0, supw_daily(date('Y-m-d H:i:s')), 'ověřeno nedávno');
        $this->assertSame(1, supw_daily(date('Y-m-d H:i:s', time() + 8 * 86400)), 'po týdnu znovu');
    }

    public function testWiring(): void
    {
        $this->assertContains('supw_daily', $GLOBALS['EXT_DAILY']);
        $this->assertContains('supw_firms', backup_ext_tables());
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('supw_refresh(', (string) file_get_contents($root . '/app/ext/routes_vydaje.php'));
        $this->assertStringContainsString('<?= e($sw[\'text\']) ?>', (string) file_get_contents($root . '/app/views/ext/vydaje/form.php'));
        $this->assertStringContainsString('title="<?= e($sw[\'text\']) ?>"', (string) file_get_contents($root . '/app/views/ext/vydaje/list.php'));
    }
}
