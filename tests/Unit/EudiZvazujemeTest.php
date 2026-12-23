<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Návrh #21, krok 1: ověření totožnosti občankou v mobilu (eDoklady / EUDI) je v ceníku v oddílu „Zvažujeme“
 * a zájem se sbírá stávajícím tlačítkem. Cenu ani edici web neslibuje – o nich rozhoduje provozovatel.
 */
final class EudiZvazujemeTest extends TestCase
{
    public function testListedWithDetailAndWithoutPricePromise(): void
    {
        $this->assertArrayHasKey('eudi', PLANNED_FEATURES);
        $this->assertCount(4, PLANNED_FEATURES['eudi']);
        [$name, $short, $price] = PLANNED_FEATURES['eudi'];
        $this->assertStringContainsString('mobilu', $name);
        $this->assertDoesNotMatchRegularExpression('/\d\s?Kč/u', $price, 'cenu určí provozovatel');
        $this->assertStringContainsString('upřesní', $price);
        foreach (['lead', 'problem', 'how', 'note'] as $part) {
            $this->assertNotEmpty(PLANNED_DETAILS['eudi'][$part] ?? null, $part);
        }
        $this->assertDoesNotMatchRegularExpression('/20\d\d/', implode(' ', [$short, PLANNED_DETAILS['eudi']['lead'], PLANNED_DETAILS['eudi']['problem'], implode(' ', PLANNED_DETAILS['eudi']['how']), PLANNED_DETAILS['eudi']['note']]),
            'termín spuštění státní peněženky není ověřený – web ho neslibuje');
        $this->assertArrayHasKey('eudi', planned_features(true), 'na veřejném ceníku v oddílu Zvažujeme');
    }

    public function testDetailPageOffersInterest(): void
    {
        $key = 'eudi';
        $back = '/cenik';
        $notifyUrl = '/zajem/eudi';
        $notified = false;
        $askEmail = true;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/_feature.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('zvažujeme', $html);
        $this->assertStringContainsString(e(PLANNED_FEATURES['eudi'][0]), $html);
        $this->assertStringContainsString('/zajem/eudi', $html, 'stávající tlačítko zájmu');
    }
}
