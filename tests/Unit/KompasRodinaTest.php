<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Kompas – víc rodičů u stejných profilů dětí (app/ext/kompasrodic_lib.php). Smyšlená data. */
final class KompasRodinaTest extends TestCase
{
    private const PW = 'modry-slon-skace-42';
    private int $mama;
    private int $kid;

    protected function setUp(): void
    {
        parent::setUp();
        kompas_exam_schema();
        kompas_pk_schema();
        kompas_family_schema();
        kompas_pdo()->exec('DELETE FROM kompas_accounts');
        $this->mama = (int) kompas_register('mama@example.test', self::PW, self::PW)[0];
        $this->kid = (int) kompas_child_add($this->mama, 'Jenda', 70)[0];
    }

    public function testInvitedParentSharesChildrenAndHasOwnLogin(): void
    {
        [$tok, $err] = kompas_parent_invite($this->mama, $this->mama, ' Tata@Example.test ');
        $this->assertSame('', $err);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $tok);
        $this->assertSame(0, (int) kq('SELECT COUNT(*) FROM kompas_parent_invites WHERE token_hash = ?', [$tok])->fetchColumn(), 'v databázi jen otisk');
        $this->assertSame(['family' => $this->mama, 'email' => 'tata@example.test', 'existing' => null], kompas_parent_invite_find($tok));
        $this->assertCount(1, kompas_parent_invites($this->mama));

        [$tata, $errs] = kompas_parent_join_new($tok, self::PW, self::PW);
        $this->assertSame([], $errs);
        $this->assertSame($tata, kompas_login('tata@example.test', self::PW), 'vlastní přihlášení');
        $this->assertSame($this->mama, kompas_family_id($tata));
        $this->assertSame($this->mama, kompas_family_id($this->mama));
        $this->assertSame(['Jenda'], array_column(kompas_children(kompas_family_id($tata)), 'name'), 'vidí stejné dítě');
        $this->assertSame(['mama@example.test', 'tata@example.test'], array_column(kompas_parents($this->mama), 'email'));
        $this->assertSame([], kompas_parent_invites($this->mama), 'pozvánka se spotřebovala');
        $this->assertNull(kompas_parent_invite_find($tok), 'odkaz jde použít jen jednou');
        $this->assertSame([null, 'Tento rodič už k profilům přístup má.'], kompas_parent_invite($this->mama, $this->mama, 'tata@example.test'));

        // Odebrat smí jen zakladatel, sebe ani zakladatele odebrat nejde.
        $this->assertFalse(kompas_parent_remove($this->mama, $tata, $this->mama));
        $this->assertFalse(kompas_parent_remove($this->mama, $this->mama, $this->mama));
        $this->assertTrue(kompas_parent_remove($this->mama, $this->mama, $tata));
        $this->assertNull(kompas_login('tata@example.test', self::PW));
        $this->assertNotNull(kompas_child($this->mama, $this->kid), 'dítě zůstalo');
    }

    public function testInviteRulesExpiryAndLimit(): void
    {
        $this->assertNotSame('', kompas_parent_invite($this->mama, $this->mama, 'neni-email')[1]);
        $now = 1_800_000_000;
        [$tok] = kompas_parent_invite($this->mama, $this->mama, 'tata@example.test', $now);
        $this->assertNull(kompas_parent_invite_find($tok, $now + KOMPAS_PARENT_INVITE_TTL + 1), 'po 7 dnech neplatí');
        [$tok2] = kompas_parent_invite($this->mama, $this->mama, 'tata@example.test');
        $this->assertNull(kompas_parent_invite_find($tok), 'nová pozvánka nahradí starou');
        kompas_parent_invite_cancel($this->mama, 'tata@example.test');
        $this->assertNull(kompas_parent_invite_find($tok2));
        $this->assertNull(kompas_parent_invite_find(str_repeat('a', 64)));
        for ($i = 1; $i < KOMPAS_MAX_PARENTS; $i++) {
            $this->assertSame('', kompas_parent_invite($this->mama, $this->mama, "rodic$i@example.test")[1]);
        }
        $this->assertStringContainsString((string) KOMPAS_MAX_PARENTS, kompas_parent_invite($this->mama, $this->mama, 'dalsi@example.test')[1]);
    }

    public function testExistingAccountJoinsOnlyWithoutOwnData(): void
    {
        $tata = (int) kompas_register('tata@example.test', self::PW, self::PW)[0];
        [$tok] = kompas_parent_invite($this->mama, $this->mama, 'tata@example.test');
        $this->assertSame($tata, kompas_parent_invite_find($tok)['existing']);
        $this->assertSame([null, 'Heslo nesouhlasí.'], kompas_parent_join_existing($tok, 'spatne-heslo-123'));
        kompas_child_add($tata, 'Jiné dítě', 60);
        $this->assertNull(kompas_parent_join_existing($tok, self::PW)[0], 'účet s vlastními dětmi se nepřipojí');
        kq('DELETE FROM kompas_children WHERE account_id = ?', [$tata]);
        $this->assertSame([$tata, ''], kompas_parent_join_existing($tok, self::PW));
        $this->assertSame($this->mama, kompas_family_id($tata));
    }

    public function testFounderLeavingHandsFamilyOverInsteadOfDeletingChildren(): void
    {
        [$tok] = kompas_parent_invite($this->mama, $this->mama, 'tata@example.test');
        [$tata] = kompas_parent_join_new($tok, self::PW, self::PW);
        $device = kompas_remember_issue($this->mama, $this->kid);   // dětské zařízení přihlášené odkazem
        $this->assertSame('predano', kompas_account_remove($this->mama));
        $this->assertNull(kompas_account($this->mama));
        $this->assertSame($tata, kompas_family_id($tata), 'z pozvaného rodiče je zakladatel');
        $this->assertNotNull(kompas_child($tata, $this->kid), 'dítě i jeho výsledky zůstaly');
        $this->assertSame(['account' => $tata, 'child' => $this->kid], kompas_remember_check($device), 'dítě zůstane přihlášené');

        // Pozvaný rodič odchází: dítě zůstává; poslední rodič smaže vše.
        [$tok] = kompas_parent_invite($tata, $tata, 'babicka@example.test');
        [$babi] = kompas_parent_join_new($tok, self::PW, self::PW);
        $this->assertSame('odchod', kompas_account_remove($babi));
        $this->assertNotNull(kompas_child($tata, $this->kid));
        $this->assertSame('smazano', kompas_account_remove($tata));
        $this->assertSame(0, (int) kq('SELECT COUNT(*) FROM kompas_children')->fetchColumn());
    }

    public function testRoutesUseFamilyForDataAndOwnAccountForLogin(): void
    {
        $site = file_get_contents(dirname(__DIR__, 2) . '/app/ext/site_kompas.php');
        $this->assertStringContainsString('$uid = kompas_family_id($me);', $site);
        $this->assertStringContainsString("kompas_pk_list(\$me)", $site, 'otisk patří přihlášenému rodiči, ne rodině');
        $this->assertStringContainsString("kompas_login((string) \$acc['email'], post('heslo')) === \$me", $site);
        $this->assertMatchesRegularExpression('~\^/kompas/rodic/\(\[0-9a-f\]\{64\}\)\$~', $site);
        // Po založení profilu se zůstává v profilech (dřív to přeskočilo na trénink).
        $this->assertStringContainsString("\$go('/kompas/profily#profil-' . \$nid);", $site);
        $this->assertStringContainsString('id="rodice"', file_get_contents(dirname(__DIR__, 2) . '/app/views/ext/kompas/profiles.php'));
    }
}
