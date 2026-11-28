<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Blok A – skupiny příjemců (app/ext/komunikace_lib.php): vchod, patro, výbor, vlastní skupiny jednotek, počty příjemců,
 * odeslání hromadné zprávy jen části domu a záznam, komu odešla. Edice Zdarma nabízí jen vlastníky / všechny.
 */
final class CommGroupsTest extends TestCase
{
    private array $users = [];
    private array $units = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            q('DELETE FROM users WHERE id = ?', [$id]);
        }
        foreach ($this->units as $id) {
            q('DELETE FROM units WHERE id = ?', [$id]);
        }
        rcpt_ready();
        q('DELETE FROM rcpt_groups');
    }
    private function unit(string $entrance, string $number, string $floor): int
    {
        q('INSERT INTO units (entrance, number, floor) VALUES (?,?,?)', [$entrance, $number, $floor]);
        return $this->units[] = (int) db()->lastInsertId();
    }
    private function person(string $name, int $unitId = 0, string $kind = 'owner', int $notify = 1, string $position = '', string $role = 'resident'): int
    {
        q('INSERT INTO users (email, name, password_hash, role, kind, active, email_notify, position) VALUES (?,?,?,?,?,1,?,?)',
            ['komunikace-' . bin2hex(random_bytes(4)) . '@example.cz', $name, 'x', $role, $kind, $notify, $position]);
        $id = $this->users[] = (int) db()->lastInsertId();
        if ($unitId) {
            q('INSERT INTO user_units (user_id, unit_id) VALUES (?,?)', [$id, $unitId]);
        }
        return $id;
    }
    private static function ids(array $rows): array
    {
        $ids = array_map(fn($r) => (int) $r['id'], $rows);
        sort($ids);
        return $ids;
    }

    public function testFloorLabels(): void
    {
        $this->assertSame('3. patro', rcpt_floor_label('3'));
        $this->assertSame('přízemí', rcpt_floor_label('0'));
        $this->assertSame('1. podzemní podlaží', rcpt_floor_label('-1'));
        $this->assertSame('mezonet', rcpt_floor_label(' mezonet '));
    }

    public function testEntranceAndFloorFilters(): void
    {
        $q1 = $this->unit('Q', '1', '9');
        $q2 = $this->unit('Q', '2', '9');
        $jana = $this->person('Jana Nováková', $q1);
        $petr = $this->person('Petr Svoboda', $q1, 'tenant');
        $this->person('Eva Malá', $q2, 'owner', 0);   // má vypnuté zasílání

        $places = rcpt_places();
        $this->assertArrayHasKey('vchod:Q', $places['Vchod']);
        $this->assertSame('Vchod Q', $places['Vchod']['vchod:Q']);
        $this->assertSame('9. patro', $places['Patro']['patro:9']);

        $this->assertSame([$jana], self::ids(rcpt_users('owners', 'vchod:Q')), 'vlastníci ze vchodu Q se zapnutým zasíláním');
        $this->assertSame([$jana, $petr], self::ids(rcpt_users('all', 'vchod:Q')), 'všichni obyvatelé vchodu Q včetně nájemníka');
        $this->assertSame([$jana, $petr], self::ids(rcpt_users('all', 'patro:9')));
        $this->assertNotContains($jana, self::ids(rcpt_users('owners', 'vchod:A')), 'jiný vchod');
        $counts = rcpt_counts();
        $this->assertSame(1, $counts['owners|vchod:Q']);
        $this->assertSame(2, $counts['all|patro:9']);
        $this->assertSame(count(mail_recipients('owners')), $counts['owners|'], 'celý dům = dosavadní výběr');
        $this->assertSame('Vlastníci – vchod Q', rcpt_label('owners', 'vchod:Q'));
        $this->assertSame('Všichni obyvatelé – 9. patro', rcpt_label('all', 'patro:9'));
    }

    public function testCommitteeIsAdminsAndBoardPositions(): void
    {
        $member = $this->person('Jana Nováková', 0, 'owner', 1, 'clen_vyboru');
        $auditor = $this->person('Karel Dvořák', 0, 'owner', 1, 'predseda_kk');
        $manager = $this->person('Pavla Horáková', 0, 'tenant', 1, '', 'admin');
        $ids = self::ids(rcpt_users('committee', ''));
        $this->assertContains($member, $ids);
        $this->assertContains($manager, $ids, 'správce webu patří k výboru, i když není vlastník');
        $this->assertNotContains($auditor, $ids, 'kontrolní komise není výbor');
        $this->assertSame(['committee', ''], rcpt_normalize('committee', 'vchod:A'), 'výbor se dál nedělí podle vchodu');
        $this->assertSame('Výbor', rcpt_label('committee', ''));
    }

    public function testNormalizeRejectsUnknownValues(): void
    {
        $this->assertSame(['owners', ''], rcpt_normalize('nikdo', ''));
        $this->assertSame(['all', ''], rcpt_normalize('all', 'vchod:NEEXISTUJE'));
        $this->assertSame(['all', ''], rcpt_normalize('all', 'skupina:999999'));
        $this->assertSame(['owners', ''], rcpt_normalize('owners', "patro:1' OR 1=1"));
    }

    public function testCustomGroupValidationAndRecipients(): void
    {
        $g1 = $this->unit('Q', 'G1', '');
        $g2 = $this->unit('Q', 'G2', '');
        $jana = $this->person('Jana Nováková', $g1);
        $this->person('Petr Svoboda', $g2, 'tenant');

        [, $errors] = rcpt_group_save(0, '', [$g1]);
        $this->assertContains('Vyplňte název skupiny (nejvýše 60 znaků).', $errors);
        [, $errors] = rcpt_group_save(0, 'Garáže', [999999]);
        $this->assertContains('Vyberte alespoň jednu jednotku.', $errors, 'neexistující jednotka se nepočítá');

        [$id, $errors] = rcpt_group_save(0, '  Garáže ', [$g1, $g2, $g2]);
        $this->assertSame([], $errors);
        $this->assertSame('Garáže', rcpt_group($id)['name']);
        $this->assertSame([$g1, $g2], rcpt_group($id)['units']);
        [, $errors] = rcpt_group_save(0, 'garáže', [$g1]);
        $this->assertContains('Skupina s tímto názvem už existuje.', $errors);

        $this->assertSame('Garáže', rcpt_places()['Vlastní skupina']['skupina:' . $id]);
        $this->assertSame([$jana], self::ids(rcpt_users('owners', 'skupina:' . $id)));
        $this->assertCount(2, rcpt_users('all', 'skupina:' . $id));
        $this->assertSame('Vlastníci – skupina „Garáže“', rcpt_label('owners', 'skupina:' . $id));

        rcpt_group_delete($id);
        $this->assertNull(rcpt_group($id));
        $this->assertSame(['owners', ''], rcpt_normalize('owners', 'skupina:' . $id), 'smazaná skupina už nejde vybrat');
    }

    public function testMailingGoesOnlyToChosenPartAndRemembersIt(): void
    {
        $q1 = $this->unit('Q', '7', '9');
        $jana = $this->person('Jana Nováková', $q1);
        $admin = $this->loginAs('admin');
        $res = mailing_deliver(['subject' => 'Odstávka vody ve vchodu Q', 'body' => 'Ve středu od 8 do 12 hodin nepoteče voda.', 'audience' => 'owners', 'scope' => 'vchod:Q'], (int) $admin['id']);

        $this->assertSame(1, $res['sent']);
        $mails = $this->mails();
        $this->assertCount(1, $mails);
        $this->assertSame(one('SELECT email FROM users WHERE id = ?', [$jana])['email'], $mails[0]['to']);
        $m = one('SELECT * FROM mailings WHERE id = ?', [$res['id']]);
        $this->assertSame('owners', $m['audience'], 'sloupec audience zůstává owners/all');
        $this->assertSame('Vlastníci – vchod Q', rcpt_mailing_label($m));
        $this->assertSame(1, (int) val('SELECT COUNT(*) FROM mailing_recipients WHERE mailing_id = ?', [$res['id']]));

        $whole = mailing_deliver(['subject' => 'Pro celý dům', 'body' => 'Text.', 'audience' => 'all', 'scope' => ''], (int) $admin['id']);
        $this->assertSame('Všichni obyvatelé', rcpt_mailing_label(one('SELECT * FROM mailings WHERE id = ?', [$whole['id']])), 'celý dům bez zvláštního záznamu');
        $this->assertFalse(val('SELECT 1 FROM mailing_scope WHERE mailing_id = ?', [$whole['id']]));
    }

    public function testCommitteeMailingStoredAsAll(): void
    {
        $this->person('Jana Nováková', 0, 'owner', 1, 'predseda');
        $admin = $this->loginAs('admin');
        $res = mailing_deliver(['subject' => 'Jednání výboru', 'body' => 'Sejdeme se ve čtvrtek.', 'audience' => 'committee', 'scope' => 'vchod:A'], (int) $admin['id']);
        $m = one('SELECT * FROM mailings WHERE id = ?', [$res['id']]);
        $this->assertSame('all', $m['audience']);
        $this->assertSame('Výbor', rcpt_mailing_label($m));
        $this->assertSame(count(rcpt_users('committee', '')), $res['sent']);
    }

    public function testRecipientPickerShowsCountsAndConfirm(): void
    {
        $this->loginAs('admin');
        $rcptWho = 'owners';
        $rcptWhere = '';
        $rcptCounts = rcpt_counts();
        $rcptWhoSelect = true;
        ob_start();
        require dirname(__DIR__, 2) . '/app/views/ext/komunikace/_recipients.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-rcpt-pick', $html);
        $this->assertStringContainsString('<option value="committee"', $html);
        $this->assertStringContainsString('<optgroup label="Vchod">', $html);
        $this->assertStringContainsString('Zpráva odejde <strong data-rcpt-count>' . $rcptCounts['owners|'] . ' příjemc', $html);
        $form = (string) file_get_contents(dirname(__DIR__, 2) . '/app/views/admin/mailing_form.php');
        $this->assertStringContainsString('data-rcpt-confirm', $form, 'před odesláním potvrzení s počtem příjemců');
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/app.js');
        $this->assertStringContainsString("hasAttribute('data-rcpt-confirm')", $js);
    }

    public function testSmsCanBeLimitedToPartOfHouse(): void
    {
        $q1 = $this->unit('Q', '8', '9');
        $jana = $this->person('Jana Nováková', $q1);
        q('UPDATE users SET phone = ? WHERE id = ?', ['+420 777 123 456', $jana]);
        $this->person('Petr Svoboda', 0);
        [$ok] = sms_owner_recipients(rcpt_user_ids('owners', 'vchod:Q'));
        $this->assertSame([$jana], array_column($ok, 'id'));
        $this->assertNull(rcpt_user_ids('owners', ''), 'celý dům = bez omezení');
    }

    public function testPlanFeatureAndRoute(): void
    {
        $this->assertSame('standard', PLAN_FEATURES['skupiny'][0]);
        $this->assertSame('skupiny', plan_feature_for('/admin/skupiny-prijemcu'));
        $this->assertSame('skupiny', plan_feature_for('/admin/skupiny-prijemcu/3'));
        $this->assertArrayHasKey('/admin/skupiny-prijemcu', $GLOBALS['EXT_ADMIN_NAV']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFreeEditionKeepsOwnersOrEveryone(): void
    {
        pq("UPDATE tenants SET billing = 1, plan = 'free', paid_until = '', trial_ends = '' WHERE slug = 'dum'");
        $this->assertFalse(rcpt_on());
        $this->assertSame(['' => ['' => 'Celý dům']], rcpt_places());
        $this->assertSame(['owners', ''], rcpt_normalize('committee', ''));
        $this->assertSame(['all', ''], rcpt_normalize('all', 'vchod:A'));
        $this->assertArrayNotHasKey('committee|', rcpt_counts());
    }
}
