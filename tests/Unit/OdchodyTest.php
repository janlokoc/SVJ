<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Registrace: kontakt „Ozvěte se mi“, anonymní „Co Vás zastavilo?“, chyby formuláře a vstupy do ukázky (app/ext/odchody_lib.php). */
final class OdchodyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        signup_stats_schema();
        pq('DELETE FROM signup_stats');
        pq('DELETE FROM signup_feedback');
        pq("DELETE FROM leads WHERE source = 'web'");
    }

    public function testContactValidation(): void
    {
        $this->assertSame('jana@example.cz', signup_contact_clean(' jana@example.cz '));
        $this->assertSame('+420 777 123 456', signup_contact_clean('+420 777 123 456'));
        $this->assertSame('', signup_contact_clean('zavolejte mi'));
        $this->assertSame('', signup_contact_clean('12345'));
    }

    public function testLeadGoesToSalesAndMail(): void
    {
        $prev = pset('contact_email');
        pset_save('contact_email', 'provoz@example.cz');
        $this->assertNotSame('', signup_lead_save('Jana', 'nic', '', ''), 'bez kontaktu se neuloží');
        $this->assertSame('', signup_lead_save('Jana Testová', 'jana@example.cz', 'SVJ Testovací 1', 'Jak funguje hlasování?'));
        $l = pq("SELECT * FROM leads WHERE source = 'web' ORDER BY id DESC LIMIT 1")->fetch();
        $this->assertSame('SVJ Testovací 1', $l['house']);
        $this->assertSame('Jana Testová · jana@example.cz', $l['contact']);
        $this->assertSame('kontakt', $l['stage']);
        $this->assertStringContainsString('Jak funguje hlasování?', $l['note']);
        $this->assertSame(1, signup_stats_summary(7)['leads']);
        $all = $this->mails();
        $mail = end($all) ?: [];
        pset_save('contact_email', $prev);
        $this->assertSame('provoz@example.cz', $mail['to'] ?? $mail[0] ?? '');
        $this->assertStringContainsString('Nový kontakt z registrace', mb_decode_mimeheader((string) ($mail['subject'] ?? $mail[1] ?? '')));
    }

    public function testOldUnansweredLeadsDeletedAfterTwoYears(): void
    {
        signup_lead_save('', 'stary@example.cz', '', '');
        signup_lead_save('', 'zakaznik@example.cz', '', '');
        pq("UPDATE leads SET created_at = '2020-01-01 10:00:00' WHERE source = 'web'");
        pq("UPDATE leads SET stage = 'zaplaceno' WHERE contact = 'zakaznik@example.cz'");
        signup_leads_cleanup();
        $left = pq("SELECT contact FROM leads WHERE source = 'web'")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['zakaznik@example.cz'], $left, 'zákazník zůstává, nevyřízený kontakt se smaže');
        $this->assertStringContainsString('nejdéle 2 roky', PLATFORM_PRIVACY);
    }

    public function testLeadDailyCap(): void
    {
        for ($i = 0; $i < SIGNUP_LEADS_PER_DAY; $i++) {
            signup_lead_save('', 'x' . $i . '@example.cz', '', '');
        }
        $this->assertNotSame('', signup_lead_save('', 'navic@example.cz', '', ''));
    }

    public function testFeedbackErrorsAndDemoInSummary(): void
    {
        $this->assertFalse(signup_feedback_save('neznamy'));
        $this->assertTrue(signup_feedback_save('vybor', '  Musím   to probrat na schůzi  '));
        $this->assertTrue(signup_feedback_save('vybor'));
        $this->assertTrue(signup_feedback_save('divam'));
        signup_stat('chyba:heslo');
        signup_stat('chyba:heslo');
        signup_stat('chyba:ico');
        signup_stat('demo:admin');
        signup_stat('demo:host');
        signup_stat('demo:admin', date('Y-m-d', strtotime('-40 day')));
        signup_stat('ukazka:admin');   // staré počítadlo i s roboty se do součtů nebere
        $o = signup_stats_summary(30);
        $this->assertSame(['vybor', 'divam'], array_keys($o['reasons']));
        $this->assertSame(2, $o['reasons']['vybor']['n']);
        $this->assertSame('Musím to probrat na schůzi', $o['texts'][0]['text']);
        $this->assertSame(['heslo', 'ico'], array_keys($o['errors']));
        $this->assertSame(2, $o['demo_total']);
        $this->assertSame(3, signup_stats_summary(0)['demo_total']);

        $days = 30;
        $v = visits_summary(30);
        $f = visits_funnel(30);
        $h = house_visits_summary(30);
        visit_record('/', 'přímo');
        $v = visits_summary(30);
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/navstevnost/console.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Co se kolem registrace děje', $html);
        $this->assertStringContainsString('Musím se domluvit s výborem 2×', $html);
        $this->assertStringContainsString('Slabé heslo 2×', $html);
        $this->assertStringContainsString('Jen lidé, od ' . cz_date(SIGNUP_DEMO_SINCE), $html);
        $this->assertStringContainsString('Musím to probrat na schůzi', $html);
    }

    public function testWiredIntoSignupAndDemo(): void
    {
        $root = dirname(__DIR__, 2);
        $site = (string) file_get_contents($root . '/app/platform_site.php');
        foreach (["'/registrace/kontakt'", "'/registrace/proc'", "signup_stat('chyba:heslo')", "signup_stat('chyba:ico')"] as $needle) {
            $this->assertStringContainsString($needle, $site);
        }
        $this->assertStringNotContainsString("signup_stat('ukazka:", (string) file_get_contents($root . '/index.php'));
        $view = (string) file_get_contents($root . '/app/views/platform/signup.php');
        $this->assertStringContainsString('id="ozveme-se"', $view);
        $this->assertStringNotContainsString('signup-help-demo', $view);   // dlaždice ukázky v registraci zrušena 12/2026
        // Rozcestník místo rozbalovacích šipek (přání provozovatele 12/2026): žádné <details>, dlaždice vedou na panely.
        $this->assertStringNotContainsString('<details', $view);
        $this->assertStringContainsString('href="#ozveme-se"', $view);
        $this->assertStringContainsString('href="#proc"', $view);
        $this->assertStringContainsString('id="proc"', $view);
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString('.signup-panel:target', $css);
        // Ostatní rozbalovací části: žádné trojúhelníky, kolečko +/−.
        $this->assertStringContainsString('> summary::-webkit-details-marker { display: none; }', $css);
        // „Skrýt“ musí mít stejnou přednost jako „Zobrazit“ (obě se :not(.btn)) – jinak po otevření zůstalo „Zobrazit“ (chyba 12/2026).
        $this->assertMatchesRegularExpression('~summary:not\(\.btn\)::after \{\s*content: "Zobrazit"~', $css);
        $this->assertStringContainsString('details[open]:not(.nav-more details)) > summary:not(.btn)::after { content: "Skrýt"; }', $css);
        $this->assertStringContainsString('content: "Zobrazit"', $css);
        $this->assertStringNotContainsString('content: "▾"', $css);
    }
}
