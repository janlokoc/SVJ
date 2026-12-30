<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ceny služby a DPH: u plátce „bez DPH“, u neplátce jen částka a nejvýš jedna věta, že není plátce.
 * Chyba z 12/2026: ceník ukazoval „bez DPH“ a hned pod tím „konečná cena, nejsme plátci DPH“.
 */
final class CenyDphTest extends TestCase
{
    private ?string $saved = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = pset('vat_payer');
        if (!function_exists('help_fig')) {
            $route = function (): void {};
            require_once self::root() . '/app/routes_help.php';
        }
    }

    protected function tearDown(): void
    {
        pset_save('vat_payer', (string) $this->saved);
        parent::tearDown();
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function view(string $name, array $vars = []): string
    {
        extract($vars);
        ob_start();
        require self::root() . '/app/' . $name . '.php';
        return (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ob_get_clean()), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array<string, array{string, bool}> stránka => [šablona, je na ní věta o DPH] */
    public static function pages(): array
    {
        return [
            'úvod' => ['views/platform/landing', true],
            'ceník' => ['views/platform/pricing', true],
            'funkce' => ['views/platform/features', false],
            'pro správce' => ['views/platform/for_managers', false],
            'partnerský program' => ['views/ext/pricing/program', false],
            'měsíční informace' => ['views/ext/pricing/consumption', false],
            'umělá inteligence' => ['views/ext/pricing/ai', false],
            'nápověda SMS' => ['help/sms-zpravy', false],
            'nápověda katastr' => ['help/katastr-a-rejstriky', false],
            'nápověda per rollam' => ['help/hlasovani-per-rollam', false],
            'nápověda shromáždění' => ['help/svolat-shromazdeni', false],
        ];
    }

    #[DataProvider('pages')]
    public function testPageInBothModes(string $view, bool $note): void
    {
        pset_save('vat_payer', '0');
        $text = $this->view($view, ['open' => true, 'demo' => null]);
        $this->assertStringNotContainsString('bez DPH', $text, 'neplátce: cena stojí sama');
        $this->assertSame($note ? 1 : 0, preg_match_all('~plátc\w* DPH|konečn\w+ cen|cen\w+ (je|jsou) konečn~u', str_replace(vat_note(), 'plátci DPH', $text)), 'nejvýš jedna věta o neplátci');

        pset_save('vat_payer', '1');
        $text = $this->view($view, ['open' => true, 'demo' => null]);
        if ($view !== 'views/platform/features') {   // cena AI je až v podrobnostech oblasti (/funkce/…)
            $this->assertStringContainsString('bez DPH', $text, 'plátce: u ceny je „bez DPH“');
        }
        $this->assertStringNotContainsString('ejsme plátci', $text);
    }

    public function testMachineReadableTexts(): void
    {
        pset_save('vat_payer', '0');
        $this->assertStringNotContainsString('DPH', platform_price_line());
        $llms = platform_llms_txt();
        $this->assertStringNotContainsString('bez DPH', $llms);
        $this->assertSame(1, substr_count($llms, 'nejsme plátci DPH'));
        $this->assertArrayNotHasKey('valueAddedTaxIncluded', platform_offers_ld()[1]['priceSpecification']);
        $this->assertStringNotContainsString('DPH', ai_budget_note('Text.'));

        pset_save('vat_payer', '1');
        $this->assertStringEndsWith(' bez DPH', platform_price_line());
        $this->assertStringContainsString('ceny za rok, bez DPH;', platform_llms_txt());
        $this->assertFalse(platform_offers_ld()[1]['priceSpecification']['valueAddedTaxIncluded']);
    }

    public function testPlannedFeatureNotes(): void
    {
        $n = 0;
        foreach (PLANNED_DETAILS as $key => $d) {
            pset_save('vat_payer', '0');
            $this->assertStringNotContainsString('DPH', price_text($d['note']), $key);
            pset_save('vat_payer', '1');
            $this->assertSame($d['note'], price_text($d['note']));
            $n += substr_count($d['note'], 'bez DPH');
        }
        $this->assertGreaterThan(0, $n);
        $this->assertStringContainsString("price_text(\$d['note'])", (string) file_get_contents(self::root() . '/app/views/platform/_feature.php'));
    }

    /**
     * „bez DPH“ napevno smí být jen tam, kde nejde o naše ceny (nabídky řemeslníků, smlouvy a faktury domu, ceny servisu výtahů, faktury správcovské firmy,
     * srovnání s konkurencí), nebo kde to řídí sazba konkrétního dokladu. Nová šablona s naší cenou musí použít bez_dph().
     */
    public function testNoHardcodedVatSuffixInViews(): void
    {
        $allowed = '~^(views/ext/opravy/|views/ext/modf/contract(_form|s)|views/ext/vydaje|views/ext/preplatky/|views/ext/kalkulacka/|views/ext/pruvodce/|views/ext/pricing/compare|views/partner/(company|svj_billing|svj_invoice)|views/billing_doc|views/platform/settings|help/velka-oprava)~';
        $bad = [];
        foreach (['views', 'help'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/app/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $rel = substr($f->getPathname(), strlen(self::root() . '/app/'));
                if ($f->getExtension() !== 'php' || preg_match($allowed, $rel)) {
                    continue;
                }
                $src = (string) preg_replace(['~/\*.*?\*/~s', "~bez_dph\\('[^']*'\\)~u"], '', (string) file_get_contents($f->getPathname()));
                foreach (explode("\n", $src) as $i => $line) {
                    // Řádky řízené sazbou platby nebo nastavením plátce jsou v pořádku.
                    if (str_contains($line, 'bez DPH') && !preg_match('~vat_payer\(\)|vat_rate~', $line)) {
                        $bad[] = $rel . ':' . ($i + 1);
                    }
                }
            }
        }
        $this->assertSame([], $bad, '„bez DPH“ napevno u ceny služby – použijte bez_dph()');
    }
}
