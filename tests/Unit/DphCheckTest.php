<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Kontrola dodavatele v registru plátců DPH (app/ext/dph_lib.php). Služba se nevolá – odpovědi podle WSDL rozhraniCRPDPH. */
final class DphCheckTest extends TestCase
{
    private array $ids = [];
    private array $sent = [];

    protected function setUp(): void
    {
        vyd_ready();
        dph_ready();
        q("DELETE FROM dph_cache WHERE dic IN ('12345679', '87654321', '11223344')");
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['DPH_HTTP']);
        foreach ($this->ids as $id) {
            q('DELETE FROM vyd_invoices WHERE id = ?', [$id]);
        }
        q("DELETE FROM dph_cache WHERE dic IN ('12345679', '87654321', '11223344')");
    }

    private static function response(string $inner, int $code = 0): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body>'
            . '<StatusNespolehlivyPlatceResponse xmlns="http://adis.mfcr.cz/rozhraniCRPDPH/"><status odpovedGenerovana="2026-12-10" statusCode="' . $code . '" statusText="OK"/>'
            . $inner . '</StatusNespolehlivyPlatceResponse></soapenv:Body></soapenv:Envelope>';
    }

    private function fake(string $body, int $http = 200): void
    {
        $this->sent = [];
        $GLOBALS['DPH_HTTP'] = function (string $xml) use ($body, $http): array {
            $this->sent[] = $xml;
            return [$http, $body];
        };
    }

    private function invoice(array $over): int
    {
        [$d, $err] = vyd_validate($over + ['supplier_name' => 'Úklid Test s.r.o.', 'number' => 'F' . random_int(1000, 9999), 'issued_on' => '2026-11-20', 'due_on' => '2026-12-20',
            'amount' => '4 840', 'category' => 'uklid'], '2026-12-02');
        $this->assertSame([], $err);
        [$id, $e] = vyd_save($d, 0, ['id' => 1, 'name' => 'Test']);
        $this->assertNull($e);
        $this->ids[] = $id;
        return $id;
    }

    public function testValidationNormalizesDic(): void
    {
        [$d, $err] = vyd_validate(['supplier_name' => 'X', 'amount' => '100', 'category' => 'uklid', 'issued_on' => '2026-11-20', 'supplier_dic' => '12345679'], '2026-12-02');
        $this->assertSame([], $err);
        $this->assertSame('CZ12345679', $d['supplier_dic']);
        [, $err] = vyd_validate(['supplier_name' => 'X', 'amount' => '100', 'category' => 'uklid', 'issued_on' => '2026-11-20', 'supplier_dic' => 'CZ12'], '2026-12-02');
        $this->assertStringContainsString('DIČ', implode(' ', $err));
    }

    public function testReliablePayerWithPublishedAccount(): void
    {
        $id = $this->invoice(['supplier_dic' => 'CZ12345679', 'pay_account' => '19-123457/0800']);
        $this->fake(self::response('<statusPlatceDPH dic="12345679" nespolehlivyPlatce="NE" cisloFu="451"><zverejneneUcty><ucet datumZverejneni="2020-01-01">'
            . '<standardniUcet predcisli="000019" cislo="0000123457" kodBanky="0800"/></ucet></zverejneneUcty></statusPlatceDPH>'));
        [$state, $text] = dph_check_invoice($id);
        $this->assertSame('ok', $state, $text);
        $this->assertStringContainsString('<roz:dic>12345679</roz:dic>', $this->sent[0], 'DIČ bez CZ podle WSDL');
        $this->assertSame('ok', vyd_get($id)['dph_state']);
        // druhý dotaz týž den jde z cache
        dph_check_invoice($id);
        $this->assertCount(1, $this->sent);
    }

    public function testUnpublishedAccountWarns(): void
    {
        $id = $this->invoice(['supplier_dic' => 'CZ12345679', 'pay_account' => '1000000005/0300']);
        $this->fake(self::response('<statusPlatceDPH dic="12345679" nespolehlivyPlatce="NE"><zverejneneUcty><ucet datumZverejneni="2020-01-01">'
            . '<standardniUcet cislo="123457" kodBanky="0800"/></ucet></zverejneneUcty></statusPlatceDPH>'));
        [$state, $text] = dph_check_invoice($id);
        $this->assertSame('warn', $state);
        $this->assertStringContainsString('není mezi účty', $text);
        $this->assertStringContainsString('123457/0800', $text);
    }

    public function testUnreliableAndNotFound(): void
    {
        $id = $this->invoice(['supplier_dic' => 'CZ87654321']);
        $this->fake(self::response('<statusPlatceDPH dic="87654321" nespolehlivyPlatce="ANO" datumZverejneniNespolehlivosti="2025-03-01"/>'));
        [$state, $text] = dph_check_invoice($id);
        $this->assertSame('bad', $state);
        $this->assertStringContainsString('nespolehlivý', $text);
        $this->assertStringContainsString('1. 3. 2025', $text);
        $id2 = $this->invoice(['supplier_dic' => 'CZ11223344']);
        $this->fake(self::response('<statusPlatceDPH dic="11223344" nespolehlivyPlatce="NENALEZEN"/>'));
        [$state] = dph_check_invoice($id2);
        $this->assertSame('warn', $state);
    }

    public function testOutageAndBadResponses(): void
    {
        $id = $this->invoice(['supplier_dic' => 'CZ12345679']);
        $this->fake(self::response('', 2));
        [$state, $text] = dph_check_invoice($id);
        $this->assertSame('unknown', $state);
        $this->assertStringContainsString('nedostupný', $text);
        $this->fake('', 0);
        $this->assertSame('unknown', dph_check_invoice($id)[0]);
        $this->fake('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>');
        $this->assertSame('unknown', dph_check_invoice($id)[0], 'DTD se nečte');
        $this->assertSame(0, (int) val("SELECT COUNT(*) FROM dph_cache WHERE dic = '12345679'"), 'chyba se do cache neuloží');
    }

    public function testNoDicNoCall(): void
    {
        $id = $this->invoice([]);
        $this->fake(self::response(''));
        $this->assertSame(['', ''], dph_check_invoice($id));
        $this->assertSame([], $this->sent);
    }

    public function testWiring(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertStringContainsString('dph_check_invoice($newId)', (string) file_get_contents($root . '/app/ext/routes_vydaje.php'));
        $this->assertStringContainsString('name="supplier_dic"', (string) file_get_contents($root . '/app/views/ext/vydaje/form.php'));
        $this->assertContains('dph_daily', $GLOBALS['EXT_DAILY']);
        $this->assertContains('dph_cache', backup_ext_tables());
    }
}
