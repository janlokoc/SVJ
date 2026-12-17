<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Cesty k webu (12/2026): dům se hledá jen jednou, ukázka jen v Premium s vlastníkem i nájemníkem,
 * žádost správcovské firmy o partnerský účet (schvaluje provozovatel) a zpráva výboru pro obyvatele mimo výbor.
 */
final class CestyKWebuTest extends TestCase
{
    private static function view(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    public function testPartnerRequestValidationApproveAndReject(): void
    {
        $email = 'firma-' . bin2hex(random_bytes(3)) . '@example.invalid';
        $this->assertContains('Vyplňte název firmy.', partner_request_add(['company' => '', 'contact' => 'Jana Nová', 'email' => $email]));
        $this->assertNotEmpty(partner_request_add(['company' => 'Správa s.r.o.', 'ico' => '123', 'contact' => 'Jana Nová', 'email' => $email]));
        $this->assertNotEmpty(partner_request_add(['company' => 'Správa s.r.o.', 'contact' => 'Jana Nová', 'email' => 'nesmysl']));
        $this->assertSame([], partner_request_add(['company' => 'Správa <b>domů</b> s.r.o.', 'contact' => 'Jana Nová', 'email' => $email, 'houses' => '12']));
        $open = array_values(array_filter(partner_requests_open(), fn($r) => $r['email'] === $email));
        $this->assertCount(1, $open);
        $this->assertSame(12, (int) $open[0]['houses']);
        $this->assertGreaterThanOrEqual(1, console_counts()['partner_req']);

        [$pid, $link] = partner_request_approve((int) $open[0]['id']);
        $this->assertStringContainsString('/partner/pozvanka/', $link);
        $this->assertSame('Správa <b>domů</b> s.r.o.', partner_row($pid)['name']);
        $this->assertSame('owner', pq('SELECT role FROM partner_users WHERE email = ?', [$email])->fetchColumn());
        $this->assertNull(partner_request_approve((int) $open[0]['id']), 'vyřízenou žádost nejde schválit podruhé');
        // E-mail, který už účet má: formulář to neprozradí, ale schválit takovou žádost nejde.
        $this->assertSame([], partner_request_add(['company' => 'Jiná s.r.o.', 'contact' => 'X Y', 'email' => $email]));
        $dup = (int) pq("SELECT id FROM partner_requests WHERE email = ? AND status = 'new'", [$email])->fetchColumn();
        $this->assertNull(partner_request_approve($dup));
        partner_request_reject($dup);

        $email2 = 'firma2-' . bin2hex(random_bytes(3)) . '@example.invalid';
        $this->assertSame([], partner_request_add(['company' => 'Druhá s.r.o.', 'contact' => 'Petr Malý', 'email' => $email2]));
        $id2 = (int) pq('SELECT id FROM partner_requests WHERE email = ?', [$email2])->fetchColumn();
        $this->assertTrue(partner_request_reject($id2));
        $this->assertFalse(partner_request_reject($id2));
        $this->assertNull(partner_request_approve($id2));
    }

    public function testManagersPagesUseRequestFormInsteadOfMail(): void
    {
        foreach (['app/views/platform/for_managers.php', 'app/views/partner/layout.php'] as $f) {
            $this->assertStringNotContainsString('mailto:', self::view($f), $f);
            $this->assertStringContainsString("/pro-spravce/ucet", self::view($f), $f);
        }
        $this->assertStringContainsString("platform_url('/pro-spravce')", self::view('app/views/partner/layout.php'), 'z ukázky portálu zpět na stránku pro firmy');
        $this->assertStringContainsString('Jsem ze správcovské firmy', self::view('app/views/platform/login_sites.php'));
        $this->assertStringContainsString("'/partneri#zadosti'", self::view('app/ext/konzole_kokpit_lib.php'));
    }

    public function testDemoIsPremiumOnlyWithOwnerAndTenant(): void
    {
        $this->assertStringNotContainsString('/demo-edice', self::view('app/views/layout.php'));
        $this->assertStringNotContainsString('/demo-edice', self::view('app/views/demo_login.php'));
        $this->assertStringNotContainsString("'/demo-edice'", self::view('index.php'));
        $this->assertStringContainsString("unset(\$_SESSION['demo_edition'])", self::view('index.php'));
        $this->assertStringContainsString("'tenant' => ['Nájemník'", self::view('app/views/demo_login.php'));
        // Lišta ukázky: „Dívat se jako“ je rozbalovací seznam (12/2026), mezi volbami je nájemník.
        $layout = self::view('app/views/layout.php');
        $this->assertStringContainsString('<select id="demo-as" name="jako" data-autosubmit>', $layout);
        $this->assertStringContainsString("'tenant' => 'nájemník'", $layout);
        // Ukázka neukazuje upozornění skutečného účtu (dvoufázové ověření, Co je nového).
        $dash = self::view('app/views/admin/dashboard.php');
        $this->assertStringContainsString("!empty(\$_SESSION['partner']) || !empty(\$GLOBALS['DEMO'])", $dash);
        $this->assertStringContainsString("empty(\$GLOBALS['DEMO']) &&", $dash);
    }

    public function testFoundHouseIsPassedToSignup(): void
    {
        $js = self::view('assets/app.js');
        $this->assertStringContainsString("['/registrace', '/registrace/pro-vybor'].includes(u.pathname)", $js);
        $this->assertStringContainsString("u.searchParams.set('ico', ico)", $js);
        $this->assertStringContainsString("\$_SESSION['demo_house']['ico']", self::view('app/views/layout.php'), 'ukázka předá dům do registrace');
        $this->assertStringContainsString('Najít v rejstříku', self::view('app/views/platform/_ares.php'));
        $this->assertStringContainsString('Web začne v edici Zdarma', self::view('app/views/platform/landing.php'));
    }

    public function testResidentOutsideCommitteeGetsMessageForCommittee(): void
    {
        $this->assertStringContainsString("url('/registrace/pro-vybor')", self::view('app/views/platform/signup.php'));
        $this->assertStringContainsString("url('/registrace/pro-vybor')", self::view('app/views/platform/landing.php'));
        $site = self::view('app/platform_site.php');
        $this->assertStringContainsString("if (post('proc') === 'vybor')", $site);
        $this->assertStringContainsString("signup_stat('vybor:zprava')", $site);
        $v = self::view('app/views/platform/for_committee.php');
        $this->assertStringContainsString('data-copy="<?= e($text) ?>"', $v);
        // Leták pro výbor zrušen 12/2026 (výboru se posílá odkaz e-mailem).
        $this->assertStringNotContainsString('leaflet', $v);
        $this->assertStringNotContainsString('letak', $site);
    }

    /** Panel Vzhled webu: každá skupina na vlastním řádku (popisek + volby), ne rozsypaná mřížka. */
    public function testAppearancePanelRowsPerGroup(): void
    {
        $css = self::view('assets/style.css');
        $this->assertStringContainsString('.theme-menu > .theme-switches > .theme-switch { display: flex;', $css);
        $this->assertStringNotContainsString('.theme-menu > .theme-switches > .theme-switch { display: contents; }', $css);
    }

    /** Na konci registrace už není dlaždice „Vyzkoušet ukázku“ – do ukázky se chodí z úvodu a z menu (rozhodnutí provozovatele 12/2026). */
    public function testSignupHasNoDemoTile(): void
    {
        $this->assertStringNotContainsString('signup-help-demo', self::view('app/views/platform/signup.php'));
    }

    /** Nájemníkovi úvod nenabízí „Hlasování čeká na Váš hlas“ – hlasovat může jen vlastník (chyba nalezená v ukázce 12/2026). */
    public function testTenantHomeDoesNotAskForVote(): void
    {
        $this->assertStringContainsString("feature_on('hlasovani') && \$units && (user()['kind'] ?? 'owner') !== 'tenant'", self::view('app/routes_public.php'));
    }

    /**
     * Menu administrace (17. 12. 2026): všechny oblasti rozbalené; klepnutí na rozbalenou ji sbalí, na sbalenou ji rozbalí
     * a otevře její první stránku. Sbalené si prohlížeč pamatuje, oblast, ve které správce je, zůstává rozbalená.
     */
    public function testAdminAreasOpenAndToggle(): void
    {
        $layout = self::view('app/views/layout.php');
        $this->assertStringContainsString('admin-area-<?= e($ak) ?>" open data-area="<?= e($ak) ?>" data-area-href="<?= e(url($areaFirst($ak))) ?>"', $layout);
        $js = self::view('assets/app.js');
        $this->assertStringContainsString("if (d.open) { closed = [...closed.filter((x) => x !== k), k]; store(); return; }", $js, 'rozbalená oblast se klepnutím sbalí');
        $this->assertStringContainsString("e.preventDefault(); d.open = true; closed = closed.filter((x) => x !== k); store();\n    location.href = d.dataset.areaHref;", $js, 'sbalená se rozbalí a otevře první stránku');
        $this->assertStringContainsString("if (d.hasAttribute('data-area-current')) { closed = closed.filter((x) => x !== k); return; }", $js, 'aktuální oblast zůstává rozbalená');
    }
}
