<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Oprava: tlačítka edic na ceníku zakládala vždy web Zdarma. Průvodce teď zvolenou edici zná a web dostane její zkoušku. */
final class SignupEditionTest extends TestCase
{
    private function renderStep(int $step, string $edition): string
    {
        $steps = ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'];
        $errors = [];
        $officers = [];
        $s = ['name' => 'SVJ Zkušební 1', 'slug' => 'zkusebni-1', 'address' => '', 'look' => 'les', 'style' => 'klasik', 'person' => '', 'email' => '', 'ico' => ''];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/signup.php';
        return (string) ob_get_clean();
    }

    public function testEditionButtonsCarryChoice(): void
    {
        $root = dirname(__DIR__, 2);
        // Od 12/2026 vzniká každý web v edici Zdarma: tlačítka u edic vedou na registraci bez volby edice.
        foreach (['app/views/platform/_editions.php', 'app/views/platform/landing.php'] as $f) {
            $src = (string) file_get_contents("$root/$f");
            $this->assertStringNotContainsString('?edice=', $src, $f);
            $this->assertStringContainsString("url('/registrace')", $src, $f);
        }
        $site = (string) file_get_contents("$root/app/platform_site.php");
        $this->assertStringContainsString("unset(\$_SESSION['signup_edition']);", $site);
        $this->assertStringNotContainsString("\$_SESSION['signup_edition'] = ", $site, 'odkaz ?edice= ani úzká nabídka edici nezvolí');
    }

    /** Registrace edici vůbec nenabízí (rozhodnutí provozovatele 12/2026): každý web začíná ve Zdarma, zkouška edic je v administraci. */
    public function testWizardOffersNoEditionChoice(): void
    {
        foreach ([1, 2] as $step) {
            $html = $this->renderStep($step, 'premium');
            $this->assertStringNotContainsString('?edice=', $html);
            $this->assertStringNotContainsString('signup-edition', $html);
            $this->assertStringNotContainsString('Vyzkoušet Standard', $html);
            $this->assertStringNotContainsString('zkoušet Premium', $html);
        }
        $this->assertStringContainsString('Založit web zdarma', $this->renderStep(2, ''));
    }

    public function testNewTenantGetsEditionTrial(): void
    {
        $t = ['slug' => 'dum', 'billing' => 1, 'demo' => 0, 'trial_used' => '', 'plan' => '', 'paid_until' => '', 'trial_ends' => ''];
        $this->assertNull(edition_trial_problem($t, 'premium'));
        $this->assertNotNull(edition_trial_problem($t, 'free'));
    }

    public function testDonePageMentionsTrial(): void
    {
        $done = ['name' => 'SVJ Test', 'site' => 'https://test.example', 'go' => '#', 'edition' => 'premium', 'trial_ends' => '2027-01-29'];
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/platform/signup_done.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Edici Premium máte na zkoušku zdarma do 29. 1. 2027', $html);
        $this->assertStringNotContainsString('bez časového omezení', $html);
    }

    /** Oprava: Předplatné psalo u zkoušky vždy „edici Standard“, i když běžela zkouška Premium. */
    public function testBillingTrialNamesActualEdition(): void
    {
        $v = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/billing.php');
        $this->assertStringContainsString('Váš web má edici <?= e(EDITIONS[$edition]) ?> na zkoušku do', $v);
        $this->assertStringNotContainsString('Váš web má edici Standard na zkoušku', $v);
    }

    /** Oprava: konzole u webu na zkoušce Premium psala „edice Premium · Standard na zkoušku“. */
    public function testConsoleTrialDoesNotNameStandard(): void
    {
        $v = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/platform/tenant_form.php');
        $this->assertStringNotContainsString("' · Standard na zkoušku", $v);
        $this->assertStringContainsString("'trial' => ' · na zkoušku do '", $v);
        $root = dirname(__DIR__, 2);
        $this->assertStringNotContainsString("'trial' => 'Standard na zkoušku", (string) file_get_contents($root . '/app/views/platform/dashboard.php'), 'přehled konzole');
        $this->assertStringNotContainsString("=> 'Standard na zkoušku končí", (string) file_get_contents($root . '/app/views/layout.php'), 'pruh v administraci domu');
    }
}
