<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Partnerský portál → Přehled správy: slova v dlaždicích podle čísla (dřív „1 revizí po termínu“). */
final class PartnerOverviewWordsTest extends TestCase
{
    private function tiles(int $open, int $late): string
    {
        $days = 90;
        $sort = 'pozornost';
        $sorts = ['pozornost' => 'Pozornost'];
        $rows = [];
        $score = fn($r) => 0;
        $kokpit = null;
        $tot = ['open' => $open, 'late' => 0, 'unassigned' => 0, 'resolved' => 0, 'created' => 0, 'react' => null, 'revize_late' => $late];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/partner/overview.php';
        return preg_replace('/\s+/', ' ', strip_tags(str_replace('</span>', ' </span>', (string) ob_get_clean())));
    }

    public function testRevisionsAndTicketsDeclineByNumber(): void
    {
        $this->assertStringContainsString('1 revize po termínu', $this->tiles(1, 1));
        $this->assertStringContainsString('1 otevřené hlášení', $this->tiles(1, 1));
        $this->assertStringContainsString('2 revize po termínu', $this->tiles(2, 2));
        $this->assertStringContainsString('2 otevřená hlášení', $this->tiles(2, 2));
        $this->assertStringContainsString('5 revizí po termínu', $this->tiles(5, 5));
        $this->assertStringContainsString('0 revizí po termínu', $this->tiles(0, 0));
        $this->assertStringContainsString('5 otevřených hlášení', $this->tiles(5, 5));
    }
}
