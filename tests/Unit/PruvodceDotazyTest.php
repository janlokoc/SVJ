<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Články odpovídají na dotazy, na které se web v Google opravdu zobrazuje (Search Console, prosinec 2026). */
final class PruvodceDotazyTest extends TestCase
{
    public function testArticlesAnswerRealQueries(): void
    {
        $dir = dirname(__DIR__, 2) . '/app/views/ext/pruvodce/';
        foreach ([
            'pojisteni-bytoveho-domu' => 'Pojištění bytu v osobním vlastnictví',
            'vyuctovani-sluzeb' => 'Vyúčtování služeb po skončení nájmu',
            'svolani-shromazdeni' => 'Schůzi SVJ',
            'zapis-zmen-do-rejstriku' => 'obchodního rejstříku',
        ] as $slug => $text) {
            $this->assertStringContainsString($text, (string) file_get_contents($dir . $slug . '.php'), $slug);
        }
        foreach (['pojisteni-bytoveho-domu', 'vyuctovani-sluzeb', 'svolani-shromazdeni', 'zapis-zmen-do-rejstriku', 'usnasenischopnost-a-nahradni-shromazdeni'] as $slug) {
            $this->assertLessThanOrEqual(80, mb_strlen(PRUVODCE[$slug][0]), $slug . ': delší titulek Google ve výsledcích usekne');
            $this->assertLessThanOrEqual(170, mb_strlen(PLATFORM_SEO_PAGES['/pruvodce/' . $slug][1]), $slug . ': popis');
        }
    }

    /** Článek o vyúčtování říká, co web spočítá, a edici uvádí stejně jako rozdělení edic. */
    public function testSettlementArticleMatchesEditions(): void
    {
        $html = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/pruvodce/vyuctovani-sluzeb.php');
        $part = explode('<h2>Jak s tím pomůže web domu</h2>', $html)[1] ?? '';
        $this->assertStringContainsString('V edici Premium web roční vyúčtování spočítá', $part);
        $this->assertSame('premium', PLAN_FEATURES['vyuctovani-vypocet'][0]);
        $this->assertStringContainsString('námitky jsou ve všech edicích', $part);
        $this->assertArrayNotHasKey('vyuctovani', PLAN_FEATURES);
        $this->assertStringContainsString('z kreditu služeb', $part);
    }
}
