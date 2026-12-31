<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Stránky, na které vede reklama: hned v záhlaví jde najít vlastní dům a první je to, kvůli čemu návštěvník přišel. */
final class StrankyProReklamuTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        pset_save('signup_open', '1');
    }

    public function testVotingPageStartsWithWhatTheAdPromises(): void
    {
        $keys = array_column(service_area_items('rozhodovani'), 'key');
        $this->assertSame(['shromazdeni', 'hlasovani', 'shromazdeni-online', 'zapis'], array_slice($keys, 0, 4));
        $this->assertSame(count($keys), count(array_unique($keys)));
        foreach (AREA_FIRST as $slug => $first) {
            $this->assertSame([], array_diff($first, array_column(service_area_items($slug), 'key')), $slug . ': klíče existují v katalogu');
        }
        $html = $this->view('ext/oblasti/area', ['slug' => 'rozhodovani', 'area' => SERVICE_AREAS['rozhodovani'], 'items' => service_area_items('rozhodovani'), 'demo' => demo_tenant()]);
        $this->assertHouseSearch($html);
        $this->assertStringContainsString('V edici Zdarma ' . pset_int('lim_free_polls', 0, 100) . ' shromáždění nebo hlasování ročně', $html);
        $this->assertStringContainsString('per rollam', substr($html, 0, (int) strpos($html, 'Co v této části web umí')));
    }

    public function testConsumptionPageHasNoExpiredDeadline(): void
    {
        $html = $this->view('ext/pricing/consumption', ['demo' => demo_tenant()]);
        $this->assertHouseSearch($html);
        $this->assertStringContainsString('do konce února', $html);
        foreach (['Stihnete to do ledna', 'než začne platit', 'do konce roku 2026', 'nejpozději od ledna 2027'] as $old) {
            $this->assertStringNotContainsString($old, $html, 'lhůta, která uplynula 1. 1. 2027');
        }
    }

    public function testClosedSignupHidesSearch(): void
    {
        pset_save('signup_open', '0');
        $html = $this->view('ext/pricing/consumption', ['demo' => null]);
        pset_save('signup_open', '1');
        $this->assertStringNotContainsString('data-try-q', $html);
    }

    private function assertHouseSearch(string $html): void
    {
        $hero = substr($html, 0, (int) strpos($html, '</section>'));
        foreach (['data-try-q', 'data-try-preview', 'data-try-signup'] as $attr) {
            $this->assertSame(1, substr_count($hero, $attr), $attr . ' je v záhlaví právě jednou');
        }
    }

    private function view(string $view, array $vars): string
    {
        extract($vars);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/' . $view . '.php';
        $GLOBALS['PLATFORM_JSONLD'] = [];
        return (string) ob_get_clean();
    }
}
