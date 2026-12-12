<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Revize domu pro vlastníky: zapíná výbor, obyvatel vidí jen název a data (12/2026, část návrhu 36). */
final class RevizeDomuTest extends TestCase
{
    private array $ids = [];

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) {
            q('DELETE FROM maintenance WHERE id = ?', [$id]);
        }
        q("DELETE FROM settings WHERE `key` = 'revize_public'");
        setting('__reset');
        parent::tearDown();
    }

    public function testOffByDefaultAndCommitteeTurnsItOn(): void
    {
        $this->assertFalse(revdom_on(), 'výchozí stav je vypnuto');
        $this->assertFalse(($GLOBALS['EXT_RESIDENT_NAV']['/revize-domu'][1])());
        revdom_save(true);
        $this->assertTrue(revdom_on());
        $this->assertTrue(($GLOBALS['EXT_RESIDENT_NAV']['/revize-domu'][1])());
        revdom_save(false);
        $this->assertFalse(revdom_on());
        $r = (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/routes_revizedomu.php');
        $this->assertStringContainsString('require_login()', $r);
        $this->assertStringContainsString('not_found()', $r);
    }

    public function testResidentSeesTitleAndDatesOnly(): void
    {
        foreach ([['RD test po termínu <b>', '2030-01-10', '2031-01-10'], ['RD test brzy', '2030-06-01', '2031-06-01'], ['RD test ok', '2031-01-01', '2032-01-01'], ['RD test bez', null, null]] as [$title, $last, $next]) {
            q('INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES (?,?,?,?,?,?)', [$title, 'Tajná firma s.r.o.', $last, 12, $next, 'interní poznámka']);
            $this->ids[] = (int) val('SELECT MAX(id) FROM maintenance');
        }
        $rows = array_column(revdom_rows('2031-05-15'), null, 'title');
        $this->assertSame('late', $rows['RD test po termínu <b>']['state']);
        $this->assertSame('soon', $rows['RD test brzy']['state']);
        $this->assertSame('ok', $rows['RD test ok']['state']);
        $this->assertSame('none', $rows['RD test bez']['state']);
        $this->assertSame(['title', 'last', 'next', 'state'], array_keys($rows['RD test ok']), 'dodavatel ani poznámka se obyvateli nepředávají');
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/revizedomu/page.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('RD test po termínu &lt;b&gt;', $html);
        $this->assertStringNotContainsString('Tajná firma', $html);
        $this->assertStringNotContainsString('interní poznámka', $html);
    }
}
