<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Ochrana registrace: nejvýš tři weby z jedné adresy a celkový denní strop (app/ext/registrace_limit_lib.php). */
final class SignupLimitTest extends TestCase
{
    private const KEYS = ['signup_daily_cap', 'signup_cap_alert', 'contact_email'];
    private array $old = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            $this->old[$k] = pset($k);
        }
        pq('DELETE FROM signups');
        pset_save('signup_cap_alert', '');
        pset_save('contact_email', 'provoz@example.test');
        pset('__reset');
    }

    protected function tearDown(): void
    {
        pq('DELETE FROM signups');
        foreach ($this->old as $k => $v) {
            pset_save($k, $v);
        }
        pset('__reset');
        parent::tearDown();
    }

    public function testThreeSitesPerAddressInOneDay(): void
    {
        $now = strtotime('2026-12-22 10:00:00');
        foreach ([1, 2, 3] as $i) {
            $this->assertNull(signup_limit_problem('192.0.2.10', $now));
            signup_record('192.0.2.10', $now);
        }
        $p = signup_limit_problem('192.0.2.10', $now);
        $this->assertSame('chyba:limit', $p[0]);
        $this->assertStringContainsString('už dnes vznikly tři weby', $p[1]);
        $this->assertNull(signup_limit_problem('192.0.2.11', $now), 'Jiná adresa limitem této adresy netrpí.');
        $this->assertNull(signup_limit_problem('192.0.2.10', $now + 86401), 'Po 24 hodinách se limit uvolní.');
    }

    public function testOverallDailyCapStopsRotatingAddressesAndAlertsOnce(): void
    {
        pset_save('signup_daily_cap', '5');
        pset('__reset');
        $now = strtotime('2026-12-22 10:00:00');
        for ($i = 1; $i <= 5; $i++) {
            $this->assertNull(signup_limit_problem('198.51.100.' . $i, $now));
            signup_record('198.51.100.' . $i, $now);
        }
        $before = count($this->mails());
        $p = signup_limit_problem('203.0.113.7', $now);
        $this->assertSame('chyba:strop', $p[0]);
        $this->assertStringContainsString('pozastavili', $p[1]);
        $this->assertTrue(signup_cap_reached($now));
        $mails = $this->mails();
        $this->assertCount($before + 1, $mails);
        $this->assertSame('provoz@example.test', end($mails)['to']);
        $this->assertStringContainsString('strop', quoted_printable_decode((string) end($mails)['body']));
        signup_limit_problem('203.0.113.8', $now + 60);
        $this->assertCount($before + 1, $this->mails(), 'E-mail o stropu jde jen jednou za den.');
        $this->assertNull(signup_limit_problem('203.0.113.7', $now + 86401));
        $this->assertFalse(signup_cap_reached($now + 86401));
    }

    public function testCapZeroMeansNoOverallLimit(): void
    {
        pset_save('signup_daily_cap', '0');
        pset('__reset');
        $now = strtotime('2026-12-22 10:00:00');
        for ($i = 1; $i <= 40; $i++) {
            signup_record('198.51.100.' . $i, $now);
        }
        $this->assertNull(signup_limit_problem('203.0.113.7', $now));
        $this->assertFalse(signup_cap_reached($now));
    }

    public function testRegistrationUsesTheLimitAndSettingIsInConsole(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        $this->assertStringContainsString('signup_limit_problem()', $site);
        $this->assertSame(2, substr_count($site, 'signup_record();'), 'Započítá se založení webu i žádost o přípravu.');
        $this->assertStringNotContainsString('INSERT INTO signups', $site);
        $this->assertSame('30', PLATFORM_DEFAULTS['signup_daily_cap']);
        $this->assertContains('signup_daily_cap', CONSOLE_SETTINGS_PARTS['sluzba'][3]);
        $this->assertStringContainsString('name="signup_daily_cap"', (string) file_get_contents($root . '/app/views/platform/settings.php'));
        [$in, $errors] = platform_settings_check(['signup_daily_cap' => 'abc'] + array_map(fn($k) => pset($k), array_combine(array_keys(PLATFORM_DEFAULTS), array_keys(PLATFORM_DEFAULTS))));
        $this->assertArrayHasKey('signup_daily_cap', $errors);
    }
}
