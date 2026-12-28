<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Skutečná dostupnost na stránce Stav služby (app/ext/uptime_lib.php) – čísla z nezávislého měření, bez sítě. */
final class UptimeTest extends TestCase
{
    private const KEYS = ['uptime_data', 'uptime_tried', 'uptime_error', 'status_monitor_url'];
    private array $old = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->old[$k] = pset($k);
            pset_save($k, '');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->old as $k => $v) {
            pset_save($k, $v);
        }
        parent::tearDown();
    }

    private function body(array $monitors): string
    {
        return (string) json_encode(['stat' => 'ok', 'monitors' => $monitors]);
    }

    public function testParse(): void
    {
        $r = uptime_parse($this->body([
            ['friendly_name' => 'Web služby', 'url' => 'https://tajne.example.test/x', 'status' => 2, 'custom_uptime_ranges' => '99.987-100.000', 'custom_uptime_ratio' => '99.950'],
            ['friendly_name' => 'https://adresa.example.test', 'status' => 9, 'custom_uptime_ranges' => '98.1-', 'custom_uptime_ratio' => ''],
            ['friendly_name' => 'Vypnutý', 'status' => 0, 'custom_uptime_ranges' => '0-0', 'custom_uptime_ratio' => '0'],
            ['friendly_name' => '<b>Nový</b>', 'status' => 1],
        ]));
        $this->assertTrue($r['ok']);
        $this->assertCount(3, $r['monitors'], 'pozastavený monitor se nevypisuje');
        $this->assertSame(['name' => 'Web služby', 'state' => 'up', 'month' => 99.987, 'prev' => 100.0, 'd90' => 99.95], $r['monitors'][0]);
        $this->assertSame('Web 2', $r['monitors'][1]['name'], 'adresa se jako název neukáže');
        $this->assertSame('down', $r['monitors'][1]['state']);
        $this->assertNull($r['monitors'][1]['prev']);
        $this->assertNull($r['monitors'][1]['d90']);
        $this->assertSame('Nový', $r['monitors'][2]['name']);
        $this->assertSame('unknown', $r['monitors'][2]['state']);
        $this->assertStringNotContainsString('tajne.example', (string) json_encode($r), 'adresy monitorů se neukládají');

        // Nový monitor: za dobu před založením měření vrací 0 % a pár minut s výpadkem by dalo 0 % za měsíc.
        $now = (int) strtotime('2026-12-06 17:55:00');
        $new = uptime_parse($this->body([
            ['friendly_name' => 'Weby domů', 'status' => 9, 'create_datetime' => $now - 600, 'custom_uptime_ranges' => '0.000-0.000', 'custom_uptime_ratio' => '0.000'],
            ['friendly_name' => 'Týden starý', 'status' => 2, 'create_datetime' => (int) strtotime('2026-12-01 00:00:00') - 7 * 86400 + 86400 * 2, 'custom_uptime_ranges' => '99.9-0.000', 'custom_uptime_ratio' => '99.9'],
            ['friendly_name' => 'Starý', 'status' => 2, 'create_datetime' => $now - 400 * 86400, 'custom_uptime_ranges' => '100-100', 'custom_uptime_ratio' => '100'],
        ]), $now)['monitors'];
        $this->assertSame([0.0, null, null], [$new[0]['month'], $new[0]['prev'], $new[0]['d90']], 'minulý měsíc je celý před založením');
        $this->assertSame($now - 600, $new[0]['since']);
        $this->assertSame([99.9, 0.0, null], [$new[1]['month'], $new[1]['prev'], $new[1]['d90']], 'měsíc zčásti měřený má číslo, 90 dní až po 90 dnech');
        $this->assertArrayNotHasKey('since', $new[2]);
        $this->assertSame(100.0, $new[2]['prev']);

        $bad = uptime_parse('{"stat":"fail","error":{"type":"invalid_parameter","message":"api_key not found."}}');
        $this->assertFalse($bad['ok']);
        $this->assertSame('api_key not found.', $bad['error']);
        $this->assertFalse(uptime_parse('<html>')['ok']);
    }

    /** 28. 12. 2026: měřilo se od 4. 12., ale výpadky se dělily celým měsícem a celými 90 dny, takže 90 dní ukazovalo 99,94 a 99,93 %. */
    public function testPartlyMeasuredPeriodCountsOnlyMeasuredTime(): void
    {
        $now = (int) strtotime('2026-12-28 21:59:00');
        $since = (int) strtotime('2026-12-04 18:53:32');
        $monitor = fn(string $name, int $created, string $ranges, string $ratio) => ['friendly_name' => $name, 'status' => 2,
            'create_datetime' => $created, 'custom_uptime_ranges' => $ranges, 'custom_uptime_ratio' => $ratio];
        $m = uptime_parse($this->body([
            $monitor('Web služby', $since, '99.823-0.000', '99.945'),
            $monitor('Weby domů', $since, '99.781-0.000', '99.932'),
            $monitor('Bez výpadku', $since, '100-0.000', '100'),
            $monitor('Přesně 90 dní', $now - 90 * 86400, '99.9-99.8', '99.7'),
        ]), $now)['monitors'];
        // Veřejná stránka měření tehdy ukazovala 99,795 a 99,747 % od založení monitoru.
        $this->assertEqualsWithDelta(99.795, $m[0]['month'], 0.002);
        $this->assertEqualsWithDelta(99.747, $m[1]['month'], 0.002);
        $this->assertSame([null, null], [$m[0]['prev'], $m[0]['d90']]);
        $this->assertSame([100.0, null], [$m[2]['month'], $m[2]['d90']]);
        $this->assertSame([99.9, 99.8, 99.7], [$m[3]['month'], $m[3]['prev'], $m[3]['d90']]);

        // V lednu je zčásti měřený prosinec „minulý měsíc“ a leden už celý.
        $jan = uptime_parse($this->body([$monitor('Web služby', $since, '99.95-99.841', '99.96')]), (int) strtotime('2027-01-10 12:00:00'))['monitors'][0];
        $this->assertSame(99.95, $jan['month']);
        $this->assertEqualsWithDelta(99.819, $jan['prev'], 0.002);
        $this->assertNull($jan['d90']);
        $this->assertNull(uptime_measured(null, 0, 100, 50));
        $this->assertSame(0.0, uptime_measured(0.0, 0, 100, 50), 'nikdy pod nulu');
    }

    public function testRangesAndFormat(): void
    {
        $now = strtotime('2026-12-04 10:00:00');
        $r = uptime_ranges($now);
        $this->assertSame('2026-12-01 00:00:00', date('Y-m-d H:i:s', $r['month'][0]));
        $this->assertSame($now, $r['month'][1]);
        $this->assertSame('2026-11-01 00:00:00', date('Y-m-d H:i:s', $r['prev'][0]));
        $this->assertSame('2026-11-30 23:59:59', date('Y-m-d H:i:s', $r['prev'][1]));
        $jan = uptime_ranges(strtotime('2027-01-01 00:00:00'));
        $this->assertSame('2026-12-01', date('Y-m-d', $jan['prev'][0]));
        $this->assertGreaterThan($jan['month'][0], $jan['month'][1]);

        $this->assertSame('100 %', uptime_fmt(100.0));
        $this->assertSame('99,99 %', uptime_fmt(99.999), 'nezaokrouhluje se nahoru na 100 %');
        $this->assertSame('99,5 %', uptime_fmt(99.5));
        $this->assertSame('–', uptime_fmt(null));
    }

    public function testRefreshCachesAndSurvivesFailure(): void
    {
        $cfg = ['key' => 'testovaci-klic', 'monitors' => '11-22'];
        $now = strtotime('2026-12-04 10:00:00');
        $calls = [];
        $ok = function (array $p) use (&$calls) {
            $calls[] = $p;
            return $this->body([['friendly_name' => 'Web služby', 'status' => 2, 'custom_uptime_ranges' => '99.9-100', 'custom_uptime_ratio' => '99.95']]);
        };
        $this->assertNull(uptime_current(['key' => '', 'monitors' => ''], $ok, $now), 'bez klíče se nikam nevolá');
        $this->assertSame([], $calls);

        $d = uptime_current($cfg, $ok, $now);
        $this->assertSame('Web služby', $d['monitors'][0]['name']);
        $this->assertSame($now, $d['at']);
        $this->assertSame('11-22', $calls[0]['monitors']);
        $this->assertSame('90', $calls[0]['custom_uptime_ratios']);
        $this->assertMatchesRegularExpression('~^\d+_\d+-\d+_\d+$~', $calls[0]['custom_uptime_ranges']);
        $this->assertStringNotContainsString('testovaci-klic', pset('uptime_data'), 'klíč se neukládá');

        uptime_current($cfg, $ok, $now + 60);
        $this->assertCount(1, $calls, 'čerstvá čísla se znovu nenačítají');

        $fail = function (array $p) use (&$calls) {
            $calls[] = $p;
            return null;
        };
        $later = $now + UPTIME_TTL + 10;
        $d = uptime_current($cfg, $fail, $later);
        $this->assertCount(2, $calls);
        $this->assertSame($now, $d['at'], 'při výpadku měření zůstávají poslední známá čísla');
        $this->assertSame('Měření neodpovědělo.', pset('uptime_error'));
        uptime_current($cfg, $fail, $later + 30);
        $this->assertCount(2, $calls, 'po neúspěchu se hned znovu nezkouší');
        $this->assertNull(uptime_data($now + UPTIME_STALE + 60), 'stará čísla se neukazují');

        $this->assertFalse(uptime_refresh($cfg, fn() => $this->body([['friendly_name' => 'X', 'status' => 0]]), $later + 1000));
        $this->assertStringContainsString('žádný běžící monitor', pset('uptime_error'));
    }

    public function testOutageKeepsLastKnownNumbers(): void
    {
        $cfg = ['key' => 'k', 'monitors' => ''];
        $body = fn(int $status, string $ranges, string $ratio) => fn(array $p) => $this->body([['friendly_name' => 'Weby domů', 'status' => $status, 'custom_uptime_ranges' => $ranges, 'custom_uptime_ratio' => $ratio]]);
        $this->assertTrue(uptime_refresh($cfg, $body(2, '99.9-100', '99.82'), 1000));
        $this->assertTrue(uptime_refresh($cfg, $body(9, '0-0', '0'), 2000), 'při výpadku se obnoví stav');
        $m = uptime_data(2000)['monitors'][0];
        $this->assertSame('down', $m['state']);
        $this->assertEquals([99.9, 100, 99.82], [$m['month'], $m['prev'], $m['d90']], 'procenta zůstanou poslední známá, ne 0 %');
        $this->assertTrue(uptime_refresh($cfg, $body(2, '99.8-100', '99.81'), 3000));
        $this->assertSame(99.81, uptime_data(3000)['monitors'][0]['d90'], 'po obnovení zase čerstvá čísla');
    }

    public function testPageShowsNumbersAndTask(): void
    {
        $view = dirname(__DIR__, 2) . '/app/views/ext/stav/page.php';
        pset_save('status_monitor_url', 'https://stats.example.test/abc');
        ob_start();
        require $view;
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('<table', $html, 'bez klíče jen odkaz');
        $this->assertStringContainsString('https://stats.example.test/abc', $html);

        $todo = operator_todo()['monitor-api'];
        $this->assertFalse($todo['ready']);
        $this->assertStringContainsString('api_key', $todo['missing']);
        $this->assertStringContainsString("'uptimerobot' => ['api_key' => '…'", $todo['config']);
        $this->assertStringContainsString('Read-Only', implode(' ', $todo['steps']));

        // Vykreslení tabulky z uložených čísel (klíč v testech není, proto přímo přes pohled s daty).
        pset_save('uptime_data', (string) json_encode(['at' => time(), 'monitors' => [
            ['name' => 'Web <služby>', 'state' => 'up', 'month' => 99.987, 'prev' => 99.2, 'd90' => null],
            ['name' => 'Weby domů', 'state' => 'down', 'month' => 100.0, 'prev' => null, 'd90' => 100.0],
        ]]));
        $src = (string) file_get_contents($view);
        $src = str_replace("function_exists('uptime_current') ? uptime_current() : null", 'uptime_data()', $src, $n);
        $this->assertSame(1, $n);
        $tmp = tempnam(sys_get_temp_dir(), 'stav') . '.php';
        file_put_contents($tmp, $src);
        try {
            ob_start();
            require $tmp;
            $html = (string) ob_get_clean();
        } finally {
            @unlink($tmp);
        }
        $this->assertStringContainsString('Web &lt;služby&gt;', $html);
        $this->assertStringContainsString('99,98 %', $html);
        $this->assertStringContainsString('99,2 % <small class="muted">(pod cílem)</small>', $html);
        $this->assertStringContainsString('<strong>výpadek</strong>', $html);
        $this->assertStringContainsString('stránce měření', $html);
    }

    public function testDashIsExplainedOnlyWhenTableHasOne(): void
    {
        // 12/2026: věta o pomlčce se vypisovala i pod tabulkou bez jediné pomlčky.
        $full = ['month' => 100.0, 'prev' => 99.9, 'd90' => 99.95];
        $this->assertFalse(uptime_has_gap([$full, $full]));
        $this->assertTrue(uptime_has_gap([$full, ['month' => 100.0, 'prev' => null, 'd90' => 100.0]]));
        $this->assertFalse(uptime_has_gap([]));
        $this->assertStringContainsString("uptime_has_gap(\$uptime['monitors']) ? ' Pomlčka znamená", (string) file_get_contents(__DIR__ . '/../../app/views/ext/stav/page.php'));
    }
}
