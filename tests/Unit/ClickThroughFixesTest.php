<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Chyby nalezené ručním proklikáním 12/2026: oznámení hlasování bez varování, kolize rezervace beze jména, potvrzení revize bez názvu. */
final class ClickThroughFixesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testResidentLearnsWhoHoldsTheSpace(): void
    {
        $c = ['res_date' => '2026-12-11', 'time_from' => '15:00', 'time_to' => '19:00', 'author_name' => 'Tomáš Dvořák', 'author_units' => '12A/3', 'user_id' => 1];
        $resident = reservation_conflict_text($c, false);
        $this->assertStringContainsString('11. 12. 2026 15:00–19:00', $resident);
        $this->assertStringContainsString('Tomáš Dvořák', $resident);
        $this->assertStringEndsWith('Zvolte jiný čas.', $resident);
        $this->assertStringNotContainsString('upravte či zrušte', $resident, 'cizí rezervaci obyvatel neupraví');
        $this->assertStringContainsString('upravte či zrušte', reservation_conflict_text($c));
        $this->assertStringContainsString('reservation_conflict_text($firstHit, false)', (string) file_get_contents(self::ROOT . '/app/routes_extra.php'));
    }

    public function testVotingAnnouncementWarnsAboutUnitsWithoutEmail(): void
    {
        $route = (string) file_get_contents(self::ROOT . '/app/routes_admin.php');
        $this->assertStringContainsString("\$pollMissing = ['id' => \$vid, 'missing' => rcpt_units_without_email('owners', '')];", $route);
        $this->loginAs('admin');
        $data = ['title' => 'Nová zpráva e-mailem', 'm' => ['subject' => 'Hlasování', 'body' => 'Text', 'audience' => 'owners', 'scope' => '', 'run_at' => ''], 'errors' => [], 'notice' => null,
            'aiInvite' => '', 'invite' => null, 'nonce' => 'abc', 'counts' => [], 'rcptCounts' => rcpt_counts(), 'optedOut' => 0];
        $missing = [all_units()[0]];
        $html = $this->view('admin/mailing_form', $data + ['pollMissing' => ['id' => 7, 'missing' => $missing]]);
        $this->assertStringContainsString('id="bez-emailu"', $html);
        $this->assertStringContainsString(e(rcpt_no_email_text($missing)), $html);
        $this->assertStringContainsString('vytiskněte hlasovací lístek', $html);
        $this->assertStringContainsString(e(url('/admin/hlasovani/7/vysledky')), $html);
        $this->assertStringNotContainsString('id="bez-emailu"', $this->view('admin/mailing_form', $data + ['pollMissing' => ['id' => 7, 'missing' => []]]), 'e-mail má každá jednotka');
        $this->assertStringNotContainsString('id="bez-emailu"', $this->view('admin/mailing_form', $data + ['pollMissing' => null]));
    }

    private function view(string $view, array $data): string
    {
        $GLOBALS['PATH'] = '/admin/zpravy/nova';
        ob_start();
        extract($data);
        require self::ROOT . '/app/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    public function testRevisionConfirmNamesTheRevision(): void
    {
        $this->assertStringContainsString('data-confirm-name="<?= e((string) ($r[\'title\']', (string) file_get_contents(self::ROOT . '/app/views/admin/crud_list.php'));
        $js = (string) file_get_contents(self::ROOT . '/assets/app.js');
        $this->assertStringContainsString('dataset.confirmName', $js);
        $this->assertStringContainsString("'Zapsat provedení' + what + ' ke dni '", $js);
    }
}
