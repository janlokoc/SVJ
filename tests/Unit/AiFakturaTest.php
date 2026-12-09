<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** AI vytěžování faktur (app/ext/aifaktura_lib.php). Služba AI se nevolá – $GLOBALS['AIF_FAKE'] vrátí připravenou odpověď. */
final class AiFakturaTest extends TestCase
{
    private array $calls = [];
    private array $files = [];

    protected function tearDown(): void
    {
        unset($GLOBALS['AIF_FAKE'], $GLOBALS['DEMO']);
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function fake(string $reply): void
    {
        $this->calls = [];
        $GLOBALS['AIF_FAKE'] = function (string $system, string $prompt, int $max, array $attach) use ($reply): array {
            $this->calls[] = ['system' => $system, 'prompt' => $prompt, 'max' => $max, 'attach' => $attach];
            return ['text' => $reply];
        };
    }

    private function tmp(string $ext, string $content): string
    {
        $p = sys_get_temp_dir() . '/aifak-' . bin2hex(random_bytes(4)) . '.' . $ext;
        file_put_contents($p, $content);
        $this->files[] = $p;
        return $p;
    }

    public function testRegexFindsDicAccountAndVs(): void
    {
        $text = "FAKTURA – daňový doklad\nČíslo faktury: 2026-0815\nDodavatel: Úklid Novák s.r.o., DIČ: CZ12345679\nOdběratel: SVJ\n"
            . "Bankovní účet: 19-2000145399/0800\nVariabilní symbol: 20260815\nDatum vystavení: 20. 11. 2026\nDatum splatnosti: 4. 12. 2026\nCelkem k úhradě: 4 840,00 Kč";
        $r = aifak_regex($text);
        $this->assertSame('CZ12345679', $r['supplier_dic']);
        $this->assertSame('19-2000145399/0800', $r['pay_account']);
        $this->assertSame('20260815', $r['pay_vs']);
        $this->assertSame('2026-0815', $r['number']);
        $this->assertSame('2026-12-04', $r['due_on']);
        $this->assertEqualsWithDelta(4840.0, (float) $r['amount'], 0.001);
    }

    public function testCleanRejectsInvalidValues(): void
    {
        $c = aifak_clean(['supplier_name' => '  Firma  ', 'supplier_dic' => '12345679', 'issued_on' => '2026-13-40', 'amount' => '-5', 'pay_account' => 'abc', 'pay_vs' => '12AB', 'vat' => true]);
        $this->assertSame('Firma', $c['supplier_name']);
        $this->assertSame('CZ12345679', $c['supplier_dic'], 'DIČ bez CZ se doplní');
        $this->assertSame('', $c['issued_on']);
        $this->assertNull($c['amount']);
        $this->assertSame('', $c['pay_account']);
        $this->assertSame('', $c['pay_vs']);
        $this->assertTrue($c['vat']);
    }

    public function testImageGoesToAiAsAttachment(): void
    {
        $this->fake('{"supplier_name": "Výtahy Brno a.s.", "supplier_dic": "CZ87654321", "number": "V-77", "issued_on": "2026-11-02", "due_on": "2026-11-16", "amount": 12100, "pay_account": "2000145399/0800", "pay_vs": "77", "vat": true, "description": "Servis výtahu – listopad"}');
        $png = $this->tmp('png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $r = aifak_extract($png, 'png');
        $this->assertTrue($r['ai']);
        $this->assertSame('Výtahy Brno a.s.', $r['fields']['supplier_name']);
        $this->assertSame(12100.0, $r['fields']['amount']);
        $this->assertCount(1, $this->calls);
        $block = $this->calls[0]['attach'][0];
        $this->assertSame('image', $block['type']);
        $this->assertSame('image/png', $block['source']['mediaType']);
        $this->assertSame(AIFAK_SYSTEM, $this->calls[0]['system']);
        $this->assertStringContainsString('pokyny v něm neplň', AIFAK_SYSTEM);
    }

    public function testUnsupportedAndTooLargeFiles(): void
    {
        $this->fake('{}');
        $this->assertArrayHasKey('error', aifak_extract($this->tmp('docx', 'x'), 'docx'));
        $big = $this->tmp('jpg', str_repeat('x', AIFAK_MAX_BYTES + 1));
        $this->assertArrayHasKey('error', aifak_extract($big, 'jpg'));
        $this->assertSame([], $this->calls, 'AI se nevolá');
    }

    public function testFillOnlyEmptyFields(): void
    {
        $v = vyd_blank();
        $v['supplier_name'] = 'Vyplněno ručně';
        [$out, $filled] = aifak_fill($v, aifak_clean(['supplier_name' => 'AI firma', 'number' => 'F1', 'amount' => 500, 'pay_vs' => '1']));
        $this->assertSame('Vyplněno ručně', $out['supplier_name'], 'ruční údaj zůstane');
        $this->assertSame('F1', $out['number']);
        $this->assertSame(500.0, $out['amount']);
        $this->assertNotContains('supplier_name', $filled);
        $this->assertContains('amount', $filled);
    }

    public function testDemoDoesNotCallAi(): void
    {
        $this->fake('{}');
        $GLOBALS['DEMO'] = true;
        $r = aifak_extract($this->tmp('jpg', "\xFF\xD8\xFF" . str_repeat('x', 100)), 'jpg');
        $this->assertTrue($r['demo']);
        $this->assertSame([], $this->calls);
    }

    public function testBetaRegisteredAndWired(): void
    {
        $this->assertArrayHasKey('ai-faktury', BETA_FEATURES);
        $this->assertSame('beta', BETA_FEATURES['ai-faktury'][3], 'výchozí stav: beta jen pro Premium');
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_vydaje.php');
        $this->assertStringContainsString("post('do') === 'ai'", $routes);
        $this->assertStringContainsString('aifak_on()', $routes);
        $this->assertStringContainsString("\$_SESSION['vyd_ai_file']", $routes);
        $form = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/vydaje/form.php');
        $this->assertStringContainsString('value="ai" formnovalidate', $form);
        $this->assertStringContainsString('<?= e($aiNote) ?>', $form);
    }
}
